#!/usr/bin/env python3
"""Event pool builder (M4): 7-model pool from PreSocial tars + reused FFHQ reals.

New file — original pipeline scripts are reused UNMODIFIED via subprocess/import.

Stages (run in order):
  sample    --model sg1 --count 2700   extract tar -> sample -> append CSV -> delete extraction
  label                                  gender-label all candidates (YuNet + Caffe)
  process                                768px / 80-150KB + phash dedup
  assemble                              QA v3 (imports framing_ok from qa_pool) ->
                                        new 9-col manifest + asset sync (keeps FFHQ reals)

Mapping: PreSocial_Fake_StyleGAN -> sg1 (SG2 arrives later as top-up),
StyleGAN3 -> sg3, 5 diffusion tars -> sd15/sd21/sd3/sdxl/flux.
Family quotas: gan 2,700 (1,350 x sg1/sg3), diffusion 2,700 (540 x 5), real 2,000 reused.
"""
import argparse
import csv
import json
import random
import shutil
import subprocess
import sys
from collections import defaultdict
from multiprocessing import Pool
from pathlib import Path

REPO = Path(__file__).resolve().parent.parent
EXTRACT_ROOT = Path("/home/lab/face-detection/dataset_extract")
CAND = REPO / "data/pipeline/candidates_event.csv"
LABELED = REPO / "data/pipeline/candidates_event_labeled.csv"
REPORT = REPO / "data/pipeline/processed_report_event.csv"
MANIFEST = REPO / "public/assets/pool_manifest.csv"
OLD_MANIFEST_KEEP = REPO / "data/pipeline/pool_manifest_old8col.csv"

TARS = {
    "sg1":  "/home/lab/Desktop/dataset/PreSocial_Fake_StyleGAN.tar.gz",
    "sg3":  "/home/lab/Desktop/dataset/PreSocial_Fake_StyleGAN3.tar.gz",
    "sd15": "/home/lab/Desktop/dataset/PreSocial_Fake_StableDiffusion1.5.tar.gz",
    "sd21": "/home/lab/Desktop/dataset/PreSocial_Fake_StableDiffusion2.tar.gz",
    "sd3":  "/home/lab/Desktop/dataset/PreSocial_Fake_StableDiffusion3.tar.gz",
    "sdxl": "/home/lab/Desktop/dataset/PreSocial_Fake_StableDiffusionXL.tar.gz",
    "flux": "/home/lab/Desktop/dataset/PreSocial_Fake_FLUX.1.tar.gz",
    "sg2":  "/home/lab/Desktop/dataset/PreSocial_Fake_StyleGAN2.tar.gz",
    "ffhq": "/home/lab/Desktop/dataset/PreSocial_Real_FFHQ.tar.gz",
}
MODEL_SOURCE = {"sg1": "gan", "sg2": "gan", "sg3": "gan",
                "sd15": "diffusion", "sd21": "diffusion", "sd3": "diffusion",
                "sdxl": "diffusion", "flux": "diffusion", "ffhq": "real"}
# per (model, gender) pool targets; availability caps below target when a cell is exhausted
TARGETS = {("sg1", "Male"): 2000, ("sg1", "Female"): 2000,
           ("sg2", "Male"): 2000, ("sg2", "Female"): 2000,
           ("sg3", "Male"): 2000, ("sg3", "Female"): 2000,
           ("ffhq", "Male"): 2500, ("ffhq", "Female"): 2500,
           ("sd15", "Male"): 600, ("sd21", "Male"): 600, ("sd3", "Male"): 600,
           ("sdxl", "Male"): 600, ("flux", "Male"): 600,
           ("sd15", "Female"): 270, ("sd21", "Female"): 270, ("sd3", "Female"): 270,
           ("sdxl", "Female"): 270, ("flux", "Female"): 270}
PRACTICE_PER_CELL = 2
SEED = 20261103


def cmd_sample(model: str, count: int):
    dest = EXTRACT_ROOT / model
    dest.mkdir(parents=True, exist_ok=True)
    print(f"[{model}] extracting {TARS[model]} ...", flush=True)
    subprocess.run(["tar", "-I", "pigz", "-xf", TARS[model], "-C", str(dest)], check=True)
    social = dest / "PreSocial"
    model_dir = next(d for rf in sorted(social.iterdir()) if rf.is_dir()
                     for d in sorted(rf.iterdir()) if d.is_dir())
    faces = model_dir / "faces"
    scan_dir = faces if faces.is_dir() else model_dir  # StyleGAN tars: psi subdirs, no faces/
    print(f"[model] scanning {scan_dir}", flush=True)

    src_json = EXTRACT_ROOT / f"sources_{model}.json"
    src_json.write_text(json.dumps([{"source": model, "psi": "", "path": str(scan_dir)}]))
    out_csv = EXTRACT_ROOT / f"cand_{model}.csv"
    subprocess.run([sys.executable, str(REPO / "scripts/sample_candidates.py"),
                    "--out", str(out_csv), "--counts", f"{model}={count}",
                    "--sources", str(src_json)], check=True, cwd=REPO)

    with open(out_csv, newline="", encoding="utf-8") as f:
        rows = list(csv.DictReader(f))
    # drop junk (Synology thumbnails etc.) and ids already sampled (psi-subdir stem collisions)
    rows = [r for r in rows if "SYNOFILE" not in r["cand_id"].upper()]
    existing = set()
    if CAND.exists():
        with open(CAND, newline="", encoding="utf-8") as f:
            existing = {r["cand_id"] for r in csv.DictReader(f)}
    seen = set(existing)
    rows = [r for r in rows if not (r["cand_id"] in seen or seen.add(r["cand_id"]))]
    # stage the sampled raw files BEFORE deleting the extraction (paths must stay valid)
    staging = REPO / "data/raw" / model
    staging.mkdir(parents=True, exist_ok=True)
    for r in rows:
        src = Path(r["path"])
        dst = staging / src.name
        shutil.copy2(src, dst)
        r["path"] = str(dst)
    new = not CAND.exists()
    CAND.parent.mkdir(parents=True, exist_ok=True)
    with open(CAND, "a", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, fieldnames=["cand_id", "source", "psi", "path"])
        if new:
            w.writeheader()
        w.writerows(rows)
    shutil.rmtree(dest)
    total = sum(1 for _ in open(CAND)) - 1
    print(f"[{model}] +{len(rows)} candidates (cumulative {total}); extraction removed", flush=True)


def cmd_label(inp=None, out=None):
    subprocess.run([sys.executable, str(REPO / "scripts/label_gender.py"),
                    "--in", str(inp or CAND), "--out", str(out or LABELED), "--workers", "12"],
                   check=True, cwd=REPO)


def cmd_process(inp=None, report=None):
    subprocess.run([sys.executable, str(REPO / "scripts/process_images.py"),
                    "--in", str(inp or LABELED), "--report", str(report or REPORT), "--workers", "12"],
                   check=True, cwd=REPO)


def cmd_topup_prep():
    """Write the delta CSV: candidates not yet in the labeled set."""
    with open(CAND, newline="", encoding="utf-8") as f:
        cands = list(csv.DictReader(f))
    done = set()
    for lab_file in (REPO / "data/pipeline").glob("candidates*_labeled.csv"):
        with open(lab_file, newline="", encoding="utf-8") as f:
            done |= {r["cand_id"] for r in csv.DictReader(f)}
    todo = [r for r in cands if r["cand_id"] not in done]
    out = REPO / "data/pipeline/candidates_topup.csv"
    with open(out, "w", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, fieldnames=["cand_id", "source", "psi", "path"])
        w.writeheader(); w.writerows(todo)
    print(f"topup: {len(todo)} new candidates (of {len(cands)} total, {len(done)} already labeled) -> {out}")


def _qa(path):
    sys.path.insert(0, str(REPO / "scripts"))
    from qa_pool import framing_ok
    return path, framing_ok(path)


def cmd_assemble():
    sys.path.insert(0, str(REPO / "scripts"))
    from qa_pool import framing_ok  # noqa: F401  (workers import it themselves)

    reports = sorted((REPO / "data/pipeline").glob("processed_report_event*.csv"))
    cands, seen_ids = [], set()
    for rep in reports:
        with open(rep, newline="", encoding="utf-8") as f:
            for r in csv.DictReader(f):
                if not r["status"].startswith("ok") or "SYNOFILE" in r["cand_id"].upper():
                    continue
                if r["cand_id"] in seen_ids:
                    continue
                seen_ids.add(r["cand_id"])
                cands.append(r)
    print(f"assembling from {len(cands)} processed-ok candidates ({len(reports)} reports) ...", flush=True)

    jobs = [str(REPO / "data/processed" / f"{r['cand_id']}.jpg") for r in cands]
    with Pool(8) as pool:
        results = pool.map(_qa, jobs, chunksize=25)
    verdict = dict(results)

    passed = defaultdict(list)
    for r in cands:
        if verdict.get(str(REPO / "data/processed" / f"{r['cand_id']}.jpg"), (False,))[0]:
            passed[(r["source"], r["gender"])].append(r)
    caps = {k: len(v) - PRACTICE_PER_CELL for k, v in passed.items()}
    print("QA-pass per cell:", {f"{k[0]}-{k[1]}": v for k, v in sorted(caps.items())})

    rng = random.Random(SEED)
    fake_rows = []
    for (src_model, gender), rows in sorted(passed.items()):
        n = min(TARGETS.get((src_model, gender), 270), caps[(src_model, gender)])
        n -= n % 2
        rng.shuffle(rows)
        practice = rows[:PRACTICE_PER_CELL]
        pool_rows = rows[PRACTICE_PER_CELL:PRACTICE_PER_CELL + n]
        for role, group in (("practice", practice), ("pool", pool_rows)):
            for r in group:
                fake_rows.append({
                    "image_id": r["cand_id"], "file": f"faces/{r['cand_id']}.jpg",
                    "source": MODEL_SOURCE.get(src_model, "diffusion"), "model": src_model,
                    "psi": "", "gender": r["gender"], "gender_conf": r["gender_conf"],
                    "role": role, "phash": r["phash"]})

    # carry the FFHQ reals + their practice rows forward from the deployed pool
    if not OLD_MANIFEST_KEEP.exists():
        shutil.copy2(MANIFEST, OLD_MANIFEST_KEEP)
    real_rows = []
    with open(OLD_MANIFEST_KEEP, newline="", encoding="utf-8") as f:
        for r in csv.DictReader(f):
            if r["source"] == "real":
                real_rows.append({"image_id": r["image_id"], "file": r["file"],
                                  "source": "real", "model": "ffhq", "psi": r.get("psi", ""),
                                  "gender": r["gender"], "gender_conf": r["gender_conf"],
                                  "role": r["role"], "phash": r["phash"]})

    final_rows = real_rows + fake_rows
    fields = ["image_id", "file", "source", "model", "psi", "gender", "gender_conf", "role", "phash"]
    MANIFEST.parent.mkdir(parents=True, exist_ok=True)
    with open(MANIFEST, "w", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, fieldnames=fields)
        w.writeheader()
        w.writerows(final_rows)
    shutil.copy2(MANIFEST, REPO / "data/pipeline/pool_manifest.csv")

    # asset sync: copy new, keep wanted (reals stay), delete the rest
    assets = REPO / "public/assets/faces"
    assets.mkdir(parents=True, exist_ok=True)
    wanted, copied = set(), 0
    for r in final_rows:
        dst = assets / f"{r['image_id']}.jpg"
        if not dst.exists():
            src_file = REPO / "data/processed" / f"{r['image_id']}.jpg"
            if src_file.exists():
                shutil.copy2(src_file, dst)
                copied += 1
        wanted.add(dst.name)
    removed = 0
    for f in assets.glob("*.jpg"):
        if f.name not in wanted:
            f.unlink()
            removed += 1

    tally = defaultdict(int)
    for r in final_rows:
        if r["role"] == "pool":
            tally[(r["source"], r["model"], r["gender"])] += 1
    print(f"\nmanifest rows {len(final_rows)} (pool {sum(tally.values())}, "
          f"practice {len(final_rows) - sum(tally.values())})")
    for k in sorted(tally):
        print(f"  pool {k[0]:9s} {k[1]:5s} {k[2]:7s} -> {tally[k]}")
    print(f"assets: copied {copied}, removed {removed}, total files {len(wanted)}")


def main():
    ap = argparse.ArgumentParser()
    sub = ap.add_subparsers(dest="cmd", required=True)
    s = sub.add_parser("sample")
    s.add_argument("--model", required=True, choices=list(TARS))
    s.add_argument("--count", type=int, required=True)
    lp = sub.add_parser("label");  lp.add_argument("--in", dest="inp");  lp.add_argument("--out", dest="out")
    pp = sub.add_parser("process"); pp.add_argument("--in", dest="inp"); pp.add_argument("--report", dest="report")
    sub.add_parser("topup-prep")
    sub.add_parser("assemble")
    args = ap.parse_args()
    if args.cmd == "sample":
        cmd_sample(args.model, args.count)
    elif args.cmd == "label":
        cmd_label(args.inp, args.out)
    elif args.cmd == "process":
        cmd_process(args.inp, args.report)
    elif args.cmd == "topup-prep":
        cmd_topup_prep()
    else:
        cmd_assemble()


if __name__ == "__main__":
    main()
