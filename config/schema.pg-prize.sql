-- Prize DB (run as role "prize_admin" in database "facedetect_prize"):
-- psql -h 127.0.0.1 -U prize_admin -d facedetect_prize -f schema.pg-prize.sql
-- Separate database + separate credentials; can never be joined to research data.

CREATE TABLE IF NOT EXISTS prize_contacts (
  id         BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  alias      VARCHAR(24) NOT NULL,
  contact    VARCHAR(250) NOT NULL,
  created_at TIMESTAMP NOT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_alias ON prize_contacts (alias);
