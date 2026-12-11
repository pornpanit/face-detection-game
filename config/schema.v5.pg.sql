-- Schema v5 (additive, idempotent, 2026-12-11): similarity-matched pairing.
--
-- pair_candidates: for each AI image, its most-similar same-gender REAL
-- images (SFace 128-d embedding cosine; YuNet detection), ranked. Populated
-- offline by scripts/build_pair_candidates.py; consumed by
-- api/lib.php → generate_plan() to pair each Round-1 AI face with its most
-- similar available real face from the session's claimed set (greedy by
-- descending cosine). Sessions without eligible candidates fall back to the
-- original random pairing — session generation never fails.
--
-- Run AFTER schema.pg.sql + schema.v2.pg.sql (idempotent, safe at any time):
--   psql -h 127.0.0.1 -U facedetect -d facedetect -f config/schema.v5.pg.sql
-- scripts/build_pair_candidates.py --ingest applies the same DDL before loading.

CREATE TABLE IF NOT EXISTS pair_candidates (
    ai_image_id   TEXT     NOT NULL,
    real_image_id TEXT     NOT NULL,
    cosine        REAL     NOT NULL,
    rank          SMALLINT NOT NULL,
    PRIMARY KEY (ai_image_id, rank)
);
CREATE INDEX IF NOT EXISTS idx_pair_candidates_real ON pair_candidates (real_image_id);
