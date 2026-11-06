# AI Detective — This PC Runbook

Migration completed **2026-11-03**. Azure is no longer needed for the app or database.

## What is running

| Service | Purpose | Boot |
|---|---|---|
| nginx (port 80) | web server / reverse proxy (production) | auto ✅ |
| nginx (port 8090) | web server (dev/testing — separate DB) | auto ✅ |
| php8.5-fpm | PHP backend (`public/api/` + `dev-public/api/`) | auto ✅ |
| PostgreSQL 18 (dbs: `facedetect`, `facedetect_dev`, `facedetect_prize`) | data storage | auto ✅ |
| cloudflared-quick | public URL via Cloudflare Tunnel | auto ✅ (URL changes each restart) |
| ngrok-static (wildlife-moisten-economic.ngrok-free.dev) | stable share/test URL | auto ✅ |

## Dev vs Production

| | Production (:80) | Dev (:8090) |
|---|---|---|
| Directory | `ai-detective-openhouse/public/` | `face-detection/dev-public/` |
| Database | `facedetect` (real data) | `facedetect_dev` (test data) |
| Access | Cloudflare/ngrok (players) | LAN only (`http://<IP>:8090`) |
| Admin badge | normal | red ⚠️ DEV DATABASE |
| Faces images | real files | symlink to prod (shared, saves 2.1 GB) |

### Recreating the dev environment (if lost)

```bash
# 1. Copy production files
cp -r ai-detective-openhouse/public/ /home/lab/face-detection/dev-public/

# 2. Create dev config (points to facedetect_dev)
cat > dev-public/config/config.php << 'CFGEOF'
<?php
$local = is_file('/home/lab/face-detection/secrets/db_credentials.json')
    ? json_decode((string) file_get_contents('/home/lab/face-detection/secrets/db_credentials.json'), true) : [];
return [
    'research' => ['dsn' => 'pgsql:host=127.0.0.1;port=5432;dbname=facedetect_dev',
        'user' => getenv('RESEARCH_DB_USER') ?: ($local['research_db']['user'] ?? 'facedetect'),
        'pass' => getenv('RESEARCH_DB_PASS') ?: ($local['research_db']['password'] ?? '')],
    'prize' => ['dsn' => 'pgsql:host=127.0.0.1;port=5432;dbname=facedetect_prize',
        'user' => getenv('PRIZE_DB_USER') ?: ($local['prize_db']['user'] ?? 'prize_admin'),
        'pass' => getenv('PRIZE_DB_PASS') ?: ($local['prize_db']['password'] ?? '')],
    'manifest' => dirname(__DIR__) . '/assets/pool_manifest.csv',
    'window_minutes' => 30,
    'admin_pw' => getenv('ADMIN_PW') ?: ($local['admin_pw'] ?? 'adminlocal'),
];
CFGEOF

# 3. Symlink faces (save 2.1 GB)
rm -rf dev-public/assets/faces
ln -s /home/lab/face-detection/ai-detective-openhouse/public/assets/faces dev-public/assets/faces

# 4. Create dev database (if needed)
sudo -u postgres psql -c "CREATE DATABASE facedetect_dev OWNER facedetect;"
sudo -u postgres psql -d facedetect_dev -f ai-detective-openhouse/config/schema.pg.sql
sudo -u postgres psql -d facedetect_dev -f ai-detective-openhouse/config/schema.v2.pg.sql
sudo -u postgres psql -d facedetect_dev -c "
  ALTER TABLE images OWNER TO facedetect;
  ALTER TABLE sessions OWNER TO facedetect;
  ALTER TABLE trials OWNER TO facedetect;
  GRANT ALL ON ALL TABLES IN SCHEMA public TO facedetect;
  GRANT ALL ON ALL SEQUENCES IN SCHEMA public TO facedetect;"

# 5. Copy production data for realistic testing (optional)
sudo -u postgres pg_dump -d facedetect --data-only --table=sessions --table=trials | sudo -u postgres psql -d facedetect_dev

# 6. nginx config already at /etc/nginx/sites-available/dev-site
sudo nginx -t && sudo systemctl reload nginx

# 7. Open firewall for LAN testing
sudo ufw allow from 10.0.0.0/8 to any port 8090 comment "DEV site"
```

### Deploying from dev to production

```bash
cd /home/lab/face-detection/ai-detective-openhouse
./deploy.sh all              # copy everything from dev to prod
./deploy.sh experiment.js    # copy one file
```

**Never** rsync backwards (prod → dev). Always dev → prod.

### Cleaning dev test data

```bash
sudo -u postgres psql -d facedetect_dev -c "DELETE FROM trials; DELETE FROM sessions;"
```

## Setting up on a new PC (from scratch)

### 1. System packages
```bash
sudo apt install -y git curl unzip build-essential pigz python3-venv python3-pip \
    php-fpm php-cli php-pgsql php-mbstring php-xml php-curl php-zip php-intl \
    nginx postgresql postgresql-contrib
```

### 2. PostgreSQL (three databases)
```bash
sudo -u postgres psql <<< "CREATE ROLE facedetect LOGIN PASSWORD '...';
                          CREATE ROLE prize_admin LOGIN PASSWORD '...';
                          CREATE DATABASE facedetect OWNER facedetect;
                          CREATE DATABASE facedetect_prize OWNER prize_admin;"
# Load schemas:
psql -h 127.0.0.1 -U facedetect -d facedetect -f config/schema.pg.sql
psql -h 127.0.0.1 -U facedetect -d facedetect -f config/schema.v2.pg.sql
psql -h 127.0.0.1 -U prize_admin -d facedetect_prize -f config/schema.pg-prize.sql
```

### 3. Clone the repo
```bash
cd ~ && git clone https://github.com/pornpanit/face-detection-game.git face-detection/ai-detective-openhouse
cd face-detection/ai-detective-openhouse
```

### 4. Secrets
```bash
sudo mkdir -p ~/face-detection/secrets
sudo nano ~/face-detection/secrets/db_credentials.json
# Add: research_db + prize_db credentials + admin_pw
# Set permissions: root-owned, readable by www-data only
```

### 5. PHP-FPM
```bash
# Add env vars to /etc/php/8.5/fpm/pool.d/www.conf:
env[RESEARCH_DB_HOST] = 127.0.0.1
env[RESEARCH_DB_USER] = facedetect
env[RESEARCH_DB_PASS] = <password>
env[PRIZE_DB_HOST] = 127.0.0.1
env[PRIZE_DB_USER] = prize_admin
env[PRIZE_DB_PASS] = <password>
env[ADMIN_PW] = <admin password>
sudo systemctl restart php8.5-fpm
```

### 6. nginx
```bash
sudo tee /etc/nginx/sites-available/ai-detective << 'EOF'
server {
    listen 80;
    root /home/lab/face-detection/ai-detective-openhouse/public;
    index index.html index.php;
    location / { try_files $uri $uri/ /index.html; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
    }
}
EOF
sudo ln -sf /etc/nginx/sites-available/ai-detective /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

### 7. Tunnels
```bash
# Cloudflare quick tunnel
cloudflared tunnel --url http://localhost:80
# ngrok static domain
ngrok http --domain=wildlife-moisten-economic.ngrok-free.dev 80
```

### 8. Verify
```bash
curl http://127.0.0.1/api/health.php        # {"ok":true}
python3 scripts/e2e_session7.py             # 9/9 PASS
```

---

## URLs

- **Local**: http://127.0.0.1/ (or :8090) · admin: `/admin.php` · health: `/api/health.php`
- **LAN phones**: http://<this-PC-IP>/ (same wifi)
- **Cloudflare tunnel** (current): `https://ntsc-clocks-generation-canvas.trycloudflare.com`
  - Find the current one after any restart:
    `sudo journalctl -u cloudflared-quick --no-pager | grep -oE 'https://[a-z0-9-]+\.trycloudflare\.com' | tail -1`
- **ngrok STATIC domain (stable — share this with friends)**: `https://wildlife-moisten-economic.ngrok-free.dev`
  - Runs as systemd service `ngrok-static` (auto-start on boot)
  - Free-plan limits: 1 GB/month transfer + first-visit "warning" page — fine for testing, NOT for the event crowd
- **All URLs at a glance**: run `/home/lab/face-detection/event_url.sh`

## Credentials & secrets

All in `/home/lab/face-detection/secrets/db_credentials.json` (root-owned readable by web server only):
- research DB (`facedetect`, user `facedetect`) — anonymous research data
- prize DB (`facedetect_prize`, user `prize_admin`) — prize contacts, separate by design
- `admin_pw` — the `/admin.php` dashboard password: lives in the lab PC's secrets file + php-fpm pool env (never committed)

DB passwords are also injected into PHP via `/etc/php/8.5/fpm/pool.d/www.conf` (env vars, the
Azure-equivalent of "app settings"). Replays are ALLOWED (one-play lock removed by design):
`repeat_tag` is still recorded and exports carry an `is_replay` column so research can filter
first-time plays. Aliases stay unique per play.

## Code

- Repo: `/home/lab/face-detection/ai-detective-openhouse`, branch **`postgres-local`**
  (commit "Port from Azure MySQL to local PostgreSQL"). `main` is untouched.
- Schema files: `config/schema.pg.sql` + `schema.v2.pg.sql` (model-aware + player context: device_type,
  viewport_start/end, trials.model; idempotent) + `schema.pg-prize.sql`.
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

Note: deprecated Windows-only scripts (local_sanity, export_research, prod_*, make_deploy_zip,
make_schema_prod, jsdom_trial_test, show_wwwroot, verify_plans, check_frontend, validate_reports)
were REMOVED in Session 23 — git history keeps them. e2e_session7.py is the live test.
Original media sources (music/fonts/images) archived at
`/home/lab/face-detection/backups/media-sources/`.

## Event-day checklist (from the project's own docs)

1. Admin → "🧪 Hide all existing sessions" (hides test plays)
2. Replays are allowed — filter `is_replay` in analysis exports
3. Event Pool: 22,968 images — ALL 9 MODELS (real/ffhq 7,000 · sg1 2,000 · sg2 2,000 · sg3 2,000 · diffusion 3,928+1,000). First ~85 players: 100% fresh faces; real faces support ~291. Female diffusion (flux 102, sd3 142…) is 100% of dataset availability — cannot grow.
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
  Cloudflare then also edge-caches the 4,444 face images (big saving on home upload bandwidth).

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
