-- Help requests sent from the sign-in page by people who cannot get into their account. They have no session, so
-- these are not helpdesk_tickets (which need a requester account). Import after 20270107_helpdesk.sql.
-- Safe to import more than once.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS sign_in_help_requests (
  request_id char(36) NOT NULL,
  request_no varchar(24) NOT NULL,
  name varchar(120) NOT NULL,
  contact varchar(190) NOT NULL,
  issue varchar(24) NOT NULL,
  message text DEFAULT NULL,
  ip_address varchar(45) DEFAULT NULL,
  status varchar(12) NOT NULL DEFAULT 'Open',
  resolution_note varchar(500) DEFAULT NULL,
  resolved_by char(36) DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT current_timestamp(),
  resolved_at datetime DEFAULT NULL,
  PRIMARY KEY (request_id),
  UNIQUE KEY request_number (request_no),
  KEY request_status (status, created_at),
  CONSTRAINT fk_sign_in_help_resolver FOREIGN KEY (resolved_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
