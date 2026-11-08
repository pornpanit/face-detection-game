#!/usr/bin/env python3
"""Post-pass for the FIRST v5 run (which lacked phash dedup):
remove newly admitted rows whose phash matches an OLD (v4.1) pool phash.

Idempotent; run after expand_pool_v5.py's first run only.
Run: cd ai-detective-openhouse && ../venv/bin/python scripts/v5_phash_dedup.py
"""
import csv
import json
import subprocess
from pathlib import Path

REPO = Path(__file__).resolve().parent.parent
MANIFEST = REPO / "public/assets/pool_manifest.csv"
BACKUP = REPO / "data/pipeline/pool_manifest_v4_1.csv"
FACES = REPO / "public/assets/faces"

old_ph = set()
with open(BACKUP, newline="", encoding="utf-8") as f:
    for r in csv.DictReader(f):
        if r.get("phash"):
            old_ph.add(r["phash"])

rows = list(csv.DictReader(open(MANIFEST, newline="", encoding="utf-8")))
old_ids = set()
with open(BACKUP, newline="", encoding="utf-8") as f:
    old_ids = {r["image_id"] for r in csv.DictReader(f)}

drop = [r for r in rows if r["image_id"] not in old_ids and r.get("phash") in old_ph]
print(f"manifest rows: {len(rows)} · old rows: {len(old_ids)} · new phash-dupes to drop: {len(drop)}")
if not drop:
    print("clean — nothing to do")
    raise SystemExit

keep = [r for r in rows if not (r["image_id"] not in old_ids and r.get("phash") in old_ph)]
HEADER = list(rows[0].keys())
tmp = MANIFEST.with_suffix(".csv.tmp")
with open(tmp, "w", newline="", encoding="utf-8") as f:
    w = csv.DictWriter(f, fieldnames=HEADER)
    w.writeheader()
    w.writerows(keep)
tmp.replace(MANIFEST)

creds = json.loads(subprocess.run(
    ["sudo", "cat", "/home/lab/face-detection/secrets/db_credentials.json"],
    capture_output=True, text=True, check=True).stdout)["research_db"]
import psycopg2
con = psycopg2.connect(host=creds["host"], port=creds["port"], dbname=creds["db"],
                       user=creds["user"], password=creds["password"])
cur = con.cursor()
cur.execute("DELETE FROM images WHERE image_id = ANY(%s)", [[r["image_id"] for r in drop]])
deleted = cur.rowcount
con.commit()
cur.execute("SELECT count(*) FROM images")
print(f"DB rows deleted: {deleted} · images table now: {cur.fetchone()[0]}")
con.close()

for r in drop:
    p = FACES / f"{r['image_id']}.jpg"
    if p.exists():
        p.unlink()
print(f"files removed from faces/: {len(drop)}")
