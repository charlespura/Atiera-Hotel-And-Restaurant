-- Sample data for HR4 Diagnostic Scheduling. Import after the HR seed (20261120_full_hr_seed.sql), the CORE/LOG2
-- seed and database/migrations/20261208_diagnostic_scheduling.sql. Remove with 20261208_diagnostic_seed_remove.sql
-- (run it before the other seed removal scripts). Safe to run more than once.
--
-- Password for each listed account: Demo@12345
--   demo.employee  Ella, Kitchen Steward: files a new check-up (Package C)
--   demo.admin     Hana, HR Manager: approves, endorses, bills; she is also the referral slip signatory,
--                  so her own request is signed by the alternate signatory (General Manager)
-- Sample requests cover every status, so the list, the request page and Reports & billing have data.
-- Dates are relative to the day you import it.
SET NAMES utf8mb4;

-- The referral slip prints the patient's age, so the seeded people need a date of birth (only where none is set).
UPDATE employees SET dob = CASE employee_id
    WHEN 'emp-admin' THEN '1984-03-14'        WHEN 'emp-accountant' THEN '1991-07-02'
    WHEN 'emp-adminofficer' THEN '1989-11-23' WHEN 'emp-attendant' THEN '1998-05-09'
    WHEN 'emp-banquet' THEN '1994-01-30'      WHEN 'emp-cook' THEN '1996-09-17'
    WHEN 'emp-dispatcher' THEN '1987-04-05'   WHEN 'emp-driver' THEN '1982-12-11'
    WHEN 'emp-employee' THEN '1999-08-21'     WHEN 'emp-finance' THEN '1993-02-27'
    WHEN 'emp-finmanager' THEN '1979-06-18'   WHEN 'emp-frontdesk' THEN '1997-10-03'
    WHEN 'emp-housekeeping' THEN '1986-08-29' WHEN 'emp-hr3admin' THEN '1990-03-08'
    WHEN 'emp-interviewer' THEN '1995-12-01'  WHEN 'emp-inventory' THEN '1988-07-15'
    WHEN 'emp-manager' THEN '1985-05-26'      WHEN 'emp-payroll' THEN '1992-11-04'
    WHEN 'emp-procurement' THEN '1990-09-12'  WHEN 'emp-recruiter' THEN '1994-04-19'
    WHEN 'emp-restaurant' THEN '1987-02-13'   WHEN 'emp-server' THEN '2000-06-25'
    WHEN 'emp-trainer' THEN '1983-10-30'      ELSE dob END
 WHERE employee_id LIKE 'emp-%' AND dob IS NULL;

-- Sample requests: [id, employee, clinic, package, schedule date, status, ...]. Snapshot fields come from the profile.
INSERT IGNORE INTO diag_requests (request_id, employee_id, department_id, branch_id, schedule_date, patient_name, age, gender, position_title, cost_center,
                                  mobile, email, package_id, status, latest_note, proposed_date, referral_sent_to, signatory_name, approved_by, approved_at,
                                  endorsed_by, endorsed_at, actual_checkup_date, completed_at, soa_ref, soa_date, soa_amount, soa_due_date, billed_by, billed_at,
                                  created_by, created_at)
SELECT s.request_id, e.employee_id, e.department_id, b.branch_id, s.schedule_date,
       CONCAT(e.last_name, ', ', e.first_name), TIMESTAMPDIFF(YEAR, e.dob, CURDATE()), e.gender, p.title, d.name,
       e.phone, u.email, IF(s.status = 'For Approval' OR s.status = 'Returned', NULL, pk.package_id), s.status, s.note, s.proposed_date,
       IF(s.status IN ('For Approval', 'Returned'), NULL, b.email), IF(s.status IN ('For Approval', 'Returned'), NULL, 'Hana Admin'),
       IF(s.status IN ('For Approval', 'Returned'), NULL, 'user-admin'), IF(s.status IN ('For Approval', 'Returned'), NULL, s.created_at + INTERVAL 1 DAY),
       IF(s.status IN ('Confirmed / Endorsed', 'Completed', 'Billed / Closed'), 'user-admin', NULL),
       IF(s.status IN ('Confirmed / Endorsed', 'Completed', 'Billed / Closed'), s.created_at + INTERVAL 2 DAY, NULL),
       s.actual_date, IF(s.actual_date IS NULL, NULL, s.actual_date + INTERVAL 15 HOUR),
       s.soa_ref, s.soa_date, s.soa_amount, s.soa_due, IF(s.soa_ref IS NULL, NULL, 'user-admin'), IF(s.soa_ref IS NULL, NULL, s.soa_date + INTERVAL 10 HOUR),
       e.user_id, s.created_at
  FROM (
        SELECT 'diag-1' AS request_id, 'emp-finmanager' AS employee_id, 'CF-ORTIGAS' AS branch_code, 'A' AS package_code,
               CURDATE() - INTERVAL 30 DAY AS schedule_date, 'Billed / Closed' AS status, 'APE 2026 - Finance' AS note, NULL AS proposed_date,
               CURDATE() - INTERVAL 30 DAY AS actual_date, 'SOA-CF-26-0412' AS soa_ref, CURDATE() - INTERVAL 20 DAY AS soa_date, 9850.00 AS soa_amount,
               CURDATE() + INTERVAL 10 DAY AS soa_due, NOW() - INTERVAL 40 DAY AS created_at
        UNION ALL SELECT 'diag-2', 'emp-housekeeping', 'CF-CUBAO', 'B', CURDATE() - INTERVAL 14 DAY, 'Billed / Closed', 'APE 2026 - Housekeeping', NULL,
               CURDATE() - INTERVAL 13 DAY, 'SOA-CF-26-0438', CURDATE() - INTERVAL 7 DAY, 5200.00, CURDATE() + INTERVAL 23 DAY, NOW() - INTERVAL 21 DAY
        UNION ALL SELECT 'diag-3', 'emp-cook', 'MS-ERMITA', 'C', CURDATE() - INTERVAL 5 DAY, 'Completed', 'Food handler health certificate renewal', NULL,
               CURDATE() - INTERVAL 5 DAY, NULL, NULL, NULL, NULL, NOW() - INTERVAL 12 DAY
        UNION ALL SELECT 'diag-4', 'emp-server', 'CF-BGC', 'C', CURDATE() + INTERVAL 3 DAY, 'Confirmed / Endorsed', 'Food handler health certificate renewal', NULL,
               NULL, NULL, NULL, NULL, NULL, NOW() - INTERVAL 6 DAY
        UNION ALL SELECT 'diag-5', 'emp-restaurant', 'CF-ORTIGAS', 'B', CURDATE() + INTERVAL 7 DAY, 'Approved - Pending Confirmation', 'APE 2026 - Food & Beverage', NULL,
               NULL, NULL, NULL, NULL, NULL, NOW() - INTERVAL 3 DAY
        UNION ALL SELECT 'diag-6', 'emp-attendant', 'CF-CUBAO', 'C', CURDATE() + INTERVAL 10 DAY, 'For Approval', NULL, NULL,
               NULL, NULL, NULL, NULL, NULL, NOW() - INTERVAL 1 DAY
        UNION ALL SELECT 'diag-7', 'emp-frontdesk', 'MS-ERMITA', 'C', CURDATE() + INTERVAL 5 DAY, 'Returned',
               'MetroScan Ermita takes corporate APEs on weekdays only. Please choose a weekday and resubmit.', NULL,
               NULL, NULL, NULL, NULL, NULL, NOW() - INTERVAL 2 DAY
       ) s
  JOIN employees e ON e.employee_id = s.employee_id
  JOIN diag_branches b ON b.code = s.branch_code
  JOIN diag_packages pk ON pk.code = s.package_code
  LEFT JOIN positions p ON p.position_id = e.position_id
  LEFT JOIN departments d ON d.department_id = e.department_id
  LEFT JOIN users u ON u.user_id = e.user_id
 ORDER BY s.created_at; -- running numbers follow the filing order

-- Ref #: DS + filing date + department code + running number (the same rule as diag_ref_no()).
UPDATE diag_requests r LEFT JOIN departments d ON d.department_id = r.department_id
   SET r.ref_no = CONCAT('DS', DATE_FORMAT(r.created_at, '%y%m%d'), LEFT(REGEXP_REPLACE(UPPER(SUBSTRING_INDEX(COALESCE(d.code, 'GEN'), '-', -1)), '[^A-Z0-9]', ''), 5), LPAD(r.seq, 7, '0'))
 WHERE r.request_id LIKE 'diag-%' AND r.ref_no IS NULL;

-- History lines for the request page.
INSERT IGNORE INTO diag_request_events (event_id, request_id, action, note, actor_id, created_at)
SELECT CONCAT(r.request_id, '-', x.step), r.request_id, x.action,
       CASE x.step WHEN 2 THEN IF(r.status = 'Returned', r.latest_note, r.latest_note)
                   WHEN 3 THEN CONCAT(b.name, ' confirmed the schedule on ', r.schedule_date, '.')
                   WHEN 4 THEN CONCAT('Check-up done on ', r.actual_checkup_date, '. Routing slip uploaded.')
                   WHEN 5 THEN CONCAT('SOA ', r.soa_ref, ' of PHP ', FORMAT(r.soa_amount, 2), ' encoded; due ', r.soa_due_date, '.')
                   ELSE NULL END,
       IF(x.step IN (1, 4), r.created_by, 'user-admin'), r.created_at + INTERVAL x.step DAY - INTERVAL 1 DAY
  FROM diag_requests r
  JOIN diag_branches b ON b.branch_id = r.branch_id
  JOIN (SELECT 1 AS step, 'Submitted' AS action UNION ALL SELECT 2, 'Approved' UNION ALL SELECT 3, 'Endorsed'
        UNION ALL SELECT 4, 'Check-up completed' UNION ALL SELECT 5, 'Billed') x
    ON x.step <= CASE r.status WHEN 'For Approval' THEN 1 WHEN 'Returned' THEN 2 WHEN 'Approved - Pending Confirmation' THEN 2
                               WHEN 'Confirmed / Endorsed' THEN 3 WHEN 'Completed' THEN 4 WHEN 'Billed / Closed' THEN 5 ELSE 1 END
 WHERE r.request_id LIKE 'diag-%';
UPDATE diag_request_events SET action = 'Returned' WHERE event_id = 'diag-7-2';
