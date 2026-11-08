# AI Detective — Complete System Report

**A research game that measures how well humans can tell AI-generated faces from real ones.**
One document that explains the whole system: the game, the research design, the architecture,
the databases, and how to run it. No other file required.

Written for everyone — early sections need no technical background; technical sections are marked ⚙️.

---

## 1. The Research

### Research questions

1. **Can ordinary people still tell the difference** between AI-generated faces and real photographs?
2. **Does it depend on your generation?** (Gen Z, who grew up with digital images, vs Millennials vs Gen X)
3. **Are some AI models harder to detect than others?** (GAN vs diffusion; 9 models tested)
4. **Does knowing about AI tools help you spot fakes?** (8-item familiarity survey)
5. **Do people take longer to judge AI faces than real ones?** (response time per trial)
6. **Are people biased** — do they over-call "AI" or over-call "real"? (signal-detection criterion)

### Design

- **Mixed design**: image type (real / GAN / diffusion) *within* every player × generation (Gen X / Millennial / Gen Z) *between* players (quasi-experimental, derived from birth year 1965–2012)
- **Primary measure**: accuracy, analyzed with **signal detection theory** — d′ sensitivity *and* criterion bias
- **Secondary measure**: response time (face appears → button tap, in ms)
- **Stimulus balance**: six-cell design (source × face gender); every 2AFC pair is same-gender so gender can't be a detection cue
- **Analysis plan**: per-player d′ + criterion, mean RT per condition; mixed-effects models `accuracy ~ image type × generation + device covariate` (same for RT); age as continuous covariate fallback; careless-session filter; conclusions scoped to face detection only

### How the game protects the science

- **Correctness is computed on the server** — the phone never knows if an answer was right during play (no cheating, no accidental hints)
- **No per-trial feedback** — players can't learn and change strategy mid-game
- **No time limit** — natural response times, no speed pressure (no speed-based scoring either)
- **RT purity rule** — no animation runs inside the response window; all effects fire only after the tap
- **Dropout-proof** — every answer is saved to the database the moment it's given; a player who quits at trial 30 still contributes 29 usable data rows
- **Resume-safe** — refresh mid-game resumes at the exact unfinished trial; nothing is skipped or double-counted
- **Same task for everyone** — same number of real vs AI faces, same gender balance; only the specific images differ (server-generated plan)

## 2. The Game (player experience)

**Setting**: a university openhouse. Visitors scan a QR code on a poster → the game opens in their phone's browser. No app, no account. Thai or English. ~7–8 minutes.

**Story**: you are a new recruit at the *Digital Investigation Unit* (DIU) examining suspicious photographs from an anonymous source.

### Full flow, screen by screen

| # | Screen | What happens |
|---|---|---|
| 1 | Language | "Select language" — English / ไทย |
| 2 | Welcome | Detective art, title, story intro, "Are you ready, Detective?" → START MISSION |
| 3 | Mission Briefing | Two how-to diagrams + Detective Points scoring rules |
| 4 | Registration | Birth year (1965–2012, Thai years shown in TH mode) · gender (**Female / Male / LGBTQ+ / Prefer not to say (ไม่ระบุ)**) · detective codename (3–16 chars, letters/digits/spaces/Thai OK) with **live availability check** (case-insensitive, green ✓ / red TAKEN) |
| 5 | Loading | "GATHERING CASE FILES…" — preloads all face images with a progress bar |
| 6 | Training | 2 practice trials (1 pair + 1 single), no feedback |
| 7 | Case File 001 — Evidence Comparison | 12 trials: **two faces side by side — tap the AI one**. Header shows case tag, DP chip, "EVIDENCE n / 12" + progress bar. Tap → gold ✓ CHECKED stamp + paper slide-out |
| 8 | Investigation 01 Completed | Green ✓ banner, per-case DP subtotal (counted up live), gold callout announcing Case File 002, confetti |
| 9 | Case File 002 — Individual Evidence Analysis | 24 trials: **one face — AI-GENERATED (red) or REAL (green)?** Giant slam-stamp overlay after each tap |
| 10 | Case Closed | CLOSED-stamped folder, achievement banner, Case 002 DP subtotal |
| 11 | Consent | "May we use your anonymous answers for research?" — YES/NO. NO = survey skipped, game continues identically |
| 12 | Background Check (survey) | Up to 8 tappable questions about AI familiarity (details in §7) |
| 13 | Final Investigation Report | Accuracy %, DP count-up, rank + stars, play time, highest streak, achievement badges, save/share as Instagram-Story image (1080×1920), QR |
| 14 | Leaderboard | Auto-redirect; top-3 podium + table; your row highlighted |

**Other flows**: mid-game refresh → "WELCOME BACK, DETECTIVE" resume screen (continue or start over) · revisit after finishing → "CASE CLOSED" screen with re-viewable report · persistent QUIT button during trials (confirm → saved answers kept, session marked incomplete) · milestone/streak toasts between trials · LINE-browser hint · music/SFX toggles (hidden during trials).

### Scoring — Detective Points (DP)

All bonuses are computed **server-side** (`api/score.php` streak engine v4 —
the client never sees correctness):

| Event | DP | Max |
|---|---|---|
| Each correct answer (×36) | +100 | 3,600 |
| Every 3 consecutive correct | +50 | 500 |
| Each additional consecutive correct | +5 | 170 |
| Perfect case (no miss in one investigation) | +100 each | 200 |
| Complete an investigation (×2) | +200 | 400 |
| Complete the entire mission | +130 | 130 |
| **Maximum** | | **5,000 DP** |

- **Ranks**: Rookie → Junior → Senior → Expert → **Master AI Detective**
- **Achievements**: First Case, Second Case, Case Closed, Sharp Eyes (85%+ accuracy), Perfect Investigation (100%)
- **Prize**: score **3,700+ DP** → collect a prize at the booth (manual handout; no contact data collected)
- **Leaderboard tie-break**: highest streak, then earliest case-closed time

### The numbers

| Metric | Value |
|---|---|
| Image pool | 112,226 images (112,186 pool + 40 practice), 9 models |
| Real faces | FFHQ — 53,434 |
| GAN | StyleGAN 1 / 2 / 3 — ~17.4–17.7K each |
| Diffusion | SD 1.5 / 2 / 3 / XL / FLUX — ~926–1,440 each |
| Trials per session | 36 (12 pair + 24 single) + 2 practice |
| Session duration | ~7–8 min typical |
| Languages | Thai + English |
| Hosting cost | $0 (single lab PC) |

## 3. Architecture ⚙️

### The whole system, one PC

```
Players' phones ──▶ Cloudflare quick tunnel / ngrok ──▶ nginx :80 ──▶ prod-public/
                                                                    (locked, deploy-only)
Booth TV ─────────▶ /live.html (auto-refreshing live board)

Developers ──────▶ edit dev-public/ ──▶ test :8090 ──▶ ./deploy.sh all ──▶ prod + git
```

### The three-folder staging flow (v3)

| Folder | Role | Serves | Database | Protection |
|---|---|---|---|---|
| `face-detection/dev-public/` | ✏️ **the only edit zone** | nginx :8090 | `facedetect_dev` (test junk OK) | — free to change |
| `face-detection/prod-public/` | 🚀 **live production** | nginx :80 (+ tunnels) | `facedetect` (real data) | root-owned, read-only — only deploy.sh (sudo) can write |
| `face-detection/ai-detective-openhouse/` | 📤 git source of record | nothing (not served) | repo-level config | deploy.sh syncs it automatically |

**Deploy workflow** (the *only* way production changes):

```bash
# 1. edit files in dev-public/   2. test at http://localhost:8090
cd ai-detective-openhouse
./deploy.sh all                 # or: ./deploy.sh experiment.js (one file) · --dry-run all (preview)
# 3. verify http://localhost + /api/version.json
git add -A && git commit -m "Deploy: ..." && git push
```

deploy.sh never copies: `config/` (per-site DB credentials), `assets/faces` (symlink to the shared pool in the repo), `api/version.json` (deploy marker it writes itself). It re-locks production after every deploy.

### Stack

| Layer | Technology |
|---|---|
| Frontend | jsPsych 7 (trial engine, validated RT) + vanilla JS, ~1,400 lines of game logic |
| Backend | PHP 8.5 (php-fpm) — one JSON endpoint per concern, correctness computed server-side from the stored plan |
| Database | PostgreSQL 18 — `facedetect` (prod) + `facedetect_dev` (dev), user `facedetect`, timezone Asia/Bangkok |
| Web server | nginx — `:80` → prod-public, `:8090` → dev-public; `/config/` returns 403 on both |
| Public access | outbound-only tunnels (below) — no inbound firewall ports from the internet |
| Assets | fonts (Detective Manero, Kanit, Determination), WebAudio music/SFX (zero audio files except one), faces symlink |

### Public URLs (tunnels)

| Tunnel | Points to | URL behaviour |
|---|---|---|
| Cloudflare quick (`cloudflared-quick`) | prod :80 | random URL, **changes on every PC restart** — event primary (free, unlimited bandwidth) |
| ngrok static (`ngrok-static`) | prod :80 | `wildlife-moisten-economic.ngrok-free.dev` — **never changes** (free: 1 GB/month) |
| Cloudflare dev (`cloudflared-dev`) | dev :8090 | random URL for phone testing of the dev site |

All URLs at a glance: `bash /home/lab/face-detection/event_url.sh`. QR codes: `python3 make_qr.py` regenerates all four (printed primary + backup + the on-screen QRs in both sites) — run it after every restart before the event.

### Boot & resilience

All services auto-start: nginx, php8.5-fpm, PostgreSQL, all three tunnels. Nightly database backups at 02:30 (both DBs, 14 days kept, `/face-detection/backups/`). Ubuntu does not auto-reboot (protects tunnel URLs).

## 4. Database ⚙️

Two databases with identical schema, fully isolated:

- **`facedetect`** — production research data
- **`facedetect_dev`** — everything played on :8090 / the dev tunnel; never mixes with real data

### Table `sessions` — one row per playthrough

| Column | Type | Meaning |
|---|---|---|
| `session_id` | CHAR(24) PK | random ID created at signup |
| `lang` | TEXT CHECK (th/en) | chosen language |
| `birth_year` | SMALLINT | 1965–2012 |
| `cohort` | TEXT CHECK (genx/millennial/genz/other) | derived server-side from birth year |
| `gender` | VARCHAR(16) | `Female` / `Male` / `LGBTQ+` / `Undisclosed` |
| `device` | VARCHAR(250) | user-agent snippet |
| `screen` | VARCHAR(40) | reported screen size |
| `plan` | TEXT (JSON) | the server-generated trial plan for this session |
| `alias` | VARCHAR(24) | detective codename — **UNIQUE case-insensitive** (`uq_alias` index on `lower(alias)`) |
| `familiarity_1..8` | SMALLINT NULL | survey answers (see §7); NULL = not asked/skipped |
| `consent` | SMALLINT NULL | 1 = research use OK, 0 = declined |
| `completed` | SMALLINT (0/1) | finished both investigations |
| `is_test` | SMALLINT (0/1) | 🧪 admin flag — hidden from leaderboard/LIVE/exports |
| `repeat_tag` | VARCHAR(64) | browser fingerprint tag; replays allowed, tagged for filtering (`is_replay` in exports) |
| `viewport_start` / `viewport_end` | TEXT | viewport + DPR at start/end |
| `device_type` | TEXT CHECK (phone/tablet/computer/'') | classified from UA + touch + screen |
| `created_at` / `finished_at` | TIMESTAMP | session start / finish |

### Table `trials` — one row per answer (the research data)

| Column | Type | Meaning |
|---|---|---|
| `id` | BIGINT identity PK | row ID |
| `session_id` | CHAR(24) FK → sessions | owning session |
| `round` | TEXT | `practice` / `1` / `2` |
| `trial_index` | INTEGER | 1–12 (round 1) or 1–24 (round 2) |
| `image_id` | VARCHAR(64) | the face shown (round 2) or chosen as AI (round 1) |
| `pair_image_id` | VARCHAR(64) NULL | the other face in round-1 pairs |
| `image_type` | TEXT | real / GAN / diffusion |
| `model` | TEXT | generator (ffhq, sg1–3, sd15, sd2, sd3, sdxl, flux) |
| `response` | SMALLINT | what the player tapped |
| `correct` | SMALLINT | **computed server-side** from the stored plan |
| `rt_ms` | INTEGER | response time in milliseconds |
| `created_at` | TIMESTAMP | when saved |

Constraint `uq_trial UNIQUE (session_id, round, trial_index)` makes saving **idempotent** — a network retry overwrites instead of duplicating.

### Table `images` — the stimulus pool

| Column | Type | Meaning |
|---|---|---|
| `image_id` | VARCHAR(64) PK | stable ID |
| `file` | VARCHAR(160) | path under `assets/faces/` |
| `source` | TEXT | real / gan / diffusion |
| `model` | TEXT | ffhq / sg1 / sg2 / sg3 / sd15 / sd21 / sd3 / sdxl / flux |
| `psi` | VARCHAR(4) | StyleGAN truncation ψ (documented sub-factor) |
| `gender` | TEXT | classifier-labelled face gender |
| `gender_conf` | NUMERIC(4,3) | classifier confidence; low-confidence dropped |
| `phash` | CHAR(16) | perceptual hash (dedup) |
| `role` | TEXT | `pool` (112,186) / `practice` (40) |
| `last_used_at` | TIMESTAMP | drives the ~30-min no-reuse window |
| `age_est` | SMALLINT | estimated age, bucket midpoint (schema v3) |
| `pose_yaw` | REAL | head pose −1…+1, 0 = frontal (schema v3) |
| `pose_roll` | REAL | eye-line roll, degrees (schema v3) |
| `emotion` | VARCHAR(16) | dominant expression class (schema v3) |
| `emotion_conf` | REAL | expression confidence 0–1 (schema v3) |

The five v3 attribute columns are **CNN estimates** (YuNet pose, Levi–Hassner age, EmotionFERPlus), filled offline by `scripts/estimate_attributes.py` for the faces shown during the event — approximate covariates for analysis, not ground truth; NULL = not estimated. See `config/schema.v2.pg.sql` (idempotent ALTERs) and `docs/DATASET_REPORT.md`.

### Plan generation (server-side, per session)

24 real + 24 AI, gender-balanced, same-gender 2AFC pairs, GAN models cycling (one per model per round), diffusion models cycling (3 of 5 per round, no repeat within a player). First ~85 players get 100% fresh faces.

## 5. API endpoints ⚙️ (`public/api/`)

| Endpoint | Method | Purpose |
|---|---|---|
| `session.php` | POST | create session → returns trial plan; errors: `alias_taken` → rename screen |
| `trial.php` | POST | save one trial (idempotent upsert) → returns streak state |
| `score.php` | GET | per-round score breakdown (correct, streak bonus) |
| `state.php` | GET | resume state: which trials already saved, completed flag |
| `check-alias.php` | GET | codename availability (case-insensitive) |
| `finalize.php` | POST | record consent / survey answers / finish |
| `leaderboard.php` | GET | ranked board + meta (today/total/completed/top score); excludes 🧪 test sessions |
| `export.php` | GET | admin-gated CSV: `sessions` / `trials` / `dprime` |
| `health.php` | GET | `{"ok":true}` — uptime monitoring |
| `version.php` + `api/version.json` | GET | code version + deploy timestamp |

## 6. Researcher tools ⚙️

**Admin dashboard** (`/admin.php`, password-gated, auto-refresh 60 s, red ⚠️ DEV DATABASE badge on :8090):

- KPIs: sessions, completions, accuracy, 🏆 prize-eligible count (3,700+ DP)
- Who joined: cohort / gender / language / device pies, joins-by-hour, where players quit
- Investigation 1 & 2 analysis: accuracy by pair type and cohort, hit rate vs correct rejection, response tendency (% answering AI), RT distributions, mean RT by model
- Learning/fatigue curve (accuracy across trial position)
- Survey results; sessions table with 🧪 test-flag management
- CSV exports (sessions / trials / dprime) for R or SPSS

**Prizes**: no contact data is collected anywhere — the prize-contacts database was removed (2026-11-06); prizes are handed manually at the booth to anyone showing a 3,700+ DP report.

## 7. The survey (after consent)

Shown only to players who consented (non-consenting players skip it and lose nothing). One question per screen, tappable buttons, "Question n / 8" progress. Saved to `familiarity_1..8`.

| # | Question | Options | Asked when |
|---|---|---|---|
| 1 | Ever encountered a suspected/labeled AI image on social media? | Yes / No | always |
| 2 | How often do you encounter such images? | 5 frequency | only if Q1 = Yes |
| 3 | Ever used generative-AI tools to create images? | Yes / No | always |
| 4 | How often do you use them? | 5 frequency | only if Q3 = Yes |
| 5 | Is your work/study related to AI? | Yes / No | always |
| 6 | Ever used generative-AI tools for work/study images? | Yes / No | always |
| 7 | How often for work/study? | 5 frequency | only if Q6 = Yes |
| 8 | How familiar are you with AI? | 1 (not at all) – 5 (extremely) | always, last |

Encoding: yes/no = 1/0 · frequency = 0–4 · self-rating = 1–5. Matches the original design (4 yes/no + 3 conditional follow-ups + 1 rating), with one sanctioned change: consent-gated instead of shown to everyone.

## 8. Privacy

- No names, emails, student IDs, or any identifying data — the codename is a self-chosen label
- Everything is stored anonymously in one local database on the lab PC
- Consent is asked *after* playing; declining skips only the survey — the game is identical either way
- Consenting quitters' data is still usable (saved trials kept)
- Prize contacts are never collected (system removed 2026-11-06)
- 🧪 Test sessions can be flagged hidden from every public surface and export

## 9. Running & operating ⚙️

```bash
curl http://127.0.0.1/api/health.php        # prod healthy? {"ok":true}
curl http://127.0.0.1:8090/api/health.php   # dev healthy?
curl http://127.0.0.1/api/version.json      # which commit + when deployed
python3 scripts/e2e_session7.py             # 14-check end-to-end test (creates+deletes its own data)
bash ../event_url.sh                        # all current public URLs
./deploy.sh all                             # dev → production (see §3)
python3 ../make_qr.py                       # regenerate all QR codes after any restart
```

Event-day essentials: run `make_qr.py` the same morning (quick-tunnel URL changed overnight) → print the primary QR big → admin → "🧪 hide test sessions" → keep the PC on.

## 10. Future directions

- Analyze whether facial expressions affect detection accuracy
- Compare AI model generations (are newer models harder to spot?)
- Expand to other image types (landscapes, objects, animals)
- Test whether gamification affects data quality vs a traditional lab experiment

---

*Built in 26 development sessions over 8 days (Oct 29 – Nov 6, 2026), including a same-day migration from Azure to a single local PC (Nov 3) and the staging-flow + prize-removal hardening (Nov 6). Exact history: CHANGELOG.md · formal requirements: SPEC.md*
