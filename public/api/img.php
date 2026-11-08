<?php
// GET /api/img.php — anti-cheat image proxy. Streams one face for a session's
// trial + display position. The URL contains no filename and no AI/real hint;
// the truth lives only in the server-side plan. Long private cache: the URL is
// bound to one session, so repeat views are safe.
//   s=<session_id>  r=practice|1|2  t=<trial index 1..24>  p=<0|1 = left|right>
declare(strict_types=1);
require __DIR__ . '/lib.php';

$sid = (string) ($_GET['s'] ?? '');
$round = (string) ($_GET['r'] ?? '');
$t = (int) ($_GET['t'] ?? 0);
$p = (int) ($_GET['p'] ?? -1);
if (!preg_match('/^[0-9a-f]{24}$/', $sid)) { http_response_code(400); exit; }
if (!in_array($round, ['practice', '1', '2'], true)) { http_response_code(400); exit; }
if ($t < 1 || $t > 24 || ($p !== 0 && $p !== 1)) { http_response_code(400); exit; }

try {
    $db = db_research();
    $st = $db->prepare("SELECT plan FROM sessions WHERE session_id = ?");
    $st->execute([$sid]);
    $raw = $st->fetchColumn();
    if (!is_string($raw)) { http_response_code(404); exit; }
    $plan = json_decode($raw, true);

    // Resolve the file for this display position (p=0 left/top, p=1 right/bottom)
    $file = null;
    if ($round === 'practice') {
        $item = $plan['practice'][$t - 1] ?? null;
        if (isset($item['pair'])) {
            $pair = $item['pair'];
            $file = resolve_pair_file($pair, $p);
        } elseif ($p === 0 && isset($item['single']['file'])) {
            $file = $item['single']['file'];
        }
    } elseif ($round === '1') {
        $item = $plan['round1'][$t - 1] ?? null;
        if ($item) $file = resolve_pair_file($item, $p);
    } else {
        $item = $plan['round2'][$t - 1] ?? null;
        if ($p === 0 && isset($item['file'])) $file = $item['file'];
    }

    if (!is_string($file) || $file === '') { http_response_code(404); exit; }
    $file = str_replace('\\', '/', $file);
    if (!preg_match('#^(faces/)?[A-Za-z0-9_\-]+\.(jpe?g|png)$#i', $file)) { http_response_code(404); exit; }
    $name = str_starts_with($file, 'faces/') ? substr($file, 6) : $file;
    // faces/ is a symlink to the shared pool (outside this web root) — validate
    // containment against the RESOLVED pool directory, not the web root
    $facesBase = realpath(__DIR__ . '/../assets/faces');
    $path = $facesBase === false ? false : realpath($facesBase . DIRECTORY_SEPARATOR . $name);
    if ($path === false || !str_starts_with($path, $facesBase . DIRECTORY_SEPARATOR)) {
        http_response_code(404); exit;
    }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . (string) filesize($path));
    header('Cache-Control: private, max-age=86400');
    readfile($path);
} catch (PDOException $e) {
    http_response_code(500);
    exit;
}

/** left/right display order resolved from the plan's ai_side (server-side truth). */
function resolve_pair_file(array $pair, int $p): ?string {
    $aiLeft = ($pair['ai_side'] ?? '') === 'left';
    $left = $aiLeft ? $pair['ai']['file'] : $pair['real']['file'];
    $right = $aiLeft ? $pair['real']['file'] : $pair['ai']['file'];
    return $p === 0 ? $left : $right;
}
