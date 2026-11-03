# 🕵️ AI Detective

**A web game that measures how well humans can tell AI-generated faces from real ones — across generations.**

Built for a university openhouse: visitors scan a QR code, play a 7–8 minute detective
game on their own phones, and every answer quietly becomes research data — response
time, accuracy, device, and demographics — for a study on AI-image detection.

🚀 **Play (local instance, lab PC)**: permanent link `https://wildlife-moisten-economic.ngrok-free.dev`
   (or the current Cloudflare quick-tunnel URL — run `/home/lab/face-detection/event_url.sh` on the lab PC)
📺 **Live leaderboard** (booth screen): `/live.html`
🗄️ **Host**: lab PC (Ubuntu 26.04) — nginx → PHP 8.5-FPM → PostgreSQL 18, exposed via
   Cloudflare Tunnel (event primary) + ngrok static domain (backup / testing)
🧊 **Legacy**: `https://face-detective.azurewebsites.net` — the OLD MySQL/Azure instance,
   kept only as a last-resort fallback QR; its repo (`pornpanit/ai-detective-openhouse`)
   is frozen. **This repo is the active project.**

---

## What happens when you play

1. Scan the QR code → pick your language (Thai/English)
2. Sign up: birth year, gender, and a unique **detective codename** (one per play; replays allowed — flagged `is_replay` for research)
3. A 2-trial training case (no feedback, ever)
4. **Investigation 1** — 12 rounds of two same-gender faces: *tap the AI one*
5. **Investigation 2** — 24 single faces: *AI or Real?* (no time limit)
6. Your case report: accuracy + the Top Detectives leaderboard
7. Consent question, an 8-question background survey, optional prize draw
8. Done — watch the live board update at the booth

## What the researcher gets

- **Per trial**: response, correctness (computed server-side, tamper-safe), response time, **generator model**
- **Per player**: generation cohort, **device type (phone/tablet/computer)**, dynamic viewport
  at start and end (rotation detection + DPR), 8-item AI-familiarity survey, consent status,
  replay flag
- **Balanced stimuli by design**: every session sees 24 AI faces + 24 real FFHQ faces,
  gender-balanced, same-gender pairs in Investigation 1. Models cycle (GAN: sg1/2/3 one
  each per round; diffusion: 5 models, no repeat within a cycle), no image reuse between
  players within 30 minutes
- **Analysis-ready exports** (consented players only, quitters included as covariate):
  CSVs for sessions, trials, and d′ inputs — from the admin dashboard
- **Privacy by architecture**: research data anonymous; prize contacts live in a separate
  database with separate credentials and can never be joined to it

## How the project is organized

| Folder | What it is |
|---|---|
| `public/` | The website — game (`experiment.js`, `strings.js`), API (`api/`, PHP), admin dashboard, LIVE board, face images |
| `scripts/` | Stimulus pipeline + verification/E2E + `build_event_pool.py` (pool builder) |
| `openspec/` | Behavior specs (source of truth for what it does) |
| `config/` | `schema.pg.sql` + `schema.v2.pg.sql` (research) + `schema.pg-prize.sql` (prize) |
| `docs/` | Deep-dives: `DATASET_REPORT.md`, `NEW_PC_SETUP.md`, `RUNBOOK.md` (operations) |
| Root docs | `PROJECT_REPORT.md`, `PROJECT_STATUS.md`, `design_v01…md`, `CHANGELOG.md` (every change, dated) |

## Running it (lab PC, Linux)

Services auto-start on boot: `nginx` (:80/:8090), `php8.5-fpm`, `postgresql`,
`cloudflared-quick`, `ngrok-static`.

```bash
# health check (must say {"ok":true})
curl http://127.0.0.1/api/health.php

# full e2e test (9 checks, creates+deletes its own data)
python3 scripts/e2e_session7.py

# admin dashboard: /admin.php (password lives in the lab PC's secrets file, NOT in this repo)

# research CSVs: admin dashboard -> Research exports
# backups: nightly 02:30 pg_dump -> /home/lab/face-detection/backups/ (14 days)
```

Operations manual (URLs, event-day checklist, restore, decommission): **[docs/RUNBOOK.md](docs/RUNBOOK.md)**
New machine setup: **[docs/NEW_PC_SETUP.md](docs/NEW_PC_SETUP.md)**

## Rebuilding / extending the image pool

`scripts/build_event_pool.py` builds a pool from the PreSocial tarballs on the lab PC:

```bash
/home/lab/face-detection/venv/bin/python scripts/build_event_pool.py sample --model sd15 --count 10000
#   ... per model (sg1 sg3 sd15 sd21 sd3 sdxl flux; ffhq/sg2 top-ups when the tars arrive)
/home/lab/face-detection/venv/bin/python scripts/build_event_pool.py topup-prep
/home/lab/face-detection/venv/bin/python scripts/build_event_pool.py label
/home/lab/face-detection/venv/bin/python scripts/build_event_pool.py process
/home/lab/face-detection/venv/bin/python scripts/build_event_pool.py assemble
# then: DELETE FROM images;  -> first session re-ingests the new manifest automatically
```

QA rules (framing, single face, centered, saturation, yaw/roll) live in `qa_pool.py`.
Full provenance: **[docs/DATASET_REPORT.md](docs/DATASET_REPORT.md)**

## Architecture in one paragraph

The phone runs a jsPsych app that asks a PHP API for a server-generated trial plan
(model-stratified, 30-min no-reuse window), saves every trial immediately (idempotent,
retry + offline outbox), and finishes with consent → survey → prize → debrief. Two
PostgreSQL databases: research (anonymous) and prize contacts (separate credentials,
never joined). Reload-safe: players resume where they stopped.

**Secrets** are never committed: DB credentials and the admin password live in the lab
PC's `/home/lab/face-detection/secrets/` + php-fpm pool env.
