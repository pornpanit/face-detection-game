#!/usr/bin/env python3
"""Pool v5 overnight — recover every remaining usable image from the source tars.

For each model: extract tar -> enumerate ALL un-pooled candidates -> gender-label ->
process (identical 768px/JPEG/phash pipeline) -> cleanup. Admission (framing QA +
manifest + faces + DB) is done by re-running expand_pool_v5.py afterwards — this
driver only refills data/processed with new candidates.

Safe to kill and re-run (idempotent): extraction + candidates CSV + processed files
persist; already-processed cand_ids are skipped on the next run.

Run:  cd ai-detective-openhouse && nice -n 15 ../venv/bin/python scripts/expand_pool_v5_overnight.py
Log:  data/pipeline/overnight.log
"""
import csv
import json
import shutil
import subprocess
import sys
import time
from pathlib import Path

REPO = Path(__file__).resolve().parent.parent
VENV_PY = str(REPO.parent / "venv/bin/python")   # NO .resolve(): the venv python is a SYMLINK
#                                               # to the system interpreter — resolving it escapes the venv
EXTRACT_ROOT = Path("/home/lab/face-detection/dataset_extract")
MANIFEST = REPO / "public/assets/pool_manifest.csv"
LOGFILE = REPO / "data/pipeline/overnight.log"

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
MODEL_ORDER = ["sg1", "sg3", "sd15", "sd21", "sd3", "sdxl", "flux", "sg2", "ffhq"]
EXTS = {".png", ".jpg", ".jpeg", ".webp", ".bmp"}


def log(msg):
    line = f"[{time.strftime('%Y-%m-%d %H:%M:%S')}] {msg}"
    print(line, flush=True)
    with open(LOGFILE, "a") as f:
        f.write(line + "\n")


def manifest_ids():
    with open(MANIFEST, newline="", encoding="utf-8") as f:
        return {r["image_id"] for r in csv.DictReader(f)}


def find_faces_dir(dest):
    """Same layout walk as build_event_pool.cmd_sample."""
    social = dest / "PreSocial"
    model_dir = next(d for rf in sorted(social.iterdir()) if rf.is_dir()
                     for d in sorted(rf.iterdir()) if d.is_dir())
    faces = model_dir / "faces"
    return faces if faces.is_dir() else model_dir


def _run(cmd, cwd):
    """Absolute-path shell form (the invocation style proven to work)."""
    subprocess.run(["bash", "-c", f"cd {cwd} && {cmd}"], check=True)


def run_model(model):
    dest = EXTRACT_ROOT / model
    EXTRACT_ROOT.mkdir(parents=True, exist_ok=True)
    cand_csv = REPO / "data/pipeline" / f"overnight_{model}.csv"
    labeled_csv = REPO / "data/pipeline" / f"overnight_{model}_labeled.csv"
    report_csv = REPO / "data/pipeline" / f"overnight_{model}_report.csv"

    already = manifest_ids()
    processed_dir = REPO / "data/processed"

    # ---- 1. candidates (extraction only if needed) --------------------------
    if cand_csv.exists():
        with open(cand_csv, newline="", encoding="utf-8") as f:
            rows = [r for r in csv.DictReader(f) if r.get("path")]
        todo = [r for r in rows if not (processed_dir / f"{r['cand_id']}.jpg").exists()
                and r["cand_id"] not in already]
        log(f"[{model}] candidates file exists: {len(rows)} rows, {len(todo)} still to process")
    else:
        if not dest.exists():
            log(f"[{model}] extracting {TARS[model]} ...")
            dest.mkdir(parents=True, exist_ok=True)
            subprocess.run(["tar", "-I", "pigz", "-xf", TARS[model], "-C", str(dest)],
                           check=True)
        scan = find_faces_dir(dest)
        log(f"[{model}] scanning {scan}")
        rows, seen = [], set()
        for p in sorted(scan.rglob("*")):
            if p.suffix.lower() not in EXTS or not p.is_file():
                continue
            stem = p.stem
            if "SYNOFILE" in stem.upper() or not stem.replace("_", "").isalnum():
                continue
            cid = f"{model}_{stem}"
            if cid in seen or cid in already:
                continue
            seen.add(cid)
            rows.append({"cand_id": cid, "source": model, "psi": "", "path": str(p)})
        with open(cand_csv, "w", newline="", encoding="utf-8") as f:
            w = csv.DictWriter(f, fieldnames=["cand_id", "source", "psi", "path"])
            w.writeheader()
            w.writerows(rows)
        log(f"[{model}] {len(rows)} un-pooled candidates enumerated")
        todo = rows

    if not todo:
        log(f"[{model}] nothing to do — cleaning extraction")
        shutil.rmtree(dest, ignore_errors=True)
        return

    # ---- 2. label (paths point INTO the extraction: keep it until step 3 ends)
    if labeled_csv.exists():
        with open(labeled_csv, newline="", encoding="utf-8") as f:
            done_ids = {r["cand_id"] for r in csv.DictReader(f)}
        todo = [r for r in todo if r["cand_id"] not in done_ids]
        log(f"[{model}] labels exist ({len(done_ids)} done), {len(todo)} to label")
    if todo:
        log(f"[{model}] labeling {len(todo)} candidates ...")
        _run(f"{VENV_PY} scripts/label_gender.py --in {cand_csv} --out {labeled_csv} --workers 12", REPO)

    # ---- 3. process (identical pipeline) ------------------------------------
    log(f"[{model}] processing ...")
    _run(f"{VENV_PY} scripts/process_images.py --in {labeled_csv} --report {report_csv} --workers 12", REPO)

    # ---- 4. cleanup ----------------------------------------------------------
    shutil.rmtree(dest, ignore_errors=True)
    n_proc = sum(1 for r in todo if (processed_dir / f"{r['cand_id']}.jpg").exists())
    log(f"[{model}] DONE — {n_proc} new processed files in data/processed "
        f"(extraction removed; disk {shutil.disk_usage('/').free // (2**30)} GB free)")


def main():
    log("== overnight tar recovery start ==")
    for model in MODEL_ORDER:
        try:
            run_model(model)
        except Exception as e:
            log(f"[{model}] FAILED: {e} — continuing with next model")
    log("== all models done — admitting new candidates via expand_pool_v5.py ==")
    r = subprocess.run(["bash", "-c",
                        f"cd {REPO} && {VENV_PY} scripts/expand_pool_v5.py 2>&1"],
                       capture_output=True, text=True)
    with open(LOGFILE, "a") as f:
        f.write((r.stdout or "") + "\n" + (r.stderr or "") + "\n")
    log(f"== overnight COMPLETE — admission exit code {r.returncode} ==")

    # ---- disk hygiene: intermediates are regenerable from the tars ----------
    if r.returncode == 0:
        import glob
        n = 0
        for f in glob.glob(str(REPO / "data/pipeline/overnight_*.csv")):
            Path(f).unlink()
            n += 1
        n_proc = len(list((REPO / "data/processed").glob("*.jpg")))
        for f in (REPO / "data/processed").glob("*.jpg"):
            f.unlink()
        shutil.rmtree(EXTRACT_ROOT, ignore_errors=True)
        log(f"== cleanup: {n} intermediate CSVs + {n_proc} processed copies removed "
            f"(pool images live on in faces/ only; everything regenerable from tars) ==")


if __name__ == "__main__":
    main()
