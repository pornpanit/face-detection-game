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
- 📺 **Booth board**: `/live.html` (top-5 + game preview + QR, TV-friendly, with music)
- 🔐 **Researcher dashboard**: `/admin.php` (analytics + prize register)
- 🗄️ **Host**: lab PC — nginx → PHP 8.5-FPM → PostgreSQL 18, exposed via
  outbound-only tunnels. See `docs/RUNBOOK.md`.

---

## Player experience

1. Scan QR → language → **Welcome** (mysterious music starts) → **Mission Briefing**
   (how each investigation works + how Detective Points are earned)
2. Sign up: birth year, gender, player name (unique)
3. 2-trial training (no feedback)
4. **Case File 001 — Evidence Comparison**: 12 × two same-gender faces, tap the AI one
   (✓ CHECKED stamp + paper-slide, evidence progress bar, streak celebrations)
5. **Case File 002 — Individual Evidence Analysis**: 24 × single face — AI or Real?
6. **Case Closed** → consent → 8-question survey (tappable, consented only) →
   prize draw offer → **Final Investigation Report**: accuracy %, Detective Points
   (with breakdown), play time, rank, streak stats, achievements, save/share
   the report as an image → leaderboard
7. Quit anytime → consent → thank-you → leaderboard. Reload-safe resume; replays
   allowed (flagged `is_replay` for research).

**Detective Points (DP)** = correct × 100 · +10 per consecutive correct
(+30 at a streak of 3, +30 more at 5) · +200 per investigation · +300 mission.
Music plays throughout (ducks during trials); separate 🎵 music and 🔊 SFX toggles.

## What the researcher gets

- **Per trial**: response, correctness (**computed server-side** — the client
  never sees it), RT, generator model. Per player: cohort, device type,
  viewports, 8-item AI-familiarity survey, consent, replay flag.
- **Balanced stimuli**: every session draws model-stratified pairs/singles from
  the 22,968-image pool (9 models), gender-balanced, 30-min no-reuse window.
- **Dashboard analytics**: per-investigation accuracy (pair-type resolved for
  2AFC), row-normalized confusion matrix, RT histograms (median/p90), response
  tendency, accuracy/RT by generator model, accuracy across trial position,
  survey counts, session table with test-hide controls.
- **Privacy by architecture**: research DB (anonymous) + prize DB (contacts)
  are separate databases with separate credentials — never joinable.

## Folder map

| Folder | What it is |
|---|---|
| `public/` | Game (`experiment.js`, `strings.js`, `css/`), API (`api/`, PHP), admin, leaderboard, LIVE board, assets (faces/fonts/music/gfx) |
| `scripts/` | Stimulus pipeline (`build_event_pool.py` + QA/label tools) + `e2e_session7.py` |
| `config/` | `schema.pg.sql` + `schema.v2.pg.sql` (research), `schema.pg-prize.sql` |
| `docs/` | `PROJECT_OVERVIEW.md` (slide source), `DATASET_REPORT.md`, `RUNBOOK.md`, `NEW_PC_SETUP.md` |
| Root | `CHANGELOG.md` (every change, **with exact times**), `PROJECT_STATUS.md`, `design_v01…md` (historical research design) |

## Running it

```bash
curl http://127.0.0.1/api/health.php        # {"ok":true}
python3 scripts/e2e_session7.py             # 9-check end-to-end (creates+deletes own data)
# research CSVs (admin-gated): api/export.php?type=sessions|trials|dprime|prize
# nightly pg_dump backups → /home/lab/face-detection/backups/
```

Full operations (URLs, event-day checklist, restore, self-deploy):
**[docs/RUNBOOK.md](docs/RUNBOOK.md)** · New machine: **[docs/NEW_PC_SETUP.md](docs/NEW_PC_SETUP.md)**

**Secrets never live here** — DB credentials and the admin password stay on the
lab PC (`secrets/` + php-fpm pool env).

Media sources (original music/fonts/images) archived at
`/home/lab/face-detection/backups/media-sources/`.
