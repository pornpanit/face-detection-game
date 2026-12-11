# 🕵️ AI Detective — Digital Investigation Unit

**A bilingual (TH/EN) detective game that measures how well humans distinguish
AI-generated faces from real ones — across generations — while feeling like a
real investigation.** Built for a university openhouse: visitors scan a QR code,
play a ~7–8 minute case on their own phones, and every answer becomes research
data (accuracy, response time, device, AI familiarity) for a study on
AI-image detection.

- 🚀 **Hosted** on a lab PC — nginx → PHP 8.5-FPM → PostgreSQL 18, exposed to
  players' phones via outbound-only tunnels (ngrok static + Cloudflare quick
  tunnel). During the open house it was reachable at
  `https://wildlife-moisten-economic.ngrok-free.dev`
- 🏆 **Player leaderboard**: `/leaderboard.html` (all ranks, your row highlighted)
- 📺 **Booth board**: `/live.html` (top-5 + game preview + QR + prize banner,
  fully responsive for TV/notebook/phone, with music)
- 🔐 **Researcher dashboard**: `/admin.php` (analytics + prize-eligible KPI, AJAX sessions)

---

## Screenshots

| Welcome | Mission briefing | Case 001 — pair trial | Case 002 — single trial |
|---|---|---|---|
| ![Welcome screen](docs/screenshots/02-welcome.png) | ![Mission briefing](docs/screenshots/03-briefing.png) | ![Case 001 pair trial: tap the AI face](docs/screenshots/10-round1-pair-trial.png) | ![Case 002 single trial: AI or real?](docs/screenshots/14-round2-single-trial.png) |

| Final report | Leaderboard |
|---|---|
| ![Final investigation report](docs/screenshots/20-final-report.png) | ![Leaderboard](docs/screenshots/21-leaderboard-mobile.png) |

---

## Architecture

![System architecture — clients, outbound-only tunnels, and the single-PC stack](docs/img/architecture.png)

One lab PC serves everything: nginx → PHP 8.5-FPM → PostgreSQL 18, exposed to
players' phones via outbound-only tunnels (no open firewall ports).

---

## Player experience

1. Scan QR → language → **Welcome** (mysterious music starts) → **Mission Briefing**
   (how each investigation works + how Detective Points are earned)
2. Sign up: birth year (**1965–2012**, Gen X–Z only), gender, player name
   (unique — button locks until the name is confirmed available ✓)
3. 2-trial training (no feedback)
4. **Case File 001 — Evidence Comparison**: 12 × two same-gender faces, tap the AI one
   (✓ CHECKED stamp + paper-slide, step indicator, evidence progress bar,
   streak celebration every 3 in a row)
5. Green ✓ completion banner → **Case File 002 — Individual Evidence Analysis**:
   24 × single face — AI or Real? (streak milestone every 3 in a row
   (3, 6, 9, 12, 15, 18); +100 bonus for a perfect case)
6. **Case Closed** → consent → 8-question survey (tappable buttons, consented only) →
   **Final Investigation Report**: accuracy %, Detective Points
   (with breakdown), play time (gameplay only, excludes survey), rank, streak
   stats, achievements, save/share as **Instagram Story image (1080×1920)** → leaderboard
7. Quit anytime → consent → thank-you → leaderboard. Reload-safe resume; replays
   allowed (flagged `is_replay` for research).

**Detective Points (max 5,000)** — all computed **server-side** (`api/score.php`,
the client never sees correctness):

| Action | Points | Max |
|---|---|---|
| Correct answer (×36) | +100 | 3,600 |
| Every 3 consecutive correct | +50 | 500 |
| Each additional consecutive correct | +5 | 170 |
| Perfect case (12/12 or 24/24) | +100 each | 200 |
| Complete an investigation (×2) | +200 | 400 |
| Complete the mission | +130 | 130 |

Music plays throughout (gapless WebAudio, ducks during trials); separate 🎵 music
and 🔊 SFX toggles. Step indicator (● CASE 001 ──── ○ CASE 002) on every trial screen.

## What the researcher gets

- **Per trial**: response, correctness (**computed server-side** — the client
  never sees it), RT, generator model. Per player: cohort (Gen X/Millennial/Gen Z),
  device type, viewports, 8-item AI-familiarity survey, consent, replay flag.
- **Balanced stimuli**: every session draws model-stratified pairs/singles from
  the 112,226-image pool (9 models), gender-balanced, 30-min no-reuse window.
  **Prize threshold: 3,700+ DP** (shown on the booth's live board; prizes were
  handed out manually at the event — no contact data ever collected).
- **Dashboard analytics**: per-investigation accuracy (pair-type resolved for
  2AFC), row-normalized confusion matrix, RT histograms (median/p90), response
  tendency, accuracy/RT by generator model, accuracy across trial position,
  survey counts, paginated session table with AJAX hide/show.
- **Privacy by architecture**: one anonymous research DB — no accounts, no
  contact details, no identifying data; consent is asked after playing and
  declining changes nothing about the game.

## Folder map

| Folder | What it is |
|---|---|
| `public/` | Game (`experiment.js`, `strings.js`, `css/`), API (`api/`, PHP), admin, leaderboard, LIVE board, assets (faces/fonts/music/gfx) |
| `scripts/` | Stimulus pipeline (`build_event_pool.py` + QA/label tools) + `e2e_session7.py` (14-check e2e) |
| `data/pool_reference/` | 19,143-image balanced reference pool (Reference Pool v1.0, seed 2026) + `pool.csv` index |
| `config/` | `schema.pg.sql` + `schema.v2.pg.sql` (research schema: base + v3 attribute + v4 position columns) |
| `docs/` | `DATABASE_SCHEMA.md`, `DATASET_REPORT.md` (pool sources, admission criteria, version history) |
| Root | `SPEC.md` (formal spec), `REPORT.md` (narrative), `CHANGELOG.md` (exact timestamps), `README.md` (this file), `deploy.sh` |

## Current status

- **Open house completed** (7–9 Nov 2026): 247 playthroughs started · 232 completed
  (94%) · 222 research-consented · **7,992 scored trials**
- **Collection totals** (2026-12-04 export): 415 playthroughs · 389 completed (94%)
  · 369 research-consented · **15,076 trials** (14,256 scored)
- **Live system**: stable, 14/14 e2e checks, production DB clean
- **Staging flow v3**: edit `../dev-public` → test `:8090` → `./deploy.sh all` → prod (`../prod-public`, root-locked) — production only changes via deploy
- **Pool**: 112,226 images / 9 models (ffhq 53,434 · sg1/sg2/3 ~17.4–17.7K each · diffusion 926–1,440 each; every all-criteria passer, no quotas) · **open house served from pool v4.1 (22,751, finalized 2026-11-06)** · reference pool: 19,143 images — Reference Pool v1.0 ([data/pool_reference/](data/pool_reference/))
- **Scoring**: max 5,000 DP · prize threshold 3,700 DP (manual at booth) · replays allowed (repeat-tagged, `is_replay` in exports)

## Running it

The stack is a single lab PC: nginx → PHP 8.5-FPM → PostgreSQL 18
(research DB `facedetect` + isolated dev clone `facedetect_dev`).

```bash
curl http://127.0.0.1/api/health.php        # {"ok":true}
python3 scripts/e2e_session7.py             # 14-check end-to-end (creates+deletes own data)
# research CSVs (admin-gated): api/export.php?type=sessions|trials|dprime
```

**Secrets never live here** — DB credentials and the admin password stay on the
lab PC (`secrets/` + php-fpm pool env).

Media sources (original music/fonts/images) archived at
`/home/lab/face-detection/backups/media-sources/`.

## Dataset

Where the face pool comes from (PreSocial sources: FFHQ real + StyleGAN 1/2/3 +
SD 1.5/2/3/XL + FLUX.1), the admission criteria (QA v3 framing gates), the
session draw rules, and the full v1→v5.1 pool history:
**[docs/DATASET_REPORT.md](docs/DATASET_REPORT.md)**

A **19,143-image balanced reference pool** (Reference Pool v1.0 — real = AI,
GAN = diffusion, models equal within type, seed 2026) with its clean `pool.csv`
index: **[data/pool_reference/](data/pool_reference/)** — composition, criteria,
and provenance in [docs/DATASET_REPORT.md](docs/DATASET_REPORT.md)

## License

Code: **Apache-2.0** — see [LICENSE](LICENSE).
Third-party assets keep their own licenses/credits — music credits are in
`public/assets/music/MUSIC_CREDITS.txt`; original font/music/image sources are
archived on the lab PC (`backups/media-sources/`).
