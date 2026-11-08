#!/bin/bash
# Nightly PostgreSQL backups for the AI Detective research DBs (prod + dev).
# Implements what RUNBOOK.md documents: nightly 02:30, both DBs, 14-day retention
# -> /home/lab/face-detection/backups/nightly-<db>-<date>.dump
#
# Runs as root via systemd (face-detect-backup.service + .timer) — pg_dump itself
# runs as the postgres OS user (peer auth over the local socket).
# Manual run:  sudo systemctl start face-detect-backup.service
# Check:       systemctl list-timers face-detect-backup.timer
set -euo pipefail

BACKUP_DIR=/home/lab/face-detection/backups
STAMP=$(date +%F)
DAYS=14

mkdir -p "$BACKUP_DIR"
for db in facedetect facedetect_dev; do
  runuser -u postgres -- pg_dump -Fc -d "$db" -f "$BACKUP_DIR/nightly-${db}-${STAMP}.dump"
done

# prune ONLY nightly-* dumps past retention — manual / pre-share backups are never touched
find "$BACKUP_DIR" -name 'nightly-*.dump' -mtime +$((DAYS - 1)) -delete

# sanity: every dump from tonight must be non-trivial (guards against silent empty dumps)
if find "$BACKUP_DIR" -name "nightly-*-${STAMP}.dump" -size -100k | grep -q .; then
  echo "ERROR: suspiciously small dump for ${STAMP}" >&2
  exit 1
fi
ls -lh "$BACKUP_DIR"/nightly-*-"${STAMP}".dump
