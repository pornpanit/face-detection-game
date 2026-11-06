# AI Detective — Project Report

**A research game that measures how well humans can tell AI-generated faces from real ones.**
Written for anyone — no technical background needed.

---

## The Problem

Artificial intelligence can now create photographs of people who don't exist. These AI-generated faces are increasingly indistinguishable from real photographs to the naked eye. StyleGAN, Stable Diffusion, FLUX — these tools produce faces that look completely human.

This raises important questions:

- Can ordinary people still tell the difference?
- Does it depend on your age? (Are Gen Z, who grew up with digital images, better than Gen X?)
- Are some AI models harder to detect than others?
- Does knowing about AI tools help you spot fakes?

## What We Built

We turned these research questions into a **detective game** that people play on their own phones. It takes about 7–8 minutes and feels like solving a case — because if it felt like a test, people wouldn't play it.

At a university openhouse, visitors scan a QR code on a poster. Their phone opens the game. No app to install, no account to create. They pick Thai or English, give themselves a detective codename, and start investigating.

## How the Game Works

### Two Investigations

**Investigation 01 — Evidence Comparison**
You see two faces side by side. One is real, one was made by AI. Tap the AI one. (12 rounds)

**Investigation 02 — Individual Evidence Analysis**
You see one face at a time. Is it a real photograph or AI-generated? (24 rounds)

That's it. Two simple tasks. But every answer — what you chose and how long you took — quietly becomes research data.

### The Detective Theme

The game is wrapped in a story: you're a new recruit at the Digital Investigation Unit (DIU), examining suspicious photographs from an anonymous source. As you play:

- You collect **evidence** after each investigation
- You earn **Detective Points** for correct answers and streaks
- You climb the **leaderboard** against other players
- You can save and share your final report as an **Instagram Story**
- If you score 3,700+ points, you win a **prize** at the booth

The theme makes it fun. The science underneath stays rigorous.

## What Makes This Different

### 1. It's a real experiment, disguised as a game

Every design decision was made to protect the research:

- **Correctness is computed on the server** — your phone never knows if an answer was right or wrong during the game (no cheating, no accidental hints)
- **No time limit** — we measure how long you naturally take, without pressure
- **No feedback during trials** — we don't tell you if you're right or wrong until the very end, so you can't learn and change strategy mid-game
- **Every player sees the same type of faces** — same number of real vs AI, same gender balance, different specific images

### 2. Privacy by design

- No names, emails, student IDs, or anything identifying is collected
- Research data and prize contacts are stored in **separate databases with separate passwords** — they can never be connected
- You can decline to have your data used for research, and the game still works normally

### 3. Nine AI models tested

Most studies test one or two AI models. We test **nine**:

- **Real faces**: FFHQ (a standard research dataset of real photographs)
- **GAN**: StyleGAN 1, 2, and 3
- **Diffusion**: Stable Diffusion 1.5, 2, 3, XL, and FLUX

This means we can answer: "Are StyleGAN faces harder to detect than Stable Diffusion faces? Is FLUX better at fooling people than older models?"

### 4. It runs on a single PC

No cloud servers. The entire system — game, database, leaderboard, admin dashboard — runs on one computer in the lab, exposed to the internet through a secure tunnel. This means zero hosting costs and full control over the data.

## The Numbers

| Metric | Value |
|---|---|
| Images in the pool | 22,751 |
| AI models tested | 9 (3 GAN + 5 diffusion + real) |
| Maximum possible score | 5,000 DP |
| Prize threshold | 3,700 DP |
| Session duration | ~7–8 minutes |
| Trials per session | 36 (12 + 24) |
| Languages | Thai + English |
| Hosting cost | $0 (runs on lab PC) |

## What the Researcher Gets

After the event, the researcher has:

- **Per-answer data**: every response, whether it was correct, how long it took, which AI model generated the face
- **Per-player data**: birth year (generation), gender, device type, AI familiarity (8-question survey)
- **A dashboard** with charts: accuracy by AI model, response time distributions, confusion matrices, learning curves
- **Exportable CSV files** for statistical analysis in R or SPSS

The analysis plan uses **signal detection theory** (d′ sensitivity and criterion bias) to measure not just "were people accurate" but "were they biased toward saying AI" or "were they biased toward saying real."

## The Technology (Briefly)

The system runs on a single Ubuntu PC:

- **Frontend**: jsPsych (a psychology experiment framework) — the game interface on the player's phone
- **Backend**: PHP + PostgreSQL — saves every answer immediately (dropout-proof)
- **Public access**: Cloudflare Tunnel (free, no bandwidth limits)
- **Booth display**: A live leaderboard on a TV showing top players and game stats in real-time

## Future Directions

- Analyze whether facial expressions affect detection accuracy
- Compare results across different AI model versions (are newer models harder to detect?)
- Expand to other image types (landscapes, objects, animals)
- Test whether gamification affects data quality vs. a traditional lab experiment

---

*AI Detective was built in 26 development sessions over 8 days (Oct 29 – Nov 6, 2026). Full technical history: CHANGELOG.md · System specification: SPEC.md*
