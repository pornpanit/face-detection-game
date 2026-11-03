# PROJECT STATUS — Handoff Document

**Date**: 2026-11-03 (Session 18)
**Purpose**: Complete status for continuing work on the lab PC
**Audience**: Project owner (Pornpanit) or any developer picking this up

> 🔑 Credentials are NEVER stored in this repo. DB passwords + admin password live in
> the lab PC's `/home/lab/face-detection/secrets/db_credentials.json` and the php-fpm
> pool env. (An older revision of this file contained an admin password and Azure DB
> host in plaintext — rotate/removed; never repeat.)

---

## 1. What's Built and Working (Current State)

### Live System — lab PC instance (ACTIVE)
- **Host**: lab PC (Ubuntu 26.04, 8-core, 182 GB RAM) — nginx → PHP 8.5-FPM → PostgreSQL 18
- **URLs**:
  - ngrok static domain (permanent, testing link): `https://wildlife-moisten-economic.ngrok-free.dev`
  - Cloudflare quick tunnel (event primary; URL changes on service restart): see `event_url.sh`
  - Local: `http://127.0.0.1/` (or `:8090`), admin `/admin.php`, health `/api/health.php`
- **Game flow**: Signup (codename + demographics + device type + viewport) → practice →
  Investigation 1 (12 × 2AFC) → Investigation 2 (24 × AI/Real) → consent → [survey] →
  prize → score card. **Replays allowed** (flagged `is_replay` in exports). Quit flow + resume supported.
- **Admin dashboard**: R1/R2 sections, confusion matrix, scatter, accuracy histograms,
  survey panel, **Device pie**, device column in sessions, hide/show test sessions
- **DB**: `facedetect` (research, anonymous) + `facedetect_prize` (isolated credentials);
  nightly 02:30 pg_dump backups (14 days) to `/home/lab/face-detection/backups/`
- **Tunnels**: systemd services `cloudflared-quick` + `ngrok-static`; zero inbound ports
  (UFW allows SSH/HTTP from LAN only); Ubuntu auto-reboot disabled

### Legacy — Azure instance (FROZEN)
- `https://face-detective.azurewebsites.net` — old MySQL version, untouched, usable as a
  last-resort fallback QR. Its repo `pornpanit/ai-detective-openhouse` (branch `main`) is
  frozen: **never merge `postgres-local` into it** — the Azure deploy workflow would ship
  Postgres code to a MySQL site.

### Repo
- **Active (this)**: private `face-detection-game`, branch `main` (history: postgres-local)
- Old public repo frozen as the Azure project

## 2. Image Pool (current)

| Family | Models | Pool | Notes |
|---|---|---|---|
| Real | ffhq | 2,000 | reused from the original QA'd pool |
| GAN | sg1, sg3 | 1,348 each | StyleGAN1 + StyleGAN3 tars |
| Diffusion | sd15 sd21 sd3 sdxl flux | see `public/assets/pool_manifest.csv` | full-set sampling + Female top-up run 2026-11-03 |
| Pending | ffhq 2,700 total, sg2 | — | top-up when FFHQ + StyleGAN2 tars arrive (same builder) |

Per-player design: 24 real + 12 GAN (one per model per round, cycling) + 12 diffusion
(5-model cycling) + 3 practice = 51 faces, 38 trial rows.

## 3. Open Items Checklist

| # | Item | Priority | Status |
|---|---|---|---|
| 1 | **IRB confirmation** for post-game consent | 🔴 Critical | Pending (user action) |
| 2 | FFHQ + StyleGAN2 tars → pool top-up | 🟡 Medium | Blocked on download (builder ready) |
| 3 | Event QR print + phone load test (both tunnels) | 🟡 Medium | `make_qr.py` ready; do morning of event |
| 4 | Prize mechanics (winner rule, timing) | 🟡 Medium | Pending (user action) |
| 5 | Uptime monitoring on `/api/health.php` | 🟢 Low | Needs stable URL (post-domain) |
| 6 | Optional: buy domain → named Cloudflare tunnel (permanent QR + edge cache) | 🟢 Low | ~$10/yr; quick-tunnel plan works without |

Done in Session 18: hosting (local PC), Postgres migration, schema v2 (models, device,
viewport), replay freedom, 7-model pool, tunnels, repo split, docs + changelog.

## 4. Key Documents Reference

| Document | Location | Status |
|---|---|---|
| CHANGELOG.md | root | ✅ Current (Session 18) |
| README.md | root | ✅ Current |
| docs/RUNBOOK.md | docs/ | ✅ Current (operations; redacted copy — secrets live on the PC) |
| docs/NEW_PC_SETUP.md | docs/ | ✅ Current (Linux + Windows legacy) |
| PROJECT_STATUS.md | root | ✅ This document |
| docs/EVENT_PARALLEL_WEB_PLAN.md | docs/ | ⚠️ Historical (superseded by Session 18 merge — Postgres instead of SQLite) |
| docs/DATASET_REPORT.md | docs/ | ⚠️ Original pool provenance; new pool needs an addendum |
| PROJECT_REPORT.md / design_v01 | root | ⚠️ Outdated (flow order, old schema) |
| OpenSpec specs | openspec/ | ⚠️ Need update for replay freedom + device capture |

## 5. Technical Debt & Known Issues

| Issue | Impact | Fix needed |
|---|---|---|
| ngrok free: 1 GB/month + interstitial warning page | testing only | accept; event uses Cloudflare |
| Quick-tunnel URL changes on service restart | printed QRs must be generated event-morning | buy domain → named tunnel |
| `local_sanity.py` / `export_research.py` still Windows-only | CLI exports | use admin dashboard exports; port if needed |
| PreSocial diffusion sets Male-skewed | Female diffusion cells smaller than Male | accepted after full-set top-up; note in analysis |
| Old repo leaked a password in PROJECT_STATUS (public) | low (Azure instance being retired) | rotate Azure credentials if kept; repo frozen |

*Generated 2026-11-03, Session 18.*
