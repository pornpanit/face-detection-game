-- Schema v2 (additive, idempotent): model-aware images/trials + player context.
-- Run AFTER schema.pg.sql on a fresh DB, or directly on an existing populated DB:
--   psql -h 127.0.0.1 -U facedetect -d facedetect -f config/schema.v2.pg.sql
-- Old 8-col pool backfill: real->ffhq, gan->sg2 (old pool is StyleGAN2 only),
-- sd15 -> source='diffusion' + model='sd15'.

ALTER TABLE images ADD COLUMN IF NOT EXISTS model TEXT NOT NULL DEFAULT '';

-- drop old 3-value source check BEFORE rewriting sd15 -> diffusion
ALTER TABLE images DROP CONSTRAINT IF EXISTS images_source_check;

UPDATE images SET model = 'ffhq' WHERE source = 'real' AND model = '';
UPDATE images SET model = 'sg2'  WHERE source = 'gan'  AND model = '';
UPDATE images SET source = 'diffusion', model = 'sd15' WHERE source = 'sd15';

DO $$ BEGIN
    ALTER TABLE images ADD CONSTRAINT images_source_check
        CHECK (source IN ('real','gan','diffusion'));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;
DO $$ BEGIN
    ALTER TABLE images ADD CONSTRAINT images_model_check
        CHECK (model IN ('sg1','sg2','sg3','sd15','sd21','sd3','sdxl','flux','ffhq'));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;
CREATE INDEX IF NOT EXISTS idx_model ON images (model, gender, role, last_used_at);

ALTER TABLE sessions ADD COLUMN IF NOT EXISTS viewport_start TEXT NOT NULL DEFAULT '';
ALTER TABLE sessions ADD COLUMN IF NOT EXISTS viewport_end   TEXT NULL;
ALTER TABLE sessions ADD COLUMN IF NOT EXISTS device_type    TEXT NOT NULL DEFAULT '';
DO $$ BEGIN
    ALTER TABLE sessions ADD CONSTRAINT sessions_device_type_check
        CHECK (device_type IN ('phone','tablet','computer',''));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

ALTER TABLE trials ADD COLUMN IF NOT EXISTS model TEXT NOT NULL DEFAULT '';
CREATE INDEX IF NOT EXISTS idx_image ON trials (image_id);

-- v3 (2026-11-07): estimated face attributes for research analysis (age / head
-- pose / expression), computed offline via OpenCV DNN — scripts/estimate_attributes.py.
-- Approximate covariates, NOT ground truth. NULL = not estimated / no face found.
-- Legacy psi column stays untouched (VARCHAR(4) too narrow for signed yaw values).

ALTER TABLE images ADD COLUMN IF NOT EXISTS age_est      SMALLINT    NULL; -- est. age, bucket midpoint
ALTER TABLE images ADD COLUMN IF NOT EXISTS pose_yaw     REAL        NULL; -- -1..+1, 0 = frontal
ALTER TABLE images ADD COLUMN IF NOT EXISTS pose_roll    REAL        NULL; -- degrees
ALTER TABLE images ADD COLUMN IF NOT EXISTS emotion      VARCHAR(16) NULL; -- dominant FERPlus class
ALTER TABLE images ADD COLUMN IF NOT EXISTS emotion_conf REAL        NULL; -- softmax confidence 0..1

-- v4 (2026-11-08): R1 display-position columns for position-bias analysis.
-- trials.ai_position       = side the AI face was shown on ('left'/'right'),
--                             from the session plan's round1[n].ai_side.
-- trials.selected_position = side the player tapped ('left'/'right'), derived
--                             from trials.image_id vs the plan pair.
-- Populated for round='1' and the practice pair; NULL for round='2' (single).
-- Pure derivation from sessions.plan + trials.image_id — the backfill below is
-- idempotent and re-runnable at any time (safe after plan-bearing sessions exist).

ALTER TABLE trials ADD COLUMN IF NOT EXISTS ai_position       TEXT NULL;
ALTER TABLE trials ADD COLUMN IF NOT EXISTS selected_position TEXT NULL;
DO $$ BEGIN
    ALTER TABLE trials ADD CONSTRAINT trials_ai_position_check
        CHECK (ai_position IS NULL OR ai_position IN ('left','right'));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;
DO $$ BEGIN
    ALTER TABLE trials ADD CONSTRAINT trials_selected_position_check
        CHECK (selected_position IS NULL OR selected_position IN ('left','right'));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

-- backfill: Round 1 pairs (12 per session)
UPDATE trials t
SET ai_position       = s.plan::jsonb->'round1'->(t.trial_index - 1)->>'ai_side',
    selected_position = CASE WHEN t.image_id = s.plan::jsonb->'round1'->(t.trial_index - 1)->'ai'->>'id'
                             THEN s.plan::jsonb->'round1'->(t.trial_index - 1)->>'ai_side'
                             ELSE (CASE WHEN s.plan::jsonb->'round1'->(t.trial_index - 1)->>'ai_side' = 'left'
                                        THEN 'right' ELSE 'left' END) END
FROM sessions s
WHERE s.session_id = t.session_id
  AND t.round = '1'
  AND s.plan::jsonb->'round1'->(t.trial_index - 1)->>'ai_side' IS NOT NULL;

-- backfill: practice pair (trial 1 only; trial 2 is a single)
UPDATE trials t
SET ai_position       = s.plan::jsonb->'practice'->0->'pair'->>'ai_side',
    selected_position = CASE WHEN t.image_id = s.plan::jsonb->'practice'->0->'pair'->'ai'->>'id'
                             THEN s.plan::jsonb->'practice'->0->'pair'->>'ai_side'
                             ELSE (CASE WHEN s.plan::jsonb->'practice'->0->'pair'->>'ai_side' = 'left'
                                        THEN 'right' ELSE 'left' END) END
FROM sessions s
WHERE s.session_id = t.session_id
  AND t.round = 'practice' AND t.trial_index = 1
  AND s.plan::jsonb->'practice'->0->'pair'->>'ai_side' IS NOT NULL;
