# Dataset Report — AI Detective

**Pool v5.1** · verified against the deployed manifest · 2026-11-08

---

## Current deployed pool: 112,226 images / 9 models

### Per-model × gender breakdown (pool images only)

| Model | Family | Female | Male | Total |
|---|---|---:|---:|---:|
| ffhq | real | 19,390 | 34,044 | **53,434** |
| sg1 | GAN | 8,477 | 9,233 | **17,710** |
| sg2 | GAN | 8,151 | 9,464 | **17,615** |
| sg3 | GAN | 6,580 | 10,864 | **17,444** |
| sd15 | diffusion | 596 | 844 | **1,440** |
| sdxl | diffusion | 224 | 1,064 | **1,288** |
| sd21 | diffusion | 190 | 986 | **1,176** |
| sd3 | diffusion | 142 | 784 | **926** |
| flux | diffusion | 102 | 1,051 | **1,153** |
| **Total pool** | | **43,852** | **68,334** | **112,186** (+40 practice) |

Notes: the GAN tars held roughly twice the earlier "~10,000/model" estimate, and the full
FFHQ 70,000 was recovered. Diffusion is **quality-gate-capped**: the tar recovery added
only +1 diffusion image — every diffusion candidate able to pass framing QA v3 is already
in the pool.

### v5 expansion (2026-11-07 → 08) — every all-criteria passer admitted, no quotas

Two stages, same admission machinery (`scripts/expand_pool_v5.py` — idempotent, resumable,
phash-deduped against the pool; manifest backup `data/pipeline/pool_manifest_v4_1.csv`):

**v5.0 on-disk (Nov 7):** 53,250 already-processed candidates → **+18,138 admitted**.
Funnel: face_too_small 28,336 · multi_face 2,456 · monochrome 1,977 · off_center 2,161 ·
other 182 · phash-dupes 0.

**v5.1 tar recovery (Nov 8):** `scripts/expand_pool_v5_overnight.py` re-sampled all nine
470 GB source tars (extract → label → identical 768px/JPEG/phash processing → admission).
111,709 new candidates → **+71,337 admitted** (7 phash-dupes skipped). Funnel:
face_too_small 28,379 · multi_face 5,930 · off_center 2,226 · monochrome 1,985 ·
turned 323 · rolled 36 · no_face 37.

Existing image_ids are unchanged throughout (event data intact: all trial-referenced
images resolve; 14/14 e2e checks pass on v5.1). Verdict cache: `data/pipeline/v5_verdicts.csv`.

### Practice set (separate, never scored)

40 images (2 Female + 2 Male per AI model ×8, plus 4 Female + 4 Male real
FFHQ) — fixed for all players, never reused in scored rounds.

### Runtime pool during data collection (verified 2026-12-11)

Every session of the open house (7–9 Nov 2026, 246 playthroughs) drew
**exclusively from pool v4.1 — 22,751 images, finalized 2026-11-06 17:18,
the day before the event** (verified against the v4.1 manifest backup:
10,662 distinct images drawn, zero out-of-pool draws). The v5.0/v5.1
expansions (7–8 Nov) enlarged the on-disk pool files; images outside v4.1
appear only in the follow-up collection (from 26 Nov, 158 sessions), after
the expanded pool was ingested into the served table (112,226 by the
2026-12-04 snapshot).

### Reference Pool v1.0 (2026-12-11) — [`data/pool_reference/`](../data/pool_reference/)

**19,143 images** committed at `data/pool_reference/` (one folder per model +
`practice/`): the 16,930 pool images drawn during the event plus a 2,210-image
balanced top-up, selected with seed 2026. Index file:
[`pool.csv`](../data/pool_reference/pool.csv) — image identity, model, gender,
`is_ai`, and estimated attributes only (no usage data).

| Model | Used F / M | Added F / M | Final F / M | Final total |
|---|---:|---:|---:|---:|
| ffhq | 3,914 / 4,776 | +871 / +9 | 4,785 / 4,785 | 9,570 |
| sg1 | 794 / 797 | +4 / +0 | 798 / 797 | 1,595 |
| sg2 | 795 / 800 | +0 / +0 | 795 / 800 | 1,595 |
| sg3 | 796 / 795 | +4 / +0 | 800 / 795 | 1,595 |
| sd15 | 430 / 477 | +58 / +0 | 488 / 477 | 965 |
| sdxl | 217 / 478 | +7 / +263 | 224 / 741 | 965 |
| sd21 | 189 / 480 | +1 / +294 | 190 / 774 | 964 |
| sd3 | 141 / 470 | +1 / +314 | 142 / 784 | 926 |
| flux | 102 / 479 | +0 / +384 | 102 / 863 | 965 |
| **Total** | **7,378 / 9,552** | **+946 / +1,264** | **8,324 / 10,816** | **19,140** + 3 practice |

real = AI = 9,570 · GAN = diffusion = 4,785 · GAN models equal (1,595 each) ·
diffusion 965/965/964/926/965 (sd3 at its supply cap) · gender 1:1 for ffhq and
GAN; diffusion stays Male-skewed (Female cells exhausted in the source pool).
Seeded top-up (`random_state=2026`). Image files are unchanged since pool
v5.1 (2026-11-08); the reference selection derives from the frozen
2026-12-04 research snapshot and is fully reproducible.

### Gender imbalance note

Diffusion models are Male-skewed (600 M vs 102–270 F per model) — a supply
limitation from the PreSocial diffusion sets. Session planning compensates with
equal per-session allocation (24 real + 24 AI, gender-balanced) and family-level
fallback if a thin cell runs dry. This should be noted in the methods section.

---

## Sources (PreSocial dataset)

| Source | Available | Deployed model |
|---|---|---|
| Real — FFHQ | 70,000 | ffhq |
| AI — StyleGAN1 | ~10,000 | sg1 |
| AI — StyleGAN2 | 40,000 (ψ=0.5 + ψ=1) | sg2 |
| AI — StyleGAN3 | ~10,000 | sg3 |
| AI — Stable Diffusion 1.5 | 10,000 (faces) | sd15 |
| AI — Stable Diffusion 2 | ~10,000 | sd21 |
| AI — Stable Diffusion 3 | ~10,000 | sd3 |
| AI — Stable Diffusion XL | ~10,000 | sdxl |
| AI — FLUX.1 | ~10,000 | flux |

Full source tars (470 GB) on the lab PC at `~/Desktop/dataset/`.

---

## Pipeline (unchanged across all pool versions)

Every image passes through the same five stages, in order — all scripts live in `scripts/`:

![Pool pipeline — five stages from the PreSocial source tars to the session draw](img/pool_pipeline.png)

<details>
<summary>Diagram source (Mermaid — regenerate the image via kroki.io)</summary>

```mermaid
flowchart LR
    SRC["🗂️ Source tars — PreSocial dataset (470 GB)<br/>real: FFHQ 70,000 · AI: StyleGAN 1/2/3 · SD 1.5/2/3/XL · FLUX.1"]
    S1["① SAMPLE — sample_candidates.py<br/>random sample per model × gender"]
    S2["② LABEL — label_gender.py<br/>YuNet face detection + gender classifier<br/>keep confidence ≥ 0.70"]
    S3["③ PROCESS — process_images.py<br/>768×768 LANCZOS · JPEG 80–150 KB<br/>pHash computed · corrupt dropped"]
    S4{"④ QA v3 GATES — qa_pool.py"}
    REJ["✗ rejected<br/>multi_face · face_too_small · off_center<br/>monochrome · turned · rolled · phash-dup"]
    S5["⑤ ADMIT — select_pool.py<br/>every all-criteria passer"]
    OUT["📋 pool_manifest.csv<br/>112,226 images · 9 models"]
    GAME["🎮 session draw<br/>24 real + 24 AI · gender-balanced"]

    SRC --> S1 --> S2 --> S3 --> S4
    S4 -->|pass| S5
    S4 -->|fail| REJ
    S5 --> OUT --> GAME
```

</details>

The pool was originally built by `build_event_pool.py` (which chains these stages);
the v5.0 / v5.1 expansions ran the same stages over the full source tars via
`expand_pool_v5.py` and `expand_pool_v5_overnight.py` (idempotent, resumable).

### QA v3 framing gates

| Gate | Rule |
|---|---|
| Face count | Exactly ONE face (YuNet detection ≥ 0.60) |
| Framing | Face box 25–90% of frame |
| Centering | Face center ≤ 15% of frame center |
| Color | Not monochrome (mean HSV saturation ≥ 25) |
| Head pose | Not strongly turned (eye-nose asymmetry ≤ 0.65 ≈ ±20° yaw) |
| Roll | Eye-line roll ≤ 15° |
| Dedup | Perceptual hash (no near-duplicates) |
| Size | 80–150 KB JPEG (identical processing for all sources) |

---

## Session draw rules

- Server-generated plan per session (client never sees the pool)
- 24 real + 24 AI per session, gender-balanced
- GAN: one image per model per round (sg1, sg2, sg3 each appear)
- Diffusion: 3 of 5 models per round, cycling (no repeat within a player's plan)
- 2AFC pairs are always same-gender (AI + real face)
- 30-minute cross-player no-reuse window (prefer never-used images first)
- Family fallback: if a model×gender cell runs dry in the window, silently
  widens to the whole source family — sessions never fail

---

## Pool version history

| Version | Date | Images | Models | Notes |
|---|---|---|---|---|
| v1 | 2026-10-31 | 4,444 | 3 (ffhq, sg2, sd15) | original deployment |
| v2 | 2026-11-03 19:45 | 7,006 | 3 | diffusion top-up (F-diffusion 154→1,128) |
| v3 | 2026-11-03 20:00 | 13,960 | 3 | GAN expansion |
| v4 | 2026-11-04 12:07 | 22,968 | 9 | all models |
| **v4.1** | **2026-11-06** | **22,751** | **9** | **deduplicated (−217) + unified naming (all ffhq_ prefix)** |
| **v5.0** | **2026-11-07** | **40,889** | **9** | quota-free admission of every all-criteria on-disk passer (+18,138) |
| **v5.1** | **2026-11-08** | **112,226** | **9** | **full tar recovery — every all-criteria passer from all 9 sources (+71,337)** |

---

## Known caveats (for methods)

- Gender labels are automated (one instrument across all sources); the
  classifier's softmax skews Male on ambiguous faces
- Diffusion Female cells are supply-limited (102–270 per model); session
  planning compensates with equal allocation
- Processing is identical across all 9 sources (no quality cue differs by source)
- Practice images are fixed (same 40 for all players) — by design, so training
  cannot teach pool-specific information

---

Generated: 2026-11-08 · pipeline: `scripts/build_event_pool.py` (sample →
label → process → QA → select) · manifest: `public/assets/pool_manifest.csv`
