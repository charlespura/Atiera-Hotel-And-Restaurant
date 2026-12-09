-- Removes the HR4 Diagnostic Scheduling sample data: the sample requests and every request filed by or for a seeded
-- account while testing (their history goes with them). Run it before 20261120_full_hr_seed_remove.sql, which
-- removes the seeded people. Clinics, packages and settings stay (they are setup, not sample data).
-- Uploaded routing slips and generated referral slips of those requests stay in storage/private/hr/diagnostics/.
SET NAMES utf8mb4;

DELETE FROM diag_requests WHERE request_id LIKE 'diag-%' OR employee_id LIKE 'emp-%' OR created_by LIKE 'user-%';

DELETE FROM notifications WHERE source_table = 'diag_requests' AND (source_id LIKE 'diag-%' OR recipient_id LIKE 'user-%');
