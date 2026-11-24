-- Demo data for the ADM Administrative department. Import after 20261120_full_hr_demo.sql and
-- database/migrations/20261121_administrative_module.sql. Remove with 20261121_administrative_demo_remove.sql
-- (run that before 20261120_full_hr_demo_remove.sql).
--   demo.adminofficer / Demo@12345   Administrative Officer (Administration department)
SET NAMES utf8mb4;
SET @pw = '$2y$10$UARLBg9r5.lUfXSY0zUJku8BIMlEOalV6/.bH7M8eXfZJ6JECU21i'; -- Demo@12345

USE hr3_employeedbhr3;
INSERT IGNORE INTO departments (department_id, code, name, description) VALUES
  ('demo-dept-admin', 'DEMO-ADM', 'Administration (Demo)', 'Facilities, records, legal and front desk');
INSERT IGNORE INTO positions (position_id, code, title, grade, default_hours_per_week, department_id) VALUES
  ('demo-pos-adminofficer', 'DEMO-ADMO', 'Administrative Officer', 'SG-2', 48, 'demo-dept-admin');

USE hr3_maindbhr3;
INSERT IGNORE INTO users (user_id, username, email, password_hash, is_active, is_verified, consent_accepted_at, created_at) VALUES
  ('demo-user-adminofficer', 'demo.adminofficer', 'adminofficer@demo.atiera.test', @pw, 1, 1, NOW(), NOW());
INSERT IGNORE INTO user_profiles (user_id, first_name, last_name, timezone, locale) VALUES
  ('demo-user-adminofficer', 'Aida', 'Admin Officer (Demo)', 'Asia/Manila', 'en');
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT 'demo-user-adminofficer', role_id FROM roles WHERE name IN ('Administrative Officer', 'Employee');

USE hr3_employeedbhr3;
INSERT IGNORE INTO employees (employee_id, employee_code, first_name, last_name, gender, personal_email, phone, hire_date,
                              department_id, position_id, contract_type_id, status, salary_currency, salary_amount, user_id)
SELECT 'demo-emp-adminofficer', 'DEMO-010', 'Aida', 'Admin Officer (Demo)', 'Female', 'adminofficer@demo.atiera.test', '09170000000', '2024-08-01',
       'demo-dept-admin', 'demo-pos-adminofficer', (SELECT contract_type_id FROM contract_types WHERE name = 'Regular' LIMIT 1), 1, 'PHP', 24000, 'demo-user-adminofficer';

-- Legal: permits and a contract near expiry, and an open case.
INSERT IGNORE INTO legal_matters (matter_id, type, title, counterparty, reference_no, department_id, start_date, end_date, amount, next_action, next_action_date, owner_name, created_by) VALUES
  ('demo-legal-bp', 'Permit', 'Business permit (Demo)', 'City Business Permits Office', 'BP-2026-0412', NULL, DATE_SUB(CURDATE(), INTERVAL 11 MONTH), DATE_ADD(CURDATE(), INTERVAL 20 DAY), NULL, 'File renewal', DATE_ADD(CURDATE(), INTERVAL 10 DAY), 'Aida Admin Officer (Demo)', 'demo-user-adminofficer'),
  ('demo-legal-sp', 'Permit', 'Sanitary permit, kitchen (Demo)', 'City Health Office', 'SP-2026-0088', 'demo-dept-kitchen', DATE_SUB(CURDATE(), INTERVAL 6 MONTH), DATE_ADD(CURDATE(), INTERVAL 6 MONTH), NULL, NULL, NULL, 'Aida Admin Officer (Demo)', 'demo-user-adminofficer'),
  ('demo-legal-linen', 'Contract', 'Linen laundry service (Demo)', 'Clean Linen Supply Co.', 'CT-2025-031', 'demo-dept-kitchen', DATE_SUB(CURDATE(), INTERVAL 12 MONTH), DATE_SUB(CURDATE(), INTERVAL 3 DAY), 180000, 'Renew or replace supplier', CURDATE(), 'Aida Admin Officer (Demo)', 'demo-user-adminofficer'),
  ('demo-legal-case', 'Case', 'Unpaid overtime complaint (Demo)', 'Former employee (sample)', 'DOLE-SENA-2026-117', 'demo-dept-hr', DATE_SUB(CURDATE(), INTERVAL 15 DAY), DATE_ADD(CURDATE(), INTERVAL 25 DAY), NULL, 'SEnA conference', DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'Aida Admin Officer (Demo)', 'demo-user-adminofficer');
INSERT IGNORE INTO legal_notes (note_id, matter_id, note, created_by_name) VALUES
  ('demo-legal-note-1', 'demo-legal-case', 'Request for assistance received from DOLE. Payroll records for the period gathered.', 'Aida Admin Officer (Demo)');

-- A booking waiting for approval and a visitor expected tomorrow.
INSERT IGNORE INTO facility_reservations (reservation_id, facility_id, employee_id, purpose, start_at, end_at, attendees, status, requested_by)
SELECT 'demo-resv-1', facility_id, 'demo-emp-trainer', 'Food Safety Basics classroom session (Demo)',
       CONCAT(DATE_ADD(CURDATE(), INTERVAL 3 DAY), ' 09:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 3 DAY), ' 12:00:00'), 18, 'Pending', 'demo-user-trainer'
  FROM facilities WHERE name = 'Training Room';
INSERT IGNORE INTO visitors (visit_id, visitor_name, company, purpose, host_employee_id, host_name, expected_at, registered_by) VALUES
  ('demo-visit-1', 'Jose Supplier (Demo)', 'Fresh Produce Trading', 'Supplier meeting: vegetable delivery schedule', 'demo-emp-manager', 'Marco Manager (Demo)',
   CONCAT(DATE_ADD(CURDATE(), INTERVAL 1 DAY), ' 10:00:00'), 'demo-user-manager');
