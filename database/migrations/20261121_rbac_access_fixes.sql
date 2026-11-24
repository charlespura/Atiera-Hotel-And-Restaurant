-- =====================================================================
-- Patch for databases that already imported 20261120_full_hr_modules.sql
-- before 2026-11-21. (A fresh import of that file already includes this.)
--
-- Recruiter and Training Officer no longer get the company-wide employee directory
-- (employee.view at "all" scope). They still see their own record through the Employee
-- role, and employee pickers in their HR1/HR2 forms do not need this permission.
-- =====================================================================
USE hr3_maindbhr3;

DELETE rp FROM role_permissions rp
  JOIN roles r ON r.role_id = rp.role_id
  JOIN permissions p ON p.permission_id = rp.permission_id
 WHERE r.name IN ('Recruiter', 'Training Officer') AND p.name = 'employee.view';
