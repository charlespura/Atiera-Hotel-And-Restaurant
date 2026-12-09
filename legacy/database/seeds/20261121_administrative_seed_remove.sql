-- Removes the ADM Administrative sample data. Run before 20261120_full_hr_seed_remove.sql,
-- which then removes the demo.adminofficer account with the other seeded people.
DELETE FROM legal_matters WHERE matter_id LIKE 'legal-%';            -- notes go with them (ON DELETE CASCADE)
DELETE FROM facility_reservations WHERE reservation_id LIKE 'resv-%' OR employee_id LIKE 'emp-%';
DELETE FROM visitors WHERE visit_id LIKE 'visit-%' OR host_employee_id LIKE 'emp-%';
