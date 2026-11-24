-- Removes the ADM Administrative demo data. Run before 20261120_full_hr_demo_remove.sql,
-- which then removes the demo.adminofficer account with the other demo people.
USE hr3_employeedbhr3;
DELETE FROM legal_matters WHERE matter_id LIKE 'demo-%';            -- notes go with them (ON DELETE CASCADE)
DELETE FROM facility_reservations WHERE reservation_id LIKE 'demo-%' OR employee_id LIKE 'demo-emp-%';
DELETE FROM visitors WHERE visit_id LIKE 'demo-%' OR host_employee_id LIKE 'demo-emp-%';
