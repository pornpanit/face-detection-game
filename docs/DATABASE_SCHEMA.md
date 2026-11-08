# Database Schema — AI Detective

**PostgreSQL 18** · Two isolated databases · 2026-11-06

---

## ER Diagram

```
╔═════════════════════════════════════════════════════════════════════╗
║  DATABASE: facedetect (research — anonymous)                         ║
║  Role: facedetect · Credentials: read/write for the game API         ║
╠═════════════════════════════════════════════════════════════════════╣
║                                                                     ║
║  ┌────────────────────────────────────────────────┐                 ║
║  │  sessions                                       │                 ║
║  ├────────────────────────────────────────────────┤                 ║
║  │ PK  session_id      CHAR(24)                   │                 ║
║  │     lang            TEXT (th|en)               │                 ║
║  │     birth_year      SMALLINT (1965–2012)       │                 ║
║  │     cohort          TEXT (genx|millennial|genz)│                 ║
║  │     gender          VARCHAR(16)                │                 ║
║  │     device          VARCHAR(250) (user-agent)  │                 ║
║  │     screen          VARCHAR(40)                │                 ║
║  │     device_type     TEXT (phone|tablet|computer)│                ║
║  │     viewport_start  TEXT (e.g. "390x844@3")    │                 ║
║  │     viewport_end    TEXT NULL                  │                 ║
║  │     plan            TEXT (JSON trial plan)     │                 ║
║  │     alias           VARCHAR(24) UNIQUE         │                 ║
║  │     familiarity_1   SMALLINT NULL (yes/no)     │                 ║
║  │     familiarity_2   SMALLINT NULL (freq 0–4)   │                 ║
║  │     familiarity_3   SMALLINT NULL              │                 ║
║  │     familiarity_4   SMALLINT NULL              │                 ║
║  │     familiarity_5   SMALLINT NULL              │                 ║
║  │     familiarity_6   SMALLINT NULL              │                 ║
║  │     familiarity_7   SMALLINT NULL              │                 ║
║  │     familiarity_8   SMALLINT NULL (self-rate)  │                 ║
║  │     consent         SMALLINT NULL (0|1)        │                 ║
║  │     completed       SMALLINT (0|1)             │                 ║
║  │     is_test         SMALLINT (0|1)             │                 ║
║  │     repeat_tag      VARCHAR(64) (browser ID)   │                 ║
║  │     created_at      TIMESTAMP                  │                 ║
║  │     finished_at     TIMESTAMP NULL             │                 ║
║  └────────────────────┬───────────────────────────┘                 ║
║                       │ 1                                           ║
║                       │                                             ║
║                       │ N (avg 38 per session)                      ║
║  ┌────────────────────┴───────────────────────────┐                 ║
║  │  trials                                         │                 ║
║  ├────────────────────────────────────────────────┤                 ║
║  │ PK  id             BIGINT IDENTITY             │                 ║
║  │ FK  session_id     CHAR(24) → sessions         │                 ║
║  │     round          TEXT (practice|1|2)         │                 ║
║  │     trial_index    INT (1–24)                  │                 ║
║  │     image_id       VARCHAR(64)                 │                 ║
║  │     pair_image_id  VARCHAR(64) NULL (R1 only)  │                 ║
║  │     image_type     TEXT (real|gan|diffusion)   │                 ║
║  │     model          TEXT (ffhq|sg1|sd15|…)      │                 ║
║  │     response       SMALLINT (0=real, 1=AI)     │                 ║
║  │     correct        SMALLINT (0|1)              │                 ║
║  │     rt_ms          INT (0–600,000)             │                 ║
║  │     created_at     TIMESTAMP                   │                 ║
║  │ UNIQUE(session_id, round, trial_index)         │  ← idempotent   ║
║  └────────────────────────────────────────────────┘                 ║
║                                                                     ║
║  ┌────────────────────────────────────────────────┐                 ║
║  │  images (pool manifest — auto-ingested)        │                 ║
║  ├────────────────────────────────────────────────┤                 ║
║  │ PK  image_id      VARCHAR(64)                  │                 ║
║  │     file          VARCHAR(160) (rel path)      │                 ║
║  │     source        TEXT (real|gan|diffusion)    │                 ║
║  │     model         TEXT (ffhq|sg1|sg2|sg3|      │                 ║
║  │                     sd15|sd21|sd3|sdxl|flux)   │                 ║
║  │     psi           VARCHAR(4) (StyleGAN ψ)      │                 ║
║  │     gender        TEXT (Male|Female)           │                 ║
║  │     gender_conf   NUMERIC(4,3)                 │                 ║
║  │     role          TEXT (pool|practice)         │                 ║
║  │     phash         CHAR(16) (perceptual hash)   │                 ║
║  │     last_used_at  TIMESTAMP NULL               │                 ║
║  └────────────────────────────────────────────────┘                 ║
║                                                                     ║
║  Indexes:                                                           ║
║    sessions: uq_alias(alias), idx_repeat(repeat_tag)                ║
║    trials:   uq_trial(session_id,round,trial_index),               ║
║              fk_trials_session, idx_image(image_id)                ║
║    images:   idx_cell(source,gender,role,last_used_at),            ║
║              idx_model(model,gender,role,last_used_at)             ║
║                                                                     ║
╚═════════════════════════════════════════════════════════════════════╝

╔═════════════════════════════════════════════════════════════════════╗
║  DATABASE: facedetect_prize (contacts — ISOLATED)                    ║
║  Role: prize_admin · Credentials: separate from research,           ║
║        physically cannot be queried by the game API                 ║
╠═════════════════════════════════════════════════════════════════════╣
║                                                                     ║
║  ┌────────────────────────────────────────────────┐                 ║
║  │  prize_contacts                                 │                 ║
║  ├────────────────────────────────────────────────┤                 ║
║  │ PK  id             BIGINT IDENTITY              │                 ║
║  │     alias           VARCHAR(24) UNIQUE          │                 ║
║  │     contact         VARCHAR(250)                │                 ║
║  │     created_at      TIMESTAMP                   │                 ║
║  └────────────────────────────────────────────────┘                 ║
║                                                                     ║
║  ⚠️  PRIVACY BY ARCHITECTURE:                                       ║
║  The facedetect role has NO grants on facedetect_prize.             ║
║  The prize_admin role has NO grants on facedetect.                  ║
║  Research data and contact info can NEVER be joined.                ║
║                                                                     ║
╚═════════════════════════════════════════════════════════════════════╝
```

---

## Table descriptions

### sessions (one row per playthrough)

| Column | Type | Description |
|---|---|---|
| session_id | CHAR(24) PK | Random 24-hex-character ID generated at signup |
| lang | TEXT | Selected language (th or en) |
| birth_year | SMALLINT | Player's birth year (1965–2012 = Gen X to Gen Z only) |
| cohort | TEXT | Derived from birth_year: genx / millennial / genz |
| gender | VARCHAR(16) | Female / Male / Non-binary |
| device | VARCHAR(250) | Raw User-Agent string (truncated) |
| screen | VARCHAR(40) | Screen resolution (e.g., "390x844") |
| device_type | TEXT | phone / tablet / computer |
| viewport_start | TEXT | Viewport at signup (e.g., "390x844@3" — includes DPR) |
| viewport_end | TEXT NULL | Viewport at finish (rotation detection) |
| plan | TEXT | JSON trial plan (server-generated; source of truth for correctness) |
| alias | VARCHAR(24) | Player's chosen codename (unique per session) |
| familiarity_1–8 | SMALLINT NULL | 8-item AI familiarity survey (nullable, post-game) |
| consent | SMALLINT NULL | NULL = not asked, 0 = declined, 1 = consented |
| completed | SMALLINT | 1 = finished all 36 trials, 0 = quit |
| is_test | SMALLINT | 1 = hidden from board + exports (admin flag) |
| repeat_tag | VARCHAR(64) | Browser cookie ID (one-play lock + is_replay export flag) |
| created_at | TIMESTAMP | Session start |
| finished_at | TIMESTAMP NULL | Session end (finish or quit) |

### trials (one row per answered question)

| Column | Type | Description |
|---|---|---|
| id | BIGINT PK | Auto-increment |
| session_id | CHAR(24) FK | Links to sessions |
| round | TEXT | practice / 1 / 2 |
| trial_index | INT | 1–12 (round 1) or 1–24 (round 2) |
| image_id | VARCHAR(64) | The image the player tapped/chosen (round 1) or shown (round 2) |
| pair_image_id | VARCHAR(64) NULL | The OTHER face in the 2AFC pair (round 1 only) |
| image_type | TEXT | real / gan / diffusion — of the image the player interacted with |
| model | TEXT | Specific generator model (ffhq, sg1, sd15, etc.) |
| response | SMALLINT | 1 = chose AI / 0 = chose real |
| correct | SMALLINT | 1 = correct / 0 = incorrect (computed SERVER-SIDE from the plan) |
| rt_ms | INT | Response time in milliseconds (stimulus onset → answer) |
| created_at | TIMESTAMP | When the trial was saved |

**Unique constraint:** `(session_id, round, trial_index)` — makes every save idempotent (safe to retry).

### images (pool manifest — auto-ingested on first session)

| Column | Type | Description |
|---|---|---|
| image_id | VARCHAR(64) PK | Unique ID (model_XXXXX format, e.g., ffhq_61265) |
| file | VARCHAR(160) | Relative path to the image file (faces/ffhq_61265.jpg) |
| source | TEXT | real / gan / diffusion |
| model | TEXT | ffhq / sg1 / sg2 / sg3 / sd15 / sd21 / sd3 / sdxl / flux |
| psi | VARCHAR(4) | StyleGAN truncation ψ (0.5 or 1.0; empty for non-GAN) |
| gender | TEXT | Male / Female (automated classifier) |
| gender_conf | NUMERIC(4,3) | Classifier confidence (≥0.70 to enter pool) |
| role | TEXT | pool / practice |
| phash | CHAR(16) | Perceptual hash (dedup) |
| last_used_at | TIMESTAMP NULL | Updated when claimed (30-min no-reuse window) |
| age_est | SMALLINT NULL | Estimated age, bucket midpoint (schema v3) |
| pose_yaw | REAL NULL | Head pose −1…+1, 0 = frontal (schema v3) |
| pose_roll | REAL NULL | Eye-line roll, degrees (schema v3) |
| emotion | VARCHAR(16) NULL | Dominant expression class (schema v3) |
| emotion_conf | REAL NULL | Expression confidence 0–1 (schema v3) |

**Schema v3 columns** (age/pose/emotion) are added by the idempotent `ALTER TABLE` block at
the end of `config/schema.v2.pg.sql` and are filled offline by
`scripts/estimate_attributes.py` (YuNet + age CNN + EmotionFERPlus) — CNN estimates for
research analysis, not ground truth; NULL = not estimated yet.

### prize_contacts (ISOLATED database)

| Column | Type | Description |
|---|---|---|
| id | BIGINT PK | Auto-increment |
| alias | VARCHAR(24) UNIQUE | Player's codename (same as sessions.alias but NO FK — privacy isolation) |
| contact | VARCHAR(250) | Phone / LINE / email |
| created_at | TIMESTAMP | When the prize contact was submitted |

---

## Relationships

```
sessions (1) ──→ (N) trials        [session_id FK]
sessions (1) ──→ (0..1) prize_contacts  [via alias, NO FK — isolated DBs]
images has NO FK to trials          [trials.image_id is a string reference,
                                     not a foreign key — allows the images
                                     table to be rebuilt without breaking
                                     existing trial data]
```

---

## Security notes

- All API queries use **PDO prepared statements** (parameterized — SQL injection impossible)
- Admin dashboard + CSV exports gated by a cookie derived from the admin password
- The `facedetect` database role cannot read `facedetect_prize` and vice versa
- No stored procedures or triggers (all logic in PHP)
- Secrets stored in `/home/lab/face-detection/secrets/db_credentials.json` (root-owned)

Generated: 2026-11-06 · Schema files: `config/schema.pg.sql` + `schema.v2.pg.sql` + `schema.pg-prize.sql`
