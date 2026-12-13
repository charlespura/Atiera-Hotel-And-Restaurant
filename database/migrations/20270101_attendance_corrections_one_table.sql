-- =====================================================================
-- Attendance corrections in one table (docs/hr3-processes.md, "Attendance corrections")
--   attendance_corrections.source       Employee (filed by the employee, waits for approval) or HR entry (entered by
--                                       an approver for someone else, approved at once)
--   attendance_corrections.reason_type  the reason chosen in the form: forgot, kiosk_down, field_work, wrong_time, other
-- requested_by stays for older integrations; filed_by records who created each correction. The table already holds
-- the old and new times and approver. rejected_note stores rejection history explicitly.
-- Time & Attendance → Log no longer has its own manual form: HR uses Corrections → File for an employee.
-- Import after 20261218_hr3_workforce_flow.sql. Safe to import more than once.
-- =====================================================================
SET NAMES utf8mb4;

ALTER TABLE attendance_corrections
  ADD COLUMN IF NOT EXISTS source enum('Employee','HR entry') NOT NULL DEFAULT 'Employee'
      COMMENT 'Employee = filed by the employee; HR entry = entered by an approver for them, approved at once' AFTER exception_id,
  ADD COLUMN IF NOT EXISTS reason_type varchar(32) NOT NULL DEFAULT 'other'
      COMMENT 'forgot, kiosk_down, field_work, wrong_time, other (empty on rows filed before 2027-01)' AFTER reason;

ALTER TABLE attendance_corrections
  ADD COLUMN IF NOT EXISTS filed_by char(36) DEFAULT NULL COMMENT 'User who created the correction' AFTER requested_by,
  ADD COLUMN IF NOT EXISTS rejected_note varchar(500) DEFAULT NULL COMMENT 'Why the correction was rejected' AFTER review_note;

UPDATE attendance_corrections SET filed_by = requested_by WHERE filed_by IS NULL;
UPDATE attendance_corrections SET reason_type = 'other' WHERE reason_type IS NULL OR reason_type = '';
UPDATE attendance_corrections SET rejected_note = review_note WHERE status = 'Rejected' AND rejected_note IS NULL AND review_note IS NOT NULL;

ALTER TABLE attendance_corrections
  MODIFY COLUMN reason_type varchar(32) NOT NULL DEFAULT 'other',
  ADD INDEX IF NOT EXISTS source_filed (source, filed_by, created_at);

