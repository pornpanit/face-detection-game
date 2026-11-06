#!/bin/bash
# deploy.sh v3 — STAGING FLOW: edit & test in dev-public (:8090), deploy to production (:80)
#
#   edit zone : /home/lab/face-detection/dev-public   (http://localhost:8090)
#   production: /home/lab/face-detection/prod-public  (http://localhost:80) — root-owned,
#               read-only, changes ONLY when this script runs. Direct edits fail.
#   repo copy : $REPO/public is kept in sync automatically so git records every deploy.
#
# Usage:
#   ./deploy.sh all                        ← deploy everything from dev to prod
#   ./deploy.sh experiment.js              ← deploy one file
#   ./deploy.sh experiment.js css/game.css ← deploy multiple files
#   ./deploy.sh --dry-run all              ← preview only, no writes
#
# Never deployed: faces/ (symlink to the pool), config/ (per-site DB credentials),
#                 api/version.json (written fresh below).

PROD=/home/lab/face-detection/prod-public
DEV=/home/lab/face-detection/dev-public
REPO=/home/lab/face-detection/ai-detective-openhouse
DRY=""
[ "$1" == "--dry-run" ] && { DRY="--dry-run --itemize-changes"; shift; }

lock_prod() {
  sudo chown -R root:www-data "$PROD"
  sudo find "$PROD" -type d -exec chmod 755 {} +
  sudo find "$PROD" -type f -exec chmod 644 {} +
}

echo "🚀 Deploying dev → production..."

if [ "$1" == "all" ]; then
    echo "  rsync all files (faces, config/, version.json excluded)..."
    sudo rsync -a --delete $DRY \
      --exclude='faces' \
      --exclude='.git' \
      --exclude='config' \
      --exclude='api/version.json' \
      "$DEV/" "$PROD/"
    [ -n "$DRY" ] && { echo "🏁 dry run — nothing was written"; exit 0; }
    # keep the git source-of-record copy in sync too (commit & push after verifying!)
    rsync -a --delete \
      --exclude='faces' \
      --exclude='.git' \
      --exclude='config' \
      --exclude='api/version.json' \
      "$DEV/" "$REPO/public/"
elif [ $# -eq 0 ]; then
    echo "  No files specified. Usage:"
    echo "    ./deploy.sh all                        ← deploy everything"
    echo "    ./deploy.sh experiment.js              ← deploy one file"
    echo "    ./deploy.sh experiment.js css/game.css ← deploy multiple"
    echo "    ./deploy.sh --dry-run all              ← preview only"
    echo ""
    echo "  ✏️  Edit ONLY in: $DEV  → test at http://localhost:8090"
    echo "  🔒 Production changes ONLY via this script."
    exit 1
else
    for f in "$@"; do
        echo "  Copying: $f"
        sudo cp "$DEV/$f" "$PROD/$f"
        cp "$DEV/$f" "$REPO/public/$f" 2>/dev/null
    done
fi

# version marker (production only)
HASH=$(cd "$REPO" && git rev-parse --short HEAD)
DATE=$(date '+%Y-%m-%d %H:%M:%S')
MSG=$(cd "$REPO" && git log -1 --format='%s')
sudo tee "$PROD/api/version.json" > /dev/null <<EOF
{"version":"$HASH","deployed_at":"$DATE","message":"$MSG","environment":"production"}
EOF

# re-lock production: read-only for everyone, writable only via sudo (= only this script)
lock_prod

echo "✅ Deployed: $HASH at $DATE"
echo "   Health: $(curl -s http://127.0.0.1/api/health.php)"
echo "   Verify: curl http://127.0.0.1/api/version.json"
echo "   Next:   cd $REPO && git add -A && git commit -m 'Deploy: ...' && git push"
