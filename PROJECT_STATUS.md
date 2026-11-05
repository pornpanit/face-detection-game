# PROJECT STATUS — Handoff Document

**Date**: 2026-11-05 (Session 26) · **Purpose**: current state at a glance
**Slide source**: `docs/PROJECT_OVERVIEW.md` · **Full history**: `CHANGELOG.md` (exact times)

> 🔑 Credentials are NEVER stored in this repo. DB passwords + admin password live on the
> lab PC's `secrets/db_credentials.json` and the php-fpm pool env.

---

## 1. Live system (all working, e2e 9/9)

- **Host**: lab PC (Ubuntu) — nginx → PHP 8.5-FPM → PostgreSQL 18 (`facedetect`
  research + `facedetect_prize`, isolated credentials). Nightly 02:30 pg_dump.
- **URLs**: ngrok static (permanent) · Cloudflare quick tunnel (event primary,
  changes on restart) · `http://127.0.0.1/` locally. Admin `/admin.php`.
- **Player flow**: QR → TH/EN → welcome + music → briefing (task + DP rules) →
  demographics → 2 training trials → **Case 001** (12×2AFC) → **Case 002**
  (24×single) → case closed (per-round DP) → consent → tappable survey → prize →
  **final report** (%, DP breakdown, play time, rank, streak, achievements,
  page-snapshot save/share) → leaderboard (all ranks, your row highlighted).
  Quit → consent → thanks → leaderboard. Resume-safe; replays flagged.
- **Gamification**: DP = correct×100 + streak (+10/consecutive, +30@3, +30@5)
  + 700 completion · 5 ranks · 5 achievements · 50% progress toast ·
  streak-milestone celebrations (server-driven, post-response) · CHECKED-stamp
  + paper-slide feedback · music throughout (ducked during trials, 🎵/🔊 toggles).
- **Research safeguards intact**: server-side correctness, per-trial idempotent
  saves, RT from stimulus onset, no per-trial correctness feedback (streak
  milestones are the one owner-approved exception), identical flow for everyone.

## 2. Image pool (v4 FINAL — deployed manifest verified)

22,968 images / 9 models: ffhq 7,008 · sg1/sg2/sg3 4,004 each · sd15 874 ·
sdxl 828 · sd21 794 · sd3 746 · flux 706 (+40 practice). Full provenance:
`docs/DATASET_REPORT.md`. Sessions draw model-stratified, gender-balanced
(30-min no-reuse window); pool cells vary 102–3,500 by model×gender.

## 3. Admin dashboard

Per-investigation accuracy (2AFC pair-type resolved), row-normalized confusion
matrix, RT histograms (median/p90), response tendency split, accuracy & RT by
generator model, accuracy across trial position, survey counts, device/cohort
pies, session table + test-hide, **prize register** (isolated DB + CSV).
Research CSVs via admin-gated URL: `api/export.php?type=sessions|trials|dprime`.

## 4. Open items

| # | Item | Priority |
|---|---|---|
| 1 | IRB confirmation (post-game consent) | 🔴 |
| 2 | Prize mechanics (winner rule, timing) | 🟡 |
| 3 | Event QR print + phone load test (both tunnels) | 🟡 |
| 4 | Font/music license check for public distribution | 🟡 |
| 5 | Optional: named Cloudflare domain (permanent QR + edge cache) | 🟢 |

## 5. Docs map

README.md (current overview) · docs/PROJECT_OVERVIEW.md (slide source) ·
docs/RUNBOOK.md (operations + self-deploy) · docs/NEW_PC_SETUP.md ·
docs/DATASET_REPORT.md (pool provenance) · CHANGELOG.md (exact timestamps) ·
design_v01 (historical research design). Original media archived at
`/home/lab/face-detection/backups/media-sources/`.

*Generated 2026-11-05, Session 26.*

