-- Closes the remaining links between departments (2026-11-28):
--   HR2 training  → ADM room booking and FIN training budget; FIN supplier bills can pay a training session.
--   HR3 staffing planner settings (staff needed from CORE1 occupancy and CORE2 banquets).
-- The HR3 leave/shift checks for LOG2 drivers, CORE1 room attendants and LOG1 technicians need no tables.
-- Import after 20261128_core1_core2_log2.sql. Safe to run more than once.
SET NAMES utf8mb4;
USE hr3_employeedbhr3;

ALTER TABLE training_sessions
  ADD COLUMN IF NOT EXISTS facility_id char(36) DEFAULT NULL,             -- ADM room or hall
  ADD COLUMN IF NOT EXISTS facility_reservation_id char(36) DEFAULT NULL, -- its ADM booking
  ADD COLUMN IF NOT EXISTS department_id char(36) DEFAULT NULL,           -- department that pays (FIN budget)
  ADD COLUMN IF NOT EXISTS estimated_cost decimal(12,2) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS budget_override_reason varchar(500) DEFAULT NULL;

ALTER TABLE fin_bills ADD COLUMN IF NOT EXISTS training_session_id char(36) DEFAULT NULL;

INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('staffing_rooms_per_attendant', '14', 'Rooms one room attendant cleans in a day'),
  ('staffing_frontoffice_base',    '3',  'Front office staff every day (one per shift)'),
  ('staffing_arrivals_per_agent',  '20', 'Arrivals one extra front desk agent handles'),
  ('staffing_fnb_base',            '4',  'Restaurant staff every day without banquets'),
  ('staffing_guests_per_server',   '15', 'Banquet guests per service staff'),
  ('staffing_dept_housekeeping',   '',   'HR department of the room attendants'),
  ('staffing_dept_frontoffice',    '',   'HR department of the front desk'),
  ('staffing_dept_fnb',            '',   'HR department of restaurant and banquet staff');
