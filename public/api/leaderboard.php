<?php
// GET /api/leaderboard.php — Top Detectives (top 20, completed sessions with alias).
// Response contains ONLY alias + accuracy percent. No demographic or contact data.
declare(strict_types=1);
require __DIR__ . '/lib.php';

try {
    $db = db_research();
    $rows = $db->query(
        "WITH eligible AS (
            SELECT s.session_id, s.alias
            FROM sessions s
            WHERE s.alias IS NOT NULL AND s.completed = 1 AND s.is_test = 0
         ), ordered AS (
            SELECT t.session_id, t.round, t.correct,
                   ROW_NUMBER() OVER (PARTITION BY t.session_id, t.round ORDER BY t.trial_index) AS rn
            FROM trials t JOIN eligible e ON e.session_id = t.session_id
            WHERE t.round IN ('1','2')
         ), islands AS (
            SELECT session_id, round AS rnd, COUNT(*) AS len FROM (
                SELECT session_id, round, correct, rn,
                       rn - ROW_NUMBER() OVER (PARTITION BY session_id, round, correct ORDER BY rn) AS isl
                FROM ordered
            ) x WHERE correct = 1
            GROUP BY session_id, round, isl
         ), bonuses AS (
            SELECT session_id,
                   SUM(CASE WHEN rnd = '1'
                       THEN 10 * GREATEST(len - 1, 0)
                            + CASE WHEN len >= 3 THEN 30 ELSE 0 END
                            + CASE WHEN len >= 5 THEN 30 ELSE 0 END
                       ELSE 10 * GREATEST(len - 1, 0)
                            + CASE WHEN len >= 3 THEN 30 ELSE 0 END
                            + CASE WHEN len >= 5 THEN 30 ELSE 0 END
                            + CASE WHEN len >= 7 THEN 30 ELSE 0 END
                            + CASE WHEN len >= 11 THEN 30 ELSE 0 END
                            + CASE WHEN len >= 15 THEN 30 ELSE 0 END
                            + CASE WHEN len >= 21 THEN 30 ELSE 0 END
                   END) AS bonus,
                   MAX(len) AS best,
                   MAX(CASE WHEN rnd = '2' AND len = 24 THEN 1 ELSE 0 END) AS p24
            FROM islands GROUP BY session_id
         )
         SELECT e.alias AS alias,
                ROUND(100.0 * SUM(t.correct) / COUNT(t.id)) AS percent,
                SUM(t.correct) * 100 + 700 + COALESCE(b.bonus, 0) + COALESCE(b.p24, 0) * 100 AS dp
         FROM eligible e
         JOIN trials t ON t.session_id = e.session_id AND t.round IN ('1','2')
         LEFT JOIN bonuses b ON b.session_id = e.session_id
         GROUP BY e.session_id, e.alias, b.bonus, b.p24, b.best
         HAVING COUNT(t.id) >= 30
         ORDER BY dp DESC, COALESCE(b.best, 0) DESC, percent DESC, MAX(t.created_at) ASC
         LIMIT 200")->fetchAll();
    $meta = $db->query(
        "SELECT COUNT(*) AS total,
                SUM(CASE WHEN created_at >= CURRENT_DATE THEN 1 ELSE 0 END) AS today,
                SUM(CASE WHEN completed = 1 THEN 1 ELSE 0 END) AS completed
         FROM sessions WHERE is_test = 0")->fetch();
    $top = $db->query(
        "SELECT MAX(pct) FROM (
            SELECT ROUND(100.0 * SUM(correct) / COUNT(*)) AS pct
            FROM trials WHERE round IN ('1','2') GROUP BY session_id
         ) x")->fetchColumn();
    json_out(['ok' => true,
              'board' => array_map(fn($r) => ['alias' => $r['alias'], 'percent' => (int) $r['percent'],
                                              'dp' => (int) $r['dp']], $rows),
              'meta' => ['total' => (int) $meta['total'],
                         'today' => (int) ($meta['today'] ?? 0),
                         'completed' => (int) ($meta['completed'] ?? 0),
                         'top_score' => $top === null ? 0 : (int) $top]]);
} catch (PDOException $e) {
    json_out(['ok' => false, 'error' => 'db'], 500);
}
