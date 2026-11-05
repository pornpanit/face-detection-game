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

    /* ── Streak engine (server-side; the client never sees correctness) ──
       Walk trials in order within each investigation; a streak = consecutive
       correct answers, resets on a miss AND when a new investigation starts.
       v3 rules: base +10 per consecutive correct inside a run, then
       round 1 milestones {3,5} → +30 each,
       round 2 milestones {3,5,7,11,15,21} → +30 each, plus +100 for a perfect
       24/24 round 2. */
    $MS1 = [3, 5];
    $MS2 = [3, 5, 7, 11, 15, 21];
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
        $ms = $rk === '2' ? $MS2 : $MS1;
        $rh = 0; $rb = 0;
        foreach ($runsByRound[$rk] as $len) {
            $rh = max($rh, $len);
            $rb += 10 * max(0, $len - 1);
            foreach ($ms as $m) if ($len >= $m) $rb += 30;
        }
        if ($rk === '2' && $round['2']['correct'] === 24) $rb += 100;   // perfect case 002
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
