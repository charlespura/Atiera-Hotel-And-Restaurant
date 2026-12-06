-- My profile editing (public/user/profile.php, app/Support/profile.php).
-- 1. Emergency contact on the employee record; the employee asks for changes, a manager approves.
-- 2. Profile change requests can cover the emergency contact too.
-- 3. One phone number: the employee record is the real one; the account copy follows it.

ALTER TABLE employees
  ADD COLUMN IF NOT EXISTS emergency_contact_name varchar(128) DEFAULT NULL AFTER phone,
  ADD COLUMN IF NOT EXISTS emergency_contact_relation varchar(32) DEFAULT NULL AFTER emergency_contact_name,
  ADD COLUMN IF NOT EXISTS emergency_contact_phone varchar(32) DEFAULT NULL AFTER emergency_contact_relation;

ALTER TABLE ess_change_requests
  MODIFY field_name enum('phone','personal_email','preferred_name',
                         'emergency_contact_name','emergency_contact_relation','emergency_contact_phone') NOT NULL;

UPDATE user_profiles p
  JOIN employees e ON e.user_id = p.user_id
   SET p.phone = e.phone
 WHERE e.phone IS NOT NULL AND e.phone <> '' AND (p.phone IS NULL OR p.phone <> e.phone);
