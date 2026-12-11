#!/usr/bin/env python3
"""
build_pair_candidates.py — similarity-matched pairing support (schema v5).

For every AI image in a pool CSV, computes its top-N most-similar same-gender
REAL images (SFace 128-d embedding cosine; YuNet face detection + 5-point
landmarks). `api/lib.php → generate_plan()` uses the `pair_candidates` table
to pair each Round-1 AI face with its most similar available same-gender real
face (within the claimed set), falling back to the original random pairing
whenever no eligible candidate exists — sessions never fail.

Practice images are excluded (the practice pair is fixed by design).

Run from the repo root with the analysis venv (pandas + numpy + opencv):
    ../venv/bin/python scripts/build_pair_candidates.py \
        [--pool data/pool_reference/pool.csv] [--top 20] \
        [--cache /tmp/sface_cache.npz] [--ingest]

Outputs:
    data/pipeline/pair_candidates.csv   ai_image_id, real_image_id, cosine, rank
    [--ingest]  replaces the pair_candidates table in the research DB
                (schema v5; credentials read via sudo from
                ../../secrets/db_credentials.json → research_db)

The optional npz cache stores {ids, feats, ratios} so repeated runs skip the
embedding pass. Full-pool coverage (112,226 images) runs the same command
with --pool pointing at a manifest-style CSV (image_id,file,model,gender).
"""
from pathlib import Path
import argparse
import json
import subprocess
import sys

import cv2
import numpy as np
import pandas as pd

HERE = Path(__file__).resolve().parent          # scripts/
ROOT = HERE.parent                              # repo root
FACES = ROOT / "public/assets/faces"
CREDS = ROOT.parent / "secrets/db_credentials.json"
OUT_CSV = ROOT / "data/pipeline/pair_candidates.csv"


def find_attr_models() -> Path:
    for cand in (ROOT.parent / "attr_models", ROOT / "attr_models",
                 Path("/home/lab/face-detection/attr_models")):
        if (cand / "yunet.onnx").is_file():
            return cand
    sys.exit("attr_models/ (yunet.onnx + face_recognition_sface_2021.onnx) not found")


ATTR = find_attr_models()


def face_data(df: pd.DataFrame, cache: Path | None):
    """YuNet + SFace embeddings for every pool image; returns {iid: 128-d vec}."""
    have = {}
    if cache is not None and cache.exists():
        z = np.load(cache)
        have = {str(i): z["feats"][k] for k, i in enumerate(z["ids"])}
        print(f"cache: {len(have):,} embeddings loaded")
    yunet = cv2.FaceDetectorYN.create(str(ATTR / "yunet.onnx"), "", (320, 320),
                                      score_threshold=0.6)
    sface = cv2.FaceRecognizerSF.create(str(ATTR / "face_recognition_sface_2021.onnx"), "")
    out, failed = dict(have), 0
    todo = [r for r in df.itertuples(index=False) if r.image_id not in have]
    for k, r in enumerate(todo):
        img = cv2.imread(str(FACES / Path(r.file).name))
        if img is None:
            failed += 1
            continue
        h, w = img.shape[:2]
        yunet.setInputSize((w, h))
        res = yunet.detect(img)
        if res[1] is None:
            failed += 1
            continue
        out[r.image_id] = sface.feature(sface.alignCrop(img, res[1][0])).flatten()
        if (k + 1) % 1000 == 0:
            print(f"  embeddings: {k + 1}/{len(todo)} …")
    print(f"faces found: {len(out):,}/{len(df):,} (failed: {failed})")
    if cache is not None and todo:
        ids = np.array(list(out.keys()))
        np.savez_compressed(cache, ids=ids, feats=np.stack(list(out.values())))
        print(f"cache updated: {cache}")
    return out, failed


def build_candidates(df: pd.DataFrame, feats: dict, top: int) -> pd.DataFrame:
    pool = df[df["role"] == "pool"]
    rows = []
    for gender in ("Male", "Female"):
        ai = pool[(pool["is_ai"] == 1) & (pool["gender"] == gender)]
        re = pool[(pool["is_ai"] == 0) & (pool["gender"] == gender)]
        ai_ids = [i for i in ai["image_id"] if i in feats]
        re_ids = [i for i in re["image_id"] if i in feats]
        if not ai_ids or not re_ids:
            continue
        A = np.stack([feats[i] for i in ai_ids])
        R = np.stack([feats[i] for i in re_ids])
        A = A / np.linalg.norm(A, axis=1, keepdims=True)
        R = R / np.linalg.norm(R, axis=1, keepdims=True)
        cos = A @ R.T                                   # (n_ai, n_real)
        k = min(top, cos.shape[1])
        idx = np.argpartition(-cos, k - 1, axis=1)[:, :k]
        for a, cols in enumerate(idx):
            cand = sorted(((cos[a, c], re_ids[c]) for c in cols), reverse=True)
            for rank, (c, rid) in enumerate(cand, start=1):
                rows.append((ai_ids[a], rid, float(c), rank))
        print(f"  {gender}: {len(ai_ids):,} AI × {len(re_ids):,} real → top-{k}")
    out = pd.DataFrame(rows, columns=["ai_image_id", "real_image_id", "cosine", "rank"])
    return out.sort_values(["ai_image_id", "rank"]).reset_index(drop=True)


def ingest(candidates: pd.DataFrame) -> None:
    creds = json.loads(subprocess.run(["sudo", "cat", str(CREDS)], capture_output=True,
                                      text=True, check=True).stdout)["research_db"]
    import io
    import psycopg2
    con = psycopg2.connect(host=creds["host"], port=creds["port"], dbname=creds["db"],
                           user=creds["user"], password=creds["password"])
    with con, con.cursor() as cur:
        cur.execute("""CREATE TABLE IF NOT EXISTS pair_candidates (
                         ai_image_id TEXT NOT NULL, real_image_id TEXT NOT NULL,
                         cosine REAL NOT NULL, rank SMALLINT NOT NULL,
                         PRIMARY KEY (ai_image_id, rank))""")
        cur.execute("TRUNCATE pair_candidates")
        buf = io.StringIO()
        candidates.to_csv(buf, index=False, header=False, float_format="%.6f")
        buf.seek(0)
        cur.copy_from(buf, "pair_candidates", sep=",",
                      columns=("ai_image_id", "real_image_id", "cosine", "rank"))
    con.close()
    print(f"ingested {len(candidates):,} candidates into {creds['db']}.pair_candidates")


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--pool", default="data/pool_reference/pool.csv",
                    help="pool CSV with image_id,file,gender,role,is_ai")
    ap.add_argument("--top", type=int, default=20)
    ap.add_argument("--cache", default=None, help="npz embedding cache (optional)")
    ap.add_argument("--ingest", action="store_true", help="write into the research DB")
    args = ap.parse_args()

    df = pd.read_csv(ROOT / args.pool)
    if "is_ai" not in df.columns:                       # manifest-style CSV
        df["is_ai"] = (df["source"] != "real").astype(int)
    print(f"pool: {len(df):,} images from {args.pool}")
    feats, _ = face_data(df, Path(args.cache) if args.cache else None)
    print("building candidates …")
    cand = build_candidates(df, feats, args.top)
    OUT_CSV.parent.mkdir(parents=True, exist_ok=True)
    cand.to_csv(OUT_CSV, index=False)
    print(f"wrote {OUT_CSV} ({len(cand):,} rows)")
    if args.ingest:
        ingest(cand)


if __name__ == "__main__":
    main()
