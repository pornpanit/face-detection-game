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
