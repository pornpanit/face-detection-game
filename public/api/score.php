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
    // v3 (report screen): aggregates only — per-trial correctness is still never exposed.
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
    // total play time (session wall-clock), for the simplified report screen
    $d = $db->prepare("SELECT EXTRACT(EPOCH FROM (finished_at - created_at)) AS secs
                       FROM sessions WHERE session_id = ?");
    $d->execute([$sid]);
    $secs = $d->fetchColumn();
    json_out(['ok' => true,
              'total'  => (int) $r['total'],
              'correct' => (int) $r['correct'],
              'avg_rt_ms' => (int) round((float) $r['avg_rt']),
              'duration_ms' => ($secs === null || $secs === false) ? null : (int) round(((float) $secs) * 1000),
              'r1' => $round['1'], 'r2' => $round['2']]);
} catch (PDOException $e) {
    json_out(['ok' => false, 'error' => 'db'], 500);
}
