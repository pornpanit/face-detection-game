#!/usr/bin/env python3
"""Pool v5 — admit EVERY on-disk processed candidate that passes all pool criteria.

Criteria (identical to the v4 build, no per-cell quotas this time):
  1. processed file exists          (data/processed/<cand_id>.jpg — already passed processing)
  2. gender label ok                (conf >= 0.70 from label CSVs, or inline YuNet+gender net)
  3. framing QA v3                  (qa_pool.framing_ok — same gates as the event build)

Existing 22,751 manifest rows are kept byte-identical (event data references them).
New rows: image_id = file stem, files copied to public/assets/faces/, inserted into
the images table (ON CONFLICT DO NOTHING — idempotent), last_used_at NULL so the
session planner's never-used-first rule picks them up automatically.

Resumable: verdict cache at data/pipeline/v5_verdicts.csv
Run:  cd ai-detective-openhouse && ../venv/bin/python scripts/expand_pool_v5.py
"""
import csv
import json
import re
import shutil
import subprocess
import sys
import time
from collections import Counter, defaultdict
from multiprocessing import Pool
from pathlib import Path

import cv2  # noqa: F401  (workers import qa_pool which needs cv2)

REPO = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(REPO / "scripts"))

PROCESSED = REPO / "data/processed"
FACES = REPO / "public/assets/faces"
MANIFEST = REPO / "public/assets/pool_manifest.csv"
VERDICTS = REPO / "data/pipeline/v5_verdicts.csv"
MANIFEST_BACKUP = REPO / "data/pipeline/pool_manifest_v4_1.csv"
LOG = REPO / "data/pipeline/v5_summary.txt"

MODEL_SOURCE = {"sg1": "gan", "sg2": "gan", "sg3": "gan",
                "sd15": "diffusion", "sd21": "diffusion", "sd3": "diffusion",
                "sdxl": "diffusion", "flux": "diffusion", "ffhq": "real"}
ID_RE = re.compile(r"^(sg1|sg2|sg3|sd15|sd21|sd3|sdxl|flux|ffhq)_\d+$")
HEADER = ["image_id", "file", "source", "model", "psi", "gender", "gender_conf", "role", "phash"]


def log(msg):
    line = f"[{time.strftime('%H:%M:%S')}] {msg}"
    print(line, flush=True)


def load_labels():
    """cand_id -> (gender, gender_conf, status) from every labeled CSV."""
    labels = {}
    for f in sorted((REPO / "data/pipeline").glob("*labeled*.csv")):
        try:
            with open(f, newline="", encoding="utf-8") as fh:
                for r in csv.DictReader(fh):
                    if r.get("cand_id") and r["cand_id"] not in labels:
                        labels[r["cand_id"]] = (r.get("gender", ""), r.get("gender_conf", ""),
                                                r.get("status", ""))
        except Exception as e:
            log(f"warn: {f.name}: {e}")
    return labels


def load_phashes():
    """cand_id -> phash from every processing report (incl. overnight_*_report)."""
    ph = {}
    for f in sorted((REPO / "data/pipeline").glob("*report*.csv")):
        try:
            with open(f, newline="", encoding="utf-8") as fh:
                for r in csv.DictReader(fh):
                    if r.get("cand_id") and r.get("phash") and r["cand_id"] not in ph:
                        ph[r["cand_id"]] = r["phash"]
        except Exception:
            pass
    return ph


def phash_fallback(path):
    import imagehash
    from PIL import Image
    return str(imagehash.phash(Image.open(path)))  # same format process_images.py writes


def _qa(stem):
    from qa_pool import framing_ok
    p, reason = framing_ok(str(PROCESSED / f"{stem}.jpg"))
    return stem, p, reason


def main():
    t0 = time.time()
    import pandas  # noqa: F401  (label_gender imports nothing heavy; keep minimal)

    log("== pool v5 expansion (on-disk candidates, no quotas) ==")
    with open(MANIFEST, newline="", encoding="utf-8") as f:
        old_rows = list(csv.DictReader(f))
    old_ids = {r["image_id"] for r in old_rows}
    log(f"existing manifest: {len(old_rows)} rows ({len(old_ids)} ids)")

    labels = load_labels()
    phashes = load_phashes()
    log(f"labels loaded: {len(labels)} · phashes loaded: {len(phashes)}")

    files = sorted(PROCESSED.glob("*.jpg"))
    todo = [p.stem for p in files if ID_RE.match(p.stem) and p.stem not in old_ids]
    log(f"on-disk processed files: {len(files)} → new candidates (not in pool): {len(todo)}")

    # ---- gender gate -------------------------------------------------------
    labeled_ok, need_label, dropped = [], [], 0
    for stem in todo:
        g = labels.get(stem)
        if g is None:
            need_label.append(stem)
        elif g[2] == "ok" and g[0] in ("Male", "Female"):
            labeled_ok.append((stem, g[0], float(g[1])))
        else:
            dropped += 1
    log(f"gender gate: {len(labeled_ok)} ok from CSV · {dropped} failed (low_conf/no_face) · "
        f"{len(need_label)} unlabeled → inline labeling")

    if need_label:
        import label_gender
        label_gender._init_nets()
        for i, stem in enumerate(need_label, 1):
            row = {"path": str(PROCESSED / f"{stem}.jpg")}
            try:
                r = label_gender.label_one(row)
            except Exception:
                r = {"status": "unreadable"}
            if r.get("status") == "ok" and r.get("gender") in ("Male", "Female"):
                labeled_ok.append((stem, r["gender"], float(r["gender_conf"])))
            if i % 2000 == 0:
                log(f"  inline labeling {i}/{len(need_label)}")

    # ---- framing QA v3 (resumable) ----------------------------------------
    done = {}
    if VERDICTS.exists():
        with open(VERDICTS, newline="") as f:
            for r in csv.DictReader(f):
                done[r["cand_id"]] = (r["ok"] == "1", r["reason"])
    jobs = [s for s, _, _ in labeled_ok if s not in done]
    log(f"framing QA v3: {len(jobs)} to check ({len(done)} cached)")

    for i, (stem, ok, reason) in enumerate(_batch_map(jobs), 1):
        done[stem] = (ok, reason)
        if i % 2000 == 0 or i == len(jobs):
            _save_verdicts(done)
            rate = i / max(time.time() - t0, 1e-9)
            log(f"  QA {i}/{len(jobs)} ({rate:.0f}/s) pass={sum(1 for v in done.values() if v[0])}")
    _save_verdicts(done)

    # ---- assemble new rows (phash-deduped against the old pool + within itself) ----
    old_phashes = {r["phash"] for r in old_rows if r.get("phash")}
    new_rows, add_files = [], []
    fail_reasons = Counter()
    per_cell = Counter()
    dupe_phash = 0
    for stem, gender, conf in labeled_ok:
        ok, reason = done.get(stem, (False, "not_checked"))
        if not ok:
            fail_reasons[reason.split("(")[0]] += 1
            continue
        model = stem.split("_")[0]
        ph = phashes.get(stem) or phash_fallback(PROCESSED / f"{stem}.jpg")
        if ph in old_phashes:                      # near-duplicate of an existing pool face
            dupe_phash += 1
            continue
        old_phashes.add(ph)
        new_rows.append({"image_id": stem, "file": f"faces/{stem}.jpg",
                         "source": MODEL_SOURCE[model], "model": model, "psi": "",
                         "gender": gender, "gender_conf": round(conf, 3),
                         "role": "pool", "phash": ph})
        add_files.append(stem)
        per_cell[(model, gender)] += 1

    log(f"QA survivors: {len(new_rows)} new images · phash-dupes skipped: {dupe_phash}  "
        f"(fails: {dict(fail_reasons)})")
    log("per model×gender: " + ", ".join(f"{k[0]}-{k[1]}={v}" for k, v in sorted(per_cell.items())))

    # ---- write manifest + copy files ---------------------------------------
    if not MANIFEST_BACKUP.exists():
        shutil.copy2(MANIFEST, MANIFEST_BACKUP)
        log(f"manifest backed up → {MANIFEST_BACKUP.name}")
    tmp = MANIFEST.with_suffix(".csv.tmp")
    with open(tmp, "w", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, fieldnames=HEADER)
        w.writeheader()
        w.writerows(old_rows)
        w.writerows(new_rows)
    tmp.replace(MANIFEST)
    log(f"manifest v5 written: {len(old_rows) + len(new_rows)} rows")

    for i, stem in enumerate(add_files, 1):
        dst = FACES / f"{stem}.jpg"
        if not dst.exists():
            shutil.copy2(PROCESSED / f"{stem}.jpg", dst)
        if i % 5000 == 0:
            log(f"  copied {i}/{len(add_files)} files")
    log(f"files synced → {FACES} (total {len(list(FACES.glob('*.jpg')))})")

    # ---- DB insert -----------------------------------------------------------
    creds = json.loads(subprocess.run(
        ["sudo", "cat", "/home/lab/face-detection/secrets/db_credentials.json"],
        capture_output=True, text=True, check=True).stdout)["research_db"]
    import psycopg2
    con = psycopg2.connect(host=creds["host"], port=creds["port"], dbname=creds["db"],
                           user=creds["user"], password=creds["password"])
    cur = con.cursor()
    ins = ("INSERT INTO images (image_id, file, source, model, psi, gender, gender_conf, role, phash) "
           "VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s) ON CONFLICT (image_id) DO NOTHING")
    B = 500
    inserted = 0
    for i in range(0, len(new_rows), B):
        batch = [(r["image_id"], r["file"], r["source"], r["model"], r["psi"],
                  r["gender"], r["gender_conf"], r["role"], r["phash"])
                 for r in new_rows[i:i + B]]
        cur.executemany(ins, batch)
        inserted += cur.rowcount if cur.rowcount and cur.rowcount > 0 else len(batch)
        con.commit()
    cur.execute("SELECT count(*), count(*) FILTER (WHERE role='pool') FROM images")
    total, pool_n = cur.fetchone()
    cur.execute("SELECT source, count(*) FROM images GROUP BY 1 ORDER BY 1")
    per_src = dict(cur.fetchall())
    con.close()

    summary = (f"pool v5 (on-disk expansion) — {time.strftime('%Y-%m-%d %H:%M')}\n"
               f"new images admitted: {len(new_rows)}\n"
               f"QA fails: {dict(fail_reasons)}\n"
               f"per model×gender: {dict(per_cell)}\n"
               f"DB images table: {total} rows ({pool_n} pool) — {per_src}\n"
               f"elapsed: {(time.time() - t0) / 60:.1f} min\n")
    with open(LOG, "w") as f:
        f.write(summary)
    print(summary)


def _batch_map(jobs):
    """Yield (stem, ok, reason) progressively across a worker pool."""
    if not jobs:
        return
    with Pool(8) as pool:
        yield from pool.imap_unordered(_qa, jobs, chunksize=50)


def _save_verdicts(done):
    tmp = VERDICTS.with_suffix(".csv.tmp")
    with open(tmp, "w", newline="") as f:
        w = csv.writer(f)
        w.writerow(["cand_id", "ok", "reason"])
        for stem in sorted(done):
            ok, reason = done[stem]
            w.writerow([stem, 1 if ok else 0, reason])
    tmp.replace(VERDICTS)


if __name__ == "__main__":
    main()
