-- Removes the sample data from 20261120_full_hr_seed.sql, plus anything created while testing
-- with @demo.atiera.test emails (applicants you hired, their accounts and HR3 records).
-- Payroll periods you created are kept; seeded payslips are removed.
-- If you imported the Administrative seed (20261121_administrative_seed.sql), run
-- 20261121_administrative_seed_remove.sql first.
SET NAMES utf8mb4;

-- Seeded employees and users, plus hires from applicants using the test email domain.
DROP TEMPORARY TABLE IF EXISTS _seed_people;
CREATE TEMPORARY TABLE _seed_people AS
SELECT e.employee_id, e.user_id
  FROM employees e
 WHERE e.employee_id LIKE 'emp-%' OR e.personal_email LIKE '%@demo.atiera.test';

DELETE a FROM attendance a WHERE a.attendance_id LIKE 'att-%' OR a.user_id IN (SELECT user_id FROM _seed_people);
DELETE s FROM employee_schedules s WHERE s.schedule_id LIKE 'sched-%' OR s.employee_id IN (SELECT employee_id FROM _seed_people);
DELETE FROM shifts WHERE shift_id LIKE 'shift-%';
DELETE t FROM timesheet t WHERE t.timesheet_id LIKE 'ts-%' OR t.user_id IN (SELECT user_id FROM _seed_people);
DELETE l FROM leave_requests l WHERE l.employee_id IN (SELECT employee_id FROM _seed_people);
DELETE b FROM employee_leave_balance b WHERE b.employee_id IN (SELECT employee_id FROM _seed_people);
DELETE n FROM notifications n WHERE n.recipient_id IN (SELECT user_id FROM _seed_people);
DELETE FROM notifications WHERE department_id LIKE 'dept-%';
-- Bell messages the existing HR3 triggers wrote about seeded people for admins/managers (found by the person's full name).
DELETE n FROM notifications n JOIN employees e ON e.employee_id IN (SELECT employee_id FROM _seed_people)
 WHERE n.title LIKE CONCAT('%', e.first_name, ' ', e.last_name, '%') OR n.message LIKE CONCAT('%', e.first_name, ' ', e.last_name, '%');
DELETE p FROM password_resets p WHERE p.user_id IN (SELECT user_id FROM _seed_people);

DELETE FROM applications WHERE posting_id = 'post-commis'
   OR applicant_id IN (SELECT applicant_id FROM applicants WHERE email LIKE '%@demo.atiera.test');
DELETE FROM applicants WHERE email LIKE '%@demo.atiera.test';
DELETE FROM job_postings WHERE requisition_id LIKE 'req-%';
DELETE FROM job_requisitions WHERE requisition_id LIKE 'req-%' OR department_id LIKE 'dept-%';
DELETE FROM succession_plans WHERE plan_id LIKE 'plan-%' OR position_id LIKE 'pos-%';
DELETE FROM training_sessions WHERE session_id LIKE 'session-%';
DELETE FROM courses WHERE course_id LIKE 'course-%';
DELETE FROM benefit_plans WHERE plan_id LIKE 'plan-%';
DELETE FROM position_competencies WHERE position_id LIKE 'pos-%';
-- Child rows of these employees (tasks, reviews, payslips, history...) are removed by ON DELETE CASCADE.
DELETE e FROM employees e WHERE e.employee_id IN (SELECT employee_id FROM _seed_people);
DELETE FROM positions WHERE position_id LIKE 'pos-%';
DELETE FROM departments WHERE department_id LIKE 'dept-%';

-- Keep any account that has audit trail references; those entries are immutable and stay in place.
DELETE p FROM user_profiles p WHERE p.user_id IN (SELECT user_id FROM _seed_people)
  AND NOT EXISTS (SELECT 1 FROM user_audit_logs g WHERE g.actor_user_id = p.user_id OR g.target_user_id = p.user_id);
DELETE r FROM user_roles r WHERE r.user_id IN (SELECT user_id FROM _seed_people)
  AND NOT EXISTS (SELECT 1 FROM user_audit_logs g WHERE g.actor_user_id = r.user_id OR g.target_user_id = r.user_id);
DELETE u FROM users u WHERE u.user_id IN (SELECT user_id FROM _seed_people)
  AND NOT EXISTS (SELECT 1 FROM user_audit_logs g WHERE g.actor_user_id = u.user_id OR g.target_user_id = u.user_id);

DROP TEMPORARY TABLE _seed_people;

-- LOCAL TESTING ONLY: payroll periods you created while testing also hold payslips of real
-- employees. To start payroll testing from zero, remove the two dashes below and run again.
-- DELETE FROM payroll_periods;
