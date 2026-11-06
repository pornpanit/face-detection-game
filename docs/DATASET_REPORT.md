# Dataset Report — AI Detective

**Pool v4.1** · verified against the deployed manifest · 2026-11-06

---

## Current deployed pool: 22,751 images / 9 models

### Per-model × gender breakdown (pool images only)

| Model | Family | Female | Male | Total |
|---|---|---:|---:|---:|
| ffhq | real | 3,391 | 3,400 | **6,791** |
| sg1 | GAN | 2,000 | 2,000 | **4,000** |
| sg2 | GAN | 2,000 | 2,000 | **4,000** |
| sg3 | GAN | 2,000 | 2,000 | **4,000** |
| sd15 | diffusion | 270 | 600 | **870** |
| sdxl | diffusion | 224 | 600 | **824** |
| sd21 | diffusion | 190 | 600 | **790** |
| sd3 | diffusion | 142 | 600 | **742** |
| flux | diffusion | 102 | 600 | **702** |
| **Total pool** | | **10,219** | **12,400** | **22,711** (+40 practice) |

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
