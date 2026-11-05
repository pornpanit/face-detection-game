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
- **Player flow**: QR → TH/EN → welcome + music → briefing (task + DP rules with
  Inv-2 milestone schedule) → demographics (birth year **1965–2012**, codename
  with button-lock until available ✓) → 2 training trials → **Case 001**
  (12×2AFC, step indicator ●○, CHECKED stamp + paper slide, streak toasts at 3&5)
  → green ✓ completion banner → **Case 002** (24×single, streak toasts at
  3,5,7,11,15,21, +100 perfect bonus) → case closed (per-round DP) → consent →
  tappable survey → prize → **final report** (%, DP breakdown, gameplay time,
  rank, streak, achievements, **IG-story 1080×1920 save/share with QR**) →
  leaderboard (all ranks, your row highlighted). Quit → consent → thanks →
  leaderboard. Resume-safe; replays flagged.
- **Gamification (max 4,980 DP)**: correct×100 + streak (+10/consecutive;
  Case 001: +30@3,5; Case 002: +30@3,5,7,11,15,21 +100 perfect 24/24)
  + 200×2 investigation + 300 mission. 5 ranks · 5 achievements · step
  indicator · 50% progress toast · streak-milestone celebrations (server-driven,
  post-response) · gapless WebAudio music with ducking (🎵/🔊 separate toggles).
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
pies, **AJAX paginated sessions** (in-place hide/show, no reload), **prize
register** (isolated DB + CSV).
Research CSVs via admin-gated URL: `api/export.php?type=sessions|trials|dprime`.

## 4. Open items

| # | Item | Priority |
|---|---|---|
| 1 | IRB confirmation (post-game consent) | 🔴 |
| 2 | Prize mechanics (winner rule, timing) — placeholder on live board | 🟡 |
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
