<?php
// POST /api/trial.php — save one trial, idempotent per (session_id, round, trial_index).
// Correctness is computed SERVER-SIDE from the stored session plan; the client
// never declares its own correctness.
declare(strict_types=1);
require __DIR__ . '/lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);

$in = read_json_body();
$sid = (string) ($in['session_id'] ?? '');
$round = in_array($in['round'] ?? '', ['practice', '1', '2'], true) ? $in['round'] : json_out(['ok' => false, 'error' => 'round'], 400);
$idx = (int) ($in['trial_index'] ?? 0);
$imageId = (string) ($in['image_id'] ?? '');
$rt = (int) ($in['rt_ms'] ?? -1);
if (!preg_match('/^[0-9a-f]{24}$/', $sid)) json_out(['ok' => false, 'error' => 'session_id'], 400);
if ($idx < 1 || $idx > 24) json_out(['ok' => false, 'error' => 'trial_index'], 400);
if ($rt < 0 || $rt > 600000) json_out(['ok' => false, 'error' => 'rt_ms'], 400);

try {
    $db = db_research();
    $st = $db->prepare("SELECT plan FROM sessions WHERE session_id = ?");
    $st->execute([$sid]);
    $planRaw = $st->fetchColumn();
    if (!is_string($planRaw)) json_out(['ok' => false, 'error' => 'no_session'], 404);
    $plan = json_decode($planRaw, true);

    // display positions (schema v4, pairs only): NULL for singles / round 2
    $aiPos = null;
    $selPos = null;

    // ---- resolve truth from the plan ----
    if ($round === 'practice') {
        $items = $plan['practice'];
        $item = $items[$idx - 1] ?? null;
        if ($item === null) json_out(['ok' => false, 'error' => 'no_trial'], 400);
        if (isset($item['pair'])) {
            $p = $item['pair'];
            if (array_key_exists('pos', $in) && ($in['pos'] === 0 || $in['pos'] === 1)) {
                // position answer: 0 = left, 1 = right (display order comes from ai_side)
                $imageId = ((int) $in['pos'] === 0) === ($p['ai_side'] === 'left')
                    ? $p['ai']['id'] : $p['real']['id'];
            }
            $isAi = ($p['ai']['id'] === $imageId);
            $type = $isAi ? 'gan' : 'real';                          // tapped face's type
            $model = $isAi ? ($p['ai']['model'] ?? '') : ($p['real']['model'] ?? '');
            $response = $isAi ? 1 : 0;
            $correct = $isAi ? 1 : 0;
            $pair = ($isAi ? $p['real']['id'] : $p['ai']['id']);
            [$aiPos, $selPos] = pair_positions($p, $isAi);
        } else {
            $s = $item['single'];
            $response = (int) ($in['response'] ?? -1);
            if ($response !== 0 && $response !== 1) json_out(['ok' => false, 'error' => 'response'], 400);
            $type = $s['type'];
            $model = $s['model'] ?? '';
            $correct = (($type !== 'real') === ($response === 1)) ? 1 : 0;
            $pair = null;
            $imageId = $s['id'];
        }
    } elseif ($round === '1') {
        $item = $plan['round1'][$idx - 1] ?? null;
        if ($item === null) json_out(['ok' => false, 'error' => 'no_trial'], 400);
        $p = $item;
        if (array_key_exists('pos', $in) && ($in['pos'] === 0 || $in['pos'] === 1)) {
            // position answer: 0 = left, 1 = right (display order comes from ai_side)
            $imageId = ((int) $in['pos'] === 0) === ($p['ai_side'] === 'left')
                ? $p['ai']['id'] : $p['real']['id'];
        }
        $isAi = ($p['ai']['id'] === $imageId);
        $isReal = ($p['real']['id'] === $imageId);
        if (!$isAi && !$isReal) json_out(['ok' => false, 'error' => 'image_not_in_trial'], 400);
        $type = $isAi ? $p['ai']['type'] : 'real';
        $model = $isAi ? ($p['ai']['model'] ?? '') : ($p['real']['model'] ?? '');
        $correct = $isAi ? 1 : 0;                                          // must tap the AI face
        $pair = $isAi ? $p['real']['id'] : $p['ai']['id'];
        $response = $isAi ? 1 : 0;
        [$aiPos, $selPos] = pair_positions($p, $isAi);
    } else {
        $item = $plan['round2'][$idx - 1] ?? null;
        if ($item === null) json_out(['ok' => false, 'error' => 'no_trial'], 400);
        $response = (int) ($in['response'] ?? -1);
        if ($response !== 0 && $response !== 1) json_out(['ok' => false, 'error' => 'response'], 400);
        $type = $item['type'];
        $model = $item['model'] ?? '';
        $correct = (($type !== 'real') === ($response === 1)) ? 1 : 0;
        $pair = null;
        $imageId = $item['id'];
    }

    $ins = $db->prepare(
        "INSERT INTO trials (session_id, round, trial_index, image_id, pair_image_id, image_type, model,
                             response, correct, rt_ms, ai_position, selected_position, created_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())
         ON CONFLICT (session_id, round, trial_index) DO UPDATE SET
           image_id=EXCLUDED.image_id, pair_image_id=EXCLUDED.pair_image_id, image_type=EXCLUDED.image_type,
           model=EXCLUDED.model, response=EXCLUDED.response, correct=EXCLUDED.correct, rt_ms=EXCLUDED.rt_ms,
           ai_position=EXCLUDED.ai_position, selected_position=EXCLUDED.selected_position");
    $ins->execute([$sid, $round, $idx, $imageId, $pair, $type, $model, $response, $correct, $rt, $aiPos, $selPos]);
    // Streak-milestone signal for the in-game toast (owner-approved feedback window):
    // fires when this answer just hit a multiple-of-3 streak (3, 6, 9, 12, 15, 18).
    // Per-trial correctness stays hidden otherwise.
    $streakMs = null;
    $q = $db->prepare("SELECT trial_index, correct FROM trials WHERE session_id = ? AND round = ? ORDER BY trial_index");
    $q->execute([$sid, $round]);
    $run = 0; $seen = false;
    foreach ($q->fetchAll(PDO::FETCH_NUM) as [$ti, $cor]) {
        $run = ((int) $cor === 1) ? $run + 1 : 0;
        if ((int) $ti === $idx) { $seen = true; break; }
    }
    if ($seen && $run >= 3 && $run % 3 === 0) $streakMs = $run;
    json_out(['ok' => true, 'correct' => null, 'streak_ms' => $streakMs]);
} catch (PDOException $e) {
    json_out(['ok' => false, 'error' => 'db'], 500);
}

/** Display-position bookkeeping for pair trials (schema v4): which side the AI
 *  face was shown on (plan's ai_side) and which side the player tapped — both
 *  resolved from server-side truth, never client-declared. */
function pair_positions(array $pair, bool $isAi): array {
    $aiSide = $pair['ai_side'] ?? '';
    if ($aiSide !== 'left' && $aiSide !== 'right') return [null, null];
    return [$aiSide, $isAi ? $aiSide : ($aiSide === 'left' ? 'right' : 'left')];
}
