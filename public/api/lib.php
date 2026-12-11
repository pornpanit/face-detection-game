<?php
// Shared helpers for the experiment API.
declare(strict_types=1);

function cfg(): array {
    static $c = null;
    if ($c !== null) return $c;
    foreach ([dirname(__DIR__, 2) . '/config/config.php', __DIR__ . '/../config/config.php'] as $f) {
        if (is_file($f)) { $c = require $f; return $c; }
    }
    // pure-environment configuration (cloud deployment; config/ not shipped)
    $mk = fn(string $p) => ['dsn' => sprintf('pgsql:host=%s;port=%s;dbname=%s',
            getenv("{$p}_HOST"), getenv("{$p}_PORT") ?: '5432', getenv("{$p}_NAME")),
        'user' => getenv("{$p}_USER"), 'pass' => getenv("{$p}_PASS")];
    $c = [
        'research' => $mk('RESEARCH_DB'),
        'manifest' => getenv('MANIFEST_PATH') ?: __DIR__ . '/../assets/pool_manifest.csv',
        'window_minutes' => (int) (getenv('WINDOW_MINUTES') ?: 30),
        'admin_pw' => getenv('ADMIN_PW') ?: 'adminlocal',
    ];
    return $c;
}

function db_research(): PDO {
    $c = cfg()['research'];
    $pdo = new PDO($c['dsn'], $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("SET TIME ZONE 'Asia/Bangkok'");
    return $pdo;
}

function json_out(array $payload, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function read_json_body(): array {
    $raw = file_get_contents('php://input');
    if (strlen($raw) > 200000) json_out(['ok' => false, 'error' => 'payload_too_large'], 413);
    $in = json_decode($raw ?: '', true);
    return is_array($in) ? $in : [];
}

function cohort_of(int $year): string {
    if ($year >= 1965 && $year <= 1980) return 'genx';
    if ($year >= 1981 && $year <= 1996) return 'millennial';
    if ($year >= 1997 && $year <= 2012) return 'genz';
    return 'other';
}

/** Idempotent ingest of the deployed pool manifest into images.
 *  Accepts both formats: old 8-col (source real|gan|sd15, mapped to the 3-level
 *  source + model) and new 9-col with an explicit model column. */
function ensure_images_ingested(PDO $db): void {
    $n = (int) $db->query("SELECT COUNT(*) FROM images")->fetchColumn();
    if ($n > 0) return;
    $path = cfg()['manifest'];
    if (!is_file($path)) json_out(['ok' => false, 'error' => 'manifest_missing'], 500);
    $legacy = ['real' => ['real', 'ffhq'], 'gan' => ['gan', 'sg2'], 'sd15' => ['diffusion', 'sd15']];
    $st = $db->prepare("INSERT INTO images (image_id,file,source,model,psi,gender,gender_conf,role,phash)
                        VALUES (?,?,?,?,?,?,?,?,?)
                        ON CONFLICT (image_id) DO NOTHING");
    $h = fopen($path, 'r');
    $head = fgetcsv($h); // header
    $hasModel = is_array($head) && in_array('model', $head, true);
    while (($r = fgetcsv($h)) !== false) {
        if ($hasModel) {
            $st->execute([$r[0], $r[1], $r[2], $r[3], $r[4], $r[5], (float)$r[6], $r[7], $r[8]]);
        } else {
            [$src, $model] = $legacy[$r[2]] ?? ['', ''];
            $st->execute([$r[0], $r[1], $src, $model, $r[3], $r[4], (float)$r[5], $r[6], $r[7]]);
        }
    }
    fclose($h);
}

/**
 * Claim up to $count pool images from a (source, model, gender) cell. Reuse policy
 * (half-day unique): prefer NEVER-USED images first; when a cell's fresh supply
 * runs out, fall back to the rolling window rule (unused for 30+ minutes).
 * Race-safe: an image is owned only if the guarded UPDATE succeeds. Pools that
 * lack a requested model (old pool has no sg1/sg3/other diffusion models)
 * silently widen to the whole source family — sessions never fail.
 */
function claim_cell(PDO $db, string $source, string $model, string $gender, int $count): array {
    $win = (int) cfg()['window_minutes'];
    $pick = $db->prepare(
        "SELECT image_id, file, psi, source, model FROM images
         WHERE source = ? AND gender = ? AND role = 'pool' AND (? = '' OR model = ?)
           AND (last_used_at IS NULL OR last_used_at < NOW() - make_interval(mins => $win))
         ORDER BY (last_used_at IS NULL) DESC, random() LIMIT 8");
    $own = $db->prepare(
        "UPDATE images SET last_used_at = NOW()
         WHERE image_id = ? AND (last_used_at IS NULL OR last_used_at < NOW() - make_interval(mins => $win))");
    $out = [];
    foreach ([$model, ''] as $want) {                 // exact model first, then whole family
        while (count($out) < $count) {
            $pick->execute([$source, $gender, $want, $want]);
            $cands = $pick->fetchAll();
            if (!$cands) break;
            $got = false;
            foreach ($cands as $c) {
                if (isset($out[$c['image_id']])) continue;
                $own->execute([$c['image_id']]);
                if ($own->rowCount() === 1) { $out[$c['image_id']] = $c; $got = true; break; }
            }
            if (!$got) break;
        }
        if (count($out) >= $count) return array_values($out);
    }
    json_out(['ok' => false, 'error' => 'pool_exhausted'], 503);   // [never-return]
}

/**
 * Similarity-matched real claiming (schema v5, 2026-12-11): for each AI image,
 * claim its most-similar window-eligible same-gender REAL image — top
 * pair_candidates by rank, race-safe guarded claim per candidate (a candidate
 * already taken by a concurrent player simply falls through to the next).
 * AIs whose candidates are all taken or absent fall back to random ffhq
 * claims via claim_cell; a missing/empty table degrades to pure random
 * pairing — session generation never fails. Returns one real row
 * (image_id, file, psi, source, model) per AI index.
 * All 2026-11-07→12-03 sessions used the fallback (random pairing).
 */
function claim_matched_reals(PDO $db, array $ai, string $gender): array {
    $win = (int) cfg()['window_minutes'];
    $out = array_fill(0, count($ai), null);
    $cand = null;
    try {
        // existence check (not exception-driven): a missing table must not
        // abort a surrounding transaction — degrade to the random fallback
        if ($db->query("SELECT to_regclass('pair_candidates') IS NOT NULL")->fetchColumn()) {
            $cand = $db->prepare("SELECT real_image_id FROM pair_candidates
                                  WHERE ai_image_id = ? ORDER BY rank LIMIT 20");
        }
    } catch (PDOException $e) { $cand = null; }
    if ($cand !== null) {
        $claim = $db->prepare("UPDATE images SET last_used_at = NOW()
                               WHERE image_id = ? AND role = 'pool' AND source = 'real'
                                 AND gender = ?
                                 AND (last_used_at IS NULL OR last_used_at < NOW() - make_interval(mins => $win))");
        $row = $db->prepare("SELECT image_id, file, psi, source, model FROM images WHERE image_id = ?");
        foreach ($ai as $i => $a) {
            $cand->execute([$a['image_id']]);
            foreach ($cand->fetchAll(PDO::FETCH_COLUMN) as $rid) {
                $claim->execute([$rid, $gender]);
                if ($claim->rowCount() === 1) {
                    $row->execute([$rid]);
                    $r = $row->fetch();
                    if ($r) { $out[$i] = $r; break; }
                }
            }
        }
    }
    $missing = array_keys($out, null);
    if ($missing) {
        $fill = claim_cell($db, 'real', 'ffhq', $gender, count($missing));
        foreach ($missing as $i) $out[$i] = array_shift($fill) ?? $out[$i];
    }
    return $out;
}

/**
 * Build a full trial plan (same for storage and for the client; client gets
 * file URLs, truth values live server-side only in the plan stored on the
 * session row — correctness is always computed here at save time).
 * Model-stratified (schema v2): per gender — real = ffhq; GAN = one image from
 * each of sg1/sg2/sg3 per round (shuffled); diffusion = 3 of the 5 models per
 * round, cycling so a model never repeats until the whole family has been
 * used within that player's plan. Every item carries type + model.
 * Pairing (schema v5): each AI image CLAIMS its most-similar window-eligible
 * same-gender real image (pair_candidates, by rank; race-safe) as the real
 * half of its pair — falls back to random ffhq claims when no candidate is
 * claimable.
 */
function generate_plan(PDO $db): array {
    $rnd = fn() => (bool) random_int(0, 1);
    $plan = ['round1' => [], 'round2' => [], 'practice' => []];
    $ganFamily = ['sg1', 'sg2', 'sg3'];
    $diffFamily = ['sd15', 'sd21', 'sd3', 'sdxl', 'flux'];

    foreach (['Male', 'Female'] as $g) {
        // per-player shuffled cycles; R2 continues the diffusion cycle (5 distinct
        // models before any repeat: 3 in R1 + the 2 unused in R2 + a reshuffled 6th)
        $ganR1 = $ganFamily; shuffle($ganR1);
        $ganR2 = $ganFamily; shuffle($ganR2);
        $diffCyc = $diffFamily; shuffle($diffCyc);
        $diffCyc2 = $diffFamily; shuffle($diffCyc2);
        $diffR1 = array_slice($diffCyc, 0, 3);
        $diffR2 = array_merge(array_slice($diffCyc, 3, 2), [$diffCyc2[0]]);

        // ---- Round 1: 12 same-gender pairs (6 M + 6 F). Per gender:
        //      real 6 (ffhq), 3 GAN (one per model), 3 diffusion (cycled).
        //      Pairing (schema v5): each AI image CLAIMS its most-similar
        //      window-eligible same-gender real (pair_candidates, by rank);
        //      unmatched AIs fall back to random ffhq claims.
        $ai = [];
        foreach ($ganR1 as $m) $ai = array_merge($ai, claim_cell($db, 'gan', $m, $g, 1));
        foreach ($diffR1 as $m) $ai = array_merge($ai, claim_cell($db, 'diffusion', $m, $g, 1));
        shuffle($ai);
        $realFor = claim_matched_reals($db, $ai, $g);
        foreach ($ai as $i => $aimg) {
            $rimg = $realFor[$i] ?? null;
            if ($rimg === null) continue;               // cannot happen (counts match)
            $plan['round1'][] = [
                'gender' => $g,
                'ai'    => ['id' => $aimg['image_id'], 'file' => $aimg['file'],
                            'type' => $aimg['source'], 'model' => $aimg['model']],
                'real'  => ['id' => $rimg['image_id'], 'file' => $rimg['file'],
                            'type' => 'real', 'model' => $rimg['model']],
                'ai_side' => $rnd() ? 'left' : 'right',
            ];
        }

        // ---- Round 2: 24 singles mirroring Round-1 allocation.
        foreach (claim_cell($db, 'real', 'ffhq', $g, 6) as $img) {
            $plan['round2'][] = ['id' => $img['image_id'], 'file' => $img['file'],
                                 'type' => 'real', 'model' => $img['model']];
        }
        foreach ($ganR2 as $m) {
            foreach (claim_cell($db, 'gan', $m, $g, 1) as $img) {
                $plan['round2'][] = ['id' => $img['image_id'], 'file' => $img['file'],
                                     'type' => 'gan', 'model' => $img['model']];
            }
        }
        foreach ($diffR2 as $m) {
            foreach (claim_cell($db, 'diffusion', $m, $g, 1) as $img) {
                $plan['round2'][] = ['id' => $img['image_id'], 'file' => $img['file'],
                                     'type' => 'diffusion', 'model' => $img['model']];
            }
        }
    }
    shuffle($plan['round1']);
    shuffle($plan['round2']);

    // ---- Practice (role=practice images, never scored): 1 pair + 1 single.
    $pr = $db->query("SELECT image_id, file, source, model, gender FROM images
                      WHERE role='practice'")->fetchAll();
    $one = fn(string $src, string $g2) => array_values(array_filter($pr, fn($r) => $r['source'] === $src && $r['gender'] === $g2));
    $pg = $one('gan', 'Male')[0]; $prl = $one('real', 'Male')[0]; $ps = $one('diffusion', 'Female')[0];
    $plan['practice'] = [
        ['pair' => [
            'ai'   => ['id' => $pg['image_id'], 'file' => $pg['file'], 'type' => 'gan', 'model' => $pg['model']],
            'real' => ['id' => $prl['image_id'], 'file' => $prl['file'], 'type' => 'real', 'model' => $prl['model']],
            'ai_side' => $rnd() ? 'left' : 'right']],
        ['single' => ['id' => $ps['image_id'], 'file' => $ps['file'], 'type' => 'diffusion', 'model' => $ps['model']]],
    ];
    return $plan;
}

/* Client-safe plan: per-trial image COUNTS only — no filenames, no AI/real
   labels, no ai_side. The client renders via api/img.php positions and never
   learns which face is which. The full truth plan stays server-side. */
function clientPlan(array $plan): array {
    $c = ['practice' => [], 'round1' => [], 'round2' => []];
    foreach ($plan['practice'] as $it) $c['practice'][] = ['imgs' => isset($it['pair']) ? 2 : 1];
    foreach ($plan['round1'] as $it) $c['round1'][] = ['imgs' => 2];
    foreach ($plan['round2'] as $it) $c['round2'][] = ['imgs' => 1];
    return $c;
}
