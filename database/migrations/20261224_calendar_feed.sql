-- =====================================================================
-- HR3 private calendar link (app/Support/hr3/calendar.php). Safe to import more than once.
--
-- "Add to Google Calendar" and "Sync to device" on My schedule subscribe to shift/calendar_feed.php?t=<token>.
-- Google and phones cannot sign in, so the link carries this random secret instead. It shows the employee's
-- published weeks only, stops working when the employee is no longer active, and "Reset link" makes a new one.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS calendar_feed_tokens (
  employee_id  char(36)  NOT NULL,
  token        char(48)  NOT NULL,                     -- 24 random bytes, hex
  created_at   datetime  NOT NULL DEFAULT current_timestamp(),
  last_used_at datetime  DEFAULT NULL,                 -- last time a calendar app read the link
  PRIMARY KEY (employee_id),
  UNIQUE KEY token (token),
  CONSTRAINT calendar_feed_tokens_employee FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
