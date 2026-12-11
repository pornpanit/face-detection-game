# CHANGELOG — AI Detective project

## 2026-12-11 — runtime pool verification + Reference Pool v1.0

- Verified against data: every open-house session (7–9 Nov 2026, 246
  playthroughs, 10,662 distinct images) drew exclusively from **pool v4.1
  (22,751 images, finalized 2026-11-06)** — the v5.0/v5.1 expansions served
  only the follow-up collection (from 26 Nov)
- `data/pool_reference/`: 19,143 images (16,930 drawn + 3 practice + a
  2,210-image balanced top-up; real = AI = 9,570 · GAN = diffusion = 4,785 ·
  seeded, `random_state=2026`) + clean `pool.csv` index (image identity +
  attributes, no usage data)
- README: collection totals (415 playthroughs · 389 completed · 369 consented ·
  15,076 trials, 2026-12-04 export) + reference-pool links + folder-map row
- DATASET_REPORT: runtime-pool note + Reference Pool v1.0 section (quota
  table + provenance)

## 2026-11-08 — Publication cleanup: docs synced to code, license, screenshots, main branch

- **Accuracy pass over all docs** — every number re-verified against the code, the
  manifest, and the production DB:
  - README + REPORT scoring tables now match `api/score.php` streak engine v4 exactly
    (max 5,000 DP: +100/correct · +50 every 3-in-a-row · +5 per consecutive ·
    +100 per perfect case · +200 per investigation · +130 mission); README's old
    v3-era rules (max 4,980) removed
  - e2e check count corrected 9 → 14 everywhere (README, REPORT)
  - Prize-era claims removed from README (prize-draw offer in the player flow,
    "prize register" in admin, prize-DB privacy architecture) — matches the
    2026-11-06 prize removal; threshold display now says live board only
- **SPEC v27** (2026-11-08): prize callout requirement updated (`PRIZES_ENABLED=false`
  since 2026-11-07); new *Pair Position Recording* requirement for the schema-v4
  columns (`trials.ai_position` / `trials.selected_position`)
- **DATABASE_SCHEMA.md**: v3 attribute columns + v4 position columns documented;
  obsolete `facedetect_prize` database section removed (that DB was dropped
  2026-11-06)
- **DATASET_REPORT.md**: pipeline now shown as a Mermaid diagram; practice-set
  composition fixed (2F+2M per AI model ×8 + 4F+4M real FFHQ); footer date refreshed
- **README**: event results section (247 plays · 232 completed · 222 consented ·
  7,992 trials, verified against the production DB); EN game screenshots; License +
  Dataset sections
- **Added**: `LICENSE` (Apache-2.0), `docs/screenshots/` (6 EN game screenshots),
  `scripts/capture_screens.py` (headless-Firefox screenshot tool)
- **Removed**: `docs/RUNBOOK.md` (lab-PC operations doc — kept locally, untracked)
  and `config/schema.pg-prize.sql` (obsolete)
- **Branch**: `postgres-local` renamed → `main` (stale Azure `main` + `code-backup`
  branches deleted from the remote)

## 2026-11-07 → 08 — Pool v5.0/v5.1: quota-free expansion to 112,226 images

- Pool grew 22,751 → 40,889 (v5.0, on-disk candidates) → **112,226 (v5.1, full tar recovery)**: every image passing all quality criteria (gender-label ≥ 0.70 + framing QA v3 + phash dedup) is admitted, no per-cell quotas
- New tooling: `scripts/expand_pool_v5.py` (idempotent admission pass) + `scripts/expand_pool_v5_overnight.py` (extract → label → process → admit from the 470 GB source tars, resumable, self-cleaning)
- v5.1 funnel: 111,709 new candidates → +71,337 admitted (face_too_small 28,379 · multi_face 5,930 · off_center 2,226 · monochrome 1,985 · pose/roll 396 · phash-dupes 7)
- Finding: diffusion pools are **quality-gate-capped** — the full-tar sweep added only +1 diffusion image; GAN tars held ~2× the earlier estimate; FFHQ fully recovered (53,434)
- Event data integrity: existing image_ids unchanged; all trial-referenced images resolve; 14/14 e2e checks pass on v5.1
- Fixed en route: venv-python symlink resolution (escaped venv → system python), tar extraction target, phash report lookup + `str()` fallback, missing extract dir
- DATASET_REPORT.md is the pool source of record (full funnel + version history); README/SPEC/REPORT/RUNBOOK numbers synchronized
- Disk hygiene: `data/processed` intermediates deleted after admission (14 GB freed) — pool images live in `public/assets/faces/` only

## 2026-11-06 — Session 27: staging flow v3, prize removal, gender finalized, full docs overhaul

- Evidence-chip sections removed from both case-completion screens (UX declutter; helper/strings/CSS/preload cleaned)
- Gender options final: Female / Male / LGBTQ+ / Prefer not to say — stored Female/Male/LGBTQ+/Undisclosed (VARCHAR(16)-safe); admin grouping label updated
- Fixed round-DP tiles never updating (comment ate querySelector x2 — the promised-but-missing 87f8b8f fix)
- Alias availability check now case-insensitive (matches DB unique index on lower(alias))
- Staging flow v3: dev-public (:8090, facedetect_dev) -> deploy.sh v3 -> prod-public (:80, root-owned/locked); repo public/ = git source of record; --dry-run, single-file mode, auto repo sync, /config/ 403
- Prize system removed: facedetect_prize DB + prize_admin role dropped, contact.php deleted, prize code paths + pool env cleaned; prizes handed manually at booth
- Tunnels: cloudflared-dev service added (dev :8090); ngrok pinned to single prod tunnel (free-plan same-URL bug documented); event_url.sh lists all three
- QR workflow: make_qr.py now also syncs on-site assets/qr.png in both sites (?v=2) — on-screen QR was stale after PC restart
- REPORT.md rewritten as complete standalone system document (game flow, scoring, architecture, DB schema, API, survey, privacy, ops)
- Full test plan v2 designed against the current system (smoke/signup/flow/scoring/survey/boards/state-machines/staging/cross-cutting)

Every change to the system, newest first. Dates are when the work was done.

---

## 2026-11-05 14:XX — Session 26: investigation transition clarity, live board polish, admin AJAX, docs

### Investigation transition clarity (user-reported: players confused between cases)
- **Step indicator** on every trial screen: ● CASE 001 ──── ○ CASE 002
  (filled dot = current, ✓ = completed, dim = upcoming). Players always know
  which case they're in and whether they've finished one.
- **Stronger Inv-1 completion screen**: big green ✓ banner ("คดีที่ 1 เสร็จสมบูรณ์"),
  gold callout box announcing Case 002 ("🚨 แฟ้มคดี 002") with the bridge story.
  Replaces the old badge+text layout that was easy to tap through without reading.

### Live board (booth screen)
- Champion (#1) card converted to a **horizontal row** on all screen sizes
  (medal | name | score inline) — no longer dominates the page.
- Responsive overhaul: all sizes use clamp() with readable minimums; notebook
  compresses hero + 1-col ranks; phone stacks vertically with phone-mock hidden,
  2×2 stats grid, scrollable. Bigger TOP DETECTIVES header + more top padding.

### Admin dashboard
- Sessions table pagination + hide/show are now **AJAX** (in-place swap, no page
  reload, no scroll jump). Browser back/forward works via history.pushState.
- Pagination shows all sessions (20/page with prev/next).
- Codename continue button **locks** when the name is taken/invalid (starts
  disabled, unlocks only on green ✓). Applied to signup + rename screens.

### Verified
- node --check + php -l + e2e 9/9; live/index 200 (assets v28).

## 2026-11-05 00:XX — Session 25: Inv-2 scoring v3 (milestones 3,5,7,11,15,21 + perfect bonus), Thai copy refinement, story image fixes, keyboard removed

### Investigation-2 scoring v3 (owner-confirmed +30 each)
- Inv 1 (unchanged): +10/consecutive, +30 at 3 and 5. Max streak bonus 170.
- Inv 2 (new): +10/consecutive, **+30 at 3, 5, 7, 11, 15, 21**, **+100 perfect 24/24**.
  Max streak bonus 510 (probe-verified). Toasts fire at each Inv-2 milestone.
- Applied in score.php + leaderboard.php (round-aware islands SQL); board/report in sync.
- **Maximum total DP: 4,980** (Inv1 1,570 + Inv2 3,110 + mission 300).
- Briefing rules now show all 6 scoring lines (TH/EN).

### Thai copy refinement (owner review)
- Welcome story rewritten (3 short lines, better flow); briefing tightened;
  Case 1/2 stories, Inv-1 done, Case Closed split into story-line + task-line (via <br>);
  EN equivalents updated in parallel.

### Story image (IG 1080×1920)
- Title + player name switched to Kanit bold + letter-spacing (was hard-to-read
  typewriter font). Auto-fit scaling added (if content ever exceeds 1920px, it
  scales down uniformly — overflow now structurally impossible). Stamp repositioned
  to in-flow below title (was overlapping the header text).

### Audio: gapless WebAudio music engine
- Music tracks decode into AudioBuffers; looping via BufferSource is sample-accurate
  (no MP3 re-seam delay on the report page). Fades + ducking via gain node.
- Report soundtrack now loops continuously.

### Other fixes
- Report music loops (was cutting off); QR stays on ngrok (owner choice) with ?v=1
  cache-busting; prize panel added to live.html booth screen (placeholder text);
- UNDERSTOOD button pinned to viewport bottom on tall single-button screens (phones);
- Alias availability status color-coded (green=available, red=taken, gray=checking);
- Birth year restricted to 1965–2012 (Gen X → Gen Z, server-validated);
- Complete soundtrack loops on the report page;
- **Keyboard controls REMOVED** (owner decision after testing — ←/→/Enter, hints,
  CSS, strings, and the handler function all deleted).

### Verified
- node --check + php -l clean (5 PHP files); e2e 9/9; scoring probes pass;
  pages 200 (assets v27).

## 2026-11-04 15:0X — Session 24: audio hardening, IG-story save, looping report music, keyboard controls

### Audio reliability (user-reported: dropped SFX, no game music, report sting cut short)
- 🎵/🔊 toggles HIDDEN during stimulus trials (stray-thumb muting was the likely
  root cause; they persist in localStorage, so one accidental tap killed audio
  for the rest of the session and beyond).
- First-tap audio unlock (mobile autoplay rules); play() retries via an
  ensure()-heartbeat on every screen change instead of silently dying when
  blocked; removed the fragile pre-load currentTime reset; failures log to console.
- SFX: WebAudio context is resumed BEFORE scheduling each sound (the suspension
  race that dropped shutter sounds on phones).
- Complete soundtrack now LOOPS on the report screen (and VIEW REPORT replays).

### Save/share = Instagram Story format
- บันทึกรูป/แชร์ now composes a dedicated 1080×1920 story card from the live
  report data (emblem, CASE CLOSED stamp, alias, %, DP, rank, streak, achievement
  medallions, QR สแกนเพื่อเล่น, date) via an off-screen html2canvas render.
  On-screen report unchanged. (Replaces the page-snapshot approach.)

### Keyboard controls (computers only)
- Trials: ← / < answers left, → / > answers right — the handler clicks the same
  button a mouse would, so recording/RT are identical. Enter continues on
  single-button screens only (consent/quit/report are multi-button → ignored).
- "⌨ คีย์บอร์ด: กด ← หรือ → เพื่อตอบ" hint shown only when device = computer.
  Methods note: input modality is captured by the device_type covariate.

### On-screen report
- QR block (white pad) under the achievements + report-links class.

### Cleanup (owner-approved; kept data/processed 6.6GB + pre-filter backup 2.8GB)
- data/pipeline (48 v1-era intermediates incl. duplicate manifest + debug probes)
  removed from git and gitignored; old MySQL config/schema.sql removed from tree;
  outer dataset_extract/ + Downloads font copies deleted; ngrok.log truncated.

### Verified
- node --check + e2e 9/9; pages 200 (assets v23); mp3 range-streaming confirmed.

## 2026-11-04 13:44 — Session 23b: streak-milestone celebrations + full docs refresh

### Streak celebrations (Q1=A: big bonuses only)
- trial.php now returns `streak_ms` = 3 or 5 ONLY when the just-saved answer
  completes a run of exactly 3 or 5 correct (never otherwise; correctness per
  trial remains hidden). Client shows a 🔥 toast ("ตอบถูกต่อเนื่อง 3 ครั้ง! +30")
  post-response during the trial gap. Probe: fires at 3, 5, and again at a
  second run's 3; silent everywhere else. Methods note: limited feedback window.
- saveTrial now returns the API response (outbox path returns null).

### Docs (for presentation slides)
- README.md rewritten to the current system; PROJECT_STATUS.md refreshed
  (Session-23 state, pool v4, open items); NEW docs/PROJECT_OVERVIEW.md as the
  slide source (design, architecture, pipeline, timeline with exact times);
- DATASET_REPORT.md: v4 addendum — 22,968 images / 9 models, per-model counts,
  cell-size notes (verified against the live manifest);
- design_v01 marked HISTORICAL (locked research design source).

## 2026-11-04 13:17 — Session 23: streak formula v2, round-DP screens, music during play, repo cleanup

### Scoring
- **Streak bonus v2**: +10 for every consecutive correct, +30 when a run reaches 3,
  +30 more at 5 (run of L → 10(L−1)+30[L≥3]+30[L≥5]; max +460). Applied in
  score.php AND leaderboard.php (islands) — board/report stay in sync.
  Probe: runs {3,6}→160, run of 9→140, board DP == report DP.
- Briefing rules + report breakdown updated; end-of-round screens now show
  **คะแนนคดีนี้ / THIS CASE** (per-investigation subtotal, not the running total).

### Feel
- Inv-1 pair gap widened (clamp 24–56px).
- Music now plays THROUGH the investigations (owner decision, supersedes the
  fade-out spec): volume ducks to ~60% while a stimulus trial is on screen,
  restores on transition screens. Note for methods: music-present condition.

### Cleanup (grep-verified; git history keeps everything)
- Deleted: unused jsPsych plugins (image-button-response, instructions) + their
  tags; contact.html, tv.html; gfx board/shoe-prints; 52 dead string keys ×2
  languages (incl. debrief_* — the quit-card debrief line was actually still
  rendering and is now removed as requested); dead CSS (~1.4KB); 13 deprecated
  scripts + __pycache__; PROJECT_REPORT.md + docs/EVENT_PARALLEL_WEB_PLAN.md.
- Workspace: 153MB original media + font sources archived to
  /home/lab/face-detection/backups/media-sources/. RUNBOOK updated.
- CHANGELOG: exact git timestamps added to all session headers; pool v2→v4
  entry recorded (22,968 images / 9 models).

### Verified
- node --check + php -l clean; e2e 9/9; pages 200 (assets v20); scoring probes pass.

---

## 2026-11-04 13:01 — Session 22b: music files added (background 80s loop, completion 29.7s, booth 240s)

- Sources (51MB/103MB/0.7MB originals) trimmed + re-encoded via ffmpeg to
  background.mp3 (1.3MB), complete.mp3 (477KB), board.mp3 (3.4MB).
- live.html booth sound toggle plays the ambient board loop; MUSIC_CREDITS.txt
  records sources + license reminder.

## 2026-11-04 12:49 — Session 22: music engine + dual audio toggles, button survey, gameplay time, show-all board, TH copy

### Music engine (files pending — no-ops until provided)
- MusicFX engine + separate **Music On/Off** and **SFX On/Off** toggles (stacked
  bottom-left, persisted separately). Planned flow wired in: bg loop at welcome,
  continues through briefing, **fades out before the first trial** (RT protection),
  completion soundtrack at the final report (+ VIEW REPORT replay).
  Drop `public/assets/music/background.mp3` + `complete.mp3` — engine picks them up
  automatically; missing files are silent no-ops.

### Survey → tappable buttons (dropdowns removed)
- 8 questions as one-question-per-screen big tappable option cards (TH/EN), auto-
  advance, frequency follow-ups appear only after "เคย/ใช่" (conditional nodes),
  progress "คำถาม n/8", data mapping unchanged (f1..f8, server validation intact).

### Time fixes
- **Race FIXED**: report now awaits finalize `finish` before reading score — total
  time can no longer arrive as "—" (was timing luck, incl. the two-players case).
- **New gameplay_ms**: first→last scored trial (+ last RT) = pure play time
  excluding signup/briefing/survey/prize. Report now shows this as เวลาที่ใช้เล่น/Play time.

### Bug fix: play-again trap
- PLAY AGAIN now also clears `aidtect_last` — previously reloading landed on
  "คดีปิดแล้ว" again in a loop (introduced with the reload-report feature).

### Leaderboard: show ALL
- API limit 20→200; leaderboard page lists every rank (#4..N) with total count,
  your row highlighted + auto-scrolled into view. live board stays top-5.

### Investigation 1 selection effect (owner request)
- Gold pulse replaced by **✓ ตรวจสอบแล้ว/CHECKED stamp** slamming onto the tapped
  face + both cards sliding away like paper (post-response, inside the gap).

### Thai copy (owner review) + layout
- เลือกรูปที่สร้างโดย AI (briefing + case 1) · ปัญญาประดิษฐ์→AI (welcome, q5, q8) ·
  ความสังเกต→การสังเกต · removed ไม่มีรหัสนักศึกษา (consent) · removed trailing
  sentence in quit dialog · removed debrief line from quit thanks card.
- Thai labels: letter-spacing removed (caused ugly wraps on phones), headers
  wrap-balanced.

### Also
- DP tiles returned to Inv-01 Completed + CASE CLOSED screens (end-of-round score
  reveal; still nothing during trials).
- LINE in-app browser hint banner (dismissable, copy-link) on welcome.
- QR regenerated for the ngrok static URL (assets/qr.png).
- Verified: syntax clean, e2e 9/9, gameplay/race probes pass, pages 200 (v19).

## 2026-11-04 00:42 — Session 21: DP display trimmed to report-only, 50%-only toast, save-page-as-image, tie-break

### DP display (owner decisions)
- **DP removed during gameplay** (SHOW_DP_MILESTONES=false): no DP chip in trial
  headers, no DP tiles on completion screens. DP + full breakdown shown ONLY in
  the final report.
- **DP scoring rules on the Mission Briefing** (TH/EN): +100 correct · +50 every
  3-in-a-row · +200 per investigation · +300 mission.

### Progress achievements simplified
- Only the **50% milestone** toast remains (25%/75% removed) — fires post-response
  at trial round(total×0.5); toast text shortened to achievement name + "50%".

### Result page
- Stat tiles now vertically centered (score/time sit mid-tile next to the taller
  rank tile).
- **SAVE/SHARE now snapshots the styled report page itself** via locally-vendored
  html2canvas 1.4.1 (public/lib/, no CDN). The old canvas-drawn PNG "case report"
  card is removed (was less polished than the live page).

### Leaderboard tie-break (Option A, probe-verified)
- ORDER BY DP → highest streak → accuracy → earliest case closed. Probe caught and
  fixed a priority flaw (accuracy before streak made the streak rule never fire on
  real ties — e.g. DP 1400 via 6-correct+streak vs 7-correct scattered). Tie-break
  note displayed on the leaderboard page.

### Thai typography
- Mixed Thai+Latin display text (e.g. "นักสืบ AI", "คุณแยกใบหน้า AI ออกจากคนจริงได้ไหม?")
  now renders uniformly in Kanit when language=th (body.lang-th swaps the display
  font stack); English keeps Detective Manero. live.html challenge line likewise.

### Verification
- node --check + php -l clean; tie-break probe (equal DP → streak-6 outranks
  scattered) passed then cleaned up; e2e 9/9; all pages 200 (assets v18).

## 2026-11-04 00:25 — Session 20: streak system, progress achievements, DP display, quit-flow fixes, percent bug fix

### Streak system (server-side only — correctness still never reaches the client)
- **score.php streak engine**: walks stored trials per investigation; a streak =
  consecutive correct answers, resets on a miss AND between investigations; bonus
  +50 DP per full 3-in-a-row. Returns highest_streak + streak_bonus overall and
  per round. Derived at read time → refresh/replay-proof, no new writes, no schema change.
- Verified by probes: runs {3,6}→150, run of 9→150, spec example run of 6→+100,
  cross-round reset confirmed (trailing R1 correct never merges into R2).

### DP now includes streak bonus everywhere (board = report)
- leaderboard.php: DP = correct×100 + 700 + streak_bonus via SQL gaps-and-islands.
- **Percent bug FIXED (user-reported mismatch)**: leaderboard/admin SQL used integer
  division (100*19/36 → 52 before ROUND, report said 53). Now 100.0 numeric division
  in leaderboard (board + top_score) and admin (accDist + recent sessions).
  Probe: report 53% == board 53%, DP 2900 == 2900.

### In-game DP display + progress achievements
- Trial header gains a **DP chip** — static during trials, value updated only at
  transition screens (SHOW_DP_MILESTONES kill-switch flag for research-strict mode).
- Inv-01 completion + CASE CLOSED screens show the current DP subtotal (server fetch).
- **25/50/75% milestone toasts** (FIRST EVIDENCE / HALFWAY DETECTIVE / PERSISTENT
  INVESTIGATOR, TH+EN): fire in on_finish (post-response only), milestone trials get
  a 2100ms gap so the toast never overlaps the next stimulus; indexes computed
  dynamically (round(total×fraction)) — no hardcoded counts; 100% banner
  (CASE COMPLETED) on the completion screens; encouragement line on Inv-01 completion.

### Quit flow fixes
- **Quit-then-CONTINUE no longer skips the question**: each trial + its confirm now
  form a loop node — CONTINUE re-presents the SAME trial (fresh RT, nothing saved
  from the interrupted attempt, nothing double-counted).
- Quit-path simplified: confirm → **consent only** → thank-you card (with debrief
  line) → auto-redirect to leaderboard. Background survey removed for quitters
  (completers keep it). Buttons relabeled ออก/QUIT (was ยกเลิก/ABORT).

### Result page / reload
- Report re-rendered as reusable reportHTML()/fillReport(): reloading after
  finishing now offers **ดูรายงานผลอีกครั้ง (VIEW REPORT)** — read-only (never
  re-fires finalize, protecting play-time stats). Persistent `aidtect_last` key
  powers this + the leaderboard "your row" highlight (was broken: ctx was cleared).
- Report's final CONTINUE now navigates straight to the leaderboard.
- Report layout: streak tiles (highest streak / streak bonus), DP breakdown line,
  centered score zone, mobile tile stacking (DP+time 2-up, rank full-width),
  more padding around the % and between blocks.

### Selection-effect ghost fix (phones)
- faceFlash rewritten as a pure CSS keyframe class (.pair-flashed, gold #E5B95C,
  completes within the post-trial gap, ends at resting state) — replaces the old
  inline-style + setTimeout amber flash that could ghost behind the next trial.

### live.html + Thai copy
- QR moved to its own large right-side panel; challenge headline bigger
  (clamp 2.4vmin–7.2vmin); page now responsive for phones (stacked hero,
  scrollable, no overflow).
- Thai copy per owner's tables: welcome story, briefing, ภาพจริง/ภาพที่สร้างด้วย AI
  buttons, ตรวจสอบหลักฐานรายภาพ, case-closed paragraph, เวลาเฉลี่ยในการตอบ.

### Verification
- node --check + php -l clean; e2e 9/9; all pages 200 (assets v17); probes cleaned
  up after testing.

## 2026-11-03 23:43 — Session 19c: polish pass (copy, layout stability, simplified report, live/leaderboard, admin analytics fixes)

### Copy (TH) per owner review
- gender option → เพศทางเลือก · ปีเกิด (auto-convert note removed) · ชื่อรหัส → ชื่อผู้เล่น
  (alias label + score-card label) · rank label → ระดับนักสืบของคุณ
- Consent reworded: "ข้อมูลของคุณมีประโยชน์ … ไปใช้ในงานวิจัยได้หรือไม่?" /
  EN "Your data is valuable. May we use your anonymous answers for research?"

### Trial-screen layout stability (user-reported header jump on every answer)
- Root cause: trial-mode was toggled OFF during the 500 ms post-trial gap and back ON
  at the next trial → chrome shifted twice per answer. Now `trial-mode` switches ONCE
  per screen type via the global `on_trial_start(trial)` hook (`stim: true` flag on
  stimulus trials); quit button is removed per-trial without layout changes.
- Bigger trial chrome text (CASE tag / EVIDENCE counter clamp-scaled), more space
  above the images, larger stimuli on desktop.

### Welcome screen
- "Are you ready, Detective?" now Kanit bold (Manero was hard to read at sentence size).
- Story sentences uncapped on ≥768px — one line per sentence instead of narrow wraps.

### Evidence chips & CASE CLOSED art
- Chips: fingerprint enlarged on neutral dark tiles (was blue-on-gold, hard to read).
- CASE CLOSED: file.png with rotated red "CLOSED" rubber-stamp (replaced board.png).

### Simplified Final Report (owner decision)
- Shows only: accuracy % (count-up) · DP · total play time (mm:ss) · ระดับนักสืบของคุณ
  · compact achievements strip · score card. Per-investigation breakdowns removed.
- score.php: +duration_ms (finished_at − created_at).

### Leaderboard / live board
- leaderboard.php: +dp (correct×100+700), ordered by DP.
- leaderboard.html redesigned: DIU theme, top-3 podium + ranks 4–10, DP with (percent),
  player highlight, TH/EN, auto-refresh. Players no longer get live.html links
  (booth-only); report/quit screens link to the leaderboard only.
- live.html: headline on ONE line (removed hardcoded <br>), top-5 ranks with DP
  primary + (percent) smaller, hero art de-duplicated (1 folder + viewfinder),
  QR enlarged (20vh min 110px).

### Admin dashboard — analytics BUGS FIXED + new charts
- **R1 "AI faces spotted by type" was always 100%** (filter selected only correct
  answers). Fixed via presented-pair-type resolution (pair_image_id → images.source);
  now correct ÷ all trials of that pair type (real data check: gan 61.9%, diffusion 93.1%).
- **R1 mean-RT "real" row removed** — RT now grouped by the AI family in the pair
  (both faces are shown together; RT belongs to the pair).
- Confusion matrix: row-normalized % (each truth row sums to 100) + truth-row counts
  + overall accuracy (was grand-total division → misleading cells).
- Response bias → "Response tendency" split into hit (said-AI on AI face) vs
  false-alarm (said-AI on real face) per cohort.
- RT histograms: median + p90 + n notes; titles say "number of trials".
- NEW: accuracy + mean RT by generator model (R2); accuracy across trial position
  (learning/fatigue curves for both investigations).
- Survey panel: counts alongside percentages.
- Research-exports section REMOVED (owner decision; data lives in Postgres, direct
  admin-gated URL still works — RUNBOOK updated). NEW "Prize draw entries" section:
  count + latest 50 from the isolated prize DB + prize_entries.csv
  (api/export.php?type=prize, admin-gated).

### Verification
- php -l clean (admin/score/leaderboard/export); node --check clean; admin renders
  200 via nginx with all new sections; e2e 9/9 PASS; score duration_ms + leaderboard
  dp function-tested with probe sessions (cleaned up). Fixed Postgres HAVING-alias
  limitation via subquery wrap.

---

## 2026-11-03 22:30 — Session 19b: Thai font fix, desktop layout widening, PNG art pass

### Thai display font fixed (user-reported missing text)
- **Root cause**: FH Farmhouse DEMO's ่/้ (mai ek / mai tho) tone-mark glyphs are EMPTY —
  in the cmap but no outlines, so every Thai word with ่/้ silently lost its marks
  (verified with fontTools; font also lacks mark positioning).
- **Fix (option B)**: FH Farmhouse removed everywhere; **Kanit Bold** (Google Fonts, OFL,
  176 KB) bundled at `assets/fonts/Kanit-Bold.ttf` as the Thai display face — glyph test:
  56/56 Thai chars present WITH outlines + GPOS mark positioning. Display stack now
  `Detective Manero (Latin) → Kanit (Thai) → system`.

### Desktop layout widened (user-reported early wrapping + big side margins)
- Container max-width: 660→**760px** @≥768, 800→**1020px** @≥1200.
- `.welcome-p` 36ch → 52/56ch on desktop; `text-wrap: balance` on h2, case-sub,
  report-sec, welcome headings; report stat grid → auto-fit tiles (no more fixed
  5-column cramping). Trial screens unchanged (already full-viewport).

### Detective PNG art (user-supplied assets → `assets/gfx/`, downscaled ≤640px)
- Welcome: `detective.png` hero · Briefing: `topsecretdocument.png` accent ·
  Case intros: `file.png` · Evidence chips: `fingerprint.png` icons ·
  Inv-01 complete: `detectivebadge.png` · CASE CLOSED: `board.png` ·
  Report rank block: `detectivebadge.png` · live.html hero: `face-viewfinder.png` +
  `shoe-prints.png`. All added to the per-session preload set (no mid-flow pop-in).
  Heavy originals (paper.png 2 MB, magnifying glass 689 KB) not used.

### Verification
- Kanit glyph completeness confirmed via fontTools (cmap + outline + GPOS).
- `node --check` clean; all pages/fonts/gfx 200 via nginx; `e2e_session7.py` 9/9 PASS.
- Asset versions bumped to ?v=15; FHFarmhouse.ttf removed from repo.

---

## 2026-11-03 19:45 → 2026-11-04 12:07 — Pool v2 → v4 (dataset builds, owner)

- v2 (11-03 19:45): diffusion full-set top-up — 7,006 images (F-diffusion 154→1,128).
- v3 (11-03 20:00): GAN expansion → 13,960 images.
- v4 (11-04 12:07): FINAL — all 9 models, 22,968 images; RUNBOOK numbers updated (12:14).

## 2026-11-03 20:42 — Session 19: DIU detective story, gamification & UI/UX (spec: Story/Gamification v1)

### Story structure (Phase 1)
- New **Welcome screen** (DIU emblem SVG, story, START MISSION) + **Mission Briefing**
  with illustrated how-to diagrams (neutral SVG silhouettes — no detection cues, no real stimuli).
- Round intros reworked into **CASE FILE 001 / 002** cards; practice keeps TRAINING styling.
- New **Investigation 01 Completed** screen (evidence chips, resume-safe: shows once before
  any R2 trial) and **CASE CLOSED** screen after R2. Order preserved: consent → survey →
  prize → report (consent still asked BEFORE results — locked behavior).

### Gamification (Phase 2) — all reveal AFTER the final trial, server-authoritative
- **Detective Points**: correct×100 + 200/200/300 completion bonuses (max 4,300); computed
  at report time from server aggregates — client still never sees per-trial correctness.
- **Ranks** (performance points only, = accuracy bands 90/75/60/40): Rookie → Junior →
  Senior → Expert → Master AI Detective (TH/EN).
- **Evidence chips** (completion-based, 4 per investigation) + **5 achievement badges**
  (First Case, Second Case, Case Closed, Sharp Eyes ≥85%, Perfect 100%).
- **Final Investigation Report** replaces the old score screen: overall + per-investigation
  totals/correct/incorrect/accuracy/avg-RT, DP block, rank block, badges, score-card canvas
  (recolored), leaderboard links. Real data only.
- **score.php extended (additive)**: avg_rt_ms overall + per-round {total, correct,
  avg_rt_ms}. No DB schema change; trial recording untouched.

### Visual design (Phase 3)
- **New DIU palette** (navy #0B1220, accent #4DA3FF, reward gold #E5B95C) across game CSS.
- **Fonts**: Detective Manero (EN display), FH Farmhouse (TH display), Determination
  (numbers) — copied to `public/assets/fonts/`, @font-face with swap + fallbacks
  (Baitoey/Avocado skipped: no Thai glyphs / incomplete charset).
- **Trial chrome**: CASE FILE tag + EVIDENCE n/N counter + static progress bar
  (instant width, no transition inside the RT window; q-line animation disabled in
  trial-mode). Buttons relabeled **AI-GENERATED / REAL** (mapping unchanged).
- **Centered card layout** (safe centering: auto margins, no overflow clipping).
- **Desktop scale-up**: 17–18px base, larger cards/headings/stats at ≥768/1200px.
- **live.html reworked**: hero = CSS/SVG phone mockup of a sample trial + challenge
  headline ("CAN YOU SPOT THE FAKE? / คุณแยกใบหน้า AI ออกจากคนจริงได้ไหม?") + folder
  icons + QR; champion/ranks moved below; new palette + display fonts.
- index.html: font preloads + asset versions bumped to ?v=14.

### Verification
- `node --check` clean (experiment.js, strings.js); `php -l` clean (score.php).
- `e2e_session7.py` 9/9 PASS; score endpoint function-tested (36 trials, per-round
  counts + avg RT exact) with probe session cleaned up afterwards.
- Resume paths re-verified: mid-R1, mid-R2, and boundary r1=12/r2=0.

### Notes
- Old rank names / intro screens superseded (strings retained unused for reference).
- Font licenses are DEMO versions — verify before the public event.

---

## 2026-11-03 15:44–17:55 — Session 18: Postgres migration + model-aware pool + local hosting (lab PC)

### Migration — Azure/MySQL → lab PC (Ubuntu 26.04) + PostgreSQL 18
- **Full stack on the lab PC**: nginx (80/8090) -> php8.5-fpm -> PostgreSQL 18
  (dbs `facedetect` + `facedetect_prize`, roles `facedetect`/`prize_admin`,
  tuned 16GB shared_buffers / 96GB cache; nightly 02:30 pg_dump, 14-day retention).
- **All 11 PHP endpoints ported** MySQL→Postgres (schema.pg.sql + schema.v2.pg.sql):
  ON DUPLICATE KEY→ON CONFLICT, RAND()→random(), INTERVAL→make_interval,
  CURDATE/HOUR/TIMESTAMPDIFF→CURRENT_DATE/EXTRACT, SUM(bool)→CASE, SQLSTATE 23xx.
  e2e_session7.py passes 9/9 (cleanup adapted: Windows mariadb.exe → psql).
- **Public URLs** (all outbound-only tunnels; zero open inbound ports, UFW LAN-only):
  - ngrok static domain (permanent, friend-testing link) — systemd `ngrok-static`
  - Cloudflare quick tunnel (event primary, URL changes on restart) — systemd `cloudflared-quick`
  - `event_url.sh` + `make_qr.py` for event-day QR generation
  - Ubuntu auto-reboot disabled (protects the quick-tunnel URL)
- Old repo/main + Azure site untouched (Azure = last-resort fallback QR).

### Schema v2 — model-aware + player context (merged from EVENT_PARALLEL_WEB_PLAN)
- `images.model` (sg1/sg2/sg3/sd15/sd21/sd3/sdxl/flux/ffhq) + 3-level `source`
  (real/gan/diffusion; old sd15 source → diffusion+sd15); backfilled pool + idx_model.
- `trials.model` (from server-resolved plan, never client input) + idx_image.
- `sessions.device_type` (phone/tablet/computer — client classify incl. iPadOS
  masquerade) + `viewport_start`/`viewport_end` (signup / finish+quit, retry-safe).
- **Model-stratified plans**: claim_cell(source, model, gender) with family fallback;
  generate_plan cycles GAN sg1/2/3 (one per model per round) and 5 diffusion models
  (no repeat within a cycle); every item carries type+model; old pools never fail.
- **One-play lock REMOVED** (user decision): replays allowed; `repeat_tag` still
  recorded and exports derive `is_replay` so research can filter first-time plays.
- Admin: Device pie + device column; exports add device_type/viewports/is_replay/model.
- Admin password rotated; stored in php-fpm env + the lab PC secrets file, never in git.

### New 7-model pool (from local PreSocial tars)
- `scripts/build_event_pool.py`: per-tar extract→sample→stage→delete pipeline reusing
  sample_candidates/label_gender/process_images/qa_pool(framing_ok) unmodified;
  9-col manifest (with model), junk filter (SYNOFILE), psi-stem dedup.
- Pool: real/ffhq 2,000 reused + sg1/sg3 1,348 each + 5 diffusion models
  (diffusion top-up run to fill Female cells; see pool_manifest.csv for final counts).
- DB re-ingest via `DELETE FROM images;` + first session (automatic).

### Repo split
- New private repo `face-detection-game` (this code, branch postgres-local → main);
  old repo frozen as the Azure project. Azure workflow removed here.

## 2026-11-03 — Session 17: Openhouse parallel web — full build & deploy plan documented

### `docs/EVENT_PARALLEL_WEB_PLAN.md` (new — planning only, no code yet)
- **Purpose**: a self-contained runbook executed on the **lab server PC** by an AI
  agent: builds a parallel instance of the game for the openhouse (200++ concurrent
  players via QR) without touching `public/`, MariaDB, or Azure.
- **Architecture decided**: Cloudflare Tunnel primary (own domain, edge-cached
  8,100 face images, no free-tier caps — ngrok free rejected as primary:
  40 conn/min + 1 GB/month + warning page) + ngrok static domain as backup door
  into the SAME local site (same DB, same one-play lock). Azure site = last-resort
  fallback QR.
- **Database decided**: parallel instance uses **SQLite** (`event.sqlite` +
  isolated `event_prize.sqlite`), not MariaDB — no server process, no connection
  limit; write load trivial (~40 INSERTs/sec worst case); one-file backup.
- **Schema changes (SQLite version only)**: ENUM→CHECK; new `model` column on
  images+trials (`sg1/sg2/sg3/sd15/sd21/sd3/sdxl/flux/ffhq`) to capture the new
  8-model dataset; new `viewport_start`/`viewport_end` (dynamic screen capture at
  signup + finish/quit, with devicePixelRatio); new `idx_image` on trials.
- **New dataset pipeline**: 8,100 faces ×3 multiplier (Real=FFHQ 900; GAN=SG1/2/3
  ≈300 ea; Diffusion=SD1.5/2.1/3/XL/FLUX ≈180 ea) from the local 260K source,
  fixed seed, manifest with `model` committed to git (pixels gitignored).
- **Dynamic screen**: records live viewport at session start AND end (rotation
  detection) + DPR, in addition to existing static `screen`.
- **API port spec**: 14 mechanical MySQL→SQLite fixes listed file-by-file;
  `generate_plan()` reworked to stratified sampling across all 9 model cells.
- **Ops hardening**: `PHP_CLI_SERVER_WORKERS=32` (php -S is single-threaded by
  default), router.php cache headers for edge caching, cache pre-warm script,
  11-point verification incl. ~100-concurrent load test.
- **Analysis approach**: event.sqlite = the event dataset; test data preserved,
  excluded at analysis by `created_at >= <EVENT_DATE>` (never deleted).
- **No files modified**: plan document + CHANGELOG/README pointers only; CI
  untouched (doc-only push does not trigger deploy).

---

## 2026-11-01 — Session 16: GitHub → Azure CI/CD pipeline

### Auto-deploy from GitHub push to Azure
- **GitHub Actions workflow** (`.github/workflows/deploy.yml`): on push to
  `main` (when `public/**` changes), automatically:
  1. Checkout code
  2. Build deploy.zip with Python (correct forward-slash separators)
  3. Login to Azure via service principal (`AZURE_CREDENTIALS` secret)
  4. `az webapp deploy --type zip`
  5. Health check (3 retries with auto-restart fallback)
  6. Logout
- **Service principal**: `github-actions-face-detective` (contributor role,
  scoped to rg-face-detective only)
- **Trigger conditions**: `public/**` or `scripts/make_deploy_zip.py` changes;
  also manual via GitHub UI ("Run workflow") or `gh workflow run`
- **Deploy time**: ~4 minutes
- **Test verified**: manual trigger → 3m 59s → health check passed ✓
- README updates on non-code files do NOT trigger a deploy

### What this changes
- **Before**: manual `python make_deploy_zip.py` + `az webapp deploy` (or
  wipe-recreate via `scripts/redeploy.py`)
- **After**: `git push` → auto-deploy in ~4 min
- **Emergency fallback**: `scripts/redeploy.py` still works for wipe-recreate

---

## 2026-10-31 — Session 15: Investigation 1 visual flash (replaces text stamp), quit flow survey

### Investigation 1 stamp: text → visual flash
- **Replaced** the "SUSPECT MARKED" text stamp with a **golden border glow + scale animation** on the selected face. No text = no text can be wrong. The user had persistent issues with the text stamp showing "REAL" despite correct server code (likely a deep caching issue).
- Investigation 1 + practice pair: `faceFlash(btn)` — visual only, zero correctness info.
- Investigation 2 + practice single: unchanged — text stamps "AI"/"REAL" (player's explicit button choice, safe).

### Quit flow: survey added after consent=yes
- When a player quits and selects **"Yes — use my data"**: the 8-question survey renders
  (same branching logic Q2/Q4/Q7 as the normal flow). After submit → exit page.
- When **"No"**: skips survey → exit page directly (unchanged).
- Survey rendered via DOM manipulation (quit path bypasses jsPsych timeline).

### Deployment
- Incremental zip deploy AGAIN failed to update experiment.js → **wipe-recreate** performed.
- Created `scripts/redeploy.py` for reliable wipe-recreate + verify.
- All verified: `faceFlash` calls 3, `survey-submit` in quit flow ✓, `quitFlow` present ✓.

---

## 2026-10-31 — Session 14: admin v6 — separate R1/R2, confusion matrix, scatter, survey, toggle fix

### Admin dashboard v6 (major restructure)
- **Separate Investigation 1 / Investigation 2 sections** with round-specific
  metrics, RT histograms, and accuracy-by-cohort charts.
- **Investigation 1**: AI faces spotted by type (gan/diffusion only — "real"
  rows excluded by design since they represent wrong answers in 2AFC).
- **Investigation 2**: hit rate + correct rejection rate + response bias +
  confusion matrix (TP/FN/FP/TN with counts and percentages, colored cells).
- **Speed–accuracy scatter plot**: each dot = 1 participant, colored by
  generation cohort (Gen X red, Millennial blue, Gen Z green). Shows
  speed-accuracy tradeoff.
- **Accuracy distribution histogram**: grouped bars by generation
  (0–40%, 40–60%, 60–80%, 80–100% bins).
- **Survey data panel**: 8 questions with aggregated response distributions
  (percentage bars per option, using familiarity_1..8 from consented sessions).
- **Toggle fix**: replaced nested `<form>` inside table cells with JavaScript
  `fetch()` call to `admin.php?api=1` — both hide AND un-hide now work
  reliably across all browsers.
- **Test data cleanup**: 12 test sessions deleted permanently
  (kept "Test" and "test2" only; also kept "Saranpat" [flagged] and
  "Baitoey"/"incognito" [real players]).

### Verified on production
- All 9 features confirmed via authenticated page fetch.
- PHP lint clean. No game code changes — admin only.

---

## 2026-10-31 — Session 13: CRITICAL — endExperiment() function-as-text bug fixed

### Root cause of "raw HTML tags" after quitting
- `jsPsych.endExperiment(quitFlow)` passed the **function object** as the
  `end_message` parameter. jsPsych 7 does `DOM_target.innerHTML = end_message`
  which calls `quitFlow.toString()` — displaying the **JavaScript source code**
  as raw text on screen. This is exactly what the user saw.
- **Fix**: `jsPsych.endExperiment()` (no args) followed by a separate
  `quitFlow()` call. The quit flow now renders properly.

### Stamp still showing "REAL" — stale server file
- The incremental zip deploy was NOT updating `experiment.js` on the server
  (same root cause as earlier stale-file issues). **Wipe-recreate** of the
  Azure app resolved this — all files now verified fresh on production.
- Confirmed on production: `stampOverlay("filed")` at lines 640, 713;
  `stamp_filed: "SUSPECT MARKED"` in strings.

### Deployed
- Wipe-recreate + fresh zip deploy + endExperiment fix deployed together.
- Verified: `endExperiment()` with no args (1 occurrence),
  `endExperiment(quitFlow)` (0 occurrences — the bug is gone).

---

## 2026-10-31 — Session 12: stamp text, quit simplification, cache fix, docs

### Stamp text changed
- Investigation 1 + practice pair stamp: "FILED" → **"SUSPECT MARKED"** /
  **"ระบุตัวแล้ว"** — better detective-theme fit, still neutral (never reveals
  correctness).
- Investigation 2 stamps unchanged: "AI"/"REAL" (player's explicit choice).

### Quit flow simplified
- Button text: "ABORT" → **"QUIT"** / **"ออก"**
- Flow: quit → confirm → consent question → simple exit page with leaderboard
  link (no debrief paragraphs — those are for finishers). Old `quitFlow`
  simplified accordingly.

### Cache fix (root cause of "stamp still shows REAL")
- `no-cache` meta tags added to `index.html` (Cache-Control, Pragma, Expires)
  — forces browsers to always re-download the HTML, which then loads the
  versioned JS/CSS. Version strings bumped `?v=11` → `?v=12`.
- Root cause explained: the HTML file was cached, so it loaded OLD script
  URLs without version strings → browser served OLD cached JS. The meta tags
  prevent HTML caching; version strings handle JS/CSS.

---

## 2026-10-31 — Session 11: practice stamp fix, prize-before-score, cache-busting

- **Practice pair stamp fixed**: the practice trial (running before
  Investigation 1) still showed "AI"/"REAL" based on which face was tapped
  — same ground-truth leak as the Investigation 1 bug fixed in session 10.
  Now shows neutral "FILED" / "บันทึกแล้ว" (2 occurrences of
  `stampOverlay("filed")` confirmed in deployed code: practice + Investigation 1).
- **Flow reorder**: prize offer moved BEFORE score card. New order:
  `consent → [survey if yes] → prize offer → score card (confetti + share) → debrief`.
  The score card is now the final climactic reward after all logistics.
- **Cache-busting**: `?v=11` version strings added to `experiment.js`,
  `strings.js`, `game.css` in `index.html` — fixes desktop browsers serving
  stale cached copies (the "no sound/stamp/transition on computer" issue).
- **Pair composition verified** from production data: 3 sessions sampled,
  every pair = exactly 1 AI + 1 real, totals = 12 AI + 12 real per session.

---

## 2026-10-31 — Session 10: stamp leak fix, flow reorder, longer sounds, admin password

### ⚠ Critical fix: Investigation 1 stamp leaked ground truth
- The 2AFC stamp showed "AI" or "REAL" based on which face was tapped —
  **this revealed whether the player chose correctly** (per-trial feedback,
  violating the no-feedback spec). Fixed: Investigation 1 stamps now show a
  neutral **"FILED" / "บันทึกแล้ว"** (zero correctness information).
  Investigation 2 stamps ("AI"/"REAL") are safe — they echo the player's
  explicit button choice. Static check added: `S9 R1 stamp is neutral`.
- Verified on production: `stampOverlay("filed")` in served JS.

### Flow reorder: consent → [survey] → score card → prize → debrief
- Score card (count-up, confetti, canvas, share/save) moved AFTER consent
  and survey — the reward comes after completing research questions.
- Survey is now **conditional**: only shown when consent = yes
  (`conditional_function: () => S.consentVal === 1`).
- Non-consented players skip the survey but still see the full score card
  (user decision: "score card for all").
- `finish` action moved from survey's on_finish to score card's on_load
  (always fires regardless of consent answer).

### Typewriter text fix
- `.typewriter` CSS: removed `white-space: nowrap` (was truncating long
  paragraphs on mobile). Replaced with a wrap-friendly fade-in animation.

### Richer sounds (all longer and more satisfying)
- Typewriter: 10 clicks over 0.8s (was 5/0.3s)
- Camera shutter: 150ms + reverb tail (was 80ms)
- Whoosh: 0.8s sweep with rise-fall envelope (was 0.4s)
- Stamp thunk: deeper impact + low echo tail
- Fanfare: extended to 6-note ascending phrase

### Admin password
- Changed from auto-generated to a strong setting (Azure app setting, instant; value redacted 2026-11-03).
- `deploy_credentials.json` updated.

### Verification
- 25 static checks pass (including 4 new checks for stamp neutrality,
  survey conditional, flow order, and finish-action placement)
- Production verified: password login ✓, flow order in served JS ✓,
  stamp fix confirmed ✓

---

## 2026-10-31 — Session 9: immersive detective edition (stamps, sounds, confetti, score card, live alerts)

### Visual: dark classified-terminal theme
- **Full CSS overhaul**: near-black background with amber/gold phosphor accents,
  subtle scanline overlay, CRT vignette, monospace terminal text for labels,
  "TOP SECRET" / "CLASSIFIED" stamps on intro cards, gold accent line on cards.
- **Selection stamp**: when a player taps a face or answers, a rubber-stamp
  graphic ("AI" or "REAL" — the player's CHOICE, never correctness) slams
  over the screen with rotation + scale animation + thunk sound.
  RT-safe: fires in `on_finish` via `post_trial_gap: 500ms`.
- **Suspect headers**: each trial shows `📂 SUSPECT #07 — IDENTITY UNVERIFIED`
  in monospace above the stimulus, with a pulsing red dot.
- **Round-intro reveals**: "⚠ INTERCEPTED" / "🚨 ALERT" classified stamps +
  typewriter text animation on the narrative briefings.
- **Score count-up**: 0→X% with easing + gold glow → confetti burst (80
  particles, canvas, zero dependencies).

### Audio: WebAudio synthesized sounds (zero files)
- Camera **shutter click** on every face selection (post-response, RT-safe)
- **Typewriter** clicks during briefing text reveals
- **Whoosh** on round transitions
- **Stamp thunk** when the selection stamp lands
- **Fanfare** (major arpeggio) on score reveal
- **Confetti pops** during the celebration
- **Mute toggle** 🔊/🔇 — bottom-left corner, persisted in localStorage,
  gain 0.15 (subtle). All sounds fire post-response or between rounds —
  **never at stimulus onset**.

### Shareable score card (canvas)
- 1080×1080 canvas: dark terminal background, corner brackets, scanlines,
  detective emoji, codename, count-up percentage, rank stars + title
  (Chief Detective / Master / First Class / Rookie / Trainee), date,
  scan-to-play QR corner. Bilingual (TH/EN).
- **Save as picture** — canvas→PNG download (works everywhere)
- **Share** — Web Share API with PNG file (native iOS/Android sheet);
  falls back to save on desktop.

### Narrative re-write
- New briefing: "A rogue AI syndicate has infiltrated the facility's
  identity database with synthetic faces…"
- Round 1: "INTERCEPTED: 12 paired identity passes…"
- Round 2: "ALERT: 24 unverified identities detected…"
- Prize screen: "📋 SUBMIT EVIDENCE FOR REWARD" — framed as submitting
  a detective bounty.
- All debrief/disclosure requirements unchanged.

### LIVE board enhancements
- **New-#1 alert banner**: animated slide-down "🚨 NEW TOP DETECTIVE:
  [codename] cleared X%!" when the champion changes between polls
- **Booth victory fanfare**: opt-in 🔊 toggle on the board (plays a
  dramatic arpeggio when a new #1 appears)
- Rank-change pulse on rows

### Verification
- 21 static checks pass (including new RT-safety check: stamps in
  on_finish only, never on_load)
- Production E2E green (48 images serve, score card + stamps + sounds
  confirmed in served assets)
- `check_frontend.py` updated for the new code structure

---

## 2026-10-31 — Session 8: full-dataset pipeline, pool v3, half-day unique, admin v5, test-flag

### Cleanup (disk headroom)
- Deleted 5,697 QA-failed images, `.opencode/node_modules`, root `node_modules`,
  old logs (~580MB freed; D: now 48+GB free).

### Pipeline v3 — everything processed
- All remaining FFHQ (67.5K) + GAN (37.5K) sampled/labeled/processed in 10
  chunks (~5 min/chunk): **99,725 processed-kept**, 88,915 pass QA v3.
  Note: the chunk sampler's default per-source fallback caused chunks to also
  draw other sources — net effect: the entire 120K dataset got sampled, which
  is exactly what we wanted.
- **QA v3** new rules (user request): monochrome drop (HSV saturation <25),
  strong face-turn drop (eye-nose asymmetry >0.65 ≈ ±20° yaw; roll >15°).
  Fail breakdown: multi-face 4,501 · turned 348 · off-center 91 ·
  monochrome 76 · rolled 21.
- **Pool v3: 4,432 + 12 practice** — real 1,000/gender, GAN 600/gender
  (ψ 300+300), sd15 596F/636M (SD supply-capped). Contact sheet regenerated.
  Spare archive: all 88,915 QA-passed images kept on the notebook.

### Half-day unique (image reuse policy)
- `claim_cell` now prefers never-used images per cell; silent 30-min window
  fallback when fresh supply is out — no exhaustion risk. Spec amended
  (stimulus-management: "Image reuse policy"); verify_plans updated to the
  stronger zero-overlap-while-fresh assertion + no-exhaustion check.

### Test-session flag (admin)
- `sessions.is_test` column (local + Azure). Flagged sessions hidden from
  board, LIVE meta, and research exports (api/export.php + export_research.py);
  fully visible in admin with 🧪 badge. Admin actions: "Hide all existing
  sessions" + per-row toggle. Event-day step replaces DB deletion.
- E2E: scripts/e2e_flag.py (flag → board/export hide → un-flag restore) ✓

### Admin v5 — full visual redesign
- Design-token system, header with LIVE pill, sectioned layout (Overview /
  Who joined / Detection performance / Response times & background / Sessions /
  Exports), polished empty states, responsive. All v4 panels kept.
- Fixed: str_pad(int) fatal under strict_types (joins-by-hour).

### Ship
- Deployed 387MB zip (app wipe-recreated). **Gotcha found & fixed**: Azure
  `images` table still held old pool rows → plans drew 404'd images. Rule:
  after any pool change, `DELETE FROM images` on Azure too. Both DBs now
  clean; local + prod E2E green (4,444 ingested, 48-image sessions serve).
- Docs: docs/DATASET_REPORT.md (full funnel numbers), docs/NEW_PC_SETUP.md,
  requirements.txt, README links + pool numbers updated.

---

## 2026-10-31 — Session 7, part 3: background preloading, 2AFC spacing, README rewrite

- **Preload moved to background**: all 51 trial images start downloading
  silently the moment the plan arrives (resumes included) — the loading gate
  before Investigation 1 now skips entirely when cached and only appears on
  genuinely slow connections, with story-flavored text carrying the real
  count ("Gathering case files… collecting the {n} faces…"). Fixes the
  confusing loader right after "Start Investigation 1".
- **2AFC spacing**: gap between the two faces widened to
  `clamp(16px, 4vw, 36px)` (+ row margins); face size caps adjusted to keep
  one-screen fit on small phones.
- **README rewritten** (English only): opens with the project pitch, player
  view, researcher view, and a plain structure map; operational guides and
  the maintainer tour preserved below.
- Cleanup: empty draft-era `public/api/data/` removed.
- Deployed + verified (features confirmed in served assets).

---

## 2026-10-31 — Session 7, part 2: custom web icon

- Replaced the placeholder emoji favicon with the project's own `icon.png`
  (user-supplied 1024px artwork, resized to 256px / 40KB at
  `public/assets/icon.png`) on every page. Old `favicon.svg` removed from
  repo (a stale copy lingers unreferenced on the server after incremental
  deploy). Deployed + verified.

---

## 2026-10-31 — Session 7: signup codenames, one-play lock, survey v2, prize flow, live board, admin v4

### Player-facing
- **Detective codename at signup** (after birth year + gender): required, 3–16
  chars with visible errors, live availability check (`api/check-alias.php`),
  DB-enforced unique (`sessions.uq_alias`) — race-safe; a taken name at
  bootstrap shows a rename screen. Old end-screen alias flow removed.
- **One playthrough per browser** (cookie `repeat_tag`) outside TEST_MODE;
  returning browsers get the already-played screen. TEST_MODE=1 app setting
  while testing — **event day: set TEST_MODE=0** (documented in README).
- **Investigation 2 + practice buttons → "AI / Real"** (was yes/no phrasing).
- **Survey v2** — the researcher's 8-item list: 4 yes/no items with live
  conditional frequency follow-ups (Q2/Q4/Q7 appear only on Yes), work/study
  item, 1–5 self-rated familiarity (Q8). Server validates branch consistency
  (follow-up answered without Yes → rejected). Schema: familiarity_1..8
  (replaced 1..5) on local + Azure.
- **Prize draw as its own screen** between survey and debrief — codename
  read-only, contact field, Join/Skip; open to everyone regardless of consent;
  quit path intentionally stays short. `contact.html` kept for late joiners.
- **Favicon** 🕵️ on every page.

### Live board (replaces tv.html)
- `live.html`: fixed the "undefined%" bug (field name pct→percent), live
  clock, pulsing LIVE badge, champion spotlight card, ranks 2–10 two-column
  grid, stats strip (today/total/finished/best via new leaderboard `meta`
  block), scan-to-play QR corner, F-key fullscreen, re-renders only on change.
  Old `tv.html` removed from the server (app wipe-recreated once).

### Admin v4
- New panels: joins-by-hour, conversion funnel, where-players-quit, RT
  distribution per round, accuracy by self-rated familiarity (Q8), accuracy
  by AI-image exposure (Q2), cohort × type matrix, R2 response bias by cohort.
- **CSV download buttons** (sessions/trials/dprime) via admin-gated
  `api/export.php`.

### Ops
- DB migration applied to local + Azure (sessions/trials recreated — the 4
  test sessions on production were wiped for the NOT NULL alias schema).
- Deployed + verified: prod E2E covers signup, duplicate alias, survey
  consistency, prize contact, resume state, leaderboard meta (`e2e` scripts
  in `scripts/`).

---

## 2026-10-31 — Session 6: stacking root-caused & fixed, dead quit button, cleanup

- **THE stacking bug, finally root-caused**: jsPsych **7.3.4 core never clears
  the display between trials and the plugins append** — verified empirically
  against the *official* CDN files with `scripts/jsdom_trial_test.js`
  ("TRIAL-ONEATRIAL-TWOB" accumulation). Why it bit us hard: our CSS made the
  accumulation visible as scrolling screens. Fix: dedicated `#game-root`
  display element + `on_trial_start` that clears `#jspsych-content` — each
  trial now fully replaces the previous one (jsdom test proves it). This also
  fixes the "previous screen shows under Begin training" boundary case.
- **Dead quit button root-caused**: the quit handler referenced a `jsPsych`
  variable that no longer exists in the two-stage design → silent
  ReferenceError. Now calls the tracked current instance (`S.jp`).
- **Cleanup**: removed debug/junk files from repo AND deployed site (public
  test page, deploy/git logs, run.sh, downloaded official-build copies,
  pubcred/pubprofile, mysql_create log). App wipe-recreated once so the
  server wwwroot is pristine (only inert Azure placeholder hostingstart.html
  remains). Secrets still gitignored. Deployed + verified (bootstrap, resume
  state, images, junk URLs now 404).
- Production DB: user's abandoned test sessions purged (resume system now
  prevents this class of rows).

---

## 2026-10-31 — Session 5: UX overhaul, equal AI/real balance, resume, GitHub

### Game flow (from user's phone-test feedback)
- **Full Thai rewrite** of every string (native-level); participant gender now
  exactly 3 options (Female / Male / Non-binary).
- **One trial per screen**: `body.trial-mode` locks the viewport (100dvh
  flex-centered) during trials — no scrolling, image always in the same
  position; responsive breakpoints (768/1200px) for tablet + desktop on all
  pages.
- **Quit redesigned** as a jsPsych-native confirm trial — the interrupted trial
  is discarded (never saved, no RT contamination); fixed dead popup buttons.
- **Reload/resume system**: browser context + new `api/state.php` → "Welcome
  back, continue?" resumes at the first unanswered trial; completed players
  see "already played" + play-again. Abandoned test sessions purged from
  local + production (per user approval).
- **Live leaderboards**: `leaderboard.html` + `tv.html` now poll every 10s
  with an "updated" timestamp.

### Research design change: equal real/AI counts
- **Round 2 → 24 trials** (12 AI = 6 GAN + 6 diffusion, 12 real): session
  totals 24 AI + 24 real, exactly equal, six-cell parity intact.
  Specs (`stimulus-management`, `experiment-flow` 7–8 min) + design doc updated.
- **Capacity bug found & fixed by verify_plans**: R2=24 doubles real-image
  draw (12/session) → the 334/cell pool 503-exhausted at ~27 sessions/30-min
  window. Pool enlarged to **636/cell (3,816 + 12 practice)** → 53
  sessions/window. 334MB python-zip deployed fine (backslash, not size, was
  the original zip-deploy killer).

### Admin dashboard v3
- Joins (cohort/gender/language) now **donut charts** (pure CSS); session
  length + accuracy stay bars.
- Round & type section rebuilt with correct semantics: R1 = "% of AI faces
  spotted" (no real row by design); R2 = hit rate (gan/diff) + correct
  rejection rate (real) — with an explainer box.

### Version control
- `.gitignore` (tools, node_modules, big data dirs, **secrets**); initial
  commit (3,916 files incl. face images per user choice); **private repo
  pushed: github.com/pornpanit/ai-detective-openhouse**; README gained the
  future-maintainer guide.

---

## 2026-10-31 — Session 4: PRODUCTION DEPLOYED (Azure)

**The game is live at https://face-detective.azurewebsites.net** (Azure for
Students subscription, $0 within free tiers).

### Resources created
- `rg-face-detective` (Southeast Asia) · App Service plan F1 (free, Linux)
- Web app `face-detective` (PHP 8.4) · MySQL Flexible Server
  `face-detective-mysql` (B1ms Burstable — free 750 h/month grant;
  `require_secure_transport=OFF`, traffic stays inside Azure)
- Databases `ai_detect_research` + `ai_detect_prize` with isolated users
  (same design as local); all credentials as encrypted app settings.
  Local copies of credentials: `data/pipeline/deploy_credentials.json` +
  `scm_cred.json` (never commit/share).

### Deployment war story (root causes found & fixed)
1. **334MB zip rejected** by OneDeploy → shrunk pool to spec floor
   **2,004 images (334/cell) + 12 practice** = 176MB zip. `qa_pool.py` gained
   `--n-per-cell` + a safety abort; incident note: an intermediate run read
   reports from the old path and emptied assets — recovered from
   `data/processed`, no loss.
2. **Git deploy** filled the 1GB F1 disk (repo 340MB + extraction) → abandoned.
3. **THE actual bug**: PowerShell 5.1 `Compress-Archive` writes backslash zip
   entry separators → Kudu's Linux rsync failed on every subdirectory file
   (`wwwroot\css\game.css: Invalid argument`). Fixed by
   `scripts/make_deploy_zip.py` (python zipfile, forward slashes).
4. SCM basic auth disabled by default on new apps — enabled via
   `basicPublishingCredentialsPolicies`; az CLI redacts credentials in output
   (fetched via `az rest` + PowerShell instead).

### Verified live (production)
`/api/health.php` ok · bootstrap returns valid 12+18 plan · all 42 session
images serve · trial save + server-side correctness + score 1/1 · TV
leaderboard + admin gate (401) · test data cleaned afterwards.
QR code generated: `data/export/qr_production.png` (print + phone-scan verify
pending — task 7.2).

---

## 2026-10-31 — Session 3, part 4: required survey, dashboard charts, TV leaderboard

- **Reverted** the extra consent question added in part 3 (per user: not what
  was meant). The **existing 5-item familiarity survey is now required**
  (all selects `required`, hint text updated; spec + design doc amended —
  answers NULL only on abandonment). `consent_extra` column/case removed
  everywhere.
- **Admin dashboard v2** (`admin.php`): CSS bar charts — sessions by
  generation cohort / participant gender / language, session-length
  distribution (bucketed, mean + median), accuracy by cohort, accuracy by
  round×type. Added an inline explainer for "round & image type"
  (R1 = pick-the-AI pair, R2 = yes/no single; real = FFHQ, gan = StyleGAN2,
  diffusion = SD1.5). Auto-refreshes every 60s.
- **TV leaderboard** (`tv.html`): big-screen dark theme with medals for top 3,
  bilingual title, auto-refresh 30s, designed for the booth TV. Linked from
  `leaderboard.html` ("TV mode").

---

## 2026-10-31 — Session 3, part 3: trial positioning, consent question, admin dashboard

- **Fixed trial scrolling**: every trial now scrolls to top on start
  (`on_trial_start` on both jsPsych instances) and image sizes tightened
  (single 66vw/310px max, pair 42vw/200px max) so each trial renders at the
  same screen position without residual scroll.
- **Required question after consent = yes**: new conditional screen
  (required text answer, TH/EN — edit keys `extra_q_h` / `extra_q_label` /
  `extra_q_ph` in `strings.js`). Stored in new `sessions.consent_extra`
  column (schema.sql + ALTER applied); saved via finalize action
  `consent_extra`, rejected unless consent=1. Skipped entirely on quit path.
- **Admin dashboard** (`public/admin.php`, was a design non-goal — added on
  request): password-gated (config `admin_pw`, default `adminlocal`,
  override with `ADMIN_PW` env in production). Read-only: session/consent/
  completion counters, per-cohort accuracy + RT (consented only), per
  round×type accuracy, 20 most recent sessions. Prize DB never exposed.

---

## 2026-10-31 — Session 3, part 2: 2AFC rendering fix

- **Investigation 1 showed "?" instead of images and path-text buttons**: dropped
  the `image-button-response` plugin entirely (its `%src%` templating +
  canvas/DOM mixing misbehaved on phones). Both pair trials (practice +
  Investigation 1) now use `html-button-response` with a custom `button_html`
  function embedding the real image URL — all trials are DOM-rendered now,
  which also fixes **Investigation 2 screens stacking on top of each other**
  (previous trials not being cleared).
- 2AFC layout: flex-centered side-by-side pair — both faces exactly
  equidistant from the middle (`#jspsych-html-button-response-stripe` +
  `button.pair-btn` in `game.css`).

---

## 2026-10-31 — Session 3: phone-testing fixes, stimulus QA v2, cleanup

### Fixed (found during first real phone test)
- **White screen on phone**: `public\lib\plugin-*.js` had been copied from npm
  `dist/index.js` (CommonJS builds — define no browser globals). Replaced with
  `dist/index.browser.js` builds. jsPsych core was already correct.
- **Stuck "Continue" on profile page**: session bootstrap ran inside the
  demographics form's async finish handler; jsPsych 7.3.4 didn't await it, so
  the next stage crashed silently. Restructured: form only collects values →
  visible "Preparing case files…" screen does the bootstrap with a Retry
  button and visible TH/EN errors (`experiment.js`, new strings in `strings.js`).

### Stimulus QA v2 (user report: multi-face / badly framed images in pool)
- New `scripts/qa_pool.py`: framing QA on every processed image — exactly one
  face (YuNet ≥0.60), face area 25–90% of frame, center offset ≤15%.
- **Incident**: first QA run used gender_conf ≥0.80 — the gender model's
  softmax rarely exceeds that (2015-era, uncalibrated), so ALL 4,284 images
  were rejected and the assets folder was wiped. Recovered fully (all
  intermediates intact) and rewrote as a full rebuild; gender filter stays at
  the original labeling cut (0.70), no second filter.
- Framing QA pass rates exposed a real SD1.5 bottleneck (~15–31% pass) →
  processed the remaining 7,500 SD faces (`candidates_sd15_extra*`, report
  `processed_report_extra.csv`).
- **Pool rebuilt: 3,816 images — 636/cell, GAN ψ 318+318 per gender, 12
  practice.** Old 4,284-pool manifest kept as
  `data/pipeline/pool_manifest_v1_4284.csv`. DB `images` table reset (re-ingests
  automatically).
- `scripts/contact_sheet.py` → `data/export/contact_sheet.html` (lazy-loading
  grid of the whole pool for eyeball review).

### Pipeline made re-runnable for future datasets
- `sample_candidates.py` parameterized: `--counts`, `--exclude`, `--sources`
  (JSON source map). See README pipeline table for the full recipe.

### Cleanup & docs
- Deleted stale draft files: `public/api/save_data.php`, `public/images/`.
- Reorganized `data/`: `pipeline/` (manifests+reports), `logs/` (all run logs
  + QA report), `models/`, `export/`, `processed/`.
- Added `README.md` (folder map + run commands + pipeline guide) and this
  `CHANGELOG.md`.

---

## 2026-10-30 — Session 2: full build (backend, frontend, verification)

- Portable stack installed into `tools/`: PHP 8.5.12 NTS (checksum-verified),
  MariaDB 11.4.4; `config/schema.sql` — research DB (images/sessions/trials,
  UNIQUE(session,round,trial_index)) + prize DB, separate credentials
  (cross-DB reads verified denied).
- Pipeline v1: sampled 7,500 candidates → auto gender-labeled (YuNet +
  Levi-Hassner net, conf ≥0.70; 5,997 kept) → processed 768×768 JPEG 80–150KB
  (all in band, 0 dup/corrupt) → six-cell pool 4,272 @712/cell + 12 practice
  (373MB). *(Superseded 10-31 by QA v2.)*
- API: session bootstrap (six-cell sampling, same-gender 2AFC pairing,
  randomized sides, 30-min `last_used_at` window), idempotent trial save
  (server-side correctness), finalize (consent/survey/finish/quit/alias with
  profanity filter), score, leaderboard, contact, health.
- Frontend rewrite: TH/EN strings dictionary (66 keys), landing→demographics
  →practice→preload→12×2AFC→18×yes/no→score→alias→consent→5-item survey
  →debrief; quit control with consent capture; per-trial AJAX save with
  retry + localStorage outbox; detective theme.
- Verification passed: 50-session plan balance (same-gender 50/50, exact
  allocations), zero overlap within 30-min window + expiry re-eligibility,
  export dry run (consent filter, quitters included, practice excluded),
  perfect-play score 30/30 on leaderboard.
- OpenSpec `add-detection-experiment`: tasks 1.x–5.x + 6.4–6.6 completed
  (27/33). Local DB cleaned to pristine state.

---

## 2026-10-29 — Session 1: design + specs + pipeline v1 plan

- `design_v01_2026-10-29.md`: research design locked — mixed design (image
  type within × generation between), d′ + RT, post-game consent, quit-with-
  consent, no feedback/no timeout, accuracy-only score, TH/EN, ~6–7 min.
- OpenSpec initialized; change `add-detection-experiment` (proposal, 4 spec
  deltas, design D1–D13, tasks) — validated strict.
- Dataset verified: FFHQ 70K real / SD1.5 faces 10K / StyleGAN2 40K (ψ0.5+ψ1).
  Locked: GAN = ψ mix 50/50; six-cell = source × gender; same-gender pairing;
  trial counts 12 + 18; automated gender labeling; curated pool (2–5K,
  80–150KB); 30-min no-reuse window; Azure F1 + MySQL Flexible free tier;
  detective theme as pure strings layer.
