-- =====================================================================
-- HR3 process fixes (docs/hr3-processes.md). The rules live in app/Support/hr3_time.php (clock, timesheets,
-- absences, schedules), app/Support/hr3_leave.php (leave) and app/Support/hr3_claims.php (claims).
--   Shifts      A 07:00-15:00, B 15:00-23:00, C 23:00-07:00: one 24-hour rotation of 8-hour shifts with a
--               paid 20-minute meal break (shortened meal in a hotel that runs non-stop). New D (office day,
--               08:00-17:00, one unpaid lunch hour) for the old schedules that had no shift at all.
--   Rest days   a schedule row with status 'rest_day' and no shift. A shift on a rest day (or a 7th day in a
--               row) is rest-day work and earns the rest-day premium in payroll.
--   Timesheets  computed from the shift and the clock times; approved timesheets are never recalculated.
--   Leave       counts only work days (maternity and special leave for women count calendar days), one balance
--               per employee, leave type and YEAR, carry-over, SIL cash conversion, per-event leave types.
--   Absences    days (half-day absences), the covering leave, the payroll that deducted them.
--   Holidays    each type has a pay rule; Maundy Thursday, Good Friday and the two Eids are regular holidays.
--   Claims      Draft -> Submitted -> Endorsed (department manager) -> Approved (Finance / Admin) -> Paid (FIN).
--   Shift requests  swap with a co-worker (who accepts first), change of rest day, extra shift. Half day is
--               filed as half-day leave.
-- Import after 20261215_live_office_presence.sql. Safe to import more than once.
-- =====================================================================
SET NAMES utf8mb4;

-- ---- Settings (Payroll -> Contributions and settings) ----
INSERT IGNORE INTO payroll_settings (setting_key, value, label) VALUES
  ('attendance_early_minutes',         30,   'HR3: minutes before the shift a clock-in is accepted (paid time starts at the shift start)'),
  ('attendance_grace_minutes',         5,    'HR3: grace minutes; a clock-in later than this is late, counted from the shift start'),
  ('attendance_clock_out_hours',       6,    'HR3: hours after the shift end a clock-out is still accepted'),
  ('overtime_min_minutes',             30,   'HR3: minutes after the shift end before the time counts as overtime'),
  ('min_rest_hours',                   8,    'HR3: least hours of rest between two shifts of the same person'),
  ('default_rest_day',                 7,    'HR3: weekly rest day for dates with no schedule yet (1 = Monday ... 7 = Sunday, 0 = none)'),
  ('leave_backdate_days',              30,   'HR3: most days back a leave can be filed (sick leave after returning)'),
  ('claim_filing_days',                60,   'HR3: most days after the expense a claim can be filed'),
  ('absence_deduction',                1,    'Deduct unexcused absences in payroll (1 = yes, 0 = no)'),
  ('rest_day_premium',                 0.30, 'Extra pay for work on a rest day (+30%)'),
  ('special_holiday_rest_day_premium', 0.50, 'Extra pay for work on a special holiday that is also a rest day (+50%)'),
  ('regular_holiday_rest_day_premium', 1.60, 'Extra pay for work on a regular holiday that is also a rest day (+160%, 260% in all)');

-- ---- Shifts and schedules ----
ALTER TABLE shifts
  ADD COLUMN IF NOT EXISTS is_active tinyint(1) NOT NULL DEFAULT 1 AFTER is_overnight;

UPDATE shifts SET start_time = '07:00:00' WHERE shift_code = 'A' AND start_time = '08:00:00' AND end_time = '15:00:00';
UPDATE shifts SET break_minutes = 20 WHERE shift_code = 'C' AND start_time = '23:00:00' AND break_minutes = 60;
INSERT INTO shifts (shift_id, shift_code, name, start_time, end_time, break_minutes, is_overnight)
SELECT UUID(), 'D', 'OFFICE DAY', '08:00:00', '17:00:00', 60, 0 FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM shifts WHERE shift_code = 'D');

ALTER TABLE employee_schedules
  ADD COLUMN IF NOT EXISTS rest_day_work tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = a shift on a rest day (rest-day premium)' AFTER status,
  ADD COLUMN IF NOT EXISTS assigned_by char(36) DEFAULT NULL AFTER rest_day_work;

-- Old worked days with no shift (clock-in in the morning, clock-out about 17:00): the office day shift.
UPDATE employee_schedules es
  JOIN attendance a ON a.schedule_id = es.schedule_id
   SET es.shift_id = (SELECT shift_id FROM shifts WHERE shift_code = 'D' LIMIT 1)
 WHERE es.shift_id IS NULL AND HOUR(a.clock_in) BETWEEN 6 AND 10;
-- 'completed' was only in old sample data; a worked day is a scheduled day with attendance.
UPDATE employee_schedules SET status = 'scheduled' WHERE status = 'completed';
-- A day without a shift is a day off; half day is now half-day leave.
UPDATE employee_schedules SET status = 'rest_day' WHERE shift_id IS NULL AND status IN ('scheduled', 'half_day');
UPDATE employee_schedules SET status = 'scheduled' WHERE status = 'half_day';

-- ---- Shift requests ----
ALTER TABLE employee_shift_requests
  ADD COLUMN IF NOT EXISTS other_date date DEFAULT NULL COMMENT 'Change of rest day: the day worked instead' AFTER request_date,
  ADD COLUMN IF NOT EXISTS swap_employee_id char(36) DEFAULT NULL COMMENT 'Swap: the co-worker' AFTER shift_id,
  ADD COLUMN IF NOT EXISTS peer_status enum('Pending','Accepted','Declined') DEFAULT NULL AFTER swap_employee_id,
  ADD COLUMN IF NOT EXISTS peer_at datetime DEFAULT NULL AFTER peer_status,
  ADD COLUMN IF NOT EXISTS filed_by char(36) DEFAULT NULL AFTER notes,
  ADD COLUMN IF NOT EXISTS review_note varchar(500) DEFAULT NULL AFTER approved_at;

UPDATE request_types SET is_active = 0, description = 'Half day: file a half-day leave instead' WHERE type_name = 'half day';
UPDATE request_types SET description = 'Change of rest day: be off on one day and work another day of the same week' WHERE type_name = 'day_off';
UPDATE request_types SET description = 'Swap shifts with a co-worker on the same day (the co-worker accepts first)' WHERE type_name = 'swap';
UPDATE request_types SET description = 'Work an extra shift (on a rest day it earns the rest-day premium)' WHERE type_name = 'extra_shift';

-- ---- Timesheets ----
ALTER TABLE timesheet
  ADD COLUMN IF NOT EXISTS leave_request_id int(11) DEFAULT NULL COMMENT 'A leave day (no attendance)' AFTER schedule_id,
  ADD COLUMN IF NOT EXISTS rest_day_work tinyint(1) NOT NULL DEFAULT 0 AFTER break_violation,
  ADD COLUMN IF NOT EXISTS calc_version smallint NOT NULL DEFAULT 0 COMMENT 'Rules version that computed the hours' AFTER rest_day_work,
  ADD COLUMN IF NOT EXISTS reviewed_by char(36) DEFAULT NULL AFTER status,
  ADD COLUMN IF NOT EXISTS reviewed_at datetime DEFAULT NULL AFTER reviewed_by;

-- ---- Leave ----
ALTER TABLE leave_types
  ADD COLUMN IF NOT EXISTS balance_rule enum('yearly','per_event','none') NOT NULL DEFAULT 'yearly'
    COMMENT 'yearly = balance per year; per_event = each request up to max_days_per_year; none = no balance' AFTER is_paid,
  ADD COLUMN IF NOT EXISTS count_rule enum('work_days','calendar_days') NOT NULL DEFAULT 'work_days' AFTER balance_rule,
  ADD COLUMN IF NOT EXISTS min_service_months int(11) NOT NULL DEFAULT 0 AFTER count_rule,
  ADD COLUMN IF NOT EXISTS max_events int(11) DEFAULT NULL COMMENT 'per_event: most approved requests per employee (paternity: 4)' AFTER min_service_months,
  ADD COLUMN IF NOT EXISTS carry_over_max decimal(5,2) NOT NULL DEFAULT 0 AFTER max_events,
  ADD COLUMN IF NOT EXISTS convertible tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Unused days paid in cash at year end (SIL)' AFTER carry_over_max,
  ADD COLUMN IF NOT EXISTS attachment_after_days decimal(5,2) DEFAULT NULL COMMENT 'More days than this need an attachment' AFTER convertible,
  ADD COLUMN IF NOT EXISTS notice_days int(11) NOT NULL DEFAULT 0 COMMENT 'File at least this many days ahead (warning)' AFTER attachment_after_days;

UPDATE leave_types SET balance_rule = 'yearly', count_rule = 'work_days', carry_over_max = 5, attachment_after_days = 2 WHERE leave_name = 'Sick Leave';
UPDATE leave_types SET balance_rule = 'yearly', count_rule = 'work_days', carry_over_max = 5, notice_days = 3 WHERE leave_name = 'Vacation Leave';
UPDATE leave_types SET balance_rule = 'per_event', count_rule = 'calendar_days', attachment_after_days = 0 WHERE leave_name = 'Maternity Leave';
UPDATE leave_types SET balance_rule = 'per_event', count_rule = 'work_days', max_events = 4, attachment_after_days = 0 WHERE leave_name = 'Paternity Leave';
UPDATE leave_types SET balance_rule = 'per_event', count_rule = 'calendar_days', attachment_after_days = 0 WHERE leave_name = 'Special Leave for Women';
UPDATE leave_types SET balance_rule = 'yearly', count_rule = 'work_days', min_service_months = 6 WHERE leave_name = 'Solo Parent Leave';
UPDATE leave_types SET balance_rule = 'yearly', count_rule = 'work_days', min_service_months = 12, convertible = 1 WHERE leave_name = 'Service Incentive Leave';
UPDATE leave_types SET balance_rule = 'yearly', count_rule = 'work_days' WHERE leave_name = 'Bereavement Leave';
UPDATE leave_types SET balance_rule = 'none', count_rule = 'work_days', max_days_per_year = 0 WHERE leave_name = 'Leave Without Pay';

ALTER TABLE leave_requests
  ADD COLUMN IF NOT EXISTS balance_year smallint DEFAULT NULL COMMENT 'Year of the balance the days come from' AFTER total_days,
  ADD COLUMN IF NOT EXISTS counted_dates text DEFAULT NULL COMMENT 'JSON list of the dates that count' AFTER balance_year,
  ADD COLUMN IF NOT EXISTS filed_by char(36) DEFAULT NULL AFTER attachment,
  ADD COLUMN IF NOT EXISTS review_note varchar(500) DEFAULT NULL AFTER approved_date,
  ADD COLUMN IF NOT EXISTS cancelled_by char(36) DEFAULT NULL AFTER review_note,
  ADD COLUMN IF NOT EXISTS cancelled_at datetime DEFAULT NULL AFTER cancelled_by,
  ADD COLUMN IF NOT EXISTS cancel_reason varchar(500) DEFAULT NULL AFTER cancelled_at;
UPDATE leave_requests SET balance_year = YEAR(start_date) WHERE balance_year IS NULL;

ALTER TABLE employee_leave_balance
  ADD COLUMN IF NOT EXISTS year smallint DEFAULT NULL AFTER leave_type_id,
  ADD COLUMN IF NOT EXISTS carried_over decimal(5,2) NOT NULL DEFAULT 0 COMMENT 'Days brought from last year (already in total_days)' AFTER used_days,
  ADD COLUMN IF NOT EXISTS converted_days decimal(5,2) NOT NULL DEFAULT 0 COMMENT 'Unused days paid in cash at year end' AFTER carried_over,
  ADD COLUMN IF NOT EXISTS converted_period_id char(36) DEFAULT NULL COMMENT 'The payroll that paid the converted days' AFTER converted_days,
  ADD COLUMN IF NOT EXISTS closed_at datetime DEFAULT NULL COMMENT 'Year closed: no more changes' AFTER converted_period_id;
UPDATE employee_leave_balance SET year = YEAR(CURDATE()) WHERE year IS NULL;
-- A row added without a year (older code, seeds) belongs to the current year.
ALTER TABLE employee_leave_balance MODIFY year smallint NOT NULL DEFAULT (YEAR(CURDATE()));
ALTER TABLE employee_leave_balance ADD UNIQUE KEY IF NOT EXISTS uniq_balance_year (employee_id, leave_type_id, year);

-- ---- Absences ----
ALTER TABLE absences
  ADD COLUMN IF NOT EXISTS days decimal(3,2) NOT NULL DEFAULT 1.00 COMMENT '0.5 = the half not covered by a half-day leave' AFTER absence_type,
  ADD COLUMN IF NOT EXISTS leave_request_id int(11) DEFAULT NULL AFTER days,
  ADD COLUMN IF NOT EXISTS reviewed_by char(36) DEFAULT NULL AFTER status,
  ADD COLUMN IF NOT EXISTS reviewed_at datetime DEFAULT NULL AFTER reviewed_by,
  ADD COLUMN IF NOT EXISTS payroll_period_id char(36) DEFAULT NULL COMMENT 'The payroll that deducted it' AFTER deducted_amount;

-- ---- Holidays ----
ALTER TABLE holiday_types
  ADD COLUMN IF NOT EXISTS pay_rule enum('regular','special','none') NOT NULL DEFAULT 'none'
    COMMENT 'regular = +100% when worked; special = +30% when worked; none = a normal working day for pay' AFTER is_paid;
-- A new install has no holiday types, so no holiday could be added or paid. Add the standard ones (a type that
-- already exists is kept: type_name is unique). The UPDATEs below then set the pay rules.
INSERT IGNORE INTO holiday_types (holiday_type_id, type_name, description, color_code, is_paid, pay_rule) VALUES
  (UUID(), 'Regular Holiday', 'Regular nationwide holidays', '#ef4444', 1, 'regular'),
  (UUID(), 'Special Non-Working Holiday', 'Special non-working days', '#f59e0b', 1, 'special'),
  (UUID(), 'Special Working Holiday', 'Special working holidays', '#10b981', 0, 'none'),
  (UUID(), 'Company Holiday', 'Company-specific holidays', '#3b82f6', 1, 'none'),
  (UUID(), 'Religious Holiday', 'Religious observance that is not a national holiday (no premium).', '#8b5cf6', 1, 'none');
UPDATE holiday_types SET pay_rule = 'regular' WHERE type_name = 'Regular Holiday';
UPDATE holiday_types SET pay_rule = 'special' WHERE type_name = 'Special Non-Working Holiday';
UPDATE holiday_types SET pay_rule = 'none', description = 'Religious observance that is not a national holiday (no premium). Eid''l Fitr, Eid''l Adha, Maundy Thursday and Good Friday are Regular Holidays.'
 WHERE type_name = 'Religious Holiday';
-- RA 9177 / RA 9849 and the yearly proclamations: these four are regular holidays.
UPDATE holidays h
  JOIN holiday_types old ON old.holiday_type_id = h.holiday_type_id AND old.type_name = 'Religious Holiday'
   SET h.holiday_type_id = (SELECT holiday_type_id FROM holiday_types WHERE type_name = 'Regular Holiday' LIMIT 1)
 WHERE h.holiday_name IN ('Maundy Thursday', 'Good Friday', 'Eid''l Fitr', 'Eid''l Adha');
-- Holidays whose date changes every year cannot be copied: they are entered from each year's proclamation.
UPDATE holidays SET is_recurring_yearly = 0
 WHERE holiday_name IN ('National Heroes Day', 'Chinese New Year', 'Maundy Thursday', 'Good Friday', 'Black Saturday', 'Eid''l Fitr', 'Eid''l Adha');

-- ---- Claims ----
ALTER TABLE claims
  MODIFY status enum('Initiated','Submitted','Endorsed','Approved','Rejected','Paid','Cancelled') DEFAULT 'Initiated';
ALTER TABLE claims
  ADD COLUMN IF NOT EXISTS submitted_at datetime DEFAULT NULL AFTER total_amount,
  ADD COLUMN IF NOT EXISTS endorsed_by char(36) DEFAULT NULL COMMENT 'Department manager' AFTER submitted_at,
  ADD COLUMN IF NOT EXISTS endorsed_at datetime DEFAULT NULL AFTER endorsed_by,
  ADD COLUMN IF NOT EXISTS approved_by char(36) DEFAULT NULL COMMENT 'Finance or Admin' AFTER endorsed_at,
  ADD COLUMN IF NOT EXISTS approved_at datetime DEFAULT NULL AFTER approved_by,
  ADD COLUMN IF NOT EXISTS return_note varchar(500) DEFAULT NULL COMMENT 'Sent back to the employee for changes' AFTER approved_at;

ALTER TABLE claim_expense_types
  ADD COLUMN IF NOT EXISTS max_amount decimal(12,2) DEFAULT NULL COMMENT 'Most per expense line (empty = no limit)' AFTER description,
  ADD COLUMN IF NOT EXISTS receipt_required tinyint(1) NOT NULL DEFAULT 1 AFTER max_amount;

-- ---- Payslips ----
ALTER TABLE payslips
  ADD COLUMN IF NOT EXISTS absent_days decimal(5,2) NOT NULL DEFAULT 0 AFTER unpaid_leave_days,
  ADD COLUMN IF NOT EXISTS rest_day_hours decimal(6,2) NOT NULL DEFAULT 0 AFTER holiday_hours,
  ADD COLUMN IF NOT EXISTS rest_day_pay decimal(12,2) NOT NULL DEFAULT 0 AFTER holiday_pay,
  ADD COLUMN IF NOT EXISTS leave_conversion_days decimal(5,2) NOT NULL DEFAULT 0 AFTER rest_day_pay,
  ADD COLUMN IF NOT EXISTS leave_conversion_pay decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'Unused SIL paid in cash (de minimis, not taxed)' AFTER leave_conversion_days,
  ADD COLUMN IF NOT EXISTS absence_deduction decimal(12,2) NOT NULL DEFAULT 0 AFTER unpaid_leave_deduction;
