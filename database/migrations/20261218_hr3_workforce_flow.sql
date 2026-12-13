-- =====================================================================
-- HR3 workforce flow (docs/hr3-processes.md, "The HR3 flow"): plan → publish → clock → exceptions → cut-off → payroll.
--   attendance_exceptions   one inbox for attendance problems, compared with the schedule (replaces the old
--                           attendance_anomalies check, which is no longer written; its rows are kept)
--   attendance_corrections  the employee files a missed or wrong clock-in / clock-out, the manager approves
--   attendance.*_match      the face match (similarity %) of each clock-in and clock-out, for weak-match review
--   timesheet_cutoffs       HR closes a 15-day cut-off when its checklist is clear; its HR3 records are then final
--   schedule_publications   a department's week is a draft until the manager publishes it (staff are told then)
--   leave_blackouts         peak dates when planned leave cannot be filed (sick, maternity and similar still can)
-- Import after 20261217_hr3_security_cleanup.sql. Safe to import more than once.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS attendance_exceptions (
  exception_id    char(36)      NOT NULL,
  employee_id     char(36)      NOT NULL,
  work_date       date          NOT NULL COMMENT 'The shift date; for a pattern, the first day of the cut-off',
  type            varchar(32)   NOT NULL COMMENT 'absent, missing_clock_out, early_out, unapproved_overtime, worked_on_leave, weak_face_match, late_pattern, absence_pattern',
  severity        enum('info','action','serious') NOT NULL DEFAULT 'action',
  owner           enum('employee','manager','hr') NOT NULL DEFAULT 'manager' COMMENT 'Who acts first',
  status          enum('Open','Explained','Resolved','Dismissed') NOT NULL DEFAULT 'Open',
  summary         varchar(255)  NOT NULL,
  minutes         int(11)       DEFAULT NULL COMMENT 'Minutes involved (early, overtime, late), when there are any',
  schedule_id     char(36)      DEFAULT NULL,
  employee_note   varchar(500)  DEFAULT NULL,
  explained_at    datetime      DEFAULT NULL,
  resolution      varchar(32)   DEFAULT NULL COMMENT 'fixed (by the system), corrected, unexcused, excused, covered_by_leave, overtime_approved, not_paid, confirmed, coached, notice_to_explain, not_them, dismissed',
  resolution_note varchar(500)  DEFAULT NULL,
  resolved_by     char(36)      DEFAULT NULL COMMENT 'user_id; empty when the system closed it',
  resolved_at     datetime      DEFAULT NULL,
  created_at      datetime      NOT NULL DEFAULT current_timestamp(),
  updated_at      datetime      NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (exception_id),
  UNIQUE KEY one_per_day (employee_id, work_date, type),
  KEY open_items (status, owner, work_date),
  KEY by_date (work_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS attendance_corrections (
  correction_id   char(36)      NOT NULL,
  employee_id     char(36)      NOT NULL,
  schedule_id     char(36)      NOT NULL,
  work_date       date          NOT NULL,
  clock_in        datetime      DEFAULT NULL COMMENT 'Corrected clock-in (empty = keep the recorded one)',
  clock_out       datetime      DEFAULT NULL COMMENT 'Corrected clock-out (empty = keep the recorded one)',
  old_clock_in    datetime      DEFAULT NULL,
  old_clock_out   datetime      DEFAULT NULL,
  reason          varchar(500)  NOT NULL,
  exception_id    char(36)      DEFAULT NULL,
  status          enum('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  requested_by    char(36)      NOT NULL,
  reviewed_by     char(36)      DEFAULT NULL,
  reviewed_at     datetime      DEFAULT NULL,
  review_note     varchar(500)  DEFAULT NULL,
  created_at      datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (correction_id),
  KEY emp_date (employee_id, work_date),
  KEY status_date (status, work_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE attendance
  ADD COLUMN IF NOT EXISTS clock_in_match decimal(5,1) DEFAULT NULL COMMENT 'Face match % at clock-in (Python face service)' AFTER clock_in_image,
  ADD COLUMN IF NOT EXISTS clock_out_match decimal(5,1) DEFAULT NULL COMMENT 'Face match % at clock-out' AFTER clock_out_image;

CREATE TABLE IF NOT EXISTS timesheet_cutoffs (
  cutoff_id       char(36)      NOT NULL,
  period_start    date          NOT NULL,
  period_end      date          NOT NULL,
  status          enum('Closed','Reopened') NOT NULL DEFAULT 'Closed',
  closed_by       char(36)      DEFAULT NULL,
  closed_at       datetime      DEFAULT NULL,
  override_reason varchar(500)  DEFAULT NULL COMMENT 'Why it was closed with items still open',
  checklist       text          DEFAULT NULL COMMENT 'JSON: the checklist counts when it was closed',
  reopened_by     char(36)      DEFAULT NULL,
  reopened_at     datetime      DEFAULT NULL,
  reopen_reason   varchar(500)  DEFAULT NULL,
  PRIMARY KEY (cutoff_id),
  UNIQUE KEY period (period_start, period_end)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS schedule_publications (
  publication_id  char(36)      NOT NULL,
  department_id   char(36)      NOT NULL,
  week_start      date          NOT NULL COMMENT 'Monday',
  published_by    char(36)      DEFAULT NULL,
  published_at    datetime      NOT NULL DEFAULT current_timestamp(),
  people_notified int(11)       NOT NULL DEFAULT 0,
  PRIMARY KEY (publication_id),
  UNIQUE KEY department_week (department_id, week_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS leave_blackouts (
  blackout_id     int(11)       NOT NULL AUTO_INCREMENT,
  name            varchar(120)  NOT NULL,
  start_date      date          NOT NULL,
  end_date        date          NOT NULL,
  department_id   char(36)      DEFAULT NULL COMMENT 'Empty = every department',
  created_by      char(36)      DEFAULT NULL,
  created_at      datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (blackout_id),
  KEY dates (start_date, end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Leave that cannot be planned is still allowed on blackout dates.
ALTER TABLE leave_types
  ADD COLUMN IF NOT EXISTS ignores_blackout tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = can be filed on blackout dates (sick, maternity, bereavement...)' AFTER notice_days;
UPDATE leave_types SET ignores_blackout = 1
 WHERE leave_name IN ('Sick Leave', 'Maternity Leave', 'Paternity Leave', 'Bereavement Leave', 'Special Leave for Women') AND ignores_blackout = 0;

INSERT IGNORE INTO payroll_settings (setting_key, value, label) VALUES
  ('attendance_correction_days', 7, 'HR3: an attendance correction can be filed up to this many days after the work day'),
  ('attendance_face_review_below', 50, 'HR3: a clock-in or clock-out whose face match is below this % goes to HR for review'),
  ('attendance_late_pattern', 3, 'HR3: this many late arrivals in one cut-off is a pattern for the manager'),
  ('attendance_absence_pattern', 2, 'HR3: this many unexcused absences next to a rest day or holiday in one cut-off is a pattern for HR'),
  ('leave_max_off_percent', 30, 'HR3: warn the approver when more than this % of a department would be on leave the same day');

-- Weeks before this Monday count as published (they were made before publishing existed). The Monday two weeks
-- from the first import, so this week and next week stay visible to staff.
INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('roster_publish_from', DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL (14 - WEEKDAY(CURDATE())) DAY), '%Y-%m-%d'),
   'HR3: schedules from this Monday on are seen by staff only after the manager publishes the week');
