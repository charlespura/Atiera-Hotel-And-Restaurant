-- =====================================================================
-- Live Office "viewing": the page each signed-in person has open right now (app/Support/presence.php).
-- One row per person. Opening another page overwrites the row, so there is no history of pages, and clicks
-- inside a page are never recorded. Signing out deletes the row; the Live Office ignores rows older than
-- 15 minutes (the session timeout). Only the script path is kept (e.g. recognition/wall.php), never the
-- ?query part. Times are UTC.
-- Import after 20261214_general_manager.sql. Safe to import more than once.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS user_presence (
  user_id    char(36)     NOT NULL,
  page       varchar(190) NOT NULL,  -- script under public/
  module     varchar(48)  NOT NULL,  -- its first folder, as in the audit trail
  opened_at  datetime     NOT NULL,  -- UTC: when this page was opened
  seen_at    datetime     NOT NULL,  -- UTC: the last time it was loaded (saved again at most every 5 minutes)
  PRIMARY KEY (user_id),
  KEY seen (seen_at),
  CONSTRAINT fk_presence_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
