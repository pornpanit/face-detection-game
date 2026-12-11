# AI Detective — System Specification

**Version:** 27 · **Date:** 2026-11-08 · **Status:** Current
**Format:** Openspec (SHALL requirements + WHEN/THEN scenarios)

---

## 1. Experiment Flow

### Requirement: Language Selection
The system SHALL present a language selection screen (Thai/English) with a detective illustration as the first screen. All subsequent screens SHALL render in the selected language for the entire session.

#### Scenario: Language persists
- WHEN a participant selects "ไทย"
- THEN every later screen (welcome, briefing, trials, report) displays in Thai without re-selection

### Requirement: Welcome Screen
The system SHALL present a welcome screen with the game title (นักสืบ AI / AI DETECTIVE), organization subtitle (หน่วยสืบสวนดิจิทัล / DIGITAL INVESTIGATION UNIT), a three-line story, and a START MISSION button. Background music SHALL start on this screen.

### Requirement: Mission Briefing
The system SHALL present a briefing card explaining both investigations (with illustrative diagrams) and the Detective Points scoring rules. The continue button SHALL be pinned to the viewport bottom so it is always visible without scrolling.

### Requirement: Demographics Collection
The system SHALL collect birth year (1965–2012 only), gender (Female / Male / LGBTQ+ / ไม่ระบุ), and a unique player name (3–16 characters) before the game begins. The system SHALL derive the generation cohort (Gen X / Millennial / Gen Z) from the birth year server-side.

#### Scenario: Player name availability lock
- WHEN a participant types a name that is already taken (case-insensitive)
- THEN the submit button is disabled and the status shows red "ชื่อนี้ถูกใช้แล้ว"
- WHEN the name is available
- THEN the button unlocks and status shows green "✓ ใช้ชื่อนี้ได้"

#### Scenario: Case-insensitive uniqueness
- WHEN "John" is already registered and someone tries "john"
- THEN the system rejects it (LOWER(alias) comparison + DB unique index)

### Requirement: Training Trials
The system SHALL present 2 practice trials (1 pair + 1 single-face) using images from a separate practice set that never appear in scored rounds, with no correctness feedback.

### Requirement: Investigation 01 — Evidence Comparison (2AFC)
Round 1 SHALL present two face images side by side asking "which face is AI?". Each trial SHALL contain exactly one AI image and one real image of the same gender. A trial is scored correct when the AI image is selected. The system SHALL display a step indicator (● CASE 001 ──── ○ CASE 002) and an evidence progress bar on every trial.

#### Scenario: Correct selection
- WHEN a participant taps the AI-generated face
- THEN the trial is recorded as correct (computed server-side) with a ✓ CHECKED stamp animation and paper-slide effect (post-response only)

#### Scenario: Incorrect selection
- WHEN a participant taps the real face
- THEN the trial is recorded as incorrect with no correctness signal shown

### Requirement: Investigation 01 Completion
After all 12 trials of Investigation 01, the system SHALL present a completion screen with a green ✓ banner, the per-round DP subtotal, and a gold callout announcing Case File 002.

### Requirement: Investigation 02 — Individual Evidence Analysis
Round 2 SHALL present one face image at a time with the question "ภาพนี้เป็นภาพจริงหรือภาพที่สร้างด้วย AI?" and exactly two response options (AI-GENERATED / REAL) of equal width. The step indicator SHALL show ✓ CASE 001 ──── ● CASE 002.

### Requirement: Case Closed Screen
After all 24 trials of Investigation 02, the system SHALL present a case-closed screen with a CLOSED-stamped folder, an achievement banner, and the Case 002 DP subtotal.

### Requirement: Fixed Round Order
The system SHALL present Investigation 01 before Investigation 02 for every participant with no pass threshold, unlock condition, or round skipping.

### Requirement: No Per-Trial Feedback
During scored rounds the system SHALL NOT reveal correctness per trial, SHALL NOT show a running score, and SHALL wait indefinitely for each response. The only exception is streak-milestone celebrations (see Gamification).

### Requirement: Post-Game Consent
After the final scored trial, the system SHALL ask whether the participant's anonymous data may be used for research. The consent answer SHALL be stored on the session record.

### Requirement: Survey
After the consent question (if consented), the system SHALL present an 8-item AI-familiarity survey as tappable option buttons (one question per screen, auto-advance, frequency follow-ups appear only after "yes" answers).

### Requirement: Final Report
The system SHALL present a final report showing: accuracy percentage (animated count-up), Detective Points with breakdown, play time (gameplay only, excluding survey), rank with stars, highest streak, streak bonus, achievement badges, a QR code, and save/share as an Instagram Story image (1080×1920). The prize callout SHALL be disabled (`PRIZES_ENABLED = false`, since 2026-11-07 — the game is public and no prizes are given); the 3,700 DP threshold SHALL remain displayed on the booth's live board.

### Requirement: Leaderboard
After the final report, the system SHALL navigate to a leaderboard page showing all ranks (top-3 podium + paginated table, 10 per page), with the player's own row highlighted.

---

## 2. Gamification

### Requirement: Detective Points (DP)
The system SHALL award Detective Points according to the following table (maximum 5,000 DP):

| Action | Points | Max |
|---|---|---|
| Correct answer | +100 | 3,600 |
| Every 3 consecutive correct | +50 | 500 |
| Consecutive correct (per additional) | +5 | 170 |
| Perfect case (all correct in one case) | +100 | 200 |
| Complete investigation | +200 each | 400 |
| Complete mission | +130 | 130 |

All point calculations SHALL be computed server-side. The client SHALL NOT compute or display per-trial points.

### Requirement: Streak Milestone Celebrations
The system SHALL display a 🔥 toast celebration when a streak reaches a multiple of 3 (3, 6, 9, 12, 15, 18). The toast SHALL fire only after the response is submitted (never during the RT window).

#### Scenario: Streak celebration
- WHEN a participant's 6th consecutive correct answer is saved
- THEN a toast appears: "🔥 ตอบถูกต่อเนื่อง 6 ครั้ง! +50 DP"

### Requirement: Rank System
The system SHALL assign a detective rank based on accuracy:

| Threshold | EN | TH |
|---|---|---|
| ≥90% | Master AI Detective | นักสืบ AI ระดับปรมาจารย์ |
| ≥75% | Expert Investigator | นักสืบเชี่ยวชาญ |
| ≥60% | Senior Detective | นักสืบอาวุโส |
| ≥40% | Junior Detective | นักสืบผู้ช่วย |
| <40% | Rookie Detective | นักสืบฝึกหัด |

### Requirement: Achievement Badges
The system SHALL calculate and display 5 achievement badges only after the entire experiment is completed: First Case, Second Case, Case Closed, Sharp Eyes (≥85%), Perfect Investigation (100%).

### Requirement: Music
The system SHALL play background music throughout the session using WebAudio (gapless buffer loops). Music volume SHALL duck to 60% during stimulus trials and restore on transition screens. The completion soundtrack SHALL loop on the report screen. Separate 🎵 music and 🔊 SFX toggles SHALL be available and persisted.

---

## 3. Data Capture

### Requirement: Session Record
The system SHALL create one session record per playthrough containing: language, birth year, derived cohort, gender, device type, viewport (start and end), unique player name, the JSON trial plan, consent status (nullable), 8-item survey responses (nullable), completion flag, test flag, browser repeat tag, and timestamps.

### Requirement: Trial Record
The system SHALL save one trial record immediately after each response, containing: session ID, round, trial index, image ID, pair image ID (round 1), image type, generator model, response, correctness (computed server-side from the stored plan), and response time in milliseconds.

#### Scenario: Idempotent trial saving
- WHEN the same trial is saved twice (e.g., network retry)
- THEN the second save overwrites the first (ON CONFLICT DO UPDATE) — no duplicates

### Requirement: Response Time Measurement
The system SHALL measure response time from stimulus presentation to the participant's answer submission. Story screens, loading screens, animations, and transitions SHALL NOT be included in the measurement.

### Requirement: Server-Side Correctness
Correctness SHALL be computed server-side from the stored session plan. The client SHALL NEVER receive per-trial correctness information during the experiment. The score endpoint SHALL return only aggregated counts.

### Requirement: Privacy by Architecture
Research data (anonymous) SHALL be stored in a local PostgreSQL database (`facedetect`), with an isolated clone (`facedetect_dev`) for the dev site. No prize contact data SHALL be collected — prizes are handed manually at the booth to players showing a ≥3,700 DP report.

---

## 4. Stimulus Management

### Requirement: Pool Composition
The system SHALL maintain a pool of 112,226 images across 9 generator models: ffhq (real, 53,434), sg1/sg2/sg3 (GAN, ~17.4–17.7K each), sd15/sdxl/sd21/sd3/flux (diffusion, 926–1,440 each), plus 40 practice images. Pool v5.1 admits every image passing all quality criteria (gender-label confidence ≥ 0.70 + framing QA v3) with no per-cell quotas.

### Requirement: Session Trial Plan
The server SHALL generate a model-stratified trial plan per session: 24 real + 24 AI images, gender-balanced, same-gender 2AFC pairs, GAN models cycling (one per model per round), diffusion models cycling (3 of 5 per round, no repeat within a player's plan). The client SHALL render the plan without modification.

### Requirement: Similarity-Matched Pairing (schema v5 — design upgrade, 2026-12-11; NOT deployed during the 2026-11-07→09 data collection, which used uniformly random pairing)
The system SHALL support similarity-matched 2AFC pairing: for each Round-1 AI image, the server SHALL claim its most similar window-eligible same-gender real image — via the `pair_candidates` table (top-N same-gender real images per AI image, ranked by SFace embedding cosine; populated offline by `scripts/build_pair_candidates.py`) — as the real half of its pair, trying candidates in rank order with the same race-safe guarded claim as the random draw. When no candidate is claimable — or the table is missing or empty — the system SHALL fall back to random ffhq claims, so session generation never fails. `ai_side` SHALL remain a 50/50 server-side coin flip per pair; R2 singles and the fixed practice pair are unaffected.

### Requirement: Pair Position Recording (schema v4)
For round-1 and practice pair trials, the server SHALL derive and persist which side the AI-generated face was displayed on (`trials.ai_position`) and which side the player tapped (`trials.selected_position`) — values 'left'/'right', derived server-side from the session plan's `ai_side`, never client-declared. Single-face trials SHALL store NULL in both columns. Both columns SHALL be carried in research exports for position-bias analysis.

### Requirement: Image Reuse Policy
The system SHALL prevent the same image from being shown to different players within a 30-minute window. When a cell's fresh supply is exhausted, the system SHALL silently widen to the whole source family — sessions SHALL never fail.

### Requirement: Practice Image Separation
Practice images SHALL come from a separate set (role=practice) that never appears in scored rounds and is fixed for all players.

---

## 5. System Behavior

### Requirement: Resume After Reload
The system SHALL save progress after every trial and offer to resume from the exact trial where the participant stopped if they reload the page.

### Requirement: Quit Flow
The system SHALL offer a quit control during scored rounds. Quitting SHALL ask for confirmation, then present the consent question, then redirect to the leaderboard. Already-saved trials SHALL remain stored with the session marked incomplete.

#### Scenario: Quit then continue
- WHEN a participant taps quit but chooses "เล่นต่อ"
- THEN the SAME trial is re-presented (never skipped)

### Requirement: One-Play Lock
The system SHALL prevent a browser that has completed a game from creating a new session (cookie-based repeat_tag check against completed, non-test sessions). Test-flagged sessions SHALL be exempt.

### Requirement: Offline Tolerance
The system SHALL queue unsent trial saves in a localStorage outbox and retry when connectivity is restored. No experimental data SHALL be lost due to network interruptions.

### Requirement: LINE In-App Browser Hint
The system SHALL detect if opened in LINE's in-app browser and display a dismissible banner suggesting the player open in Chrome/Safari for the best experience.

### Requirement: Admin Dashboard
The system SHALL provide a researcher dashboard at /admin.php with: overview KPIs, audience demographics (pies), per-investigation accuracy (pair-type resolved for 2AFC), row-normalized confusion matrix, RT histograms (median/p90), response tendency, accuracy/RT by generator model, accuracy across trial position, survey counts, AJAX-paginated session table with hide/show controls, and CSV exports.

---

## 6. Non-Functional Requirements

### Requirement: Bilingual Support
All user-facing text SHALL be available in Thai and English from a centralized string dictionary. Language selection SHALL NOT affect experimental data or trial logic.

### Requirement: Responsive Design
The game SHALL be fully functional on phones, tablets, and computers. The live booth screen SHALL adapt its layout for TV, notebook, and phone screens.

### Requirement: Security
All database queries SHALL use PDO prepared statements. The admin dashboard and CSV exports SHALL be authentication-gated. No credentials SHALL be stored in the repository.

### Requirement: Session Duration
A typical uninterrupted session SHALL complete within approximately 7–8 minutes and SHALL NOT exceed 15 minutes.

---

*Generated: 2026-11-06 · Source of truth: the running system · For changes see CHANGELOG.md*
