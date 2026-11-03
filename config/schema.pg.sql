-- AI-detect experiment schema (PostgreSQL)
-- Research DB: sessions, trials, images   |  Prize DB: prize_contacts (isolated credentials)
-- Load as the app role:  psql -h 127.0.0.1 -U facedetect -d facedetect -f schema.pg.sql
-- THEN (fresh AND existing DBs): psql ... -f schema.v2.pg.sql  (model + player context, idempotent)
-- Prize:                 psql -h 127.0.0.1 -U prize_admin -d facedetect_prize -f schema.pg.sql (section below)
-- MySQL ENUMs -> TEXT + CHECK (easier to extend), AUTO_INCREMENT -> IDENTITY, DATETIME -> TIMESTAMP.

-- -------- research (run in db "facedetect" as role "facedetect") --------

CREATE TABLE IF NOT EXISTS images (
  image_id     VARCHAR(64) PRIMARY KEY,
  file         VARCHAR(160) NOT NULL,
  source       TEXT NOT NULL CHECK (source IN ('real','gan','sd15')),
  psi          VARCHAR(4) NOT NULL DEFAULT '',
  gender       TEXT NOT NULL CHECK (gender IN ('Male','Female')),
  gender_conf  NUMERIC(4,3) NOT NULL DEFAULT 0,
  phash        CHAR(16) NOT NULL DEFAULT '',
  role         TEXT NOT NULL DEFAULT 'pool' CHECK (role IN ('pool','practice')),
  last_used_at TIMESTAMP NULL
);
CREATE INDEX IF NOT EXISTS idx_cell ON images (source, gender, role, last_used_at);

CREATE TABLE IF NOT EXISTS sessions (
  session_id     CHAR(24) PRIMARY KEY,
  lang           TEXT NOT NULL CHECK (lang IN ('th','en')),
  birth_year     SMALLINT NOT NULL,
  cohort         TEXT NOT NULL CHECK (cohort IN ('genx','millennial','genz','other')),
  gender         VARCHAR(16) NOT NULL DEFAULT '',
  device         VARCHAR(250) NOT NULL DEFAULT '',
  screen         VARCHAR(40)  NOT NULL DEFAULT '',
  plan           TEXT NOT NULL,             -- JSON trial plan (server-generated)
  alias          VARCHAR(24) NOT NULL,      -- detective codename, unique per session
  familiarity_1  SMALLINT NULL,             -- v2 survey: yes/no items 1/0
  familiarity_2  SMALLINT NULL,             -- freq follow-up 0-4
  familiarity_3  SMALLINT NULL,
  familiarity_4  SMALLINT NULL,
  familiarity_5  SMALLINT NULL,
  familiarity_6  SMALLINT NULL,
  familiarity_7  SMALLINT NULL,
  familiarity_8  SMALLINT NULL,             -- self-rated familiarity 1-5
  consent        SMALLINT NULL,             -- NULL until answered (post-game/quit)
  completed      SMALLINT NOT NULL DEFAULT 0,
  is_test        SMALLINT NOT NULL DEFAULT 0,   -- admin flag: hidden from board + exports
  repeat_tag     VARCHAR(64) NOT NULL DEFAULT '', -- browser cookie id; one-play lock when TEST_MODE off
  created_at     TIMESTAMP NOT NULL,
  finished_at    TIMESTAMP NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_alias ON sessions (alias);
CREATE INDEX IF NOT EXISTS idx_repeat ON sessions (repeat_tag);

CREATE TABLE IF NOT EXISTS trials (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  session_id    CHAR(24) NOT NULL,
  round         TEXT NOT NULL CHECK (round IN ('practice','1','2')),
  trial_index   INT NOT NULL,
  image_id      VARCHAR(64) NOT NULL,
  pair_image_id VARCHAR(64) NULL,           -- other image of the 2AFC pair (round 1)
  image_type    TEXT NOT NULL CHECK (image_type IN ('real','gan','diffusion')),
  response      SMALLINT NOT NULL,          -- 1 = AI chosen / yes, 0 = real chosen / no
  correct       SMALLINT NOT NULL,
  rt_ms         INT NOT NULL,
  created_at    TIMESTAMP NOT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_trial ON trials (session_id, round, trial_index);
CREATE INDEX IF NOT EXISTS fk_trials_session ON trials (session_id);
ALTER TABLE trials DROP CONSTRAINT IF EXISTS fk_trials_session_fk;
ALTER TABLE trials ADD CONSTRAINT fk_trials_session_fk
  FOREIGN KEY (session_id) REFERENCES sessions(session_id);
