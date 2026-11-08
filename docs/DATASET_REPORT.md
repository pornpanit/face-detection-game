# Dataset Report — AI Detective

**Pool v5.0** · verified against the deployed manifest · 2026-11-07

---

## Current deployed pool: 40,889 images / 9 models

### Per-model × gender breakdown (pool images only)

| Model | Family | Female | Male | Total |
|---|---|---:|---:|---:|
| ffhq | real | 4,212 | 6,611 | **10,823** |
| sg1 | GAN | 3,824 | 4,329 | **8,153** |
| sg2 | GAN | 3,514 | 4,357 | **7,871** |
| sg3 | GAN | 3,023 | 4,997 | **8,020** |
| sd15 | diffusion | 596 | 844 | **1,440** |
| sdxl | diffusion | 224 | 1,064 | **1,288** |
| sd21 | diffusion | 190 | 986 | **1,176** |
| sd3 | diffusion | 142 | 784 | **926** |
| flux | diffusion | 102 | 1,050 | **1,152** |
| **Total pool** | | **18,627** | **22,222** | **40,849** (+40 practice) |

### v5 expansion (2026-11-07) — every on-disk all-criteria passer admitted, no quotas

The v4.1 build selected images under per-cell TARGETS; v5 removes the quotas and admits
**every** on-disk processed candidate that passes the SAME criteria (gender label
confidence ≥ 0.70 + framing QA v3). Funnel of the 53,250 new candidates examined:

| Gate outcome | n |
|---|---|
| Passed all gates → admitted | **18,138** |
| face_too_small (< 25% of frame) | 28,336 |
| multi_face | 2,456 |
| monochrome | 1,977 |
| off_center (> 15%) | 2,161 |
| no_face / turned / rolled | 182 |
| phash duplicates of existing pool | 0 |

Diffusion candidates fail framing QA at ~75–85% (generated images often contain small or
multiple faces) — the framing gates, not only female supply, cap diffusion cells.
Tooling: `scripts/expand_pool_v5.py` (idempotent, resumable) · manifest backup:
`data/pipeline/pool_manifest_v4_1.csv` · existing image_ids unchanged (event data intact,
all 8,132 trial-referenced images still resolve; 14/14 e2e checks pass on v5).
Overnight tar recovery (`scripts/expand_pool_v5_overnight.py`) re-samples the source
tars toward the full ~110–120K ceiling and admits via the same v5 pass.

### Practice set (separate, never scored)

40 images (2 Female + 2 Male per model × 10 models) — fixed for all players,
never reused in scored rounds.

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

```
sample_candidates (per model×gender) → label_gender (YuNet + classifier ≥0.70)
→ process_images (768×768 LANCZOS, JPEG 80–150KB, pHash dedup, corrupt filter)
→ qa_pool v3 framing gates → select_pool → manifest CSV
```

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
| **v5** | **2026-11-07** | **40,889** | **9** | **quota-free admission of every all-criteria on-disk passer (+18,138)** |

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

Generated: 2026-11-05 · pipeline: `scripts/build_event_pool.py` (sample → label →
process → QA → select) · manifest: `public/assets/pool_manifest.csv`
