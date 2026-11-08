# 🕵️ AI Detective — Digital Investigation Unit

**A bilingual (TH/EN) detective game that measures how well humans distinguish
AI-generated faces from real ones — across generations — while feeling like a
real investigation.** Built for a university openhouse: visitors scan a QR code,
play a ~7–8 minute case on their own phones, and every answer becomes research
data (accuracy, response time, device, AI familiarity) for a study on
AI-image detection.

- 🚀 **Play**: ngrok static domain `https://wildlife-moisten-economic.ngrok-free.dev`
  (or the current Cloudflare quick tunnel — run `/home/lab/face-detection/event_url.sh`)
- 🏆 **Player leaderboard**: `/leaderboard.html` (all ranks, your row highlighted)
- 📺 **Booth board**: `/live.html` (top-5 + game preview + QR + prize panel,
  fully responsive for TV/notebook/phone, with music)
- 🔐 **Researcher dashboard**: `/admin.php` (analytics + prize register, AJAX sessions)
- 🗄️ **Host**: lab PC — nginx → PHP 8.5-FPM → PostgreSQL 18, exposed via
  outbound-only tunnels. See `docs/RUNBOOK.md`.

---

## Player experience

1. Scan QR → language → **Welcome** (mysterious music starts) → **Mission Briefing**
   (how each investigation works + how Detective Points are earned)
2. Sign up: birth year (**1965–2012**, Gen X–Z only), gender, player name
   (unique — button locks until the name is confirmed available ✓)
3. 2-trial training (no feedback)
4. **Case File 001 — Evidence Comparison**: 12 × two same-gender faces, tap the AI one
   (✓ CHECKED stamp + paper-slide, step indicator, evidence progress bar,
   streak celebrations at 3 and 5 in a row)
5. Green ✓ completion banner → **Case File 002 — Individual Evidence Analysis**:
   24 × single face — AI or Real? (streak milestones at 3, 5, 7, 11, 15, 21;
   +100 bonus for a perfect 24/24)
6. **Case Closed** → consent → 8-question survey (tappable buttons, consented only) →
   prize draw offer → **Final Investigation Report**: accuracy %, Detective Points
   (with breakdown), play time (gameplay only, excludes survey), rank, streak
   stats, achievements, save/share as **Instagram Story image (1080×1920)** → leaderboard
7. Quit anytime → consent → thank-you → leaderboard. Reload-safe resume; replays
   allowed (flagged `is_replay` for research).

**Detective Points (max 4,980)**:
- Correct answer: +100
- Consecutive correct: +10 each
- Streak milestone (Case 001): +30 at 3 and 5
- Streak milestone (Case 002): +30 at 3, 5, 7, 11, 15, and 21
- Perfect 24/24 in Case 002: +100
- Complete an investigation: +200 each
- Complete the mission: +300

Music plays throughout (gapless WebAudio, ducks during trials); separate 🎵 music
and 🔊 SFX toggles. Step indicator (● CASE 001 ──── ○ CASE 002) on every trial screen.

## What the researcher gets

- **Per trial**: response, correctness (**computed server-side** — the client
  never sees it), RT, generator model. Per player: cohort (Gen X/Millennial/Gen Z),
  device type, viewports, 8-item AI-familiarity survey, consent, replay flag.
- **Balanced stimuli**: every session draws model-stratified pairs/singles from
  the 112,226-image pool (9 models), gender-balanced, 30-min no-reuse window.
  **Prize threshold: 3,700+ DP** (shown on live board + final report).
- **Dashboard analytics**: per-investigation accuracy (pair-type resolved for
  2AFC), row-normalized confusion matrix, RT histograms (median/p90), response
  tendency, accuracy/RT by generator model, accuracy across trial position,
  survey counts, paginated session table with AJAX hide/show.
- **Privacy by architecture**: research DB (anonymous) + prize DB (contacts)
  are separate databases with separate credentials — never joinable.

## Folder map

| Folder | What it is |
|---|---|
| `public/` | Game (`experiment.js`, `strings.js`, `css/`), API (`api/`, PHP), admin, leaderboard, LIVE board, assets (faces/fonts/music/gfx) |
| `scripts/` | Stimulus pipeline (`build_event_pool.py` + QA/label tools) + `e2e_session7.py` |
| `config/` | `schema.pg.sql` + `schema.v2.pg.sql` (research) · `schema.pg-prize.sql` (obsolete — prize system removed) |
| `docs/` | `RUNBOOK.md` (operations + dev setup + self-deploy), `DATABASE_SCHEMA.md`, `DATASET_REPORT.md` |
| Root | `SPEC.md` (formal spec), `REPORT.md` (narrative), `CHANGELOG.md` (exact timestamps), `README.md` (this file), `deploy.sh` |

## Current status

- **Live system**: fully working, e2e 9/9, production DB clean (ready for event)
- **Staging flow v3**: edit `../dev-public` → test `:8090` → `./deploy.sh all` → prod (`../prod-public`, root-locked) — production only changes via deploy
- **Pool**: 112,226 images / 9 models (ffhq 53,434 · sg1/sg2/3 ~17.4–17.7K each · diffusion 926–1,440 each; every all-criteria passer, no quotas)
- **Scoring**: max 5,000 DP · prize threshold 3,700 DP (manual at booth) · replays allowed (repeat-tagged, `is_replay` in exports)
- **Open items**: IRB confirmation (🔴) · event QR print (🟡) · font/music license check (🟡)

## Running it

```bash
curl http://127.0.0.1/api/health.php        # {"ok":true}
python3 scripts/e2e_session7.py             # 9-check end-to-end (creates+deletes own data)
# research CSVs (admin-gated): api/export.php?type=sessions|trials|dprime
# nightly pg_dump backups → /home/lab/face-detection/backups/
```

Full operations (URLs, event-day checklist, restore, self-deploy):
**[docs/RUNBOOK.md](docs/RUNBOOK.md)** (operations + dev setup + new PC setup)

**Secrets never live here** — DB credentials and the admin password stay on the
lab PC (`secrets/` + php-fpm pool env).

Media sources (original music/fonts/images) archived at
`/home/lab/face-detection/backups/media-sources/`.
