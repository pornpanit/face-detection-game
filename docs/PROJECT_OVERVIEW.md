# PROJECT OVERVIEW — slide source (Session 26, 2026-11-05)

> One-stop summary for building presentation slides. Numbers verified against
> the live system. For operations see RUNBOOK; for history see CHANGELOG.

## 1. Motivation & research questions

AI image generators now produce photorealistic human faces. Can ordinary people
still tell them apart from real photographs — and does that ability differ by
generation (Gen X / Millennial / Gen Z), by AI model family (GAN vs diffusion),
and by AI familiarity?

## 2. Study design (mixed)

- **Within-subject**: image type (real FFHQ / GAN / diffusion) — every player
  sees all conditions, model-stratified (9 generator models).
- **Between-subject (quasi)**: generation cohort from birth year (**1965–2012
  only** — Gen X, Millennial, Gen Z; no "other" cohort).
- **Primary DV**: accuracy → signal detection (d′, criterion). **Secondary**:
  response time (stimulus onset → answer).
- Locked decisions: fixed round order, no time limit, no confidence rating,
  server-side scoring, post-game consent, accuracy-only leaderboard.
- Condition notes for methods: background music plays throughout (ducked during
  trials, gapless WebAudio); streak-milestone celebrations fire after the
  response — Case 001 at 3 and 5, Case 002 at 3, 5, 7, 11, 15, 21 (owner-approved
  limited feedback window); +100 perfect-24 bonus in Case 002.

## 3. Procedure (player view)

QR → language → Welcome (music starts) → Briefing (task + scoring rules) →
demographics (birth year 1965–2012, codename with live availability lock) →
2 training trials → **Case 001** (12 × 2AFC "which face is AI?", step indicator
visible) → green ✓ completion banner → **Case 002** (24 × single "Real or AI?")
→ Case Closed → consent → tappable survey (8 items, consented only) → prize
offer → **Final Report** (%, DP with breakdown, play time, rank, streak,
achievements, IG-story 1080×1920 save/share) → leaderboard.
Typical duration 7–8 min.

## 4. Stimulus pipeline

- Source: **PreSocial** dataset (FFHQ real + StyleGAN1/2/3 + SD1.5/2.1/3 + SDXL + Flux).
- Pipeline: per model×gender sampling → automated gender classification
  (low-confidence dropped) → QA gates (exactly one face, framing 25–90%,
  centered, non-monochrome, yaw ≤ ±20°, roll ≤ 15°) → pHash dedup → identical
  crop/resize/compress for all sources (~80–150 KB).
- **Deployed pool v4: 22,968 images / 9 models** — ffhq 7,008 · sg1/sg2/sg3
  4,004 each · sd15 874 · sdxl 828 · sd21 794 · sd3 746 · flux 706 (+40 practice).
- Per session: server-generated plan — 24 real + 24 AI, gender-balanced,
  same-gender pairs, model cycling, 30-min no-reuse across players.

## 5. System architecture

```
phone (jsPsych 7, TH/EN)  ──HTTPS──▶  nginx ──▶ PHP-FPM API ──▶ PostgreSQL 18
   ▲                                        │                     ├─ facedetect   (research, anonymous)
   └── ngrok static / Cloudflare tunnel ◀───┘                    └─ facedetect_prize (contacts, isolated credentials)
lab PC (Ubuntu) — no inbound ports; tunnels are outbound-only
```

- **Data integrity**: every trial saved immediately, idempotent (unique
  session+round+trial), offline outbox, reload-safe resume. Correctness is
  computed server-side from the stored plan — the client can never see or fake it.
- **Gamification (research-safe, max 4,980 DP)**: correct×100 + streak
  (+10/consecutive; Case 001 +30@3,5; Case 002 +30@3,5,7,11,15,21 +100 perfect)
  + 700 completion. 5 ranks, 5 achievements, step indicator, progress toast,
  gapless music with ducking. All reveals post-trial; full breakdown in the report.

## 6. Analytics & outputs

Admin dashboard (AJAX): per-investigation accuracy (2AFC pair-type resolved),
confusion matrix (row-normalized), RT histograms + median/p90, response
tendency (hit vs false-alarm), accuracy/RT **by generator model**, accuracy
across trial position, survey counts, paginated sessions with in-place
hide/show, **prize register** (isolated DB).
CSV exports (admin-gated): sessions / trials / d′ inputs / prize entries.

## 7. Build timeline (from git)

| When | Milestone |
|---|---|
| 10-29 → 11-02 | Design v01 → Azure build, admin dashboard iterations |
| 11-03 15:44–17:55 | Postgres migration to lab PC, schema v2, repo split |
| 11-03 19:45 → 11-04 12:07 | Dataset pool v2→v4 (final: 22,968 images / 9 models) |
| 11-03 20:42 → 23:43 | DIU detective retheme, gamification, admin analytics fixes |
| 11-04 00:25–00:42 | Streak system + tie-breaks, report-only DP, page-snapshot save |
| 11-04 12:49–13:01 | Survey buttons, gameplay-time fix, music files (gapless WebAudio) |
| 11-04 13:17–15:00 | Streak formula v2 + in-game milestones, repo cleanup, docs |
| 11-05 14:03–16:56 | Inv-2 scoring v3 (milestones+perfect), IG-story save, Thai copy,
|                    | step indicator, completion banner, responsive live board,
|                    | AJAX admin, codename lock, birth year 1965–2012, docs refresh |

## 8. Open items

IRB confirmation for post-game consent · prize-draw mechanics (winner rule,
timing) · event QR print + phone load test (both tunnels) · font/music license
double-check for public distribution.
