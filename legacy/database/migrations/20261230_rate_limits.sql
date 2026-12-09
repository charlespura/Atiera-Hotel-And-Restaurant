-- Attempt counts per IP address for the public forms (app/Support/rate_limit.php): guest and applicant sign-in,
-- forgot password, bookings, QR orders, the kiosk, document checks and face clock-in.
-- The old limits lived only in the visitor's session, so a script could start a new session for every try.
-- Rows older than a day are removed by the helper itself. Safe to run twice.
CREATE TABLE IF NOT EXISTS rate_limits (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  bucket varchar(64) NOT NULL,
  ip_address varchar(45) NOT NULL,
  hit_at datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  KEY rate_limits_lookup (bucket, ip_address, hit_at),
  KEY rate_limits_age (hit_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
