<?php
// POST /api/session.php — create a session (with unique alias) and return its trial plan.
// Replays are ALLOWED: the repeat_tag (browser cookie id) is still recorded so
// exports can flag is_replay, but it never rejects. Aliases stay unique per play.
declare(strict_types=1);
require __DIR__ . '/lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);

$in = read_json_body();
$lang = in_array($in['lang'] ?? '', ['th', 'en'], true) ? $in['lang'] : json_out(['ok' => false, 'error' => 'lang'], 400);
$birth_year = (int) ($in['birth_year'] ?? 0);
if ($birth_year < 1965 || $birth_year > 2012) json_out(['ok' => false, 'error' => 'birth_year'], 400);
$gender = mb_substr(trim((string) ($in['gender'] ?? '')), 0, 16);
$device = mb_substr(trim((string) ($in['device'] ?? '')), 0, 250);
$screen = mb_substr(trim((string) ($in['screen'] ?? '')), 0, 40);
$repeat = mb_substr(trim((string) ($in['repeat_tag'] ?? '')), 0, 64);
$alias = trim((string) ($in['alias'] ?? ''));
if (!preg_match('/^[\w\x{0E00}-\x{0E7F} ]{3,16}$/u', $alias)) json_out(['ok' => false, 'error' => 'alias'], 400);
$deviceType = (string) ($in['device_type'] ?? '');
if (!in_array($deviceType, ['phone', 'tablet', 'computer'], true)) $deviceType = '';
$viewport = (string) ($in['viewport_start'] ?? '');
if (!preg_match('/^\d{1,4}x\d{1,4}@\d(\.\d+)?$/', $viewport)) $viewport = '';

try {
    $db = db_research();

    // One-play lock: this browser already completed a game (test sessions excluded)
    $lock = $db->prepare("SELECT session_id FROM sessions
                          WHERE repeat_tag = ? AND completed = 1 AND is_test = 0
                          LIMIT 1");
    $lock->execute([$repeat]);
    if ($lock->fetchColumn()) {
        json_out(['ok' => false, 'error' => 'already_played'], 409);
    }

    ensure_images_ingested($db);
    $plan = generate_plan($db);

    $sid = bin2hex(random_bytes(12));
    $st = $db->prepare("INSERT INTO sessions (session_id, lang, birth_year, cohort, gender, device, screen,
                        device_type, viewport_start, plan, alias, repeat_tag, created_at)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())");
    try {
        $st->execute([$sid, $lang, $birth_year, cohort_of($birth_year), $gender, $device, $screen,
                      $deviceType, $viewport, json_encode($plan, JSON_UNESCAPED_UNICODE), $alias, $repeat]);
    } catch (PDOException $e) {
        if (str_starts_with((string) $e->getCode(), '23')) json_out(['ok' => false, 'error' => 'alias_taken'], 409);
        throw $e;
    }
    json_out(['ok' => true, 'session_id' => $sid, 'plan' => clientPlan($plan)]);
} catch (PDOException $e) {
    json_out(['ok' => false, 'error' => 'db'], 500);
}
