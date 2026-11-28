-- Optional, email-verified guest accounts for the public booking website.
-- Safe to run more than once; install after 20261129_booking_site.sql.
SET NAMES utf8mb4;
USE hr3_employeedbhr3;

CREATE TABLE IF NOT EXISTS booking_customers (
  customer_id char(36) NOT NULL,
  email varchar(128) NOT NULL,
  password_hash varchar(255) NOT NULL,
  first_name varchar(80) NOT NULL,
  last_name varchar(80) NOT NULL,
  phone varchar(40) DEFAULT NULL,
  consent_accepted_at datetime NOT NULL,
  email_verified_at datetime DEFAULT NULL,
  verify_token_hash char(64) DEFAULT NULL,
  verify_expires_at datetime DEFAULT NULL,
  reset_token_hash char(64) DEFAULT NULL,
  reset_expires_at datetime DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT current_timestamp(),
  updated_at datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (customer_id),
  UNIQUE KEY booking_customer_email (email),
  UNIQUE KEY booking_customer_verify_token (verify_token_hash),
  UNIQUE KEY booking_customer_reset_token (reset_token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
