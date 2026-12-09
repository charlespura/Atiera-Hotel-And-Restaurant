-- =====================================================================
-- ATIERAbot answer review (docs/chatbot.md, "Reviewing wrong answers"). Safe to import more than once.
--
-- When someone marks an answer Incorrect, they can say what went wrong and, only if they tick the box, share that
-- one question and answer for review. Names, emails, phone numbers, ID-like numbers and peso amounts are hidden
-- before it is saved, the reviewer does not see who sent it, and every item is deleted 90 days after it was shared.
-- People delete what they shared in Settings (profile menu) → "Answers you shared with ATIERAbot reviewers".
--
-- chatbot.review   read the shared answers, mark them Fixed / Test case / Dismissed and export the test cases
--                  (Settings → ATIERAbot review). Given to Super Admin and Admin; tick it for others in RBAC → Matrix.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS chatbot_review_items (
  review_id    char(32)      NOT NULL,                 -- the answer's random response ID
  user_id      varchar(36)   NOT NULL,                 -- who shared it: only for "delete what I shared", never shown to reviewers
  asker_role   varchar(100)  DEFAULT NULL,             -- e.g. Employee, HR3 Admin: answers depend on the role
  reason       enum('wrong_data','misunderstood','missing_policy','wrong_action','other') NOT NULL,
  user_note    varchar(500)  DEFAULT NULL,
  question     text          NOT NULL,
  answer       text          NOT NULL,
  intent       varchar(32)   DEFAULT NULL,
  provider     varchar(16)   DEFAULT NULL,             -- groq (AI answer) or system (answered without AI)
  sources      varchar(1000) DEFAULT NULL,             -- JSON list of the cited guide titles
  status       enum('New','Fixed','Test case','Dismissed') NOT NULL DEFAULT 'New',
  review_note  varchar(1000) DEFAULT NULL,
  test_case    text          DEFAULT NULL,             -- JSON case for tests/fixtures/chatbot-eval-reviewed.json
  reviewed_by  varchar(36)   DEFAULT NULL,
  reviewed_at  datetime      DEFAULT NULL,
  created_at   datetime      NOT NULL DEFAULT current_timestamp(),
  expires_at   datetime      NOT NULL,                 -- created_at + 90 days; deleted after this
  PRIMARY KEY (review_id),
  KEY user_id (user_id),
  KEY status_created (status, created_at),
  KEY expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'chatbot.review', 'SYS', 'Review ATIERAbot answers that people marked Incorrect and shared');

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'chatbot.review'
WHERE r.name IN ('Super Admin', 'Admin');
