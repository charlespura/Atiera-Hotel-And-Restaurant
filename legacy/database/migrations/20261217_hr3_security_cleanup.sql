-- =====================================================================
-- HR3 security and clean-up (docs/hr3-processes.md, "Security and clean-up").
--   Kiosk devices   clock-in works only on registered kiosks once one is registered (app/Support/kiosk.php);
--                   optional office network (erp_settings attendance_office_ips).
--   employee_id     attendance and timesheets now also keep the employee, so their history stays with the
--                   person when a user account is replaced (they were linked by user account only).
--   Removed         the Face++ kiosk, the timesheet cloud sync and the Discord bot commands (not used).
-- Import after 20261216_hr3_process_fixes.sql. Safe to import more than once.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS kiosk_devices (
  device_id          char(36)     NOT NULL,
  name               varchar(100) NOT NULL,
  token_hash         char(64)     NOT NULL COMMENT 'SHA-256 of the cookie secret; the secret itself is never stored',
  office_location_id int(11)      DEFAULT NULL COMMENT 'Only at this office (empty = any office)',
  created_by         char(36)     DEFAULT NULL,
  created_at         datetime     NOT NULL DEFAULT current_timestamp(),
  last_used_at       datetime     DEFAULT NULL,
  last_ip            varchar(45)  DEFAULT NULL,
  revoked_at         datetime     DEFAULT NULL,
  PRIMARY KEY (device_id),
  UNIQUE KEY token_hash (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO payroll_settings (setting_key, value, label) VALUES
  ('attendance_kiosk_only', 1, 'HR3: once a kiosk is registered, clock-in works only on registered kiosks (1 = yes, 0 = any device at the office)');
INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('attendance_office_ips', '', 'Clock-in only from these IP addresses or CIDR ranges (empty = any network)');

-- ---- employee_id on attendance and timesheets ----
ALTER TABLE attendance
  ADD COLUMN IF NOT EXISTS employee_id char(36) DEFAULT NULL AFTER user_id,
  ADD KEY IF NOT EXISTS attendance_employee (employee_id);
ALTER TABLE timesheet
  ADD COLUMN IF NOT EXISTS employee_id char(36) DEFAULT NULL AFTER user_id,
  ADD KEY IF NOT EXISTS timesheet_employee (employee_id, period_start);

-- The schedule names the employee; the account is the fallback for rows without a schedule.
UPDATE attendance a JOIN employee_schedules es ON es.schedule_id = a.schedule_id
   SET a.employee_id = es.employee_id WHERE a.employee_id IS NULL;
UPDATE attendance a JOIN employees e ON e.user_id = a.user_id
   SET a.employee_id = e.employee_id WHERE a.employee_id IS NULL;
UPDATE timesheet t JOIN employee_schedules es ON es.schedule_id = t.schedule_id
   SET t.employee_id = es.employee_id WHERE t.employee_id IS NULL;
UPDATE timesheet t JOIN employees e ON e.user_id = t.user_id
   SET t.employee_id = e.employee_id WHERE t.employee_id IS NULL;
