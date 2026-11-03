# Setting up a new PC for this project

## A. Lab PC setup (Linux — the CURRENT production path, 2026-11-03)

The game runs entirely on the lab PC: nginx + PHP-FPM + PostgreSQL + two tunnels.

### 1. System packages
```bash
sudo apt install -y git curl unzip build-essential pigz python3-venv python3-pip \
    php-fpm php-cli php-pgsql php-mbstring php-xml php-curl php-zip php-intl \
    nginx postgresql postgresql-contrib
# cloudflared from Cloudflare's repo; ngrok from ngrok's apt repo (authtoken required)
```

### 2. PostgreSQL (two isolated databases — mirrors the research/prize split)
```bash
sudo -u postgres psql <<< "CREATE ROLE facedetect LOGIN PASSWORD '...';
                          CREATE ROLE prize_admin LOGIN PASSWORD '...';
                          CREATE DATABASE facedetect OWNER facedetect;
                          CREATE DATABASE facedetect_prize OWNER prize_admin;"
psql -h 127.0.0.1 -U facedetect -d facedetect -f config/schema.pg.sql     # base
psql -h 127.0.0.1 -U facedetect -d facedetect -f config/schema.v2.pg.sql # model + player context
psql -h 127.0.0.1 -U prize_admin -d facedetect_prize -f config/schema.pg-prize.sql
```
Credentials + admin password: `/home/lab/face-detection/secrets/db_credentials.json`
(600/640 perms) and injected into PHP via `env[...]` in the php-fpm pool.

### 3. Python pipeline environment (once)
```bash
python3 -m venv /home/lab/face-detection/venv
/home/lab/face-detection/venv/bin/pip install "opencv-python-headless>=4.12,<5" \
    Pillow imagehash numpy "qrcode[pil]"
# models (once): data/models/{face_detection_yunet.onnx, gender_deploy.prototxt, gender_net.caffemodel}
# YuNet: opencv_zoo; gender net: GilLevi/AgeGenderDeepLearning (gender_net_definitions/deploy.prototxt)
```
⚠️ OpenCV 5.x dropped the Caffe reader — keep opencv < 5.

### 4. Serving + tunnels
- nginx site: root `public/`, ports 80 + 8090 (8090 keeps the repo's scripts unchanged),
  php files → php8.5-fpm.sock, `/assets|css|js` cached 7d.
- systemd services (auto-start): `nginx php8.5-fpm postgresql cloudflared-quick ngrok-static`.
- Helpers: `/home/lab/face-detection/event_url.sh` (current URLs), `make_qr.py` (booth QRs).

### 5. Pool rebuild from PreSocial tars
`scripts/build_event_pool.py` — see README "Rebuilding / extending the image pool".
Tars stay compressed on disk; the builder extracts one at a time and deletes after sampling.

### 6. Verify
```bash
curl http://127.0.0.1/api/health.php          # {"ok":true}
python3 scripts/e2e_session7.py               # 9/9
```

---

## B. Original notebook setup (Windows — LEGACY, kept for history)

Everything needed to run the stimulus pipeline and redeploy the game from a
fresh machine (Windows; the same steps work on macOS/Linux with path changes).

## 1. Install the basics

- **Python 3.10+** (python.org — tick "Add to PATH")
- **Git** (git-scm.com)
- Optional for local serving: none needed — the portable PHP + MariaDB stack
  lives in `tools/`, which is gitignored, so a fresh clone does NOT include it.
  Local site testing on a new PC requires installing XAMPP (or copying `tools/`
  from the original notebook). For deployment-only work you don't need PHP.

## 2. Get the project

```powershell
git clone https://github.com/pornpanit/ai-detective-openhouse
cd ai-detective-openhouse
pip install -r requirements.txt
```

The clone already contains the full website (`public/`, including the current
face pool) — enough to deploy. Intermediates (`data/processed`, models, logs)
are gitignored by design; rebuild them from the dataset if needed.

## 3. Point the pipeline at a face dataset

The dataset lives outside the repo (e.g. `D:\PROJECT\seniorProject\dataset`).
Either keep that path (default in `scripts/sample_candidates.py`) or create
`my_sources.json`:

```json
[
  {"source": "real", "psi": "", "path": "D:/dataset/real"},
  {"source": "gan",  "psi": "0.5", "path": "D:/dataset/gan/psi05"},
  {"source": "gan",  "psi": "1",   "path": "D:/dataset/gan/psi1"}
]
```

## 4. Run the pipeline (add more images)

```powershell
# 1) sample new candidates (never reuse ids: --exclude against all previous)
python scripts\sample_candidates.py --out data\pipeline\candidates_new.csv `
    --counts "real=7500" --exclude data\pipeline\sampled_all.csv --sources my_sources.json

# 2) auto gender-label
python scripts\label_gender.py --in data\pipeline\candidates_new.csv `
    --out data\pipeline\candidates_new_labeled.csv --workers 6

# 3) process to 768px / 80-150KB (reports stack — qa_pool reads them all)
python scripts\process_images.py --in data\pipeline\candidates_new_labeled.csv `
    --report data\pipeline\processed_report_new.csv --workers 6

# 4) QA v3 + pool rebuild (per-source targets per gender cell)
python scripts\qa_pool.py --cells "real=1000,gan=600,sd15=636"

# 5) eyeball the result
python scripts\contact_sheet.py     # -> data/export/contact_sheet.html
```

QA v3 rules (applied to every image, uniformly): exactly one face (YuNet ≥0.60),
face box 25–90% of frame, near-centered (≤15%), not monochrome (mean HSV
saturation ≥25), not strongly turned (eye-nose asymmetry ≤0.65 ≈ ±20° yaw,
roll ≤15° — slight turn is fine).

`data/models/` (YuNet + gender net, gitignored) must be re-downloaded once —
URLs are in `scripts/label_gender.py` / `qa_pool.py` headers.

## 5. Deploy the updated pool / site

```powershell
python scripts\make_deploy_zip.py public deploy.zip   # python zip = correct separators!
az webapp deploy --name face-detective --resource-group rg-face-detective `
    --src-path deploy.zip --type zip
curl https://face-detective.azurewebsites.net/api/health.php   # must be {"ok":true}
```

The database re-ingests `public/assets/pool_manifest.csv` automatically on the
next session (or force it: `DELETE FROM images;` first).
Keep the total deployed pool under ~500MB (F1's 1GB disk is the ceiling).

## 6. Azure login on a new PC

```powershell
winget install Microsoft.AzureCLI
az login
```

Credentials live on the original notebook in `data/pipeline/deploy_credentials.json`
(gitignored). Azure CLI redacts publishing credentials — see CHANGELOG Session 4
for the workaround used for SCM access.
