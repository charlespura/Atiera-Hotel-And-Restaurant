-- =====================================================================
-- HR3 columns that the code uses but that were missing from the schema snapshot (database/schema/atiera_db.sql)
-- and from every migration, so a fresh install (or Docker) did not have them. They were added to the working
-- database by hand before migrations were kept. Without them a fresh install cannot sign in (failed tries,
-- trusted devices, email codes), and 20261207_login_security.sql stops with "Unknown column
-- 'login_verification_expires_at'".
--
-- Definitions taken from the working database (atiera_db) on 2026-11-29. The companion file
-- 20261124_hr3_core_tables.sql adds the missing tables the same way.
-- ADD COLUMN IF NOT EXISTS: an existing column is never changed, so this does nothing on a database that already
-- has them. Safe to import more than once.
-- =====================================================================
SET NAMES utf8mb4;

-- Sign-in: failed tries, the old device token (cleared by 20261207_login_security.sql), email sign-in codes,
-- email verification and the fullscreen preference. 20261207_login_security.sql then adds two_factor_last_step
-- after two_factor_secret and login_verification_attempts after login_verification_expires_at.
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS failed_login_attempts int(11) NOT NULL DEFAULT 0
    COMMENT 'Number of consecutive failed login attempts' AFTER two_factor_secret,
  ADD COLUMN IF NOT EXISTS last_failed_login datetime DEFAULT NULL
    COMMENT 'Timestamp of last failed login' AFTER failed_login_attempts,
  ADD COLUMN IF NOT EXISTS device_token varchar(255) DEFAULT NULL AFTER last_failed_login,
  ADD COLUMN IF NOT EXISTS device_expires_at datetime DEFAULT NULL AFTER device_token,
  ADD COLUMN IF NOT EXISTS login_verification_code varchar(255) DEFAULT NULL AFTER device_expires_at,
  ADD COLUMN IF NOT EXISTS login_verification_expires_at datetime DEFAULT NULL AFTER login_verification_code,
  ADD COLUMN IF NOT EXISTS verification_token varchar(255) DEFAULT NULL AFTER login_verification_expires_at,
  ADD COLUMN IF NOT EXISTS verification_expires datetime DEFAULT NULL AFTER verification_token,
  ADD COLUMN IF NOT EXISTS fullscreen_mode tinyint(1) NOT NULL DEFAULT 0
    COMMENT '0 = Normal mode, 1 = Auto fullscreen mode' AFTER verification_expires;

-- Attendance anomaly checker: how unusual the day was.
ALTER TABLE attendance_anomalies
  ADD COLUMN IF NOT EXISTS anomaly_score int(11) NOT NULL DEFAULT 0 AFTER work_date;

-- Leave: the supporting file of a request, and whether a leave type is paid.
ALTER TABLE leave_requests
  ADD COLUMN IF NOT EXISTS attachment varchar(255) DEFAULT NULL AFTER reason;

ALTER TABLE leave_types
  ADD COLUMN IF NOT EXISTS is_paid tinyint(1) NOT NULL DEFAULT 1 AFTER gender;

-- Timesheet sync between the online and the local copy.
ALTER TABLE timesheet
  ADD COLUMN IF NOT EXISTS sync_status varchar(255) DEFAULT NULL AFTER updated_at;

-- Discord user IDs are kept as text (the snapshot had a number column). The same definition again changes nothing.
ALTER TABLE employee_discord
  MODIFY COLUMN discord_id varchar(30) NOT NULL;
