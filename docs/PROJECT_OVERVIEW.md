# PROJECT OVERVIEW — AI Detective

**Complete reference for presentation slides** · Session 26 · 2026-11-05
**Verified against the live system** · For operations: RUNBOOK · For history: CHANGELOG

---

## 1. Motivation & Research Questions

AI image generators (StyleGAN, Stable Diffusion, FLUX) now produce photorealistic
human faces indistinguishable from photographs to the naked eye. This study asks:

1. **Can ordinary people detect AI-generated faces?** — What is the baseline
   accuracy for people with no special training?
2. **Does detection ability differ by generation?** — Gen X (1965–1980) vs
   Millennial (1981–1996) vs Gen Z (1997–2012): does growing up with digital
   images and AI tools matter?
3. **Does the AI model family matter?** — Are GAN-generated faces (StyleGAN)
   harder or easier to detect than diffusion-generated faces (Stable Diffusion,
   FLUX)? Are newer models harder?
4. **Does AI familiarity help?** — Does self-reported experience with AI tools
   correlate with detection accuracy?

---

## 2. Study Design

### Type: Mixed-design (quasi-experimental)

| Factor | Type | Levels |
|---|---|---|
| Image type (real/GAN/diffusion) | **Within-subject** | every player sees all |
| Generation cohort | **Between-subject** | Gen X / Millennial / Gen Z |
| AI familiarity | Covariate | 8-item survey, post-game |

### Task structure (fixed order, no gating)

| Investigation | Task | Trials | Images/session | Format |
|---|---|---|---|---|
| Training | practice | 2 | 3 (fixed, separate) | same as real |
| **Case 001** | 2AFC: "which face is AI?" | 12 | 24 (1 AI + 1 real per trial) | tap one of two |
| **Case 002** | binary: "Real or AI?" | 24 | 24 (1 per trial) | tap AI or Real |
| **Total** | | **36 scored** | **51 incl. practice** | |

### Key experimental controls (locked decisions)

- **No per-trial feedback** — correctness is computed server-side; the client
  never sees it (prevents criterion shifts during play)
- **No time limit** — no speed-accuracy tradeoff pressure
- **Fixed round order** — 2AFC always before single-image
- **No confidence rating** — forced binary choice
- **Server-side scoring** — tamper-safe; the client can never fake answers
- **Post-game consent** — data-use question AFTER the game (IRB pending)
- **Accuracy-only leaderboard** — no speed bonus (keeps RT data clean)
- **Identical flow for every participant** — no adaptive difficulty

### Condition notes for methods

- Background music plays throughout (gapless WebAudio, volume ducked during
  trials) — consistent across all participants
- Streak-milestone celebrations (+30 at 3, 5, and in Case 002 at 7, 11, 15, 21)
  fire AFTER the response — a limited, owner-approved feedback window
- +100 bonus for perfect 24/24 in Case 002

---

## 3. Procedure (Player Experience)

### What a player does (~7–8 minutes)

```
1. Scan QR code on poster
2. Select language (Thai/English)
3. Welcome screen — detective theme, music starts
4. Mission Briefing — how each investigation works + scoring rules
5. Sign up — birth year (1965–2012), gender, unique codename
   (button locks until name is confirmed available ✓)
6. Training — 2 practice trials (no feedback)
7. CASE 001 — 12 × two faces side by side, tap the AI one
   (step indicator: ● CASE 001 ──── ○ CASE 002)
8. Green ✓ completion banner → per-round DP score
9. CASE 002 — 24 × single face, tap "AI-GENERATED" or "REAL"
   (step indicator: ✓ CASE 001 ──── ● CASE 002)
10. Case Closed screen → consent question → survey (8 items, tappable)
11. Prize draw offer (optional contact, separate database)
12. FINAL REPORT — accuracy %, Detective Points, play time, rank,
    streak stats, achievements → save/share as Instagram Story
13. Leaderboard (all ranks, your row highlighted)
```

### What happens if they quit or reload

- **Quit mid-game**: confirmation → consent question → thank-you → leaderboard
  (already-answered trials are kept, session marked incomplete)
- **Reload**: resume exactly where they left off (progress saved per-trial)
- **Replay**: allowed (flagged `is_replay` for research filtering)

---

## 4. Stimulus Pipeline

### Source: PreSocial Dataset

| Source | Available | Type |
|---|---|---|
| FFHQ | 70,000 | real photographs |
| StyleGAN1 | ~10,000 | GAN |
| StyleGAN2 | 40,000 | GAN |
| StyleGAN3 | ~10,000 | GAN |
| Stable Diffusion 1.5 | 10,000 | diffusion |
| Stable Diffusion 2 | ~10,000 | diffusion |
| Stable Diffusion 3 | ~10,000 | diffusion |
| Stable Diffusion XL | ~10,000 | diffusion |
| FLUX.1 | ~10,000 | diffusion |

Full source tars (470 GB) on the lab PC at `~/Desktop/dataset/`.

### Processing pipeline

```
sample_candidates → label_gender (YuNet + classifier ≥0.70)
→ process_images (768×768 LANCZOS, JPEG 80–150KB, pHash dedup)
→ qa_pool v3 (framing gates) → select_pool → manifest CSV
```

### QA gates (identical for all 9 sources — no quality cue differs)

| Gate | Rule |
|---|---|
| Face count | Exactly one face (YuNet ≥ 0.60) |
| Framing | Face box 25–90% of frame |
| Centering | Face center ≤ 15% of frame center |
| Color | Not monochrome (saturation ≥ 25) |
| Head pose | Turn ≤ ±20° yaw, roll ≤ 15° |
| Dedup | Perceptual hash |
| File size | 80–150 KB (identical compression) |

### Deployed pool (v4.1 — deduplicated + unified naming)

| Model | Family | Female | Male | Total |
|---|---|---:|---:|---:|
| ffhq | real | 3,500 | 3,500 | 7,000 |
| sg1 | GAN | 2,000 | 2,000 | 4,000 |
| sg2 | GAN | 2,000 | 2,000 | 4,000 |
| sg3 | GAN | 2,000 | 2,000 | 4,000 |
| sd15 | diffusion | 270 | 600 | 870 |
| sdxl | diffusion | 224 | 600 | 824 |
| sd21 | diffusion | 190 | 600 | 790 |
| sd3 | diffusion | 142 | 600 | 742 |
| flux | diffusion | 102 | 600 | 702 |
| **Total** | | **10,428** | **12,500** | **22,928** (+40 practice) |

### Session draw rules

- Server-generated plan (client never sees the pool)
- 24 real + 24 AI per session, gender-balanced, same-gender 2AFC pairs
- GAN: one per model per round (sg1, sg2, sg3 all appear)
- Diffusion: 3 of 5 models per round, cycling (no repeat within a player)
- 30-minute cross-player no-reuse window (prefer never-used first)
- Family fallback: thin cells widen silently — sessions never fail

---

## 5. System Architecture

```
┌──────────────────────┐     ┌──────────────────────────────────────────┐
│  Player's Phone      │     │  Lab PC (Ubuntu, 8-core, 182 GB RAM)    │
│  (any browser)       │     │                                          │
│                      │     │  ┌─────────┐   ┌─────────┐   ┌────────┐ │
│  jsPsych 7 frontend  │────▶│  │ nginx   │──▶│ PHP-FPM │──▶│ Postgres│ │
│  Thai/English        │HTTPS│  │ :80     │   │  8.5    │   │  18    │ │
│  (no app install)    │◀────│  └─────────┘   └─────────┘   └────────┘ │
│                      │     │                                      │
└──────────────────────┘     │  ┌──────────┐  ┌──────────────────┐    │
        ▲                    │  │ facedetect│  │ facedetect_prize │    │
        │                    │  │ (research)│  │ (contacts)       │    │
        │                    │  │ anonymous │  │ isolated creds   │    │
   Cloudflare tunnel         │  └──────────┘  └──────────────────┘    │
   (primary, free)           │                                      │
   ngrok static              │  Nightly pg_dump → /backups/ (14 days)│
   (backup, free)            └──────────────────────────────────────────┘
```

### Data integrity safeguards

| Safeguard | How |
|---|---|
| No lost data | Every trial saved immediately (idempotent: unique session+round+trial), offline outbox, reload-safe resume |
| Tamper-proof | Correctness computed server-side from the stored plan — client never sees or reports it |
| Clean RT | jsPsych measures stimulus-onset → button-tap; no animations during the RT window |
| Privacy | Research data (anonymous) and prize contacts live in SEPARATE databases with separate credentials — can never be joined |

---

## 6. Gamification Layer (research-safe)

### Detective Points (max 4,980)

| Component | Calculation | Max |
|---|---|---|
| Correct answer | +100 each × 36 | 3,600 |
| Consecutive correct | +10 each (run of L → 10×(L−1)) | 340 |
| Streak milestone, Case 001 | +30 at 3, +30 at 5 | 60 |
| Streak milestone, Case 002 | +30 at 3, 5, 7, 11, 15, 21 | 180 |
| Perfect 24/24 (Case 002) | flat bonus | 100 |
| Complete investigation | +200 × 2 | 400 |
| Complete mission | flat bonus | 300 |
| **Total** | | **4,980** |

### Ranks (5 tiers)

| Rank | Threshold | Thai |
|---|---|---|
| Master AI Detective | ≥90% accuracy | นักสืบ AI ระดับปรมาจารย์ |
| Expert Investigator | ≥75% | นักสืบเชี่ยวชาญ |
| Senior Detective | ≥60% | นักสืบอาวุโส |
| Junior Detective | ≥40% | นักสืบผู้ช่วย |
| Rookie Detective | <40% | นักสืบฝึกหัด |

### Achievements (5)

| Badge | Criteria |
|---|---|
| 🗂️ First Case | Complete Investigation 01 |
| 📁 Second Case | Complete Investigation 02 |
| ✅ Case Closed | Complete all 36 trials |
| 👁️ Sharp Eyes | Accuracy ≥85% |
| 🏆 Perfect Investigation | 100% (all correct) |

### Key design principle

All scoring, streaks, and bonuses are computed **server-side** — the client never
knows correctness during play. Gamification appears only as post-response
celebrations (streak milestones) and end-of-game reveals (report, leaderboard).
This preserves the experimental controls while making the experience engaging.

### UX features

- Bilingual Thai/English (centralized string dictionary, player selects at start)
- Step indicator on every trial (● CASE 001 ──── ○ CASE 002)
- ✓ CHECKED stamp + paper-slide animation (post-response)
- Gapless background music (WebAudio, volume ducks during trials, separate toggles)
- Progress bar + evidence counter per trial
- Green ✓ completion banner between cases
- Save/share final report as Instagram Story (1080×1920) with QR code
- 50% progress toast + streak milestone celebrations
- Responsive on phone/tablet/computer

---

## 7. Analytics & Outputs

### Admin dashboard (`/admin.php`)

| Section | Charts |
|---|---|
| Overview | Sessions, completed, consented, accuracy, mean RT |
| Audience | Generation cohort pie, gender pie, language pie, device pie, joins by hour, quit funnel |
| Investigation 1 | Accuracy by pair type (GAN/diffusion vs real), accuracy by cohort, RT distribution + median/p90, mean RT by pair type |
| Investigation 2 | Hit rate & correct rejection, accuracy by cohort, response tendency (hit vs false-alarm split), RT distribution |
| Confusion matrix | Row-normalized (TP/FN/FP/TN + precision/recall/F1) |
| Performance | Speed-accuracy scatter (R1 + R2), accuracy distribution by generation, **accuracy & RT by generator model**, accuracy across trial position |
| Survey | 8 questions, counts + percentages |
| Sessions | AJAX paginated (20/page), in-place hide/show, accuracy columns |
| Prize | Registered contacts from isolated DB |

### CSV exports (admin-gated URL)

`sessions.csv` (demographics + survey + consent + replay flag) ·
`trials.csv` (every trial with model + correctness + RT) ·
`dprime_inputs.csv` (per-session signal detection aggregates) ·
`prize_entries.csv` (contacts from isolated DB)

---

## 8. Technical Stack

| Layer | Technology |
|---|---|
| Frontend | jsPsych 7.3.4 (vanilla JS, no framework), html2canvas for image export |
| Backend | PHP 8.5 (7 API endpoints, PDO prepared statements) |
| Database | PostgreSQL 18 (two isolated databases) |
| Web server | nginx (ports 80 + 8090) |
| Hosting | Lab PC (Ubuntu, 8-core, 182 GB RAM) — no cloud needed |
| Tunnels | Cloudflare quick tunnel (primary, free) + ngrok static (backup, free) |
| Fonts | Detective Manero (EN display), Kanit Bold (TH display), Determination (numbers) |
| Audio | WebAudio API (gapless buffer loops, gain-node fades) |
| Testing | `e2e_session7.py` — 9 end-to-end checks |

---

## 9. Build Timeline

| Date/time | Milestone |
|---|---|
| Oct 29 | Research design approved (design_v01) |
| Oct 29–Nov 2 | Initial Azure build, admin dashboard iterations, early pool (4,444 images / 3 models) |
| Nov 3, 15:44 | Migration: Azure MySQL → local PostgreSQL, schema v2, repo split |
| Nov 3, 19:45 | Pool v2: diffusion top-up (7,006 images) |
| Nov 3, 20:00 | Pool v3: GAN expansion (13,960 images) |
| Nov 3, 20:42 | DIU detective retheme: story, gamification, new UI, achievements |
| Nov 3, 22:30 | Thai font fix (Kanit for Thai display), PNG art pass |
| Nov 3, 23:43 | Admin analytics bug fixes, leaderboard/live board rework |
| Nov 4, 00:25 | Streak system + DP + tie-breaks, quit-flow fixes, percent bug fix |
| Nov 4, 00:42 | Report-only DP, 50% toast, IG-story save, streak tie-break |
| Nov 6 | Pool v4.1: 22,751 images (deduplicated, unified ffhq_ prefix) |
| Nov 4, 12:49 | Music engine (gapless WebAudio), tappable survey, gameplay time, show-all leaderboard |
| Nov 4, 13:01 | Music files deployed (background/complete/booth) |
| Nov 4, 13:17 | Streak formula v2, repo cleanup (12 MB), docs refresh |
| Nov 4, 13:44 | Streak-milestone celebrations, docs for slides |
| Nov 5, 14:03 | Inv-2 scoring v3 (milestones 3,5,7,11,15,21 + perfect bonus) |
| Nov 5, 14:03–16:56 | Thai copy refinement, IG-story auto-fit, gapless audio, keyboard removal, prize panel, birth-year restriction (1965–2012), AJAX admin, codename lock, responsive live board, step indicator, completion banner |

---

## 10. Privacy & Ethics

| Safeguard | Detail |
|---|---|
| **Anonymous by design** | No name, email, student ID, or any identifier collected — only birth year, gender, codename |
| **Post-game consent** | Data-use question AFTER the game (IRB approval pending) |
| **Database isolation** | Research data and prize contacts in SEPARATE databases with SEPARATED credentials — cannot be joined even by the administrator |
| **No tracking** | No cookies for analytics, no third-party scripts, no fingerprinting |
| **Local hosting** | All data stays on the lab PC — nothing sent to third-party cloud services |

---

## 11. Open Items

| # | Item | Priority |
|---|---|---|
| 1 | IRB confirmation for post-game consent | 🔴 Critical |
| 2 | Prize mechanics (winner rule, timing) | 🟡 Medium |
| 3 | Event QR print + load test (Cloudflare primary) | 🟡 Morning of event |
| 4 | Font/music license check for distribution | 🟡 Before event |
| 5 | Optional: custom domain (~$10/yr) for permanent QR + analytics | 🟢 Nice to have |

---

## 12. Suggested Slide Structure

1. **Title slide** — AI Detective: project name, author, institution
2. **Problem** — AI-generated faces are increasingly photorealistic (show example)
3. **Research questions** — the 4 questions from §1
4. **Method: study design** — mixed design, task diagram from §2
5. **Method: stimuli** — 9 AI models + real faces, pipeline from §4
6. **Method: participants** — openhouse, QR code, ~7–8 min on own phone
7. **System architecture** — diagram from §5
8. **Gamification** — DP system, ranks, achievements from §6
9. **Data collected** — what's measured per trial + per player from §7
10. **Preliminary results** — screenshots from admin dashboard
11. **Privacy & ethics** — from §10
12. **Timeline** — from §9
13. **Future work** — IRB, analysis plan, domain purchase
14. **Demo** — QR code + live leaderboard on booth screen

*Each section above maps to 1–2 slides. Numbers are verified against the live system.*
