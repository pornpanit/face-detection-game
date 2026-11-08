#!/usr/bin/env python3
"""Estimate age / head-pose / expression for every row of the images table and
persist them as the v3 columns on images (age_est, pose_yaw, pose_roll, emotion,
emotion_conf).  Read-only on the image pool; writes only to the DB columns and a
local cache.  Idempotent + resumable — safe to kill and rerun.

  cache: /home/lab/face-detection/attr_cache.csv      (estimation progress)
  log:   /home/lab/face-detection/estimate_progress.log

Run:  cd /home/lab/face-detection && ./venv/bin/python \
        ai-detective-openhouse/scripts/estimate_attributes.py

Models (in /home/lab/face-detection/attr_models):
  yunet.onnx            face + 5 landmarks  (OpenCV Zoo, 2023-03)
  age_net.caffemodel    apparent age, 8 buckets (Levi & Hassner 2015, via learnopencv)
  emotion_ferplus.onnx  8-class expression (ONNX model zoo, EmotionFERPlus-8)

Outputs are approximate covariates for exploratory analysis — not ground truth.
"""
import csv
import json
import math
import os
import subprocess
import sys
import time

import cv2
import numpy as np

ROOT = "/home/lab/face-detection"
MODELS = f"{ROOT}/attr_models"
ASSETS = f"{ROOT}/prod-public/assets"  # symlinked pool — READ ONLY
CACHE = f"{ROOT}/attr_cache.csv"
LOG = f"{ROOT}/estimate_progress.log"

CACHE_HEADER = ["image_id", "ok", "age_est", "pose_yaw", "pose_roll", "emotion", "emotion_conf"]
AGE_BUCKETS = ["0-2", "4-6", "8-12", "15-20", "25-32", "38-43", "48-53", "60+"]
AGE_MID = [1, 5, 10, 18, 28, 40, 50, 65]
EMOTIONS = ["neutral", "happiness", "surprise", "sadness", "anger", "disgust", "fear", "contempt"]
AGE_MEAN = (78.4263377603, 87.7689143744, 114.895847746)  # official age_net preprocessing


def log(msg):
    line = f"[{time.strftime('%Y-%m-%d %H:%M:%S')}] {msg}"
    print(line, flush=True)
    with open(LOG, "a") as f:
        f.write(line + "\n")


def connect():
    creds = json.loads(
        subprocess.run(
            ["sudo", "cat", f"{ROOT}/secrets/db_credentials.json"],
            capture_output=True, text=True, check=True,
        ).stdout
    )["research_db"]
    import psycopg2

    return psycopg2.connect(
        host=creds["host"], port=creds["port"], dbname=creds["db"],
        user=creds["user"], password=creds["password"],
    )


def load_cache():
    done = {}
    if os.path.exists(CACHE):
        with open(CACHE) as f:
            for row in csv.DictReader(f):
                done[row["image_id"]] = row
    return done


def save_cache(done):
    tmp = CACHE + ".tmp"
    with open(tmp, "w", newline="") as f:
        w = csv.DictWriter(f, fieldnames=CACHE_HEADER)
        w.writeheader()
        for image_id in sorted(done):
            w.writerow(done[image_id])
    os.replace(tmp, CACHE)


def estimate(img, det, age_net, emo_net):
    """Return dict(ok, age_est, pose_yaw, pose_roll, emotion, emotion_conf)."""
    h, w = img.shape[:2]
    det.setInputSize((w, h))
    _, faces = det.detect(img)

    if faces is None or len(faces) == 0:
        # no face found — still estimate age/emotion from the whole image, no pose
        face, yaw, roll = img, None, None
        ok = 0
    else:
        f = faces[0]
        x, y, bw, bh = f[:4].astype(int)
        lm = f[4:14].reshape(5, 2)  # L eye, R eye, nose tip, mouth L, mouth R
        L, R, N = lm[0], lm[1], lm[2]
        d = float(np.linalg.norm(R - L))
        yaw = float((N[0] - (L[0] + R[0]) / 2) / d) if d > 1 else None
        roll = float(math.degrees(math.atan2(R[1] - L[1], R[0] - L[0])))
        pad = int(0.25 * max(bw, bh))
        face = img[max(0, y - pad): y + bh + pad, max(0, x - pad): x + bw + pad]
        ok = 1

    blob = cv2.dnn.blobFromImage(face, 1.0, (227, 227), AGE_MEAN, swapRB=False)
    age_net.setInput(blob)
    age_est = AGE_MID[int(np.argmax(age_net.forward()))]

    gray = cv2.cvtColor(face, cv2.COLOR_BGR2GRAY)
    eblob = cv2.dnn.blobFromImage(gray, 1.0 / 255, (64, 64), swapRB=False)
    emo_net.setInput(eblob)
    probs = emo_net.forward().flatten()
    probs = np.exp(probs - probs.max())
    probs /= probs.sum()
    k = int(np.argmax(probs))

    return {
        "ok": ok,
        "age_est": age_est,
        "pose_yaw": "" if yaw is None else round(yaw, 4),
        "pose_roll": "" if roll is None else round(roll, 2),
        "emotion": EMOTIONS[k],
        "emotion_conf": round(float(probs[k]), 4),
    }


def main():
    t0 = time.time()
    log(f"start — loading models from {MODELS}")
    det = cv2.FaceDetectorYN.create(f"{MODELS}/yunet.onnx", "", (320, 320), score_threshold=0.6)
    age_net = cv2.dnn.readNetFromCaffe(f"{MODELS}/age_deploy.prototxt", f"{MODELS}/age_net.caffemodel")
    emo_net = cv2.dnn.readNetFromONNX(f"{MODELS}/emotion_ferplus.onnx")

    con = connect()
    cur = con.cursor()
    cur.execute("SELECT image_id, file FROM images ORDER BY image_id")
    rows = cur.fetchall()
    log(f"images table: {len(rows)} rows")

    done = load_cache()
    log(f"cache: {len(done)} already estimated")

    todo = [(i, fp) for i, fp in rows if i not in done]
    n_fail_read, n_fail_face = 0, 0
    for n, (image_id, rel) in enumerate(todo, 1):
        try:
            img = cv2.imread(f"{ASSETS}/{rel}")
            if img is None:
                r = {"ok": -1, "age_est": "", "pose_yaw": "", "pose_roll": "",
                     "emotion": "", "emotion_conf": ""}
                n_fail_read += 1
            else:
                r = estimate(img, det, age_net, emo_net)
                if r["ok"] == 0:
                    n_fail_face += 1
        except Exception as e:  # never let one bad image stop the run
            log(f"ERROR {image_id}: {e}")
            r = {"ok": -1, "age_est": "", "pose_yaw": "", "pose_roll": "",
                 "emotion": "", "emotion_conf": ""}
            n_fail_read += 1
        done[image_id] = {"image_id": image_id, **r}
        if n % 200 == 0 or n == len(todo):
            save_cache(done)
            rate = n / max(time.time() - t0, 1e-9)
            eta = (len(todo) - n) / max(rate, 1e-9) / 60
            log(f"{n}/{len(todo)} estimated ({rate:.1f}/s, ETA {eta:.1f} min) "
                f"unreadable={n_fail_read} no-face={n_fail_face}")

    # ---- persist to DB (only rows not yet updated there) ----
    cur.execute("SELECT image_id FROM images WHERE emotion_conf IS NOT NULL")
    already = {r[0] for r in cur.fetchall()}
    pending = [
        (d["image_id"], d["age_est"] or None, d["pose_yaw"] or None, d["pose_roll"] or None,
         d["emotion"] or None, d["emotion_conf"] or None)
        for d in done.values() if d["image_id"] not in already and d["ok"] != -1
    ]
    log(f"updating DB: {len(pending)} rows")
    upd = ("UPDATE images SET age_est=%s, pose_yaw=%s, pose_roll=%s, emotion=%s, "
           "emotion_conf=%s WHERE image_id=%s")
    B = 500
    for i in range(0, len(pending), B):
        batch = [(a, y, r, e, c, iid) for (iid, a, y, r, e, c) in pending[i:i + B]]
        cur.executemany(upd, batch)
        con.commit()
        log(f"  committed rows {i + len(batch)}/{len(pending)}")

    cur.execute("SELECT count(*) FROM images WHERE emotion_conf IS NOT NULL")
    log(f"DONE in {(time.time() - t0) / 60:.1f} min — images annotated in DB: {cur.fetchone()[0]}/{len(rows)}")
    con.close()


if __name__ == "__main__":
    main()
