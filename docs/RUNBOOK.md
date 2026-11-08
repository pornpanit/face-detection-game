# AI Detective — This PC Runbook

Migration completed **2026-11-03**. Azure is no longer needed for the app or database.

## What is running

| Service | Purpose | Boot |
|---|---|---|
| nginx (ports 80 + 8090) | web server / reverse proxy — :80 = **prod-public**, :8090 = **dev-public** | auto ✅ |
| php8.5-fpm | PHP backend (`public/api/`) | auto ✅ |
| PostgreSQL 18 (dbs: `facedetect` prod, `facedetect_dev` dev) | data storage | auto ✅ |
| cloudflared-quick | public URL via Cloudflare Tunnel (→ prod :80) | auto ✅ (URL changes each restart) |
| cloudflared-dev | public URL for the DEV site (→ :8090, facedetect_dev data) | auto ✅ (random URL each restart) |
| ngrok-static (wildlife-moisten-economic.ngrok-free.dev) | stable share/test URL (→ prod :80) | auto ✅ |

## URLs

- **Local**: http://127.0.0.1/ (prod) · http://127.0.0.1:8090/ (dev) · admin: `/admin.php` · health: `/api/health.php`
- **LAN phones**: http://10.168.0.244/ (prod) · http://10.168.0.244:8090/ (dev) — same wifi
- **DEV public tunnel** (test on phone from anywhere; data → facedetect_dev):
  `sudo journalctl -u cloudflared-dev --no-pager | grep -oE 'https://[a-z0-9-]+\.trycloudflare\.com' | tail -1`
- **Cloudflare tunnel — PROD** (current): `https://ntsc-clocks-generation-canvas.trycloudflare.com`
  - Find the current one after any restart:
    `sudo journalctl -u cloudflared-quick --no-pager | grep -oE 'https://[a-z0-9-]+\.trycloudflare\.com' | tail -1`
- **ngrok STATIC domain (stable — share this with friends)**: `https://wildlife-moisten-economic.ngrok-free.dev` (→ prod)
  - Runs as systemd service `ngrok-static` (auto-start on boot)
  - Free-plan limits: 1 GB/month transfer + first-visit "warning" page — fine for testing, NOT for the event crowd
  - NOTE: ngrok free plan forces every tunnel onto the one static domain — do NOT add a second
    tunnel to ngrok (tried 2026-11-06: both tunnels got the same URL). Dev uses cloudflared-dev instead.
- **All URLs at a glance**: run `/home/lab/face-detection/event_url.sh`

## Credentials & secrets

All in `/home/lab/face-detection/secrets/db_credentials.json` (root-owned readable by web server only):
- research DB (`facedetect`, user `facedetect`) — anonymous research data
- `admin_pw` — the `/admin.php` dashboard password: **`[REDACTED]`** (also set in the php-fpm pool env)
- (prize DB removed 2026-11-06: `facedetect_prize` dropped — prize contact flow deleted;
  admin shows only a prize-eligible KPI; prizes given manually at the booth)

DB passwords are also injected into PHP via `/etc/php/8.5/fpm/pool.d/www.conf` (env vars, the
Azure-equivalent of "app settings"). Replays are ALLOWED (one-play lock removed by design):
`repeat_tag` is still recorded and exports carry an `is_replay` column so research can filter
first-time plays. Aliases stay unique per play.

## Code

- Repo: `/home/lab/face-detection/ai-detective-openhouse`, branch **`postgres-local`**
  (commit "Port from Azure MySQL to local PostgreSQL"). `main` is untouched.
- **Three-folder staging flow (v3, 2026-11-06):**
  1. ✏️ **Edit ONLY** in `/home/lab/face-detection/dev-public` (test at `http://localhost:8090`,
     uses the isolated `facedetect_dev` database — bad data can't touch production)
  2. 🔒 Production lives in `/home/lab/face-detection/prod-public` (nginx :80) — root-owned &
     read-only. It changes ONLY via deploy: `cd ai-detective-openhouse && ./deploy.sh all`
     (single files: `./deploy.sh experiment.js` · preview: `./deploy.sh --dry-run all`)
  3. deploy.sh also syncs `dev-public → repo public/` (git source of record), then:
     `git add -A && git commit -m "Deploy: ..." && git push`
  - `assets/faces` is a symlink to the pool in the repo — never rsync'd. `config/` is per site — never deployed.
- Schema files: `config/schema.pg.sql` + `schema.v2.pg.sql` (model-aware + player context: device_type,
  viewport_start/end, trials.model; idempotent). `schema.pg-prize.sql` is OBSOLETE — the prize system
  was removed and the `facedetect_prize` database + `prize_admin` role were DROPPED (2026-11-06);
  prizes are handed out manually at the booth.
  Old MySQL `schema.sql` kept for reference. The image pool supports BOTH manifest formats
  (old 8-col; new 9-col with model column for the future 8,100-face pool).

## Daily operations

```bash
# full e2e test (9 checks, creates+deletes its own data)
cd /home/lab/face-detection/ai-detective-openhouse && python3 scripts/e2e_session7.py

# research CSVs: direct URL (admin-gated) api/export.php?type=sessions|trials|dprime — the dashboard
# button section was replaced by "Prize draw entries"; prize CSV = api/export.php?type=prize

# backups: automatic nightly 02:30 (both DBs, keep 14 days) -> /home/lab/face-detection/backups/
# manual backup:
sudo -u postgres pg_dump -Fc -d facedetect -f /home/lab/face-detection/backups/manual-$(date +%F).dump

# restore a backup:
sudo -u postgres pg_restore -d facedetect --clean /home/lab/face-detection/backups/<file>.dump
```

Note: `scripts/local_sanity.py` and `scripts/export_research.py` still contain Windows-only
MariaDB cleanup/export code — the web exports above replace them. `e2e_session7.py` was adapted (psql).

## Event-day checklist (from the project's own docs)

1. Admin → "🧪 Hide all existing sessions" (hides test plays)
2. Replays are allowed — filter `is_replay` in analysis exports
3. Pool: **112,226 images** — ALL 9 MODELS, every all-criteria passer (real/ffhq 53,434 · sg1 17,710 · sg2 17,615 · sg3 17,444 · diffusion 926–1,440 each). The Nov 2026 event ran on the 22,751-image v4.1 pool (first ~85 players: 100% fresh faces; real faces supported ~291 player-equivalents). Female diffusion (flux 102, sd3 142…) is quality-gate + supply capped — cannot grow (proven by the full-tar sweep: +1 image).
QR codes: `/home/lab/face-detection/make_qr.py [primary_url]` → `qr/qr_primary.png` (print BIG,
   same morning — quick-tunnel URL changes on restart) + `qr/qr_backup.png` (ngrok domain, print small)
4. Ubuntu will NOT auto-reboot for updates (protects the quick-tunnel URL); apply updates manually when convenient
3. Print QR code → **final URL** (see domain section)
4. This PC must stay on; set a DHCP reservation on the router for it

## Getting the final event URL (before printing QR codes)

Quick-tunnel URLs change on every restart — **do not print them**. Pick ONE:

- **Free**: ngrok static domain (see URLs section above)
- **Better (~$10/yr, recommended)**: buy a domain, add it to Cloudflare, then:
  ```bash
  sudo systemctl disable --now cloudflared-quick
  cloudflared tunnel login                       # browser click, one time
  sudo cloudflared tunnel create face-detective
  sudo cloudflared tunnel route dns face-detective play.YOURDOMAIN.com
  # /etc/cloudflared/config.yml: tunnel: <id>, credentials-file, ingress: play.YOURDOMAIN.com -> http://localhost:80
  sudo cloudflared service install
  ```
  Cloudflare then also edge-caches the 112,226 face images (big saving on home upload bandwidth).

## Azure decommission checklist (after a real playthrough on the new URL)

1. Play a full game via the public URL on a phone (signup → both rounds → survey → prize)
2. Check data lands: admin dashboard → Sessions
3. Download old Azure research data if wanted (old admin / Azure MySQL export)
4. Delete: App Service `face-detective`, resource group `rg-face-detective`, MySQL Flexible server

## Security notes

- Firewall (UFW): no inbound ports open from the internet — tunnels are outbound-only
- `sudo` passwordless was enabled during setup. Remove it with:
  `sudo rm /etc/sudoers.d/99-lab-nopasswd`
  (setup is done; only needed again for major system changes)
