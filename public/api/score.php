<?php
// GET /api/score.php?session_id=... — authoritative aggregates for the final report.
// Counts + average RT only (overall and per investigation); no correctness per trial
// is ever exposed, so the client can never infer answers mid-game.
declare(strict_types=1);
require __DIR__ . '/lib.php';

$sid = (string) ($_GET['session_id'] ?? '');
if (!preg_match('/^[0-9a-f]{24}$/', $sid)) json_out(['ok' => false, 'error' => 'session_id'], 400);

try {
    $db = db_research();
    // v4 (report screen): aggregates only — per-trial correctness is still never exposed.
    $st = $db->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(correct),0) AS correct,
                               COALESCE(AVG(rt_ms),0) AS avg_rt
                        FROM trials WHERE session_id = ? AND round IN ('1','2')");
    $st->execute([$sid]);
    $r = $st->fetch();
    $round = [];
    $q = $db->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(correct),0) AS correct,
                              COALESCE(AVG(rt_ms),0) AS avg_rt
                       FROM trials WHERE session_id = ? AND round = ?");
    foreach (['1', '2'] as $rk) {
        $q->execute([$sid, $rk]);
        $x = $q->fetch();
        $round[$rk] = ['total' => (int) $x['total'], 'correct' => (int) $x['correct'],
                       'avg_rt_ms' => (int) round((float) $x['avg_rt'])];
    }

    /* ── Streak engine v4 (server-side; the client never sees correctness) ──
       Walk trials in order within each investigation; a streak = consecutive
       correct answers, resets on a miss AND when a new investigation starts.
       Rules: +100 per correct, +50 per milestone (every 3-in-a-row),
              +5 per consecutive correct, +100 perfect case, +200 per investigation,
              +130 mission. Max = 5,000 DP.
       Milestones: Case 1 at 3,6,9,12 → 4 × 50 = 200
                   Case 2 at 3,6,9,12,15,18 → 6 × 50 = 300
       Consecutive: run of L → 5 × (L−1); max Case 1 = 55, Case 2 = 115 → 170
       Perfect: Case 1 (12/12) = +100, Case 2 (24/24) = +100 */
    $walk = $db->prepare("SELECT round, correct FROM trials
                          WHERE session_id = ? AND round IN ('1','2')
                          ORDER BY round, trial_index");
    $walk->execute([$sid]);
    $runsByRound = ['1' => [], '2' => []];
    $run = 0; $prev = null;
    foreach ($walk->fetchAll(PDO::FETCH_NUM) as [$rnd, $cor]) {
        if ($rnd !== $prev) { if ($run > 0 && $prev !== null) $runsByRound[$prev][] = $run; $run = 0; $prev = $rnd; }
        if ((int) $cor === 1) { $run++; }
        else { if ($run > 0) $runsByRound[$rnd][] = $run; $run = 0; }
    }
    if ($run > 0 && $prev !== null) $runsByRound[$prev][] = $run;
    $highest = 0; $bonus = 0;
    foreach (['1', '2'] as $rk) {
        $maxTrial = $rk === '2' ? 24 : 12;
        $msCount = $rk === '2' ? 6 : 4;   // milestones at 3,6,9,12 (C1) / 3,6,9,12,15,18 (C2)
        $rh = 0; $rb = 0;
        foreach ($runsByRound[$rk] as $len) {
            $rh = max($rh, $len);
            $rb += 5 * max(0, $len - 1);                       // consecutive
            $rb += 50 * min($msCount, intdiv($len, 3));        // milestones (every 3)
        }
        if ($round[$rk]['correct'] === $maxTrial) $rb += 100;  // perfect case
        $round[$rk]['highest_streak'] = $rh;
        $round[$rk]['streak_bonus'] = $rb;
        $highest = max($highest, $rh); $bonus += $rb;
    }

    // total play time: WALL-CLOCK (signup→finish) and GAMEPLAY (first scored trial →
    // last scored trial + its RT — excludes signup, briefing, survey, prize screens)
    $d = $db->prepare("SELECT EXTRACT(EPOCH FROM (finished_at - created_at)) AS secs
                       FROM sessions WHERE session_id = ?");
    $d->execute([$sid]);
    $secs = $d->fetchColumn();
    $g = $db->prepare("SELECT EXTRACT(EPOCH FROM (MAX(created_at) - MIN(created_at))) AS span
                       FROM trials WHERE session_id = ? AND round IN ('1','2')");
    $g->execute([$sid]);
    $span = $g->fetchColumn();
    $lastRt = 0;
    if ($span !== null && $span !== false) {
        $lr = $db->prepare("SELECT rt_ms FROM trials WHERE session_id = ? AND round IN ('1','2')
                            ORDER BY created_at DESC LIMIT 1");
        $lr->execute([$sid]);
        $lastRt = (int) $lr->fetchColumn();
    }
    json_out(['ok' => true,
              'total'  => (int) $r['total'],
              'correct' => (int) $r['correct'],
              'avg_rt_ms' => (int) round((float) $r['avg_rt']),
              'duration_ms' => ($secs === null || $secs === false) ? null : (int) round(((float) $secs) * 1000),
              'gameplay_ms' => ($span === null || $span === false) ? null : (int) round(((float) $span) * 1000) + $lastRt,
              'highest_streak' => $highest,
              'streak_bonus' => $bonus,
              'r1' => $round['1'], 'r2' => $round['2']]);
} catch (PDOException $e) {
    json_out(['ok' => false, 'error' => 'db'], 500);
}
