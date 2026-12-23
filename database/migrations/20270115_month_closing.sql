-- FIN month closing and bank matching (docs/log1-fin.md). Import after 20270114_room_moves.sql.
-- Safe to run more than once.
SET NAMES utf8mb4;

-- The last day of the last closed month (blank: nothing closed). No entry can be dated on or before it.
INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('fin_closed_through', '', 'FIN: the last day of the last closed month. Changed only by closing or reopening a month');

-- Every closing and reopening, with the month's result at that moment. Rows are only added.
CREATE TABLE IF NOT EXISTS fin_month_closings (
  closing_id bigint unsigned NOT NULL AUTO_INCREMENT,
  month      char(7)       NOT NULL,   -- 2026-12
  action     enum('Closed','Reopened') NOT NULL,
  note       varchar(255)  DEFAULT NULL,
  revenue    decimal(14,2) NOT NULL DEFAULT 0,
  expenses   decimal(14,2) NOT NULL DEFAULT 0,
  done_by    char(36)      DEFAULT NULL,
  done_at    datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (closing_id),
  KEY month (month, closing_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fin_bank_statements (
  statement_id    char(36)      NOT NULL,
  account_code    varchar(10)   NOT NULL,
  date_from       date          NOT NULL,
  date_to         date          NOT NULL,
  opening_balance decimal(14,2) NOT NULL,
  closing_balance decimal(14,2) NOT NULL,
  status          enum('Open','Finished') NOT NULL DEFAULT 'Open',
  created_by      char(36)      DEFAULT NULL,
  created_at      datetime      NOT NULL DEFAULT current_timestamp(),
  finished_by     char(36)      DEFAULT NULL,
  finished_at     datetime      DEFAULT NULL,
  PRIMARY KEY (statement_id),
  UNIQUE KEY account_start (account_code, date_from),
  CONSTRAINT fk_bank_statement_account FOREIGN KEY (account_code) REFERENCES fin_accounts (account_code),
  CONSTRAINT bank_statement_dates CHECK (date_to >= date_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fin_bank_lines (
  bank_line_id char(36)      NOT NULL,
  statement_id char(36)      NOT NULL,
  position     int           NOT NULL DEFAULT 0,
  line_date    date          NOT NULL,
  description  varchar(255)  NOT NULL,
  reference    varchar(64)   DEFAULT NULL,
  amount       decimal(14,2) NOT NULL,   -- + money in, - money out
  entry_id     char(36)      DEFAULT NULL,   -- the draft journal entry prepared from this line
  PRIMARY KEY (bank_line_id),
  KEY statement (statement_id, position),
  CONSTRAINT fk_bank_line_statement FOREIGN KEY (statement_id) REFERENCES fin_bank_statements (statement_id) ON DELETE CASCADE,
  CONSTRAINT bank_line_not_zero CHECK (amount <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- A line in the books is matched once. One bank line can cover several (a day's card sales paid together); lines that
-- cancel each other (an entry and its reversal) are matched together with no bank line.
CREATE TABLE IF NOT EXISTS fin_bank_matches (
  journal_line_id char(36)   NOT NULL,
  statement_id    char(36)   NOT NULL,
  bank_line_id    char(36)   DEFAULT NULL,
  cancel_group    char(36)   DEFAULT NULL,   -- lines with no bank line that cancel each other
  is_auto         tinyint(1) NOT NULL DEFAULT 0,
  matched_by      char(36)   DEFAULT NULL,
  matched_at      datetime   NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (journal_line_id),
  KEY bank_line (bank_line_id),
  KEY statement (statement_id),
  CONSTRAINT fk_bank_match_statement FOREIGN KEY (statement_id) REFERENCES fin_bank_statements (statement_id) ON DELETE CASCADE,
  CONSTRAINT fk_bank_match_line FOREIGN KEY (bank_line_id) REFERENCES fin_bank_lines (bank_line_id) ON DELETE CASCADE,
  CONSTRAINT fk_bank_match_journal FOREIGN KEY (journal_line_id) REFERENCES fin_journal_lines (line_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
