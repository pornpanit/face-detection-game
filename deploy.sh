#!/bin/bash
# deploy.sh — copy tested files from dev-public to production public/
# Usage: ./deploy.sh [file1] [file2] ... (or "all" for everything)

PROD=/home/lab/face-detection/ai-detective-openhouse/public
DEV=/home/lab/face-detection/dev-public
REPO=/home/lab/face-detection/ai-detective-openhouse

echo "🚀 Deploying to production..."

if [ "$1" == "all" ]; then
    echo "  Copying ALL files from dev to prod..."
    rsync -av --delete --exclude='.git' "$DEV/" "$PROD/"
elif [ $# -eq 0 ]; then
    echo "  No files specified. Usage:"
    echo "    ./deploy.sh all                     ← deploy everything"
    echo "    ./deploy.sh experiment.js           ← deploy one file"
    echo "    ./deploy.sh experiment.js css/game.css ← deploy multiple"
    exit 1
else
    for f in "$@"; do
        echo "  Copying: $f"
        cp "$DEV/$f" "$PROD/$f"
    done
fi

# Write version info
HASH=$(cd "$REPO" && git rev-parse --short HEAD)
DATE=$(date '+%Y-%m-%d %H:%M:%S')
MSG=$(cd "$REPO" && git log -1 --format='%s')
cat > "$PROD/api/version.json" << EOF
{"version":"$HASH","deployed_at":"$DATE","message":"$MSG","environment":"production"}
EOF

echo "✅ Deployed: $HASH at $DATE"
echo "   Verify: curl http://127.0.0.1/api/version.json"
