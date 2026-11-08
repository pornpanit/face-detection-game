<?php
// GET/POST /admin.php — researcher dashboard v6 (read-only data + test-flag controls).
// Separate Investigation 1 / 2 sections, confusion matrix, speed-accuracy scatter,
// accuracy distribution by generation, survey panel, JS toggle fix.
declare(strict_types=1);
require __DIR__ . '/api/lib.php';

$pw = cfg()['admin_pw'] ?? 'adminlocal';
$cookieOk = ($_COOKIE['aidtect_admin'] ?? '') === hash('sha256', $pw . '|aidtect');
if (!$cookieOk && ($_REQUEST['pw'] ?? '') === $pw) {
    setcookie('aidtect_admin', hash('sha256', $pw . '|aidtect'), ['httponly' => true, 'samesite' => 'Lax']);
    header('Location: admin.php'); exit;
}
if (!$cookieOk) {
    http_response_code(401);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>Admin</title><link rel="icon" href="assets/icon.png" type="image/png">'
       . '<link rel="stylesheet" href="css/game.css"></head><body>'
       . '<div class="jspsych-display-element"><div class="jspsych-content"><div class="card">'
       . '<h2>Admin</h2><form method="post"><p><label>Password<br>'
       . '<input type="password" name="pw" autofocus></label></p>'
       . '<button class="jspsych-btn">Sign in</button></form></div></div></div></body></html>';
    exit;
}

/* ---- test-flag actions (JS fetch calls these) ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['api'] ?? '') === '1') {
    header('Content-Type: application/json');
    $db = db_research();
    $in = json_decode(file_get_contents('php://input'), true) ?? [];
    $act = $in['action'] ?? '';
    if ($act === 'flag_all') {
        $db->exec("UPDATE sessions SET is_test = 1 WHERE is_test = 0");
    } elseif ($act === 'show_all') {
        $db->exec("UPDATE sessions SET is_test = 0 WHERE is_test = 1");
    } elseif ($act === 'toggle' && preg_match('/^[0-9a-f]{24}$/', $in['session_id'] ?? '')) {
        $st = $db->prepare("UPDATE sessions SET is_test = 1 - is_test WHERE session_id = ?");
        $st->execute([$in['session_id']]);
    }
    echo json_encode(['ok' => true]); exit;
}

$db = db_research();
$one = fn(string $sql) => $db->query($sql)->fetchAll();

/* ═══ OVERVIEW ═══ */
$tot = $db->query("SELECT COUNT(*) n,
    SUM(CASE WHEN consent=1 AND is_test=0 THEN 1 ELSE 0 END) consented,
    SUM(CASE WHEN consent=0 AND is_test=0 THEN 1 ELSE 0 END) declined,
    SUM(CASE WHEN consent IS NULL AND is_test=0 THEN 1 ELSE 0 END) unanswered,
    SUM(CASE WHEN completed=1 AND is_test=0 THEN 1 ELSE 0 END) completed,
    SUM(CASE WHEN consent=1 AND completed=0 AND is_test=0 THEN 1 ELSE 0 END) consented_quitters,
    SUM(CASE WHEN is_test=1 THEN 1 ELSE 0 END) test_hidden FROM sessions")->fetch();
$trialsAll = $one("SELECT COUNT(*) n, ROUND(AVG(rt_ms)) avg_rt, ROUND(100*AVG(correct),1) pct_correct
    FROM trials t JOIN sessions s ON s.session_id=t.session_id
    WHERE s.is_test=0 AND t.round IN ('1','2')");

// Prize eligibility: players who scored ≥3,700 DP (same formula as leaderboard)
$prizeEligible = (int) $db->query("
    WITH eligible AS (
        SELECT s.session_id FROM sessions s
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
               SUM(5 * GREATEST(len-1, 0)
                   + 50 * LEAST(CASE WHEN rnd='1' THEN 4 ELSE 6 END, LEN/3)
                   + CASE WHEN rnd='1' AND len=12 THEN 100 ELSE 0 END
                   + CASE WHEN rnd='2' AND len=24 THEN 100 ELSE 0 END
               ) AS bonus
        FROM islands GROUP BY session_id
    )
    SELECT COUNT(*) FROM (
        SELECT (SELECT SUM(t.correct) FROM trials t WHERE t.session_id = e.session_id AND t.round IN ('1','2')) * 100
               + 530 + COALESCE(b.bonus, 0) AS dp
        FROM eligible e LEFT JOIN bonuses b ON b.session_id = e.session_id
    ) scores WHERE dp >= 3700
")->fetchColumn();

/* ═══ DAILY BREAKDOWN (per-day stats; finished counted by finished_at day) ═══ */
$days = [];
foreach ($one("SELECT created_at::date::text AS d, COUNT(*) started,
        SUM(CASE WHEN consent=1 THEN 1 ELSE 0 END) consented
        FROM sessions WHERE is_test=0 GROUP BY 1") as $r)
    $days[$r['d']] = ['started'=>(int)$r['started'],'consented'=>(int)$r['consented'],'finished'=>0,'pct'=>null,'rt'=>null];
$dayEnsure = function (string $d) use (&$days): void {
    if (!isset($days[$d])) $days[$d] = ['started'=>0,'consented'=>0,'finished'=>0,'pct'=>null,'rt'=>null];
};
foreach ($one("SELECT finished_at::date::text AS d, COUNT(*) finished
        FROM sessions WHERE is_test=0 AND completed=1 AND finished_at IS NOT NULL GROUP BY 1") as $r) {
    $dayEnsure($r['d']);
    $days[$r['d']]['finished'] = (int)$r['finished'];
}
foreach ($one("SELECT s.created_at::date::text AS d, ROUND(100*AVG(t.correct),1) pct, ROUND(AVG(t.rt_ms)) rt
        FROM trials t JOIN sessions s ON s.session_id=t.session_id
        WHERE s.is_test=0 AND t.round IN ('1','2') GROUP BY 1") as $r) {
    $dayEnsure($r['d']);
    $days[$r['d']]['pct'] = $r['pct'];
    $days[$r['d']]['rt'] = $r['rt'];
}
krsort($days);
$dbToday = $db->query("SELECT CURRENT_DATE::text")->fetchColumn();

/* ═══ AUDIENCE ═══ */
$byCohort = $one("SELECT cohort, COUNT(*) n FROM sessions WHERE is_test=0 GROUP BY cohort ORDER BY cohort");
$byGender = $one("SELECT CASE WHEN gender = 'Undisclosed' THEN 'Undisclosed'
    WHEN gender IN ('Female','Male') THEN gender ELSE 'LGBTQ+' END g,
    COUNT(*) n FROM sessions WHERE is_test=0 GROUP BY g ORDER BY n DESC");
$byLang = $one("SELECT lang, COUNT(*) n FROM sessions WHERE is_test=0 GROUP BY lang ORDER BY lang");
$byDevice = $one("SELECT CASE WHEN device_type='' THEN 'unknown' ELSE device_type END d,
    COUNT(*) n FROM sessions WHERE is_test=0 GROUP BY 1 ORDER BY n DESC");
$byHourDay = [];
foreach ($one("SELECT created_at::date::text AS d, EXTRACT(HOUR FROM created_at)::int h, COUNT(*) n
        FROM sessions WHERE is_test=0 GROUP BY 1,2 ORDER BY 1 DESC, 2") as $r)
    $byHourDay[$r['d']][(int)$r['h']] = (int)$r['n'];
$durations = $one("SELECT EXTRACT(EPOCH FROM (s.finished_at - s.created_at))::int secs
    FROM sessions s WHERE s.finished_at IS NOT NULL AND s.completed=1 AND s.is_test=0");
$funnel = [
    ['started', (int)$tot['n'] - (int)$tot['test_hidden']],
    ['completed', (int)$tot['completed']],
    ['consented', (int)$tot['consented']],
    ['on the board', (int)$db->query("SELECT COUNT(*) FROM sessions WHERE completed=1 AND alias IS NOT NULL AND is_test=0")->fetchColumn()],
];

/* ═══ INVESTIGATION 1 (2AFC) ═══ */
// Presented-AI-type: R1 rows record the TAPPED face — if the player tapped the real
// face (wrong), the AI type of the pair is recovered from pair_image_id → images.
// Without this, filtering by image_type selects only correct answers (always 100%).
$r1PairType = "CASE WHEN t.image_type IN ('gan','diffusion') THEN t.image_type ELSE aiimg.source END";
$r1Spotted = $one("SELECT * FROM (
      SELECT $r1PairType AS ptype, COUNT(*) n, ROUND(100*AVG(t.correct),1) pct
      FROM trials t JOIN sessions s ON s.session_id=t.session_id
      LEFT JOIN images aiimg ON aiimg.image_id = t.pair_image_id
      WHERE s.consent=1 AND s.is_test=0 AND t.round='1'
      GROUP BY 1
    ) x WHERE x.ptype IN ('gan','diffusion') ORDER BY x.ptype");
$r1RtHist = $one("SELECT
    SUM(CASE WHEN t.rt_ms<1000 THEN 1 ELSE 0 END) b1, SUM(CASE WHEN t.rt_ms>=1000 AND t.rt_ms<2000 THEN 1 ELSE 0 END) b2,
    SUM(CASE WHEN t.rt_ms>=2000 AND t.rt_ms<3000 THEN 1 ELSE 0 END) b3, SUM(CASE WHEN t.rt_ms>=3000 AND t.rt_ms<5000 THEN 1 ELSE 0 END) b4,
    SUM(CASE WHEN t.rt_ms>=5000 AND t.rt_ms<8000 THEN 1 ELSE 0 END) b5, SUM(CASE WHEN t.rt_ms>=8000 THEN 1 ELSE 0 END) b6
    FROM trials t JOIN sessions s ON s.session_id=t.session_id
    WHERE s.consent=1 AND s.is_test=0 AND t.round='1'");
$r1RtStats = $db->query("SELECT percentile_cont(0.5) WITHIN GROUP (ORDER BY t.rt_ms) med,
    percentile_cont(0.9) WITHIN GROUP (ORDER BY t.rt_ms) p90, COUNT(*) n
    FROM trials t JOIN sessions s ON s.session_id=t.session_id
    WHERE s.consent=1 AND s.is_test=0 AND t.round='1'")->fetch();
$r1AccByCohort = $one("SELECT s.cohort, ROUND(100*AVG(t.correct),1) pct, COUNT(*) n
    FROM sessions s JOIN trials t ON t.session_id=s.session_id AND t.round='1'
    WHERE s.consent=1 AND s.is_test=0 GROUP BY s.cohort ORDER BY s.cohort");
/* mean/median RT per generation, per round */
$rtByCohort = [];
foreach (['1','2'] as $rd) {
    $rtByCohort[$rd] = $one("SELECT s.cohort, ROUND(AVG(t.rt_ms)) avg_rt,
        percentile_cont(0.5) WITHIN GROUP (ORDER BY t.rt_ms) med, COUNT(*) n
        FROM trials t JOIN sessions s ON s.session_id=t.session_id
        WHERE s.consent=1 AND s.is_test=0 AND t.round='$rd' GROUP BY s.cohort ORDER BY s.cohort");
}
/* RT × pair-type × generation (R1) */
$r1RtPairCohort = $one("SELECT * FROM (
      SELECT $r1PairType AS ptype, s.cohort, ROUND(AVG(t.rt_ms)) rt, COUNT(*) n
      FROM trials t JOIN sessions s ON s.session_id=t.session_id
      LEFT JOIN images aiimg ON aiimg.image_id = t.pair_image_id
      WHERE s.consent=1 AND s.is_test=0 AND t.round='1'
      GROUP BY 1,2
    ) x WHERE x.ptype IN ('gan','diffusion') ORDER BY x.ptype, x.cohort");

/* ═══ INVESTIGATION 2 (AI/Real judgment) ═══ */
$r2HitCR = $one("SELECT t.image_type, COUNT(*) n, ROUND(100*AVG(t.correct),1) pct
    FROM trials t JOIN sessions s ON s.session_id=t.session_id
    WHERE s.consent=1 AND s.is_test=0 AND t.round='2' GROUP BY t.image_type ORDER BY t.image_type");
$r2RtHist = $one("SELECT
    SUM(CASE WHEN t.rt_ms<1000 THEN 1 ELSE 0 END) b1, SUM(CASE WHEN t.rt_ms>=1000 AND t.rt_ms<2000 THEN 1 ELSE 0 END) b2,
    SUM(CASE WHEN t.rt_ms>=2000 AND t.rt_ms<3000 THEN 1 ELSE 0 END) b3, SUM(CASE WHEN t.rt_ms>=3000 AND t.rt_ms<5000 THEN 1 ELSE 0 END) b4,
    SUM(CASE WHEN t.rt_ms>=5000 AND t.rt_ms<8000 THEN 1 ELSE 0 END) b5, SUM(CASE WHEN t.rt_ms>=8000 THEN 1 ELSE 0 END) b6
    FROM trials t JOIN sessions s ON s.session_id=t.session_id
    WHERE s.consent=1 AND s.is_test=0 AND t.round='2'");
$r2RtStats = $db->query("SELECT percentile_cont(0.5) WITHIN GROUP (ORDER BY t.rt_ms) med,
    percentile_cont(0.9) WITHIN GROUP (ORDER BY t.rt_ms) p90, COUNT(*) n
    FROM trials t JOIN sessions s ON s.session_id=t.session_id
    WHERE s.consent=1 AND s.is_test=0 AND t.round='2'")->fetch();
$r2AccByCohort = $one("SELECT s.cohort, ROUND(100*AVG(t.correct),1) pct, COUNT(*) n
    FROM sessions s JOIN trials t ON t.session_id=s.session_id AND t.round='2'
    WHERE s.consent=1 AND s.is_test=0 GROUP BY s.cohort ORDER BY s.cohort");
/* RT × image-type / generator-model × generation (R2) */
$r2RtTypeCohort = $one("SELECT t.image_type AS itype, s.cohort, ROUND(AVG(t.rt_ms)) rt, COUNT(*) n
    FROM trials t JOIN sessions s ON s.session_id=t.session_id
    WHERE s.consent=1 AND s.is_test=0 AND t.round='2' GROUP BY 1,2 ORDER BY 1,2");
$r2RtModelCohort = $one("SELECT t.model, s.cohort, ROUND(AVG(t.rt_ms)) rt, COUNT(*) n
    FROM trials t JOIN sessions s ON s.session_id=t.session_id
    WHERE s.consent=1 AND s.is_test=0 AND t.round='2' AND t.model<>''
    GROUP BY 1,2 ORDER BY 1,2");
// Response tendency split by what was actually shown (clearer than one blended %)
$bias = $one("SELECT s.cohort,
    ROUND(100*AVG(CASE WHEN t.image_type<>'real' THEN t.response END),1) pct_ai_on_ai,
    ROUND(100*AVG(CASE WHEN t.image_type='real' THEN t.response END),1) pct_ai_on_real,
    COUNT(*) n
    FROM sessions s JOIN trials t ON t.session_id=s.session_id AND t.round='2'
    WHERE s.consent=1 AND s.is_test=0 GROUP BY s.cohort ORDER BY s.cohort");
// Confusion matrix (R2 only): TP=AI said AI, FN=AI said Real, FP=Real said AI, TN=Real said Real
$cm = $db->query("SELECT
    SUM(CASE WHEN t.image_type IN ('gan','diffusion') AND t.correct=1 THEN 1 ELSE 0 END) tp,
    SUM(CASE WHEN t.image_type IN ('gan','diffusion') AND t.correct=0 THEN 1 ELSE 0 END) fn,
    SUM(CASE WHEN t.image_type='real' AND t.correct=0 THEN 1 ELSE 0 END) fp,
    SUM(CASE WHEN t.image_type='real' AND t.correct=1 THEN 1 ELSE 0 END) tn
    FROM trials t JOIN sessions s ON s.session_id=t.session_id
    WHERE s.consent=1 AND s.is_test=0 AND t.round='2'")->fetch();

/* ═══ BY GENERATOR MODEL & TRIAL POSITION ═══ */
// R2 only (model = the shown image's generator; ffhq = real → correct-rejection rate)
$byModel = $one("SELECT t.model, COUNT(*) n, ROUND(100*AVG(t.correct),1) pct, ROUND(AVG(t.rt_ms)) rt
    FROM trials t JOIN sessions s ON s.session_id=t.session_id
    WHERE s.consent=1 AND s.is_test=0 AND t.round='2' AND t.model<>''
    GROUP BY t.model ORDER BY pct DESC");
// Accuracy across trial position (learning / fatigue curve)
$posAcc = [];
foreach ($one("SELECT t.round, t.trial_index, ROUND(100*AVG(t.correct),1) pct
    FROM trials t JOIN sessions s ON s.session_id=t.session_id
    WHERE s.consent=1 AND s.is_test=0 AND t.round IN ('1','2')
    GROUP BY t.round, t.trial_index ORDER BY t.round, t.trial_index") as $p) {
    $posAcc[$p['round']][(int)$p['trial_index']] = (float)$p['pct'];
}

/* ═══ PERFORMANCE ANALYSIS ═══ */
// Speed-accuracy scatter: SEPARATE R1 and R2 (per participant, RT in seconds)
$scatterR1 = $one("SELECT s.session_id, s.cohort, s.alias,
    ROUND(100*AVG(t.correct),1) acc, ROUND(AVG(t.rt_ms)/1000,1) rt_sec
    FROM sessions s JOIN trials t ON t.session_id=s.session_id AND t.round='1'
    WHERE s.consent=1 AND s.is_test=0 AND s.completed=1
    GROUP BY s.session_id, s.cohort, s.alias");
$scatterR2 = $one("SELECT s.session_id, s.cohort, s.alias,
    ROUND(100*AVG(t.correct),1) acc, ROUND(AVG(t.rt_ms)/1000,1) rt_sec
    FROM sessions s JOIN trials t ON t.session_id=s.session_id AND t.round='2'
    WHERE s.consent=1 AND s.is_test=0 AND s.completed=1
    GROUP BY s.session_id, s.cohort, s.alias");
// Accuracy distribution by generation (bins)
$accDist = $one("SELECT s.cohort,
    ROUND(100.0*SUM(t.correct)/COUNT(*),0) acc
    FROM sessions s JOIN trials t ON t.session_id=s.session_id AND t.round IN ('1','2')
    WHERE s.consent=1 AND s.is_test=0 AND s.completed=1
    GROUP BY s.session_id, s.cohort");
$accBins = ['genx'=>['0-40'=>0,'40-60'=>0,'60-80'=>0,'80-100'=>0],
            'millennial'=>['0-40'=>0,'40-60'=>0,'60-80'=>0,'80-100'=>0],
            'genz'=>['0-40'=>0,'40-60'=>0,'60-80'=>0,'80-100'=>0]];
foreach ($accDist as $r) {
    $c = $r['cohort'] ?? 'other';
    if (!isset($accBins[$c])) continue;
    $a = (int)$r['acc'];
    $bin = $a < 40 ? '0-40' : ($a < 60 ? '40-60' : ($a < 80 ? '60-80' : '80-100'));
    $accBins[$c][$bin]++;
}

/* ═══ SURVEY DATA ═══ */
$surveyQs = [
    1 => ['label' => 'Encountered AI images', 'options' => ['No','Yes']],
    2 => ['label' => 'AI image frequency', 'options' => ['—','Rarely','Monthly','Weekly','Daily','Always']],
    3 => ['label' => 'Used AI to create', 'options' => ['No','Yes']],
    4 => ['label' => 'AI creation frequency', 'options' => ['—','Rarely','Monthly','Weekly','Daily','Always']],
    5 => ['label' => 'Work/study AI-related', 'options' => ['No','Yes']],
    6 => ['label' => 'AI for work/study', 'options' => ['No','Yes']],
    7 => ['label' => 'Work AI frequency', 'options' => ['—','Rarely','Monthly','Weekly','Daily','Always']],
    8 => ['label' => 'Self-rated AI familiarity', 'options' => ['—','1 Not','2 Slight','3 Mod','4 Very','5 Extreme']],
];
$surveyData = [];
for ($q = 1; $q <= 8; $q++) {
    $rows = $one("SELECT familiarity_$q as val, cohort, COUNT(*) n FROM sessions
        WHERE consent=1 AND is_test=0 AND familiarity_$q IS NOT NULL GROUP BY familiarity_$q, cohort ORDER BY familiarity_$q, cohort");
    $surveyData[$q] = $rows;
}

/* ═══ AI USAGE vs ACCURACY, PER GENERATION ═══ */
$accByFam = $one("SELECT s.cohort, s.familiarity_8 AS val, COUNT(DISTINCT s.session_id) n,
        ROUND(100.0*SUM(t.correct)/COUNT(*),1) pct
    FROM sessions s JOIN trials t ON t.session_id=s.session_id AND t.round IN ('1','2')
    WHERE s.consent=1 AND s.is_test=0 AND s.completed=1 AND s.familiarity_8 IS NOT NULL
    GROUP BY 1,2 ORDER BY 1,2");
$accByFlags = [];
foreach ([1 => 'Seen AI images', 3 => 'Created AI images', 5 => 'Work/study AI-related'] as $fq => $flabel) {
    $accByFlags[$fq] = $one("SELECT s.cohort, s.familiarity_$fq AS val, COUNT(DISTINCT s.session_id) n,
            ROUND(100.0*SUM(t.correct)/COUNT(*),1) pct
        FROM sessions s JOIN trials t ON t.session_id=s.session_id AND t.round IN ('1','2')
        WHERE s.consent=1 AND s.is_test=0 AND s.completed=1 AND s.familiarity_$fq IS NOT NULL
        GROUP BY 1,2 ORDER BY 1,2");
}

/* ═══ RECENT SESSIONS (paginated) ═══ */
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;
$totalSessions = (int) $db->query("SELECT COUNT(*) FROM sessions")->fetchColumn();
$totalPages = max(1, (int) ceil($totalSessions / $perPage));
$recent = $one("SELECT s.session_id, s.lang, s.device_type, s.cohort, s.birth_year, s.gender, s.alias, s.consent, s.completed, s.is_test,
    s.created_at, s.finished_at,
    ROUND(COALESCE(EXTRACT(EPOCH FROM (s.finished_at - s.created_at)), 0) / 60, 1) as play_min,
    COUNT(t.id) trials, COALESCE(SUM(t.correct),0) correct,
    ROUND(100.0*COALESCE(SUM(t.correct),0)/NULLIF(COUNT(t.id),0),1) acc_total,
    ROUND(100.0*SUM(CASE WHEN t.round='1' THEN t.correct END)/NULLIF(COUNT(CASE WHEN t.round='1' THEN 1 END),0),1) acc_r1,
    ROUND(100.0*SUM(CASE WHEN t.round='2' THEN t.correct END)/NULLIF(COUNT(CASE WHEN t.round='2' THEN 1 END),0),1) acc_r2
    FROM sessions s LEFT JOIN trials t ON t.session_id=s.session_id AND t.round IN ('1','2')
    GROUP BY s.session_id ORDER BY s.created_at DESC LIMIT $perPage OFFSET $offset");

/* ═══ HELPERS ═══ */
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function emptyState() { return '<div class="empty">waiting for data…</div>'; }
function posChart(array $data, int $maxIdx, string $color): string {
  $cols = '';
  for ($i = 1; $i <= $maxIdx; $i++) {
    $p = $data[$i] ?? null;
    $h = $p === null ? 1 : max(3, (int)round($p));
    $tip = $p === null ? 'no data' : $p.'%';
    $cols .= "<div class='poscol' title='trial {$i}: {$tip}' style='height:{$h}%;background:{$color};opacity:".( $p===null?0.15:0.85 )."'></div>";
  }
  return "<div class='posrow'>{$cols}</div>";
}
function bars(array $data, string $suffix=''): string {
    if (!array_filter($data, fn($d)=>$d[1]>0)) return emptyState();
    $max = max(1, max(array_map(fn($d)=>(float)$d[1], $data)));
    $out = '';
    foreach ($data as [$label,$value]) {
        $w = round(100*(float)$value/$max,1);
        $out .= "<div class='bar-row'><div class='bar-label'>".h((string)$label)."</div>"
              . "<div class='bar-track'><div class='bar' style='width:{$w}%'></div></div>"
              . "<div class='bar-val'>".h((string)$value).h($suffix)."</div></div>";
    }
    return $out;
}
function pie(array $data): string {
    $total = array_sum(array_map(fn($d)=>(float)$d[1], $data));
    if ($total < 1) return emptyState();
    $colors = ['#8c5b2f','#3f7cac','#c98d4b','#5f8f5e','#a33b2e','#7a6ba3'];
    $pos=0; $stops=[];
    foreach ($data as $i=>[$label,$value]) {
        $pct = 100*(float)$value/$total;
        $stops[] = $colors[$i%count($colors)]." {$pos}% ".round($pos+$pct,2)."%";
        $pos += $pct;
    }
    $legend='';
    foreach ($data as $i=>[$label,$value]) {
        $legend .= "<div class='lg-row'><span class='lg-dot' style='background:{$colors[$i%count($colors)]}'></span>".h((string)$label)." <b>".h((string)$value)."</b></div>";
    }
    return "<div class='pie-wrap'><div class='pie' style='background:conic-gradient(".implode(',',$stops).")'></div><div class='pie-legend'>{$legend}</div></div>";
}
function matrixTable(array $cells, array $rowOrder, array $rowLabels = []): string {
    $cohorts = ['genx','millennial','genz','other'];
    $out = '<div class="tbl-wrap"><table><thead><tr><th></th>';
    foreach ($cohorts as $c) $out .= '<th>'.ucfirst($c).'</th>';
    $out .= '</tr></thead><tbody>';
    foreach ($rowOrder as $rk) {
        $out .= '<tr><td><b>'.h($rowLabels[$rk] ?? $rk).'</b></td>';
        foreach ($cohorts as $c) {
            $cell = $cells[$rk][$c] ?? null;
            $out .= '<td>'.($cell
                ? h((string)$cell['v']).' <small style="color:var(--muted)">(n='.$cell['n'].')</small>'
                : '—').'</td>';
        }
        $out .= '</tr>';
    }
    return $out.'</tbody></table></div>';
}
header('Content-Type: text/html; charset=utf-8');

// scatter plot bounds
$scatterMaxRtR1 = max(array_merge([1], array_map(fn($r)=>(float)$r['rt_sec'], $scatterR1)));
$scatterMaxRtR2 = max(array_merge([1], array_map(fn($r)=>(float)$r['rt_sec'], $scatterR2)));
$cohortColors = ['genx'=>'#a33b2e','millennial'=>'#3f7cac','genz'=>'#5f8f5e','other'=>'#7a6ba3'];
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="refresh" content="60">
<title>Admin — AI Detective</title>
<link rel="icon" href="assets/icon.png" type="image/png">
<style>
:root{--bg:#f0ede4;--surface:#fffdf8;--line:#e3dcc9;--ink:#2b2a26;--muted:#7a7466;
--accent:#8c5b2f;--good:#4e8d5b;--bad:#a33b2e;--cyan:#3f7cac;--gold:#f5c542}
*{box-sizing:border-box;margin:0}
body{background:var(--bg);color:var(--ink);font:15px/1.5 "Segoe UI",system-ui,"Noto Sans Thai",sans-serif;padding:0 0 60px}
.wrap{max-width:1100px;margin:0 auto;padding:0 18px}
header.top{background:var(--surface);border-bottom:1px solid var(--line);padding:14px 0 12px;margin-bottom:18px}
.brand{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.brand img{width:40px;height:40px;border-radius:10px}
.brand h1{font-size:1.2rem;font-weight:700}
.brand .sub{color:var(--muted);font-size:.82rem}
.livepill{margin-left:auto;display:inline-flex;align-items:center;gap:7px;font-size:.75rem;font-weight:700;letter-spacing:.14em;color:var(--good);border:1.5px solid var(--good);border-radius:999px;padding:5px 13px}
.livepill i{width:8px;height:8px;border-radius:50%;background:var(--good);animation:pulse 2s infinite}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.3}}
h2.sec{font-size:.82rem;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--accent);margin:32px 0 12px;display:flex;align-items:center;gap:10px}
h2.sec::after{content:"";flex:1;height:1px;background:var(--line)}
h2.sec .tag{font-size:.68rem;letter-spacing:0;text-transform:none;font-weight:400;color:var(--muted)}
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:12px}
.kpi{background:var(--surface);border:1px solid var(--line);border-radius:12px;box-shadow:0 1px 4px rgba(60,45,20,.08);padding:14px 12px;text-align:center}
.kpi b{display:block;font-size:1.8rem;font-weight:800;color:var(--accent)}
.kpi span{font-size:.72rem;letter-spacing:.08em;text-transform:uppercase;color:var(--muted)}
.kpi.warn b{color:#c26b3a}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:14px}
.card{background:var(--surface);border:1px solid var(--line);border-radius:14px;box-shadow:0 1px 4px rgba(60,45,20,.08);padding:16px}
.card h3{font-size:.92rem;font-weight:700;margin-bottom:12px}
.card .note{font-size:.78rem;color:var(--muted);margin-top:10px}
.bar-row{display:flex;align-items:center;gap:10px;margin:7px 0}
.bar-label{width:130px;font-size:.8rem;text-align:right;color:var(--muted);flex:none}
.bar-track{flex:1;background:#ece6d6;border-radius:6px;overflow:hidden;height:22px}
.bar{background:linear-gradient(90deg,var(--accent),#c98d4b);height:100%;border-radius:6px;min-width:3px}
.bar-val{width:70px;font-size:.8rem;font-weight:700;flex:none;font-variant-numeric:tabular-nums}
.pie-wrap{display:flex;align-items:center;gap:20px;justify-content:center;flex-wrap:wrap;min-height:150px}
.pie{width:180px;height:180px;border-radius:50%;flex:none;box-shadow:inset 0 0 0 30px var(--surface)}
.lg-row{margin:4px 0;font-size:.85rem}
.lg-dot{display:inline-block;width:11px;height:11px;border-radius:3px;margin-right:8px}
.empty{color:var(--muted);font-size:.85rem;text-align:center;padding:34px 10px;border:1.5px dashed var(--line);border-radius:10px}
.tbl-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:.83rem}
th{font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);text-align:left;padding:8px 10px;border-bottom:2px solid var(--line)}
td{padding:8px 10px;border-bottom:1px solid var(--line);white-space:nowrap}
tr:hover td{background:#f7f1e3}
.badge{display:inline-block;font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:999px}
.badge.test{background:#f4e3d2;color:#c26b3a;border:1px solid #c26b3a}
.badge.cons{background:#e2eee4;color:var(--good);border:1px solid var(--good)}
.badge.nocons{background:#f3e0de;color:var(--bad);border:1px solid var(--bad)}
.explain{background:#fbf3dd;border:1px solid #e8d9a8;border-radius:10px;padding:10px 14px;font-size:.83rem;margin-bottom:14px}
.dl{display:inline-flex;align-items:center;gap:7px;margin:4px 8px 0 0;padding:10px 16px;background:var(--surface);border:1.5px solid var(--accent);border-radius:10px;color:var(--accent);font-weight:700;font-size:.83rem;text-decoration:none}
.dl:hover{background:#f4e9d2}
.mini{font:600 .7rem/1 sans-serif;padding:5px 10px;border-radius:8px;border:1.5px solid var(--line);background:transparent;color:var(--muted);cursor:pointer}
.mini:hover{border-color:var(--accent);color:var(--accent)}
.mini.hide-btn{color:var(--bad);border-color:var(--bad)}
.mini.show-btn{color:var(--good);border-color:var(--good)}
.mini.done{color:var(--good);border-color:var(--good);pointer-events:none}
/* scatter plot */
.scatter{position:relative;height:280px;background:var(--surface);border:1px solid var(--line);border-radius:10px;margin:10px 0;overflow:hidden}
.scatter-dot{position:absolute;width:12px;height:12px;border-radius:50%;transform:translate(-50%,50%);opacity:.75;cursor:pointer;transition:opacity .2s}
.scatter-dot:hover{opacity:1;transform:translate(-50%,50%) scale(1.4)}
.scatter-axis{position:absolute;font-size:.68rem;color:var(--muted)}
/* confusion matrix */
.cm-grid{display:grid;grid-template-columns:auto 1fr 1fr;gap:2px;margin:10px 0}
.cm-cell{padding:14px 10px;text-align:center;border-radius:8px}
.cm-head{background:var(--bg);font-size:.72rem;font-weight:700;color:var(--muted);text-transform:uppercase;padding:10px}
.cm-label{background:var(--bg);font-size:.72rem;font-weight:700;color:var(--muted);display:flex;align-items:center;justify-content:flex-end;padding:0 12px 0 0;text-transform:uppercase}
.cm-good{background:#e2eee4;border:1px solid var(--good)}
.cm-bad{background:#f3e0de;border:1px solid var(--bad)}
.cm-cell b{display:block;font-size:1.6rem;font-weight:800}
.cm-cell span{font-size:.7rem;color:var(--muted)}
/* grouped bar chart */
.gbar-group{display:flex;gap:4px;align-items:flex-end;height:80px;margin:0 auto}
.gbar{width:28px;border-radius:4px 4px 0 0;min-height:2px;position:relative}
.gbar span{position:absolute;top:-18px;left:50%;transform:translateX(-50%);font-size:.68rem;font-weight:700;color:var(--muted)}
.gbar-legend{display:flex;gap:14px;justify-content:center;margin-top:14px;font-size:.78rem}
/* survey grid */
.survey-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:12px}
.survey-q{background:var(--surface);border:1px solid var(--line);border-radius:10px;padding:12px}
.survey-q h4{font-size:.8rem;font-weight:700;margin-bottom:8px;color:var(--ink)}
/* trial-position mini columns */
.posrow{display:flex;align-items:flex-end;gap:3px;height:92px;margin:8px 0 4px}
.poscol{flex:1;min-width:5px;border-radius:3px 3px 0 0}
.posaxis{display:flex;justify-content:space-between;font-size:.62rem;color:var(--muted)}
footer{margin-top:34px;color:var(--muted);font-size:.75rem;text-align:center}
@media(max-width:640px){.bar-label{width:90px;font-size:.72rem}.kpi b{font-size:1.4rem}}
</style></head><body>

<header class="top"><div class="wrap brand">
  <img src="assets/icon.png" alt="">
  <div><h1>AI Detective — Research Dashboard</h1><div class="sub">auto-refresh 60s · excludes 🧪 test sessions</div></div>
  <?php if (($_SERVER['SERVER_PORT'] ?? '') === '8090'): ?>
    <span style="padding:4px 14px;background:#e8534a;color:#fff;font-weight:800;border-radius:6px;font-size:.78rem">⚠️ DEV DATABASE</span>
  <?php endif; ?>
  <span class="livepill"><i></i>LIVE EVENT VIEW</span>
</div></header>

<div class="wrap">

<!-- ═══ OVERVIEW ═══ -->
<h2 class="sec">Overview</h2>
<div class="kpis">
  <div class="kpi"><b><?= h($tot['n']-$tot['test_hidden']) ?></b><span>sessions</span></div>
  <div class="kpi"><b><?= h($tot['completed']) ?></b><span>completed</span></div>
  <div class="kpi"><b><?= h($tot['consented']) ?></b><span>consented</span></div>
  <div class="kpi"><b><?= h($trialsAll[0]['pct_correct'] ?? 0) ?>%</b><span>accuracy</span></div>
  <div class="kpi"><b><?= h($trialsAll[0]['avg_rt'] ?? 0) ?>ms</b><span>mean RT</span></div>
  <div class="kpi" style="border-color:var(--gold)"><b style="color:var(--gold)">🏆 <?= $prizeEligible ?></b><span>prize eligible (3,700+)</span></div>
  <div class="kpi warn"><b><?= h($tot['test_hidden']) ?></b><span>🧪 hidden</span></div>
</div>

<?php if ((int)$tot['n'] > 0): ?>
<div class="card" style="margin-top:14px">
  <h3>Event-day prep</h3>
  <div class="explain" style="margin:0">🧪 <b>Test sessions</b> hidden from board & exports — visible here only.</div>
  <div style="margin-top:10px">
    <button class="dl" onclick="apiAction('flag_all')">🧪 Hide all existing sessions</button>
    <button class="dl" style="border-color:var(--good);color:var(--good)" onclick="apiAction('show_all')">👁 Show all hidden</button>
    <a class="dl" href="live.html" target="_blank">📺 Open LIVE board</a>
  </div>
</div>
<?php endif; ?>

<!-- ═══ DAILY BREAKDOWN ═══ -->
<h2 class="sec">Daily breakdown</h2>
<div class="card">
<?php if (!$days): ?><?= emptyState() ?><?php else: ?>
<div class="tbl-wrap"><table>
<thead><tr><th>date</th><th>started</th><th>finished</th><th>consented</th><th>accuracy</th><th>mean RT</th></tr></thead>
<tbody>
<?php foreach ($days as $day => $d): ?>
<tr>
  <td><b><?= h($day) ?></b><?= $day === $dbToday ? ' <span class="badge cons">today</span>' : '' ?></td>
  <td><?= $d['started'] ?></td>
  <td><?= $d['finished'] ?></td>
  <td><?= $d['consented'] ?></td>
  <td><?= $d['pct'] !== null ? h($d['pct']).'%' : '—' ?></td>
  <td><?= $d['rt'] !== null ? number_format((float)$d['rt']).' ms' : '—' ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<div class="note">finished = sessions with an end time on that day (same number as "finished today" on the live board) · accuracy/RT = trials from sessions started that day (non-test)</div>
<?php endif; ?>
</div>

<!-- ═══ AUDIENCE ═══ -->
<h2 class="sec">Who joined</h2>
<div class="grid">
  <div class="card"><h3>Generation cohort</h3><?= pie(array_map(fn($r)=>[$r['cohort'],$r['n']],$byCohort)) ?></div>
  <div class="card"><h3>Participant gender</h3><?= pie(array_map(fn($r)=>[$r['g'],$r['n']],$byGender)) ?></div>
  <div class="card"><h3>Language</h3><?= pie(array_map(fn($r)=>[$r['lang'],$r['n']],$byLang)) ?></div>
  <div class="card"><h3>Device</h3><?= pie(array_map(fn($r)=>[ucfirst($r['d']),$r['n']],$byDevice)) ?></div>
  <div class="card" style="grid-column:1/-1"><h3>Joins by hour — per day</h3>
    <?php if (!$byHourDay): ?><?= emptyState() ?><?php else: foreach ($byHourDay as $day => $hours):
      $dayTotal = array_sum($hours); $dayMax = max(1, max($hours)); ?>
    <div style="margin:14px 0 4px">
      <div style="font-size:.78rem;font-weight:700;margin-bottom:4px"><?= h($day) ?><?= $day === $dbToday ? ' <span class="badge cons">today</span>' : '' ?>
        <span style="color:var(--muted);font-weight:400">· <?= $dayTotal ?> join<?= $dayTotal > 1 ? 's' : '' ?></span></div>
      <div class="posrow" style="height:60px">
        <?php for ($h = 0; $h < 24; $h++): $n = $hours[$h] ?? 0;
          $ht = $n > 0 ? max(6, (int)round(100 * $n / $dayMax)) : 2; ?>
        <div class="poscol" title="<?= str_pad((string)$h, 2, "0", STR_PAD_LEFT) ?>:00 — <?= $n ?> join<?= $n == 1 ? '' : 's' ?>"
             style="height:<?= $ht ?>%;background:#3f7cac;opacity:<?= $n > 0 ? 0.85 : 0.12 ?>"></div>
        <?php endfor; ?>
      </div>
      <div class="posaxis"><span>00</span><span>06</span><span>12</span><span>18</span><span>23</span></div>
    </div>
    <?php endforeach; endif; ?>
  </div>

</div>

<!-- ═══ INVESTIGATION 1 ═══ -->
<h2 class="sec">Investigation 1 <span class="tag">2AFC — "Which face is AI?" (tap one of two)</span></h2>
<div class="explain"><b>How to read:</b> each trial shows 2 faces (1 AI + 1 real). Players tap the AI one.
<b>% spotted</b> = how often they correctly identified the AI face. Wrong answers (tapping the real face)
are implicit (100% − spotted%). No "real accuracy" exists in this round by design.</div>
<div class="grid">
  <div class="card"><h3>AI faces spotted by pair type (%)</h3>
    <?= bars(array_map(fn($r)=>["{$r['ptype']} vs real (n={$r['n']})",$r['pct']],$r1Spotted),'%') ?>
    <div class="note">% = correct ÷ all trials where that AI family was shown next to a real face (wrong taps included)</div></div>
  <div class="card"><h3>Accuracy by cohort (%)</h3>
    <?= bars(array_map(fn($r)=>["{$r['cohort']} (n={$r['n']})",$r['pct']],$r1AccByCohort),'%') ?></div>
  <?php if ($r1RtHist): $r=$r1RtHist[0]; ?>
  <div class="card"><h3>RT distribution (number of trials)</h3>
    <?php $rtRows=[['<1s',$r['b1']],['1–2s',$r['b2']],['2–3s',$r['b3']],['3–5s',$r['b4']],['5–8s',$r['b5']],['8s+',$r['b6']]];
    echo bars($rtRows);
    $st=$r1RtStats; ?>
    <div class="note">median <?= round($st['med']/1000,1) ?>s · 90% answered within <?= round($st['p90']/1000,1) ?>s · n=<?= (int)$st['n'] ?> · right-skewed shape is normal for RT data</div></div>
  <?php else: ?><div class="card"><h3>RT distribution</h3><?= emptyState() ?></div><?php endif; ?>
  <div class="card"><h3>Mean RT by generation (ms)</h3>
    <?= bars(array_map(fn($r)=>["{$r['cohort']} (n={$r['n']})",$r['avg_rt']],$rtByCohort['1'])) ?>
    <div class="note"><?php foreach ($rtByCohort['1'] as $r) echo ucfirst($r['cohort']).' median '.round($r['med']/1000,1).'s · '; ?>RT belongs to the pair, not one face</div></div>
  <div class="card"><h3>RT by pair type × generation (ms)</h3>
    <?php $cells = []; $order = [];
    foreach ($r1RtPairCohort as $r) { $cells[$r['ptype']][$r['cohort']] = ['v'=>$r['rt'],'n'=>(int)$r['n']]; $order[$r['ptype']] = true; }
    echo matrixTable($cells, array_keys($order)); ?>
    <div class="note">both faces are shown together — RT belongs to the pair, not one image</div></div>
</div>

<!-- ═══ INVESTIGATION 2 ═══ -->
<h2 class="sec">Investigation 2 <span class="tag">Single face — "AI or Real?" (binary judgment)</span></h2>
<div class="explain"><b>How to read:</b> each trial shows 1 face. Players answer AI or Real.
<b>Hit rate</b> = correctly said "AI" on AI faces. <b>Correct rejection</b> = correctly said "Real" on real faces.</div>
<div class="grid">
  <div class="card"><h3>Hit rate & correct rejection (%)</h3>
    <?= bars(array_map(fn($r)=>["{$r['image_type']} (n={$r['n']})",$r['pct']],$r2HitCR),'%') ?>
    <div class="note">gan/diffusion = hit rate (AI→"AI") · real = correct rejection (real→"Real")</div></div>
  <div class="card"><h3>Accuracy by cohort (%)</h3>
    <?= bars(array_map(fn($r)=>["{$r['cohort']} (n={$r['n']})",$r['pct']],$r2AccByCohort),'%') ?></div>
  <div class="card"><h3>Response tendency — % who answered "AI"</h3>
    <?php
    $biasRows = [];
    foreach ($bias as $b) {
      $biasRows[] = ["{$b['cohort']} — shown AI face (n={$b['n']})", $b['pct_ai_on_ai']];
      $biasRows[] = ["{$b['cohort']} — shown real face", $b['pct_ai_on_real']];
    }
    echo bars($biasRows, '%'); ?>
    <div class="note">"shown AI face" = hit rate (should be high) · "shown real face" = false-alarm rate (should be low) · the gap between them is detection sensitivity</div></div>
  <?php if ($r2RtHist): $r=$r2RtHist[0]; ?>
  <div class="card"><h3>RT distribution (number of trials)</h3>
    <?php $rtRows2=[['<1s',$r['b1']],['1–2s',$r['b2']],['2–3s',$r['b3']],['3–5s',$r['b4']],['5–8s',$r['b5']],['8s+',$r['b6']]];
    echo bars($rtRows2);
    $st=$r2RtStats; ?>
    <div class="note">median <?= round($st['med']/1000,1) ?>s · 90% answered within <?= round($st['p90']/1000,1) ?>s · n=<?= (int)$st['n'] ?></div></div>
  <?php else: ?><div class="card"><h3>RT distribution</h3><?= emptyState() ?></div><?php endif; ?>
  <div class="card"><h3>Mean RT by generation (ms)</h3>
    <?= bars(array_map(fn($r)=>["{$r['cohort']} (n={$r['n']})",$r['avg_rt']],$rtByCohort['2'])) ?>
    <div class="note"><?php foreach ($rtByCohort['2'] as $r) echo ucfirst($r['cohort']).' median '.round($r['med']/1000,1).'s · '; ?></div></div>
  <div class="card"><h3>RT by image type × generation (ms)</h3>
    <?php $cells = []; $order = [];
    foreach ($r2RtTypeCohort as $r) { $cells[$r['itype']][$r['cohort']] = ['v'=>$r['rt'],'n'=>(int)$r['n']]; $order[$r['itype']] = true; }
    echo matrixTable($cells, array_keys($order)); ?></div>
</div>

<!-- Confusion Matrix -->
<div class="card" style="margin-top:14px">
  <h3>Confusion Matrix — Investigation 2 <span class="tag" style="font-size:.7rem;color:var(--muted)">(percentages within each truth row)</span></h3>
  <?php
  $tp=(int)$cm['tp']; $fn=(int)$cm['fn']; $fp=(int)$cm['fp']; $tn=(int)$cm['tn'];
  $aiN = max(1, $tp+$fn); $realN = max(1, $fp+$tn); $cmTotal = max(1, $tp+$fn+$fp+$tn);
  ?>
  <div class="cm-grid">
    <div class="cm-head"></div>
    <div class="cm-head">Said "AI"</div>
    <div class="cm-head">Said "Real"</div>
    <div class="cm-label">AI face<br><small>(truth · <?= $tp+$fn ?>)</small></div>
    <div class="cm-cell cm-good"><b><?= round(100*$tp/$aiN) ?>%</b><span>Hit ✓ (TP)<br><?= $tp ?> trials</span></div>
    <div class="cm-cell cm-bad"><b><?= round(100*$fn/$aiN) ?>%</b><span>Miss ✗ (FN)<br><?= $fn ?> trials</span></div>
    <div class="cm-label">Real face<br><small>(truth · <?= $fp+$tn ?>)</small></div>
    <div class="cm-cell cm-bad"><b><?= round(100*$fp/$realN) ?>%</b><span>False alarm ✗ (FP)<br><?= $fp ?> trials</span></div>
    <div class="cm-cell cm-good"><b><?= round(100*$tn/$realN) ?>%</b><span>Correct reject ✓ (TN)<br><?= $tn ?> trials</span></div>
  </div>
  <?php
  $pr = ($tp+$fp)>0 ? round(100*$tp/($tp+$fp),1) : 0;
  $rc = ($tp+$fn)>0 ? round(100*$tp/($tp+$fn),1) : 0;
  $f1 = ($pr+$rc)>0 ? round(2*$pr*$rc/($pr+$rc),1) : 0;
  $overall = round(100*($tp+$tn)/$cmTotal,1);
  ?>
  <div style="display:flex;gap:20px;justify-content:center;margin-top:10px;flex-wrap:wrap">
    <div style="text-align:center"><b style="font-size:1.4rem;color:var(--good)"><?= $overall ?>%</b><br><small>Overall accuracy</small></div>
    <div style="text-align:center"><b style="font-size:1.4rem;color:var(--accent)"><?= $pr ?>%</b><br><small>Precision</small></div>
    <div style="text-align:center"><b style="font-size:1.4rem;color:var(--accent)"><?= $rc ?>%</b><br><small>Recall</small></div>
    <div style="text-align:center"><b style="font-size:1.4rem;color:var(--accent)"><?= $f1 ?>%</b><br><small>F1</small></div>
  </div>
</div>

<!-- ═══ PERFORMANCE ANALYSIS ═══ -->
<h2 class="sec">Performance Analysis</h2>
<div class="grid">
  <div class="card" style="grid-column:1/-1">
    <h3>Speed–Accuracy Tradeoff <span class="tag" style="font-size:.7rem;color:var(--muted)">(each dot = 1 participant · seconds per trial)</span></h3>
    <?php if (count($scatterR1) + count($scatterR2) < 2): ?>
      <?= emptyState() ?>
    <?php else: ?>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
      <div>
        <div style="font-size:.78rem;font-weight:700;margin-bottom:6px;text-align:center">Investigation 1</div>
        <div class="scatter" style="height:240px">
          <?php foreach ($scatterR1 as $s): ?>
            <?php $x = min(96, max(2, round(100*(float)$s['rt_sec']/$scatterMaxRtR1)));
                  $y = min(95, max(2, 100-(int)$s['acc']));
                  $color = $cohortColors[$s['cohort']] ?? '#7a6ba3'; ?>
            <div class="scatter-dot" style="left:<?= $x ?>%;bottom:<?= 100-$y ?>%;background:<?= $color ?>"
                 title="<?= h($s['alias']) ?> · <?= h($s['cohort']) ?> · <?= h($s['acc']) ?>% · <?= $s['rt_sec'] ?>s"></div>
          <?php endforeach; ?>
          <div class="scatter-axis" style="bottom:4px;left:50%">← faster &nbsp; sec/trial &nbsp; slower →</div>
          <div class="scatter-axis" style="left:4px;top:50%;transform:rotate(-90deg) translateX(50%);transform-origin:left">↑ accurate</div>
        </div>
      </div>
      <div>
        <div style="font-size:.78rem;font-weight:700;margin-bottom:6px;text-align:center">Investigation 2</div>
        <div class="scatter" style="height:240px">
          <?php foreach ($scatterR2 as $s): ?>
            <?php $x = min(96, max(2, round(100*(float)$s['rt_sec']/$scatterMaxRtR2)));
                  $y = min(95, max(2, 100-(int)$s['acc']));
                  $color = $cohortColors[$s['cohort']] ?? '#7a6ba3'; ?>
            <div class="scatter-dot" style="left:<?= $x ?>%;bottom:<?= 100-$y ?>%;background:<?= $color ?>"
                 title="<?= h($s['alias']) ?> · <?= h($s['cohort']) ?> · <?= h($s['acc']) ?>% · <?= $s['rt_sec'] ?>s"></div>
          <?php endforeach; ?>
          <div class="scatter-axis" style="bottom:4px;left:50%">← faster &nbsp; sec/trial &nbsp; slower →</div>
          <div class="scatter-axis" style="left:4px;top:50%;transform:rotate(-90deg) translateX(50%);transform-origin:left">↑ accurate</div>
        </div>
      </div>
    </div>
    <div class="gbar-legend">
      <?php foreach ($cohortColors as $c=>$col): if ($c==='other') continue; ?>
        <span><span class="lg-dot" style="background:<?= $col ?>"></span><?= ucfirst($c) ?></span>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
  <div class="card">
    <h3>Accuracy distribution by generation</h3>
    <?php
    $binLabels = ['0-40','40-60','60-80','80-100'];
    $genColors = ['genx'=>'#a33b2e','millennial'=>'#3f7cac','genz'=>'#5f8f5e'];
    $maxCount = 1;
    foreach ($accBins as $g=>$bins) foreach ($bins as $c) $maxCount = max($maxCount,$c);
    ?>
    <?php if ($maxCount <= 1 && array_sum(array_map('array_sum',$accBins)) < 2): ?>
      <?= emptyState() ?>
    <?php else: ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
      <?php foreach ($genColors as $g=>$col): ?>
      <div>
        <div style="font-size:.78rem;font-weight:700;color:<?= $col ?>;margin-bottom:6px;text-align:center"><?= ucfirst($g) ?></div>
        <div style="display:flex;gap:8px;align-items:flex-end;height:70px;justify-content:center">
          <?php foreach ($binLabels as $bin): ?>
          <div style="text-align:center">
            <div style="width:32px;background:<?= $col ?>;border-radius:4px 4px 0 0;margin:0 auto;min-height:2px;height:<?= max(2,round(60*($accBins[$g][$bin]??0)/$maxCount)) ?>px;opacity:<?= ($accBins[$g][$bin]??0) > 0 ? 0.85 : 0.15 ?>"></div>
            <div style="font-size:.62rem;color:var(--muted);margin-top:3px"><?= $bin ?><br><b><?= $accBins[$g][$bin] ?? 0 ?></b></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
  <div class="card"><h3>Accuracy by generator model — Investigation 2 (%)</h3>
    <?= bars(array_map(fn($r)=>["{$r['model']} (n={$r['n']})",$r['pct']],$byModel),'%') ?>
    <div class="note">ffhq = real faces (bar = correct-rejection rate) · others = AI models (bar = hit rate)</div></div>
  <div class="card" style="grid-column:1/-1"><h3>RT by generator model × generation — Investigation 2 (ms)</h3>
    <?php $cells = []; $order = [];
    foreach ($r2RtModelCohort as $r) { $cells[$r['model']][$r['cohort']] = ['v'=>$r['rt'],'n'=>(int)$r['n']]; $order[$r['model']] = true; }
    echo matrixTable($cells, array_keys($order));
    if (!$cells) echo emptyState(); ?>
    <div class="note">ffhq = real faces · others = AI generators · cells with tiny n are noisy — compare shapes, not single cells</div></div>
  <div class="card" style="grid-column:1/-1"><h3>Accuracy across trial position <span class="tag" style="font-size:.7rem;color:var(--muted)">(learning / fatigue curve · bar height = % correct)</span></h3>
    <?php if (empty($posAcc['1']) && empty($posAcc['2'])): ?><?= emptyState() ?><?php else: ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:18px">
      <div>
        <div style="font-size:.78rem;font-weight:700;margin-bottom:4px;text-align:center">Investigation 1 (trials 1–12)</div>
        <?= posChart($posAcc['1'] ?? [], 12, '#3f7cac') ?>
        <div class="posaxis"><span>1</span><span>6</span><span>12</span></div>
      </div>
      <div>
        <div style="font-size:.78rem;font-weight:700;margin-bottom:4px;text-align:center">Investigation 2 (trials 1–24)</div>
        <?= posChart($posAcc['2'] ?? [], 24, '#5f8f5e') ?>
        <div class="posaxis"><span>1</span><span>12</span><span>24</span></div>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- ═══ SURVEY ═══ -->
<h2 class="sec">Background Survey <span class="tag">(consented participants)</span></h2>
<div class="survey-grid">
  <?php foreach ($surveyQs as $qNum=>$qInfo): ?>
  <div class="survey-q">
    <h4>Q<?= $qNum ?>. <?= h($qInfo['label']) ?></h4>
    <?php
    $qData = $surveyData[$qNum] ?? [];
    if (empty($qData)) { echo emptyState(); }
    else {
      $byVal = []; $byCohort = []; $cTotals = [];
      foreach ($qData as $r) {
        $v = (int) $r['val']; $c = $r['cohort'];
        $byVal[$v] = ($byVal[$v] ?? 0) + (int) $r['n'];
        $byCohort[$c][$v] = ($byCohort[$c][$v] ?? 0) + (int) $r['n'];
        $cTotals[$c] = ($cTotals[$c] ?? 0) + (int) $r['n'];
      }
      $total = array_sum($byVal);
      foreach ($byVal as $optIdx => $n) {
        $optLabel = $qInfo['options'][$optIdx] ?? "val {$optIdx}";
        $pct = round(100*$n/$total);
        echo "<div style='display:flex;align-items:center;gap:8px;margin:4px 0;font-size:.78rem'>";
        echo "<span style='width:70px;text-align:right;color:var(--muted)'>{$optLabel}</span>";
        echo "<div style='flex:1;background:#ece6d6;border-radius:4px;height:14px;overflow:hidden'>";
        echo "<div style='width:{$pct}%;height:100%;background:var(--accent);border-radius:4px'></div></div>";
        echo "<span style='width:78px;font-weight:700;text-align:right'>{$n} · {$pct}%</span></div>";
      }
      /* by-generation table: % within each generation */
      $cohorts = ['genx','millennial','genz','other'];
      echo "<div class='tbl-wrap' style='margin-top:10px'><table><thead><tr><th></th>";
      foreach ($cohorts as $c) if (!empty($cTotals[$c])) echo '<th>'.ucfirst($c).'</th>';
      echo "</tr></thead><tbody>";
      foreach ($byVal as $optIdx => $n) {
        $optLabel = $qInfo['options'][$optIdx] ?? "val {$optIdx}";
        echo "<tr><td style='font-size:.75rem;color:var(--muted)'>{$optLabel}</td>";
        foreach ($cohorts as $c) {
          if (empty($cTotals[$c])) continue;
          $cn = $byCohort[$c][$optIdx] ?? 0;
          $cp = round(100*$cn/$cTotals[$c]);
          echo "<td>{$cn} <small style='color:var(--muted)'>{$cp}%</small></td>";
        }
        echo '</tr>';
      }
      echo "<tr><td style='font-size:.7rem;color:var(--muted)'>n</td>";
      foreach ($cohorts as $c) if (!empty($cTotals[$c])) echo "<td style='font-size:.75rem'>{$cTotals[$c]}</td>";
      echo '</tr></tbody></table></div>';
    }
    ?>
  </div>
  <?php endforeach; ?>
</div>

<!-- ═══ AI USAGE vs ACCURACY, PER GENERATION ═══ -->
<h2 class="sec">AI usage vs accuracy <span class="tag">completed + consented sessions · both rounds combined</span></h2>
<div class="grid">
  <div class="card"><h3>Accuracy by self-rated AI familiarity, per generation (%)</h3>
    <?php $cells = [];
    foreach ($accByFam as $r) $cells[(int)$r['val']][$r['cohort']] = ['v'=>$r['pct'],'n'=>(int)$r['n']];
    echo matrixTable($cells, [1,2,3,4,5], [1=>'1 – Not familiar',2=>'2 – Slight',3=>'3 – Moderate',4=>'4 – Very',5=>'5 – Extreme']); ?>
    <div class="note">if the familiarity→accuracy trend looks the same in every generation, AI exposure drives accuracy; if the rows differ by generation, generation itself plays a role</div></div>
  <div class="card"><h3>Accuracy by AI experience, per generation (%)</h3>
    <?php $cells = []; $order = [];
    foreach ([1 => 'Seen AI images', 3 => 'Created AI images', 5 => 'Work/study AI-related'] as $fq => $flabel) {
      foreach ($accByFlags[$fq] as $r) {
        $rowKey = $fq.'-'.(int)$r['val'];
        $cells[$rowKey][$r['cohort']] = ['v'=>$r['pct'],'n'=>(int)$r['n']];
        $order[$rowKey] = $flabel.' — '.((int)$r['val'] === 1 ? 'Yes' : 'No');
      }
    }
    echo matrixTable($cells, array_keys($order), $order); ?>
    <div class="note">compares Yes vs No within each generation — a visible Yes−No gap that points the same way in all generations suggests usage (not generation) is what matters</div></div>
</div>

<!-- ═══ SESSIONS ═══ -->
<div id="sessions-section">
<h2 class="sec">Sessions <span class="tag" id="sessions-info">(page <?= $page ?> of <?= $totalPages ?> · <?= $totalSessions ?> total · 🧪 = hidden from public)</span></h2>
<div class="card">
<?php if (!$recent): ?><?= emptyState() ?><?php else: ?>
<div class="tbl-wrap"><table>
<thead><tr><th>session</th><th>lang</th><th>device</th><th>codename</th><th>cohort</th><th>year</th><th>gender</th><th>trials</th><th>correct</th><th>total</th><th>R1</th><th>R2</th><th>consent</th><th>done</th><th>test</th><th>time</th><th>created</th></tr></thead>
<tbody>
<?php foreach ($recent as $r): ?>
<tr>
  <td><?= h(substr($r['session_id'],0,10)) ?>…</td>
  <td><?= h($r['lang']) ?></td>
  <td><?= h($r['device_type'] ?: '—') ?></td>
  <td><b><?= h($r['alias']) ?></b></td>
  <td><?= h($r['cohort']) ?></td>
  <td><?= h($r['birth_year'] ?: '—') ?></td>
  <td><?= h($r['gender'] ?: '—') ?></td>
  <td><?= h($r['trials']) ?></td>
  <td><?= h($r['correct']) ?></td>
  <td><b><?= h($r['acc_total'] ?? '—') ?>%</b></td>
  <td><?= h($r['acc_r1'] ?? '—') ?>%</td>
  <td><?= h($r['acc_r2'] ?? '—') ?>%</td>
  <td><?php if ($r['consent']==1) echo '<span class="badge cons">yes</span>';
           elseif ($r['consent']==0) echo '<span class="badge nocons">no</span>';
           else echo '—'; ?></td>
  <td><?= $r['completed']==1 ? '✓' : 'quit' ?></td>
  <td>
    <?php if ($r['is_test']==1) echo '<span class="badge test">🧪</span> '; ?>
    <button class="mini <?= $r['is_test']==1?'show-btn':'hide-btn' ?>" onclick="toggleTest('<?= h($r['session_id']) ?>',this)"><?= $r['is_test']==1?'un-hide':'hide' ?></button>
  </td>
  <td><?= h($r['play_min']) ?>m</td>
  <td><?= h($r['created_at']) ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</div>

<!-- pagination -->
<div style="display:flex;justify-content:center;align-items:center;gap:16px;margin:14px 0">
  <?php if ($page > 1): ?>
    <a class="dl" href="admin.php?page=<?= $page - 1 ?>" onclick="refreshSessions(<?= $page - 1 ?>); return false;" style="text-decoration:none">← Prev</a>
  <?php endif; ?>
  <span style="font-size:.82rem;color:var(--muted)">
    Page <?= $page ?> / <?= $totalPages ?> &nbsp;·&nbsp; showing <?= $offset + 1 ?>–<?= min($offset + $perPage, $totalSessions) ?> of <?= $totalSessions ?>
  </span>
  <?php if ($page < $totalPages): ?>
    <a class="dl" href="admin.php?page=<?= $page + 1 ?>" onclick="refreshSessions(<?= $page + 1 ?>); return false;" style="text-decoration:none">Next →</a>
  <?php endif; ?>
</div>
</div><!-- /sessions-section -->

<footer>Research data lives in PostgreSQL on the lab PC — full-table exports via psql/pg_dump (see RUNBOOK) · prize contacts isolated in a separate database</footer>
</div>

<script>
let currentPage = <?= $page ?>;

/* AJAX swap: fetch admin.php?page=N, extract the sessions section, replace
   in-place — no reload, no scroll jump */
async function refreshSessions(page) {
  currentPage = page;
  try {
    const r = await fetch(`admin.php?page=${page}`);
    const html = await r.text();
    const doc = new DOMParser().parseFromString(html, "text/html");
    const fresh = doc.getElementById("sessions-section");
    const current = document.getElementById("sessions-section");
    if (fresh && current) current.replaceWith(fresh);
    history.pushState({ page }, "", `admin.php?page=${page}`);
  } catch (e) { console.warn("refresh failed:", e); }
}

/* toggle hide/show on a session, then swap the table in-place */
async function apiAction(action, sessionId) {
  const body = sessionId ? { action, session_id: sessionId } : { action };
  try {
    await fetch("admin.php?api=1", { method: "POST",
      headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) });
    if (sessionId) refreshSessions(currentPage);   // hide toggle: just swap the table
    else location.reload();                        // flag_all/show_all: full reload (updates all stats)
  } catch (e) { alert("Action failed — please refresh"); }
}
async function toggleTest(sessionId, btn) {
  await apiAction("toggle", sessionId);
}
window.addEventListener("popstate", () => {
  const p = new URLSearchParams(location.search).get("page") || 1;
  if (p !== currentPage) refreshSessions(Number(p));
});
</script>
</body></html>
