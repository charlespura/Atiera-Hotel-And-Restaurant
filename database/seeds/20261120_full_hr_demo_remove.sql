-- Removes the demo data from 20261120_full_hr_demo.sql, plus anything created while testing
-- with @demo.atiera.test emails (demo applicants you hired, their accounts and HR3 records).
-- Payroll periods you created are kept; demo payslips are removed.
-- If you imported the Administrative demo (20261121_administrative_demo.sql), run
-- 20261121_administrative_demo_remove.sql first.
SET NAMES utf8mb4;

-- Employees and users that belong to the demo (seeded ones and hires from demo applicants).
DROP TABLE IF EXISTS hr3_employeedbhr3._demo_people;
CREATE TABLE hr3_employeedbhr3._demo_people AS
SELECT e.employee_id, e.user_id
  FROM hr3_employeedbhr3.employees e
 WHERE e.employee_id LIKE 'demo-emp-%' OR e.personal_email LIKE '%@demo.atiera.test';

USE hr3_maindbhr3;
DELETE a FROM attendance a WHERE a.attendance_id LIKE 'demo-%' OR a.user_id IN (SELECT user_id FROM hr3_employeedbhr3._demo_people);
DELETE s FROM employee_schedules s WHERE s.schedule_id LIKE 'demo-%' OR s.employee_id IN (SELECT employee_id FROM hr3_employeedbhr3._demo_people);
DELETE FROM shifts WHERE shift_id LIKE 'demo-%';
DELETE t FROM timesheet t WHERE t.timesheet_id LIKE 'demo-%' OR t.user_id IN (SELECT user_id FROM hr3_employeedbhr3._demo_people);
DELETE l FROM leave_requests l WHERE l.employee_id IN (SELECT employee_id FROM hr3_employeedbhr3._demo_people);
DELETE b FROM employee_leave_balance b WHERE b.employee_id IN (SELECT employee_id FROM hr3_employeedbhr3._demo_people);
DELETE n FROM notifications n WHERE n.recipient_id IN (SELECT user_id FROM hr3_employeedbhr3._demo_people);
-- Bell messages the existing HR3 triggers wrote about demo people for admins/managers.
DELETE FROM notifications WHERE department_id LIKE 'demo-dept-%' OR title LIKE '%(Demo)%' OR message LIKE '%(Demo)%';
DELETE p FROM password_resets p WHERE p.user_id IN (SELECT user_id FROM hr3_employeedbhr3._demo_people);
DELETE g FROM user_audit_logs g WHERE g.actor_user_id IN (SELECT user_id FROM hr3_employeedbhr3._demo_people) OR g.target_user_id IN (SELECT user_id FROM hr3_employeedbhr3._demo_people);

USE hr3_employeedbhr3;
DELETE FROM applications WHERE posting_id = 'demo-post-commis'
   OR applicant_id IN (SELECT applicant_id FROM applicants WHERE email LIKE '%@demo.atiera.test');
DELETE FROM applicants WHERE email LIKE '%@demo.atiera.test';
DELETE FROM job_postings WHERE requisition_id LIKE 'demo-%';
DELETE FROM job_requisitions WHERE requisition_id LIKE 'demo-%' OR department_id LIKE 'demo-dept-%';
DELETE FROM succession_plans WHERE plan_id LIKE 'demo-%' OR position_id LIKE 'demo-pos-%';
DELETE FROM training_sessions WHERE session_id LIKE 'demo-%';
DELETE FROM courses WHERE course_id LIKE 'demo-%';
DELETE FROM benefit_plans WHERE plan_id LIKE 'demo-%';
DELETE FROM position_competencies WHERE position_id LIKE 'demo-pos-%';
DELETE FROM salary_grades WHERE code IN ('SG-1', 'SG-2', 'SG-3', 'SG-4') AND NOT EXISTS (
  SELECT 1 FROM positions p WHERE p.grade = salary_grades.code AND p.position_id NOT LIKE 'demo-pos-%');
-- Child rows of these employees (tasks, reviews, payslips, history...) are removed by ON DELETE CASCADE.
DELETE e FROM employees e WHERE e.employee_id IN (SELECT employee_id FROM hr3_employeedbhr3._demo_people);
DELETE FROM positions WHERE position_id LIKE 'demo-pos-%';
DELETE FROM departments WHERE department_id LIKE 'demo-dept-%';

USE hr3_maindbhr3;
DELETE p FROM user_profiles p WHERE p.user_id IN (SELECT user_id FROM hr3_employeedbhr3._demo_people);
DELETE r FROM user_roles r WHERE r.user_id IN (SELECT user_id FROM hr3_employeedbhr3._demo_people);
DELETE u FROM users u WHERE u.user_id IN (SELECT user_id FROM hr3_employeedbhr3._demo_people);

DROP TABLE hr3_employeedbhr3._demo_people;

-- LOCAL TESTING ONLY: payroll periods you created while testing also hold payslips of real
-- employees. To start payroll testing from zero, remove the two dashes below and run again.
-- DELETE FROM hr3_employeedbhr3.payroll_periods;
