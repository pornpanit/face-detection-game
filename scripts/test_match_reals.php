<?php
// scripts/test_match_reals.php — verify similarity-matched pairing (schema v5).
//
// Runs generate_plan() twice inside ONE transaction and rolls it back:
//   1) with pair_candidates dropped  → must fall back to random pairing
//   2) with pair_candidates present  → pairs should be similarity-matched
//      (average pair cosine far above the ~0.08 random baseline)
// Nothing is committed: image claims and the DROP are both rolled back.
//
// Usage (from the repo root):  php scripts/test_match_reals.php
declare(strict_types=1);
require __DIR__ . '/../public/api/lib.php';

$creds = json_decode((string) shell_exec(
    'sudo cat ' . escapeshellarg(dirname(__DIR__, 2) . '/secrets/db_credentials.json')
), true)['research_db'] ?? null;
if (!$creds) { fwrite(STDERR, "cannot read db credentials\n"); exit(1); }

$pdo = new PDO(
    sprintf('pgsql:host=%s;port=%s;dbname=%s', $creds['host'], $creds['port'], $creds['db']),
    $creds['user'], $creds['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$pdo->exec("SET TIME ZONE 'Asia/Bangkok'");
$pdo->beginTransaction();

$had_table = $pdo->query("SELECT to_regclass('pair_candidates') IS NOT NULL")->fetchColumn();

// ---- 1) fallback: no pair_candidates table → plan must still generate ----
if ($had_table) $pdo->exec("DROP TABLE pair_candidates");
$plan = generate_plan($pdo);
if (count($plan['round1']) !== 12 || count($plan['round2']) !== 24) {
    fwrite(STDERR, "FAIL: plan shape wrong\n"); $pdo->rollBack(); exit(1);
}
$sides = 0;
foreach ($plan['round1'] as $p) $sides += ($p['ai_side'] === 'left');
printf("fallback (no table): 12 pairs + 24 singles generated ✓ (ai_side left %d/12)\n", $sides);
$pdo->rollBack();                                   // undrop + release claims

// ---- 2) matched: table present → pairs should follow pair_candidates ----
if ($had_table) {
    $pdo->beginTransaction();
    $plan = generate_plan($pdo);
    $st = $pdo->prepare("SELECT cosine FROM pair_candidates
                         WHERE ai_image_id = ? AND real_image_id = ?");
    $n = 0; $sum = 0.0; $by_model = [];
    foreach ($plan['round1'] as $p) {
        $st->execute([$p['ai']['id'], $p['real']['id']]);
        $c = $st->fetchColumn();
        if ($c !== false) { $n++; $sum += (float)$c; }
        $by_model[$p['ai']['model']] = ($by_model[$p['ai']['model']] ?? 0) + 1;
    }
    printf("matched (table present): %d/12 pairs have candidates · avg cosine %.3f "
           . "(random baseline ≈ 0.08)\n", $n, $n ? $sum / $n : 0.0);
    printf("ai models in pairs: %s\n", implode(', ', array_map(
        fn($m, $c) => $m . 'x' . $c, array_keys($by_model), $by_model)));
    $pdo->rollBack();
}
echo "rolled back — nothing persisted ✓\n";
