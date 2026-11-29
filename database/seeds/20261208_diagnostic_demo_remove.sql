-- Removes the HR4 Diagnostic Scheduling demo data: the sample requests and every request filed by or for a demo
-- account while testing (their history goes with them). Run it before 20261120_full_hr_demo_remove.sql, which
-- removes the demo people. Clinics, packages and settings stay (they are setup, not demo data).
-- Uploaded routing slips and generated referral slips of those requests stay in storage/private/hr/diagnostics/.
SET NAMES utf8mb4;
USE hr3_employeedbhr3;

DELETE FROM diag_requests WHERE request_id LIKE 'demo-diag-%' OR employee_id LIKE 'demo-emp-%' OR created_by LIKE 'demo-user-%';

USE hr3_maindbhr3;
DELETE FROM notifications WHERE source_table = 'diag_requests' AND (source_id LIKE 'demo-diag-%' OR recipient_id LIKE 'demo-user-%');
