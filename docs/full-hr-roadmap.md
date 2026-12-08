# Full HR System Plan: HR1 → HR4 Connected to HR3, with RBAC

> **Update 2026-11-29:** the two databases this plan mentions (`hr3_maindbhr3` and `hr3_employeedbhr3`) were merged into one database, `atiera_db` ([database.md](database.md)). Table names are unchanged; the database prefixes in the examples below no longer apply.

Checked against this repository on 2026-11-20. Links are relative to this `docs/` folder.

> **Status (2026-11-20): built.** Every module in §2, the RBAC in §6 and the sidebar in §13 now exist and are installed on the local database.
> Install and step-by-step test instructions: **[full-hr-testing-guide.md](full-hr-testing-guide.md)**.
> Where the build differs from this plan, the code wins: the files and pages actually created are listed in the testing guide.

---

## 1. Short answer

**No. This project is HR3, not the hiring process.**

| Question | Answer |
| --- | --- |
| Where does "job posting → application → hired" belong? | **HR1: Talent Acquisition & Workforce Entry** (Applicant Management, Recruitment Management, New Hire Onboarding). This was the module list in the Superadmin dashboard (removed on 2026-11-21). |
| What is HR2? | **Talent Development**: competencies, learning, training, succession planning and employee self-service. It starts *after* hiring. |
| What is HR3 (this repo)? | **Workforce Operations**: attendance, shifts, timesheets, leave and claims. It starts on the employee's first working day. |
| Does HR3 do any hiring? | Only the last step. It **imports people who are already hired** from HR1's API ([syncEmployee.php:32](../public/shared/employee/syncEmployee.php#L32), [employeeNewhired.php:17](../public/shared/employee/employeeNewhired.php#L17)). The schema ([hr3.sql](../database/schema/hr3.sql)) has no job, applicant, interview or offer tables. |

To show the process from posting a job to the end of employment, you need to add:

- HR1 for hiring and onboarding.
- HR2 and HR4 around HR3.
- An offboarding step. None of your subsystems owns this yet.

---

## 2. Modules to add (summary)

| # | Module | Subsystem | What it gives you | Phase |
| --- | --- | --- | --- | --- |
| 1 | **RBAC** (roles → permissions → scope) | Shared | One permission system for every module. HR3 currently checks role names only. | 0 |
| 2 | **Careers portal** (public) | HR1 | Applicants browse jobs, apply and track their status | 1 |
| 3 | **Recruitment Management** | HR1 | Manpower requests and job postings | 1 |
| 4 | **Applicant Management** | HR1 | Screening, interviews, offers and hire | 1 |
| 5 | **New Hire Onboarding** | HR1 | Pre-employment documents, onboarding tasks, account and HR3 setup | 2 |
| 6 | **Performance Management (Initial)** | HR1 | Probation reviews leading to regularization | 2 |
| 7 | **Core HCM (201 file)** | HR4 | Owns the employee record after hire: transfers, promotions, government IDs | 3 |
| 8 | **Payroll** | HR4 | Turns approved HR3 timesheets and leave into payslips | 3 |
| 9 | **Separation / Offboarding** | HR4 (**not in any current list**) | Resignation, clearance, final pay, account deactivation | 3 |
| 10 | Competency Management | HR2 | Skills per position, assessments, gap report | 4 |
| 11 | Learning Management (LMS) | HR2 | Online courses, quizzes, certificates | 4 |
| 12 | Training Management | HR2 | Instructor-led sessions, attendance, evaluation | 4 |
| 13 | Succession Planning | HR2 | Key positions, successors, readiness | 4 |
| 14 | Employee Self-Service (ESS) | HR2 | One employee portal over HR2/HR3/HR4 data | 4 |
| 15 | Social Recognition | HR1 | Kudos wall, badges | 5 |
| 16 | Compensation Planning | HR4 | Salary grades, merit increases | 5 |
| 17 | HMO & Benefits | HR4 | Plans, enrollment, dependents | 5 |
| 18 | HR Analytics | HR4 | Headcount, turnover, time-to-hire, payroll cost | 5 |

---

## 3. The full employee lifecycle

```
HR1  Manpower request → Job posting → Application → Screening → Interview
     → Offer → Pre-employment documents → HIRE → Onboarding → Probation review
                                            │                        ▲
                                            ▼ employee + login       │ attendance summary
HR3  Attendance → Shifts → Timesheets → Leave → Claims   (this repo: BUILT)
                              │           │        │
                              ▼           ▼        ▼
HR4  Core HCM (201 file)  ←  Payroll (approved hours + leave)   Claims → FIN pays
                              │
                              ▼ payroll release → FIN
HR2  Competencies → Training / LMS → Succession → Self-service   (runs alongside HR3)

END  Resignation → Clearance → Final pay → Account deactivated → clock-in blocked
     (missing: add to HR4)
```

---

## 4. How HR3 connects today

> **Update 2026-11-27:** every API and importer in this table was removed. HR1 hires create employees directly, HR3 data reaches HR4 and FIN through the shared database, and Core 1/2 will be built in this system. See [LOG1 and FIN](log1-fin.md).

| Direction | Data | File | Problem to fix |
| --- | --- | --- | --- |
| HR1 → HR3 | Hired employees | [syncEmployee.php](../public/shared/employee/syncEmployee.php) (calls `hr1…/api/hr4_api.php`) | Insert-only. Later department or status changes never reach HR3 (see B19 in the [improvement guide](improvement-guide.md)). |
| HR1 → HR3 | Hired employees (second importer) | [employeeNewhired.php](../public/shared/employee/employeeNewhired.php) (calls `api_onboarding.php`) | Duplicates the importer above. It also shows PHP errors to users, uses `die()` on failure and turns off SSL verification. Keep only one importer. |
| Superadmin → HR3 | SSO login | Removed on 2026-11-21 (`HRSuperadmin/` and `hr3/sso-login.php`) | Not used; staff sign in through the normal login. |
| HR3 → HR2 | Leave | [api/leaveApihr2.php](../public/api/leaveApihr2.php) | No login or API-key check |
| HR3 → HR4 | Leave | [api/hr4ApiLeave.php](../public/api/hr4ApiLeave.php) | No login or API-key check |
| HR3 → HR4 | Timesheets | [api/timesheetApi.php](../public/api/timesheetApi.php) | No auth. Payroll also needs columns HR3 doesn't have: night differential, holiday hours. |
| HR3 → FIN | Claims | [api/claimsApi.php](../public/api/claimsApi.php) | No auth |
| HR3 → anyone | Employee list | [api/employeesApi.php](../public/api/employeesApi.php) | No auth, and `Access-Control-Allow-Origin: *` lets any website read it |
| HR3 → Core 1/2 | Shifts | [api/core1ApiShift.php](../public/api/core1ApiShift.php), `core2ApiShift.php` | No auth |

---

## 5. Architecture decision

**Recommended approach: build the missing modules inside this codebase, as separate module folders that share one login, one RBAC and one employee table.**

Why:

- You already have login, 2FA, QR/quick sign-in, sidebar navigation, an audit log (`user_audit_logs`), the chatbot and PDF export. New modules reuse all of it.
- You maintain one RBAC instead of keeping roles in sync across four apps.
- A hire becomes one database transaction, so the new employee appears in HR3 immediately. You don't need a sync job, and you can't get duplicates. This also fixes problem B19.
- It's much easier to demo the whole flow end to end.

**When to use separate apps instead:** if your adviser requires each subsystem on its own subdomain (`hr1.`, `hr2.`, `hr4.`), or another group owns one of them. In that case:

- Keep the same tables and permission names in each app.
- Give them a shared login (the Superadmin SSO hub was removed on 2026-11-21).
- Turn the contracts in [§9](#9-integration-contracts) into authenticated APIs.

The rest of this plan applies either way.

### Folder layout

```
public/
  careers/        HR1  PUBLIC, no staff login: job list, apply, my applications
  recruitment/    HR1  Recruitment Management: requisitions, job postings
  applicants/     HR1  Applicant Management: pipeline, interviews, offers, hire
  onboarding/     HR1  New Hire Onboarding: requirements, onboarding tasks
  performance/    HR1  Performance Management (Initial): probation reviews
  recognition/    HR1  Social Recognition: recognition wall
  competency/     HR2  Competency Management
  learning/       HR2  Learning Management (LMS): courses, quizzes, certificates
  training/       HR2  Training Management: sessions, attendance, evaluations
  succession/     HR2  Succession Planning
  ess/            HR2  Employee Self-Service home
  employee/       HR4  Core HCM: the EXISTING folder. Add 201-file tabs here; don't build a second employee list.
  payroll/        HR4  payroll periods, runs, payslips
  compensation/   HR4  salary grades, adjustments
  benefits/       HR4  HMO plans and enrollment
  separation/     HR4  resignation, clearance, final pay
  analytics/      HR4  HR analytics
  rbac/           SYS  roles and permissions admin (replaces shared/user/role-type.php)
app/
  Support/system/rbac.php                       hr_can(), hr_scope(), hr_require()
  Services/Recruitment/HireService.php   converts an accepted offer into an employee
  Services/Payroll/PayrollCalculator.php
database/migrations/
  2026MMDD_rbac_permissions.sql
  2026MMDD_hr1_recruitment.sql
  2026MMDD_hr4_payroll.sql …
```

### Rules for every new page

- **Protected pages:** start with `require_once dirname(__DIR__, 2) . '/bootstrap/app.php';`, then call `hr_require('…');` before doing anything else.
- **Navigation:** register every new page in the five places listed in [§13](#13-navigation-where-each-module-goes).
- **Careers pages:** load `bootstrap/paths.php` only, because `app.php` forces a staff login. Use a separate session name (`session_name('ATIERA_CAREERS')`) so an applicant session never mixes with a staff session.
- **Business logic:** put it in `app/Services/…`, not in page files (see [architecture.md](architecture.md)).
- **Security basics:**
  - Use prepared statements only.
  - Add a CSRF token to every POST.
  - Store uploads outside `public/`.
  - Write to `user_audit_logs` for every approval, hire, role change and payroll action.

---

## 6. RBAC design

### 6.1 What exists now

- The tables `roles`, `permissions`, `role_permissions` and `user_roles` already exist in `hr3_maindbhr3`.
- Seeded roles: `Admin`, `Manager`, `Employee`. The code also refers to `Finance`, `HR Admin` and `HR3 Admin`.
- Five permissions are seeded (`view_employee`, `edit_employee`, …), but **no page reads `role_permissions`**.
- Pages check role names directly: `in_array($role, ['Admin', 'Manager'])` and similar checks appear more than 100 times.
- `$_SESSION['roles']` holds **one role string**. The login query joins `user_roles` without choosing a role, so a user with two roles gets whichever row comes back first.

### 6.2 Target model

```
users ──< user_roles >── roles ──< role_permissions (scope) >── permissions
```

- **Permission name:** `module.resource.action`, for example `recruitment.offer.approve`.
- **Scope**, stored on each role–permission pair:
  - `own`: records that belong to me or are assigned to me (for an interviewer: interviews where I'm on the panel).
  - `department`: records in my department. If my department is unknown, deny. The chatbot already follows this rule.
  - `all`: every record.
- A user can have **many roles**. For each permission, the user's effective scope is the **widest** one across all their roles.
- Every action checks both: does the user have the permission, **and** does the scope cover this particular record?

### 6.3 Roles

Keep the existing names `Admin`, `Manager` and `Employee` exactly as they are, because the old checks depend on them. **Every staff account also has `Employee`**, so self-service permissions are only granted once.

| Role | Who | Main area |
| --- | --- | --- |
| Super Admin | System owner | Only role that can change roles and permissions (`rbac.manage`) |
| Admin (= HR Admin) | HR head | All HR modules, all departments |
| Manager | Department head / hiring manager | Their own department: requisitions, interviews, approvals, probation reviews |
| Interviewer | Any employee placed on a panel | Only interviews assigned to them |
| Recruiter | HR1 staff | Postings, applicants, offers, hire, document checks |
| Training Officer | HR2 staff | Competencies, courses, training, succession |
| HR3 Admin | HR3 staff / timekeeper | Attendance, schedules, timesheets, leave |
| Payroll Officer | HR4 staff | Payroll runs, payslips, salary data |
| Finance | FIN staff | Approves and pays claims, releases payroll |
| Employee | Everyone hired | Own records only |
| *Applicant* | External | **Not an RBAC role.** Applicants have their own `applicants` table and careers login. |

### 6.4 Permission catalog

| Module | Permissions |
| --- | --- |
| HR1 Recruitment | `recruitment.requisition.create`, `recruitment.requisition.approve`, `recruitment.job.manage`, `recruitment.application.view`, `recruitment.application.move`, `recruitment.interview.schedule`, `recruitment.interview.feedback`, `recruitment.offer.create`, `recruitment.offer.approve`, `recruitment.hire` |
| HR1 Onboarding / Performance | `onboarding.document.verify`, `onboarding.task.view`, `onboarding.task.complete`, `onboarding.template.manage`, `probation.review.submit`, `probation.review.approve`, `recognition.post`, `recognition.moderate` |
| HR2 | `competency.manage`, `competency.assess`, `learning.course.manage`, `learning.course.enroll`, `training.session.manage`, `training.attendance.mark`, `succession.plan.view`, `succession.plan.manage`, `ess.profile.update`, `ess.request.approve` |
| HR3 (existing behavior) | `attendance.view`, `attendance.correction.request`, `attendance.correction.approve`, `attendance.export`, `schedule.view`, `schedule.manage`, `schedule.request`, `timesheet.view`, `timesheet.approve`, `leave.view`, `leave.request`, `leave.approve`, `leave.balance.manage`, `claims.view`, `claims.submit`, `claims.approve`, `claims.pay` |
| HR4 | `employee.view`, `employee.sensitive.view` (salary, government IDs, bank), `employee.edit`, `employee.status.change`, `payroll.run`, `payroll.approve`, `payroll.release`, `payslip.view`, `compensation.manage`, `compensation.approve`, `benefits.enroll`, `benefits.manage`, `separation.request`, `separation.clearance.sign`, `separation.approve`, `analytics.view` |
| System | `user.manage`, `role.assign`, `rbac.manage`, `audit.view` |

### 6.5 Default matrix

**O** = own, **D** = department, **A** = all, **—** = none. The Employee column applies to everyone, because all staff also have the Employee role.

| Permission | Employee | Manager | Interviewer | Recruiter | Training | HR3 Admin | Payroll | Finance | Admin |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Self-service: `attendance.view`, `schedule.view/request`, `timesheet.view`, `leave.view/request`, `claims.view/submit`, `attendance.correction.request`, `payslip.view`, `ess.profile.update`, `separation.request`, `benefits.enroll`, `learning.course.enroll` | O | | | | | | | | A |
| `recruitment.requisition.create` | — | D | — | — | — | — | — | — | A |
| `recruitment.requisition.approve` | — | — | — | — | — | — | — | — | A |
| `recruitment.job.manage` | — | — | — | A | — | — | — | — | A |
| `recruitment.application.view` | — | D | O | A | — | — | — | — | A |
| `recruitment.application.move` | — | D | — | A | — | — | — | — | A |
| `recruitment.interview.schedule` | — | D | — | A | — | — | — | — | A |
| `recruitment.interview.feedback` | — | D | O | A | — | — | — | — | A |
| `recruitment.offer.create` | — | — | — | A | — | — | — | — | A |
| `recruitment.offer.approve` | — | D | — | — | — | — | — | — | A |
| `recruitment.hire`, `onboarding.document.verify` | — | — | — | A | — | — | — | — | A |
| `onboarding.task.view/complete` | O | D | — | A | A | A | A | — | A |
| `probation.review.submit` | — | D | — | — | — | — | — | — | A |
| `probation.review.approve` | — | — | — | — | — | — | — | — | A |
| `competency.assess` | O | D | — | — | A | — | — | — | A |
| `competency.manage`, `learning.course.manage`, `training.*`, `succession.plan.manage` | — | — | — | — | A | — | — | — | A |
| `attendance.view`, `timesheet.view`, `leave.view` | O | D | — | — | — | A | A | — | A |
| `attendance.correction.approve`, `schedule.manage`, `timesheet.approve`, `leave.approve` | — | D | — | — | — | A | — | — | A |
| `leave.balance.manage` | — | — | — | — | — | A | — | — | A |
| `claims.approve` | — | D | — | — | — | — | — | A | A |
| `claims.pay`, `payroll.release` | — | — | — | — | — | — | — | A | A |
| `employee.view` | O | D | — | — | — | A | A | — | A |
| `employee.sensitive.view` | O | — | — | — | — | — | A | — | A |
| `employee.edit`, `employee.status.change` | — | — | — | — | — | — | — | — | A |
| `payroll.run` | — | — | — | — | — | — | A | — | A |
| `payroll.approve` | — | — | — | — | — | — | — | — | A |
| `separation.clearance.sign` | — | D | — | — | — | A | A | A | A |
| `analytics.view` | — | D | — | — | — | — | — | — | A |
| `user.manage`, `role.assign`, `audit.view` | — | — | — | — | — | — | — | — | A |
| `rbac.manage` | Super Admin only | | | | | | | | |

### 6.6 Separation of duties

These rules go in code, not in the matrix:

- Nobody approves their own leave, claim, timesheet, attendance correction or offer. The chatbot already applies this rule to corrections.
- Whoever creates an offer can't approve it, and whoever runs payroll can't approve that run. Store `created_by` and `approved_by` and require them to be different.
- `role.assign` can't grant `Admin` or `Super Admin`. Only `rbac.manage` can.
- Log every role change in `user_audit_logs` with the old value, new value and the person who made the change.

### 6.7 Database migration

Run on `hr3_maindbhr3`, as `database/migrations/2026MMDD_rbac_permissions.sql`:

```sql
ALTER TABLE permissions
  ADD COLUMN module varchar(16) NOT NULL DEFAULT 'SYS' AFTER name;

ALTER TABLE role_permissions
  ADD COLUMN scope enum('own','department','all') NOT NULL DEFAULT 'own';

-- New roles. INSERT IGNORE skips names that already exist (Finance, HR3 Admin may already be in the live DB).
INSERT IGNORE INTO roles (role_id, name, description) VALUES
  (UUID(), 'Super Admin',      'Manages roles, permissions and system settings'),
  (UUID(), 'Recruiter',        'HR1: job postings, applicants, interviews, offers and hire'),
  (UUID(), 'Interviewer',      'HR1: interviews assigned to them'),
  (UUID(), 'Training Officer', 'HR2: competencies, courses, training and succession'),
  (UUID(), 'HR3 Admin',        'HR3: attendance, schedules, timesheets and leave'),
  (UUID(), 'Payroll Officer',  'HR4: payroll runs, payslips and salary data'),
  (UUID(), 'Finance',          'Approves and pays claims, releases payroll');

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'recruitment.requisition.create', 'HR1', 'Request headcount'),
  (UUID(), 'recruitment.requisition.approve','HR1', 'Approve headcount requests'),
  (UUID(), 'recruitment.job.manage',         'HR1', 'Create, publish and close job postings'),
  (UUID(), 'recruitment.application.view',   'HR1', 'View applications'),
  (UUID(), 'recruitment.application.move',   'HR1', 'Shortlist, reject or move applications between stages'),
  (UUID(), 'recruitment.interview.schedule', 'HR1', 'Schedule interviews and choose the panel'),
  (UUID(), 'recruitment.interview.feedback', 'HR1', 'Submit interview scorecards'),
  (UUID(), 'recruitment.offer.create',       'HR1', 'Prepare job offers'),
  (UUID(), 'recruitment.offer.approve',      'HR1', 'Approve job offers'),
  (UUID(), 'recruitment.hire',               'HR1', 'Convert an accepted applicant into an employee'),
  (UUID(), 'onboarding.document.verify',     'HR1', 'Verify pre-employment documents'),
  (UUID(), 'onboarding.task.view',           'HR1', 'View onboarding tasks'),
  (UUID(), 'onboarding.task.complete',       'HR1', 'Complete onboarding tasks'),
  (UUID(), 'onboarding.template.manage',     'HR1', 'Edit onboarding task templates'),
  (UUID(), 'probation.review.submit',        'HR1', 'Submit probation evaluations'),
  (UUID(), 'probation.review.approve',       'HR1', 'Approve regularization'),
  (UUID(), 'recognition.post',               'HR1', 'Post recognitions'),
  (UUID(), 'recognition.moderate',           'HR1', 'Hide or remove recognitions'),
  (UUID(), 'competency.manage',              'HR2', 'Edit the competency library and position requirements'),
  (UUID(), 'competency.assess',              'HR2', 'Rate competencies'),
  (UUID(), 'learning.course.manage',         'HR2', 'Create courses and quizzes'),
  (UUID(), 'learning.course.enroll',         'HR2', 'Enroll in courses'),
  (UUID(), 'training.session.manage',        'HR2', 'Schedule training sessions'),
  (UUID(), 'training.attendance.mark',       'HR2', 'Mark training attendance'),
  (UUID(), 'succession.plan.view',           'HR2', 'View succession plans'),
  (UUID(), 'succession.plan.manage',         'HR2', 'Edit succession plans'),
  (UUID(), 'ess.profile.update',             'HR2', 'Request profile changes'),
  (UUID(), 'ess.request.approve',            'HR2', 'Approve profile change requests'),
  (UUID(), 'attendance.view',                'HR3', 'View attendance'),
  (UUID(), 'attendance.correction.request',  'HR3', 'Request attendance corrections'),
  (UUID(), 'attendance.correction.approve',  'HR3', 'Approve attendance corrections'),
  (UUID(), 'attendance.export',              'HR3', 'Export attendance reports'),
  (UUID(), 'schedule.view',                  'HR3', 'View schedules'),
  (UUID(), 'schedule.manage',                'HR3', 'Assign and edit shifts'),
  (UUID(), 'schedule.request',               'HR3', 'Request shift changes'),
  (UUID(), 'timesheet.view',                 'HR3', 'View timesheets'),
  (UUID(), 'timesheet.approve',              'HR3', 'Approve timesheets'),
  (UUID(), 'leave.view',                     'HR3', 'View leave'),
  (UUID(), 'leave.request',                  'HR3', 'File leave'),
  (UUID(), 'leave.approve',                  'HR3', 'Approve leave'),
  (UUID(), 'leave.balance.manage',           'HR3', 'Edit leave balances'),
  (UUID(), 'claims.view',                    'HR3', 'View claims'),
  (UUID(), 'claims.submit',                  'HR3', 'Submit claims'),
  (UUID(), 'claims.approve',                 'HR3', 'Approve claims'),
  (UUID(), 'claims.pay',                     'HR3', 'Mark claims paid'),
  (UUID(), 'employee.view',                  'HR4', 'View employee directory details'),
  (UUID(), 'employee.sensitive.view',        'HR4', 'View salary, government IDs and bank details'),
  (UUID(), 'employee.edit',                  'HR4', 'Edit employee records'),
  (UUID(), 'employee.status.change',         'HR4', 'Transfer, promote, regularize or separate'),
  (UUID(), 'payroll.run',                    'HR4', 'Compute payroll'),
  (UUID(), 'payroll.approve',                'HR4', 'Approve a payroll run'),
  (UUID(), 'payroll.release',                'HR4', 'Release approved payroll'),
  (UUID(), 'payslip.view',                   'HR4', 'View payslips'),
  (UUID(), 'compensation.manage',            'HR4', 'Prepare salary grades and adjustments'),
  (UUID(), 'compensation.approve',           'HR4', 'Approve salary adjustments'),
  (UUID(), 'benefits.enroll',                'HR4', 'Enroll in benefits'),
  (UUID(), 'benefits.manage',                'HR4', 'Manage benefit plans'),
  (UUID(), 'separation.request',             'HR4', 'File resignation or separation'),
  (UUID(), 'separation.clearance.sign',      'HR4', 'Sign a clearance item'),
  (UUID(), 'separation.approve',             'HR4', 'Approve separation and final pay'),
  (UUID(), 'analytics.view',                 'HR4', 'View HR analytics'),
  (UUID(), 'user.manage',                    'SYS', 'Create and deactivate user accounts'),
  (UUID(), 'role.assign',                    'SYS', 'Assign roles (not Admin or Super Admin)'),
  (UUID(), 'rbac.manage',                    'SYS', 'Edit roles and permissions'),
  (UUID(), 'audit.view',                     'SYS', 'View audit logs');

-- Helper pattern: grant a list of permissions to one role with one scope.
-- Employee (own)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name IN (
  'attendance.view','attendance.correction.request','schedule.view','schedule.request',
  'timesheet.view','leave.view','leave.request','claims.view','claims.submit','payslip.view',
  'employee.view','employee.sensitive.view','onboarding.task.view','onboarding.task.complete',
  'learning.course.enroll','competency.assess','ess.profile.update','separation.request',
  'recognition.post','benefits.enroll'
) WHERE r.name = 'Employee';

-- Manager (department)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'department' FROM roles r JOIN permissions p ON p.name IN (
  'recruitment.requisition.create','recruitment.application.view','recruitment.application.move',
  'recruitment.interview.schedule','recruitment.interview.feedback','recruitment.offer.approve',
  'onboarding.task.view','onboarding.task.complete','probation.review.submit','competency.assess',
  'learning.course.enroll','succession.plan.view','attendance.view','attendance.correction.approve',
  'attendance.export','schedule.view','schedule.manage','timesheet.view','timesheet.approve',
  'leave.view','leave.approve','claims.view','claims.approve','employee.view',
  'separation.clearance.sign','analytics.view','ess.request.approve'
) WHERE r.name = 'Manager';

-- Interviewer (own = interviews where they are on the panel)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name IN (
  'recruitment.application.view','recruitment.interview.feedback'
) WHERE r.name = 'Interviewer';

-- Recruiter (all)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'recruitment.job.manage','recruitment.application.view','recruitment.application.move',
  'recruitment.interview.schedule','recruitment.interview.feedback','recruitment.offer.create',
  'recruitment.hire','onboarding.document.verify','onboarding.task.view','onboarding.task.complete'
) WHERE r.name = 'Recruiter';

-- Training Officer (all)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'competency.manage','competency.assess','learning.course.manage','training.session.manage',
  'training.attendance.mark','succession.plan.view','succession.plan.manage',
  'onboarding.task.view','onboarding.task.complete'
) WHERE r.name = 'Training Officer';

-- HR3 Admin (all)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'attendance.view','attendance.correction.approve','attendance.export','schedule.view',
  'schedule.manage','timesheet.view','timesheet.approve','leave.view','leave.approve',
  'leave.balance.manage','claims.view','onboarding.task.view','onboarding.task.complete',
  'separation.clearance.sign','employee.view'
) WHERE r.name = 'HR3 Admin';

-- Payroll Officer (all)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'payroll.run','payslip.view','employee.view','employee.sensitive.view','timesheet.view',
  'leave.view','attendance.view','compensation.manage','onboarding.task.view',
  'onboarding.task.complete','separation.clearance.sign'
) WHERE r.name = 'Payroll Officer';

-- Finance (all)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'claims.view','claims.approve','claims.pay','payroll.release','payslip.view','separation.clearance.sign'
) WHERE r.name = 'Finance';

-- Admin: everything except rbac.manage. Super Admin: everything.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r CROSS JOIN permissions p
WHERE r.name = 'Admin' AND p.name <> 'rbac.manage' AND p.name LIKE '%.%';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r CROSS JOIN permissions p
WHERE r.name = 'Super Admin' AND p.name LIKE '%.%';
```

`p.name LIKE '%.%'` skips the five old permission rows (`view_employee`, …). Nothing reads those rows, so you can delete them later.

### 6.8 PHP helper: `app/Support/system/rbac.php`

```php
<?php
/** Effective access for one user: roles plus the widest scope per permission. */
function hr_load_access(mysqli $mainConn, string $userId): array
{
    $rank = ['own' => 1, 'department' => 2, 'all' => 3];
    $stmt = $mainConn->prepare(
        'SELECT r.name AS role_name, p.name AS permission, rp.scope
           FROM user_roles ur
           JOIN roles r ON r.role_id = ur.role_id
           LEFT JOIN role_permissions rp ON rp.role_id = ur.role_id
           LEFT JOIN permissions p ON p.permission_id = rp.permission_id
          WHERE ur.user_id = ?'
    );
    $stmt->bind_param('s', $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $roles = [];
    $permissions = [];
    while ($row = $result->fetch_assoc()) {
        $roles[$row['role_name']] = true;
        if ($row['permission'] === null) {
            continue;
        }
        $current = $permissions[$row['permission']] ?? null;
        if ($current === null || $rank[$row['scope']] > $rank[$current]) {
            $permissions[$row['permission']] = $row['scope'];
        }
    }
    $stmt->close();

    $dept = $mainConn->prepare('SELECT department_id FROM hr3_employeedbhr3.employees WHERE user_id = ? LIMIT 1');
    $dept->bind_param('s', $userId);
    $dept->execute();
    $departmentId = $dept->get_result()->fetch_column() ?: null;
    $dept->close();

    return ['roles' => array_keys($roles), 'permissions' => $permissions, 'department_id' => $departmentId];
}

function hr_refresh_session_access(mysqli $mainConn): void
{
    $access = hr_load_access($mainConn, $_SESSION['user_id']);
    $_SESSION['role_list']     = $access['roles'];          // ['Manager', 'Interviewer', 'Employee']
    $_SESSION['permissions']   = $access['permissions'];    // ['leave.approve' => 'department', …]
    $_SESSION['department_id'] = $access['department_id'];
    // Keep $_SESSION['roles'] (single string) unchanged for the old pages.
}

/** null = no access, otherwise 'own' | 'department' | 'all'. */
function hr_scope(string $permission): ?string
{
    return $_SESSION['permissions'][$permission] ?? null;
}

/**
 * Without $target: "may this user use the feature at all?" (menus, page entry).
 * With $target: "may this user act on THIS record?" Always pass it for record actions.
 * $target keys: employee_id, department_id, optional assigned_employee_ids (array).
 */
function hr_can(string $permission, ?array $target = null): bool
{
    $scope = hr_scope($permission);
    if ($scope === null) {
        return false;
    }
    if ($target === null || $scope === 'all') {
        return true;
    }
    if ($scope === 'department') {
        $mine = $_SESSION['department_id'] ?? null;
        return $mine !== null && ($target['department_id'] ?? null) === $mine;
    }
    $me = $_SESSION['employee_id'] ?? null;
    return $me !== null && (
        ($target['employee_id'] ?? null) === $me ||
        in_array($me, $target['assigned_employee_ids'] ?? [], true)
    );
}

function hr_require(string $permission, ?array $target = null): void
{
    if (!hr_can($permission, $target)) {
        http_response_code(403);
        exit('You do not have permission to do this.');
    }
}
```

**Load it on every request.** In [bootstrap/app.php](../bootstrap/app.php), after the active-user check on line 26 (that check already opens the main DB as `$conn`), add:

```php
require_once APP_ROOT . '/app/Support/system/rbac.php';
hr_refresh_session_access($conn);
```

It's one small query, and role changes take effect on the user's next click without logging out.

**Usage patterns:**

```php
// List pages: turn the scope into a WHERE clause
[$where, $params] = match (hr_scope('leave.view')) {
    'all'        => ['1 = 1', []],
    'department' => ['e.department_id = ?', [$_SESSION['department_id'] ?? '']],
    'own'        => ['e.employee_id = ?', [$_SESSION['employee_id'] ?? '']],
    default      => ['1 = 0', []],
};

// Single-record actions: load the record first, then check permission + ownership
$leave = /* SELECT lr.*, e.department_id FROM leave_requests lr JOIN … WHERE lr.leave_request_id = ? */;
hr_require('leave.approve', $leave);
if ($leave['employee_id'] === $_SESSION['employee_id']) {
    http_response_code(403);
    exit('You cannot approve your own request.');
}
```

### 6.9 Moving HR3 onto the new RBAC (one step at a time)

1. Run the migration, add `rbac.php` and load it in the bootstrap. Nothing breaks, because old pages still read `$_SESSION['roles']`.
2. Fix both login paths to load **all** roles, not one: [LoginController.php](../app/Http/Controllers/Auth/LoginController.php) and the SSO receiver (since removed). The primary role string stays for old code.
3. Make all new modules (HR1, HR2, HR4) use only `hr_require()` / `hr_can()`.
4. Convert the HR3 **write, approve and export** endpoints first. These are listed in B02 of the [improvement guide](improvement-guide.md).
5. Replace [shared/user/role-type.php](../public/shared/user/role-type.php) with `public/shared/rbac/`: assign several roles per user, view the matrix, and let Super Admin edit permissions.
6. Show sidebar links only when `hr_can()` passes.
7. Make the chatbot tools ([HrDataTools.php](../app/Services/Chatbot/HrDataTools.php), [HrWorkflowTools.php](../app/Services/Chatbot/HrWorkflowTools.php)) read `hr_scope()`, so chat and pages follow the same rules.

---

## 7. HR1: hiring from job posting to hire, step by step

### 7.1 The flow

| # | Step | Who | Status values | What happens |
| --- | --- | --- | --- | --- |
| 1 | **Manpower requisition** | Manager (D) → Admin approves | Draft → Pending → Approved / Rejected | Position, number of slots, New or Replacement, contract type, salary range, needed-by date, justification |
| 2 | **Job posting** | Recruiter | Draft → Published → Closed / Filled | Created from an approved requisition: description, qualifications, screening questions, open/close dates. Published postings appear on the careers page. |
| 3 | **Application** | Applicant (public) | — | Register with email verification, then fill in the form, upload a resume, answer screening questions and accept the **Data Privacy Act (RA 10173)** consent. The applicant receives a reference number such as `APP-2026-00042`. |
| 4 | **Screening** | Recruiter / Manager | New → Screening → Shortlisted / Rejected | Review the resume and answers. Knock-out questions flag applicants who don't qualify. |
| 5 | **Assessment** (optional) | Recruiter | Assessment | Exam or practical test score |
| 6 | **Interview** | Recruiter / Manager schedules; panel scores | Interview | Rounds: Initial, Technical, Final. Each panel member submits a 1–5 score, a Hire / Hold / Reject recommendation and comments. |
| 7 | **Offer** | Recruiter creates → Manager/Admin approves (a different person) → Applicant responds | Draft → Pending Approval → Approved → Sent → Accepted / Declined / Expired | Position, salary, start date, contract type **Probationary** |
| 8 | **Pre-employment requirements** | Applicant uploads → Recruiter verifies | Pending → Submitted → Verified / Rejected (per document) | NBI clearance, SSS, PhilHealth, Pag-IBIG, TIN, PSA birth certificate, medical, **health card for food handlers**, diploma/TOR, 2×2 photo |
| 9 | **Hire** (handoff to HR3) | Recruiter | Hired | Creates the employee and login account, see [§7.5](#75-hire--the-handoff-to-hr3) |
| 10 | **Onboarding** | Task owners across HR1/HR2/HR3/HR4 | Each task open → done | Orientation, uniform/ID, **HR3 face enrollment**, **first shift**, leave balances, **HR4 payroll setup**, **HR2 mandatory training** |
| 11 | **Probation review** | Manager submits → Admin approves | Due → Submitted → Approved | Month 3 and month 5 evaluations (probation is at most 6 months under the Labor Code). The review includes HR3 attendance and lateness. On approval, the contract changes from Probationary to Permanent, recorded in `employee_status_history`. |

**Application stages:** `New → Screening → Shortlisted → Assessment → Interview → Offer → Hired`. An application can also end as `Rejected` or `Withdrawn`. Every change is written to `application_stage_history`. That table is both your audit trail and the source for time-to-hire analytics.

### 7.2 Tables

Run on `hr3_employeedbhr3`, the same database as `departments`, `positions` and `employees`, so foreign keys and the hire transaction work. Save it as `database/migrations/2026MMDD_hr1_recruitment.sql`.

```sql
INSERT IGNORE INTO contract_types (contract_type_id, name, description)
VALUES (UUID(), 'Probationary', 'New hire during probation (max 6 months)');

CREATE TABLE job_requisitions (
  requisition_id   char(36) NOT NULL,
  department_id    char(36) NOT NULL,
  position_id      char(36) NOT NULL,
  contract_type_id char(36) DEFAULT NULL,
  slots            smallint NOT NULL DEFAULT 1,
  reason           enum('New','Replacement') NOT NULL,
  salary_min       decimal(12,2) DEFAULT NULL,
  salary_max       decimal(12,2) DEFAULT NULL,
  needed_by        date DEFAULT NULL,
  justification    text,
  status           enum('Draft','Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Draft',
  requested_by     char(36) NOT NULL,           -- users.user_id
  approved_by      char(36) DEFAULT NULL,
  approved_at      datetime DEFAULT NULL,
  created_at       datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (requisition_id),
  KEY dept_status (department_id, status),
  FOREIGN KEY (department_id) REFERENCES departments (department_id),
  FOREIGN KEY (position_id)   REFERENCES positions (position_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE job_postings (
  posting_id          char(36) NOT NULL,
  requisition_id      char(36) NOT NULL,
  title               varchar(128) NOT NULL,
  description         text NOT NULL,
  qualifications      text NOT NULL,
  screening_questions longtext DEFAULT NULL CHECK (json_valid(screening_questions)),
  show_salary         tinyint(1) NOT NULL DEFAULT 0,
  opens_at            date NOT NULL,
  closes_at           date DEFAULT NULL,
  status              enum('Draft','Published','Closed','Filled') NOT NULL DEFAULT 'Draft',
  created_by          char(36) NOT NULL,
  created_at          datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (posting_id),
  KEY status_close (status, closes_at),
  FOREIGN KEY (requisition_id) REFERENCES job_requisitions (requisition_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE applicants (
  applicant_id        char(36) NOT NULL,
  email               varchar(254) NOT NULL,
  password_hash       varchar(255) NOT NULL,
  email_verified_at   datetime DEFAULT NULL,
  first_name          varchar(64) NOT NULL,
  middle_name         varchar(64) DEFAULT NULL,
  last_name           varchar(64) NOT NULL,
  phone               varchar(32) DEFAULT NULL,
  dob                 date DEFAULT NULL,
  gender              varchar(16) DEFAULT NULL,
  address             text,
  consent_accepted_at datetime NOT NULL,        -- Data Privacy Act consent
  created_at          datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (applicant_id),
  UNIQUE KEY email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE applications (
  application_id   char(36) NOT NULL,
  reference_no     varchar(20) NOT NULL,         -- APP-2026-00042
  posting_id       char(36) NOT NULL,
  applicant_id     char(36) NOT NULL,
  resume_path      varchar(255) NOT NULL,        -- stored outside public/
  cover_letter     text,
  answers          longtext DEFAULT NULL CHECK (json_valid(answers)),
  stage            enum('New','Screening','Shortlisted','Assessment','Interview','Offer','Hired','Rejected','Withdrawn')
                   NOT NULL DEFAULT 'New',
  assessment_score decimal(5,2) DEFAULT NULL,
  employee_id      char(36) DEFAULT NULL,        -- filled in when hired
  created_at       datetime NOT NULL DEFAULT current_timestamp(),
  updated_at       datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (application_id),
  UNIQUE KEY reference_no (reference_no),
  UNIQUE KEY one_per_job (posting_id, applicant_id),
  KEY posting_stage (posting_id, stage),
  FOREIGN KEY (posting_id)   REFERENCES job_postings (posting_id),
  FOREIGN KEY (applicant_id) REFERENCES applicants (applicant_id),
  FOREIGN KEY (employee_id)  REFERENCES employees (employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE application_stage_history (
  id             char(36) NOT NULL,
  application_id char(36) NOT NULL,
  from_stage     varchar(16) DEFAULT NULL,
  to_stage       varchar(16) NOT NULL,
  note           text,
  changed_by     char(36) DEFAULT NULL,          -- NULL = applicant or system
  changed_at     datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  KEY app_time (application_id, changed_at),
  FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE interviews (
  interview_id     char(36) NOT NULL,
  application_id   char(36) NOT NULL,
  round            enum('Initial','Technical','Final') NOT NULL DEFAULT 'Initial',
  scheduled_at     datetime NOT NULL,
  mode             enum('Onsite','Online','Phone') NOT NULL,
  location_or_link varchar(255) DEFAULT NULL,
  status           enum('Scheduled','Done','No-show','Cancelled') NOT NULL DEFAULT 'Scheduled',
  created_by       char(36) NOT NULL,
  PRIMARY KEY (interview_id),
  KEY app (application_id),
  FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Panel members and their scorecards in one table
CREATE TABLE interview_panel (
  interview_id   char(36) NOT NULL,
  employee_id    char(36) NOT NULL,
  score          tinyint DEFAULT NULL,           -- 1–5
  recommendation enum('Hire','Hold','Reject') DEFAULT NULL,
  comments       text,
  submitted_at   datetime DEFAULT NULL,
  PRIMARY KEY (interview_id, employee_id),
  KEY interviewer (employee_id),
  FOREIGN KEY (interview_id) REFERENCES interviews (interview_id) ON DELETE CASCADE,
  FOREIGN KEY (employee_id)  REFERENCES employees (employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE job_offers (
  offer_id         char(36) NOT NULL,
  application_id   char(36) NOT NULL,
  position_id      char(36) NOT NULL,
  contract_type_id char(36) NOT NULL,
  salary_amount    decimal(12,2) NOT NULL,
  start_date       date NOT NULL,
  expires_at       date NOT NULL,
  status           enum('Draft','Pending Approval','Approved','Sent','Accepted','Declined','Expired','Withdrawn')
                   NOT NULL DEFAULT 'Draft',
  created_by       char(36) NOT NULL,
  approved_by      char(36) DEFAULT NULL,        -- must differ from created_by
  responded_at     datetime DEFAULT NULL,
  PRIMARY KEY (offer_id),
  KEY app (application_id),
  FOREIGN KEY (application_id) REFERENCES applications (application_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE applicant_documents (
  document_id    char(36) NOT NULL,
  application_id char(36) NOT NULL,
  doc_type       enum('NBI','SSS','PhilHealth','PagIBIG','TIN','BirthCertificate','Medical',
                      'HealthCard','Diploma','Photo','Other') NOT NULL,
  file_path      varchar(255) DEFAULT NULL,      -- outside public/
  id_number      varchar(64) DEFAULT NULL,       -- SSS/PhilHealth/etc. (sensitive)
  status         enum('Pending','Submitted','Verified','Rejected') NOT NULL DEFAULT 'Pending',
  verified_by    char(36) DEFAULT NULL,
  remarks        varchar(255) DEFAULT NULL,
  updated_at     datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (document_id),
  UNIQUE KEY one_per_type (application_id, doc_type),
  FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE onboarding_tasks (
  task_id      char(36) NOT NULL,
  employee_id  char(36) NOT NULL,
  title        varchar(200) NOT NULL,
  owner_area   enum('HR1','HR2','HR3','HR4','IT','Department') NOT NULL,
  assigned_to  char(36) DEFAULT NULL,           -- employee responsible
  due_date     date DEFAULT NULL,
  completed_at datetime DEFAULT NULL,
  completed_by char(36) DEFAULT NULL,
  PRIMARY KEY (task_id),
  KEY emp_done (employee_id, completed_at),
  FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE probation_reviews (
  review_id          char(36) NOT NULL,
  employee_id        char(36) NOT NULL,
  review_month       tinyint NOT NULL,           -- 3 or 5
  due_date           date NOT NULL,
  attendance_summary longtext DEFAULT NULL CHECK (json_valid(attendance_summary)), -- copied from HR3
  rating             tinyint DEFAULT NULL,       -- 1–5
  recommendation     enum('Regularize','Do not regularize') DEFAULT NULL,
  comments           text,
  reviewed_by        char(36) DEFAULT NULL,      -- manager
  approved_by        char(36) DEFAULT NULL,      -- admin
  status             enum('Due','Submitted','Approved') NOT NULL DEFAULT 'Due',
  PRIMARY KEY (review_id),
  UNIQUE KEY one_per_month (employee_id, review_month),
  FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
```

Later (Phase 5): `recognitions` (from_employee, to_employee, badge, message, created_at) and `recognition_reactions`.

### 7.3 Pages to build

| Folder | Page | Permission |
| --- | --- | --- |
| `careers/` | `index.php` (open jobs), `job.php`, `register.php`, `login.php`, `verify.php`, `apply.php`, `my-applications.php` (status, upload requirements, accept/decline offer) | Applicant login, not RBAC |
| `recruitment/` | `requisitions.php` | `recruitment.requisition.create` / `.approve` |
| | `postings.php` | `recruitment.job.manage` |
| `applicants/` | `pipeline.php`: board with one column per stage | `recruitment.application.view` |
| | `application.php`: resume, answers, history, interviews, offer | `recruitment.application.view` + record check |
| | `interviews.php`: calendar, plus "My interviews" for interviewers | `recruitment.interview.schedule` / `.feedback` |
| | `offers.php` | `recruitment.offer.create` / `.approve` |
| | `hire.php` | `recruitment.hire` |
| `onboarding/` | `requirements.php` | `onboarding.document.verify` |
| | `tasks.php` | `onboarding.task.view` / `.complete` |
| `performance/` | `probation.php` | `probation.review.submit` / `.approve` |

### 7.4 Careers portal security

The careers portal is public and accepts files from strangers, so it needs stricter rules than staff pages:

- **Uploads:** accept PDF or DOCX only, at most 5 MB. Check the real file type with `finfo`, not just the extension. Rename files randomly and store them under `storage/private/applicants/`. Serve them only through a handler that checks `recruitment.application.view`.
- **Verify email before applying.** Rate-limit registration and applications per IP and email, and use CSRF tokens on every form.
- **Show applicants only their own applications.** Look up by session `applicant_id`, never by an ID taken from the URL.
- **Retention:** delete or anonymize rejected applicants after a fixed period (for example, 1 year). State that period in the consent text.

### 7.5 Hire = the handoff to HR3

This is where HR1 ends and HR3 begins. Build it as **one transaction** in `app/Services/Recruitment/HireService.php`. Both databases are on the same MySQL server, and the code already uses `hr3_maindbhr3.` prefixes, so one connection can write to both.

```php
function hr_hire_applicant(mysqli $conn, string $applicationId, string $actorUserId): string
{
    $conn->begin_transaction();
    try {
        // 1. SELECT … FROM applications WHERE application_id = ? FOR UPDATE
        //    If employee_id is already set → commit and return it (safe to click twice).
        // 2. Require offer.status = 'Accepted' and every required document 'Verified'.
        // 3. INSERT employees: new employee_code (same format as today, e.g. EMP001), names,
        //    department, position, contract = Probationary, hire_date = offer.start_date,
        //    status = 1 (Active), salary_amount = offer.salary_amount.
        // 4. INSERT hr3_maindbhr3.users (is_active = 1, random password hash)
        //    + user_roles 'Employee'; UPDATE employees SET user_id = ….
        // 5. Copy verified applicant_documents → employee_documents.
        // 6. INSERT hr3_maindbhr3.employee_leave_balance for each leave type (pro-rated).
        // 7. INSERT onboarding_tasks from the template: orientation, uniform/ID,
        //    HR3 face enrollment, first shift, HR4 payroll setup, HR2 mandatory training.
        // 8. INSERT probation_reviews for month 3 and month 5 (status 'Due').
        // 9. UPDATE applications SET stage = 'Hired', employee_id = …; add stage history.
        // 10. If hires for the requisition = slots → job_postings.status = 'Filled'.
        // 11. INSERT user_audit_logs.
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    // After commit: create a password_resets token and email the "set your password" link
    // (reuse public/shared/user/reset-password.php). Mail failure must not undo the hire.
}
```

After this step the new employee **already appears in HR3**. They show up in the employee list, shift assignment and face enrollment. The manual HR1 sync becomes unnecessary for employees hired through this module.

---

## 8. HR2 and HR4 modules

### 8.1 HR2: Talent Development

| Module | What it does | Main tables | Link to HR3 |
| --- | --- | --- | --- |
| Competency Management | Competency library, required level per position, self and manager assessment, gap report | `competencies`, `position_competencies` (required_level), `competency_assessments` | — |
| Learning Management (LMS) | Online courses, modules, quizzes, progress, certificates | `courses`, `course_modules`, `course_enrollments` (progress, score, completed_at), `certificates` | Mandatory courses become onboarding tasks |
| Training Management | Classroom sessions (food safety, fire drill, service standards), attendance, evaluation | `training_programs`, `training_sessions`, `training_participants` | **Session times show on the HR3 schedule** and block conflicting shifts |
| Succession Planning | Key positions, successor candidates, readiness (Ready now, 1–2 years), development plan | `succession_plans`, `succession_candidates` | Uses probation, competency and attendance data |
| Employee Self-Service | One home page: profile change requests, payslips (HR4), leave and attendance (HR3), trainings (HR2), documents | `ess_change_requests` | Reuses the existing HR3 self-service pages |

### 8.2 HR4: Compensation & HR Intelligence

| Module | What it does | Main tables | Link to HR3 |
| --- | --- | --- | --- |
| Core HCM (201 file) | **Owns the employee record after hire**: job history (transfer, promotion), government IDs, bank account, emergency contacts | `employee_job_history`, `employee_government_ids`, `employee_bank_accounts`, `employee_contacts`. Reuses `employees`, `employee_status_history`, `employee_documents`. | A department transfer changes which manager sees the employee in HR3 |
| Payroll | Semi-monthly periods (1–15 and 16–end, matching HR3's 15-day timesheets). Reads **approved** HR3 timesheets, approved leave (paid/unpaid) and holidays. Computes basic pay, overtime, night differential and holiday pay, then deductions: SSS, PhilHealth, Pag-IBIG, withholding tax and loans. Produces net pay, payslips and 13th month. Status: Draft → Computed → Approved → Released. | `payroll_periods`, `payroll_runs`, `payslips`, `payslip_lines`, `contribution_tables` (rates by effective date; never hard-code them) | **Main consumer of HR3 data** |
| Compensation Planning | Salary grades and ranges per position (`positions.grade` already exists), merit increase cycles with approval | `salary_grades`, `compensation_adjustments` | — |
| HMO & Benefits | Plans, enrollment, dependents | `benefit_plans`, `benefit_enrollments`, `benefit_dependents` | — |
| HR Analytics | Headcount, turnover, time-to-hire and cost-per-hire (HR1), absenteeism and lateness (HR3), training completion (HR2), payroll cost (HR4) | Read-only queries and views | Extend the existing HR3 dashboard |

### 8.3 Separation / Offboarding (new, closes the lifecycle)

No module in the current HR1–HR4 lists covers this. Put it in HR4 Core HCM.

1. **Resignation or termination request.** Uses `separation.request`: own for a resignation, Admin for a termination.
2. **Clearance checklist.** Each owner signs off:
   - Department: equipment returned.
   - HR3: no pending leave or timesheets, claims settled, last attendance closed.
   - IT: accounts.
   - Finance: liabilities.
3. **Exit interview.**
4. **Final pay:** last salary, convertible unused leave, pro-rated 13th month, minus liabilities. DOLE requires release within 30 days.
5. **Certificate of Employment.**
6. **Close the record:**
   - Set `employees.status = 4` (Terminated) and `end_date`.
   - Set `users.is_active = 0`. This blocks HR3 clock-in, because [ensure-active-user.php](../app/Http/Middleware/ensure-active-user.php) already checks `is_active`.

Tables: `separations`, `clearance_items`, `exit_interviews`.

---

## 9. Integration contracts

These are the hand-offs between subsystems. In the recommended single codebase, they're service functions and shared tables. With separate apps, they become authenticated APIs under `/api/v1/…`.

| Event | From → To | Data | What HR3 must do |
| --- | --- | --- | --- |
| `employee.hired` | HR1 → HR3, HR2, HR4 | employee_code, names, email, department, position, contract, hire_date | Create the employee and user, set up leave balances, and add onboarding tasks (face enrollment, first shift) |
| `employee.updated` | HR4 → HR3 | Changed fields (department, position, status) | **Upsert by `employee_code`** (fixes B19). A department change moves manager scope. |
| `employee.separated` | HR4 → HR3 | employee_code, end_date | Block clock-in after end_date, deactivate the account, close the last timesheet, report the leave balance for final pay |
| `timesheet.approved` | HR3 → HR4 | Per employee per period: regular hours, OT, **night differential hours, holiday hours, rest-day hours**, late minutes, undertime, absences | **Add the missing columns** to `timesheet` (it has none of the bold ones today). `timesheet` is keyed by `user_id`, so map to `employees.user_id`. |
| `leave.approved` | HR3 → HR4, HR2 ESS | employee, dates, paid/unpaid days | Already exposed ([hr4ApiLeave.php](../public/api/hr4ApiLeave.php), [leaveApihr2.php](../public/api/leaveApihr2.php)). Add auth. |
| `claim.approved` → `claim.paid` | HR3 → FIN → HR3 | claim reference, amount, payee; then paid_by, paid_at | Already exposed ([claimsApi.php](../public/api/claimsApi.php)). Add auth. |
| `training.scheduled` | HR2 → HR3 | session date/time, participants | Show sessions on the schedule and prevent shift conflicts |
| `probation.attendance_summary` | HR3 → HR1 | late count, absences, anomalies for the probation period | New read function or API for the probation review |

**API rules** for when the subsystems are separate apps:

- Each calling system gets its **own API key** or HMAC secret (the same idea as the SSO token), with its own limited permissions. For example, the HR4 key gets only `timesheet.view` and `leave.view` with scope all.
- Return only the fields the caller needs.
- Log every call.
- Remove `Access-Control-Allow-Origin: *`.

---

## 10. Fix in HR3 before connecting more systems

- [x] ~~**API authentication** on employeesApi, claimsApi, timesheetApi, leaveApihr2, hr4ApiLeave and core1ApiShift.~~ Removed on 2026-11-27: all departments are built in this system and connect through the shared database. (B01 in the improvement guide)
- [ ] **Server-side permission checks** on every approve, delete, export and role-assign endpoint. (B02)
- [x] **SSO:** the Superadmin hub and `hr3/sso-login.php` were removed on 2026-11-21 (not used).
- [ ] **One employee importer only.** Keep the validated [syncEmployee.php](../public/shared/employee/syncEmployee.php) and retire [employeeNewhired.php](../public/shared/employee/employeeNewhired.php), which shows errors, uses `die()` and turns off SSL verification. Make the import **upsert by `employee_code`** inside a transaction. (B19)
- [ ] **Session roles as a list** (`$_SESSION['role_list']`), keeping the old string for old pages.
- [ ] **Timesheet columns for payroll:** `night_diff_hours`, `regular_holiday_hours`, `special_holiday_hours`, `rest_day_hours`, `absent_days`.
- [ ] **Private file storage.** Resumes and government IDs are more sensitive than the current uploads (see [security.md](security.md)).

---

## 11. Build checklist

### Phase 0: Foundations
- [ ] Run the RBAC migration ([§6.7](#67-database-migration)) on a copy of the database first
- [ ] Add `app/Support/system/rbac.php` and load it in `bootstrap/app.php`
- [ ] Load all roles at login
- [ ] Build `public/shared/rbac/`: assign several roles per user, view the matrix
- [ ] Group the sidebar by subsystem ([§13.3](#133-sidebar-code))
- [ ] Create one test account per role
- [ ] Complete the HR3 fixes in [§10](#10-fix-in-hr3-before-connecting-more-systems)

### Phase 1: HR1 hiring pipeline (job posting → hire)
- [ ] Run the HR1 migration ([§7.2](#72-tables))
- [ ] Requisitions: create → approve
- [ ] Job postings: create from requisition → publish → close
- [ ] Careers portal: job list, register with email verification, apply with resume, my applications
- [ ] Pipeline board, application detail, stage history
- [ ] Interviews: schedule, panel, scorecards; interviewers see only their interviews
- [ ] Offers: create → approve (different person) → applicant accepts or declines
- [ ] Pre-employment document upload and verification
- [ ] `HireService` + `hire.php`, then confirm the new employee appears in HR3

### Phase 2: Onboarding and probation
- [ ] Onboarding task templates and task list. Move the chatbot onboarding checklist (`chatbot_workflows`, kind `onboarding`) onto `onboarding_tasks`.
- [ ] Probation reviews at months 3 and 5, with the HR3 attendance summary → regularize (Probationary → Permanent)
- [ ] Email or Discord reminders for due tasks and reviews (reuse the existing notification code)

### Phase 3: HR4 core, payroll and separation
- [ ] Core HCM: job history, transfers and promotions; changes update HR3 scope immediately
- [ ] Add the timesheet payroll columns and compute them from attendance
- [ ] Payroll period → compute from approved timesheets and leave → approve → Finance releases → payslips
- [ ] Contribution and tax tables stored by effective date
- [ ] Separation: request → clearance (HR3 item checks pending records) → final pay → deactivate account

### Phase 4: HR2
- [ ] Competency library and position requirements → assessments → gap report
- [ ] LMS courses, quizzes and certificates
- [ ] Training sessions shown on the HR3 schedule, with conflict checks
- [ ] Succession plans
- [ ] ESS home page that links existing HR3 self-service with payslips and trainings

### Phase 5: Extras
- [ ] Social recognition wall
- [ ] Compensation planning
- [ ] HMO and benefits
- [ ] HR analytics: time-to-hire, turnover, absenteeism, training completion, payroll cost

### Phase 6: Testing and defense
- [ ] Permission tests: for each role, try every page and API by direct URL and confirm the expected allow or deny
- [ ] Ownership tests: change an ID in the URL and confirm you get 403
- [ ] Separation-of-duties tests: try approving your own request, offer or payroll run
- [ ] Run the end-to-end demo below on fake data

---

## 12. End-to-end demo script (for the defense)

1. **Manager** (Kitchen) creates a requisition for 1 Commis Cook → **Admin** approves.
2. **Recruiter** publishes the posting → it appears on the careers page.
3. **Applicant** registers, verifies their email, applies with a resume → receives `APP-2026-00001`.
4. **Recruiter** shortlists → schedules an interview with the Manager and an **Interviewer**.
5. **Interviewer** logs in, sees only that interview and submits a score. **RBAC proof:** change the application ID in the URL → 403.
6. **Recruiter** creates an offer and tries to approve it → blocked. **Admin** approves → the applicant accepts.
7. The applicant uploads requirements → the Recruiter verifies them → **Hire**.
8. The new employee **appears in HR3**, receives a set-password email and gets onboarding tasks. The **HR3 Admin** enrolls their face and assigns a first shift.
9. The employee clocks in (HR3). The Manager approves the timesheet. The **Payroll Officer** runs payroll, the **Admin** approves it, **Finance** releases it, and the employee sees their payslip.
10. At month 3, the probation review shows the HR3 attendance summary → regularize.
11. *(Optional)* The employee resigns → clearance → account deactivated → clock-in is blocked.

---

## 13. Navigation: where each module goes

### 13.1 Sidebar plan

The sidebar gets **one link per module**, grouped under a heading for each subsystem. The other pages of a module go in that module's **tab bar**, the same way `employeeNavbar.php` works today. Each user sees only the links their permissions allow, so an employee's sidebar stays short. The sidebar already scrolls when the list is long.

| Heading | Link | Folder | Opens | Tabs inside the module | Shown when the user has |
| --- | --- | --- | --- | --- | --- |
| Workspace | Dashboard | `timesheet/` | `dashboard.php` | existing | everyone |
| | Employees | `employee/` | `employee.php` | MasterList, Add, plus new **HR4 Core HCM tabs**: 201 File, Job History, Government IDs | non-Employee roles (existing rule) |
| HR1 · Recruitment | Recruitment | `recruitment/` | `requisitions.php` | Requisitions, Job Postings, Careers page ↗ | `recruitment.requisition.create` or `recruitment.job.manage` |
| | Applicants | `applicants/` | `pipeline.php` | Pipeline, Interviews, Offers, Hire | `recruitment.application.view` |
| | Onboarding | `onboarding/` | `tasks.php` | Tasks, Requirements, Templates | `onboarding.task.view` with department or all scope |
| | Probation Reviews | `performance/` | `probation.php` | Due, Submitted, History | `probation.review.submit` or `.approve` |
| | Recognition | `recognition/` | `wall.php` | Wall, My badges | `recognition.post` |
| HR2 · Development | Competencies | `competency/` | `library.php` | Library, Position requirements, Assessments, Gap report | `competency.assess` or `.manage` |
| | Learning (LMS) | `learning/` | `courses.php` | Courses, My learning, Certificates | `learning.course.enroll` or `.manage` |
| | Training | `training/` | `sessions.php` | Sessions, Attendance, Evaluations | `training.session.manage` or `training.attendance.mark` |
| | Succession | `succession/` | `plans.php` | Key positions, Candidates | `succession.plan.view` |
| | Self-Service | `ess/` | `home.php` | Home, Profile requests, My documents, My payslips, Resign | `ess.profile.update` |
| HR3 · Operations | *(existing 5 links, unchanged)* | | | | everyone |
| HR4 · Payroll & HCM | Payroll | `payroll/` | `periods.php` | Periods, Runs, Payslips, Contribution tables | `payroll.run`, `.approve` or `.release` |
| | Compensation | `compensation/` | `grades.php` | Salary grades, Adjustments | `compensation.manage` or `.approve` |
| | Benefits | `benefits/` | `plans.php` | Plans, Enrollments, My benefits | `benefits.enroll` or `.manage` |
| | Separation | `separation/` | `requests.php` | Requests, Clearance, Exit interviews, Final pay | `separation.clearance.sign` or `.approve` |
| | HR Analytics | `analytics/` | `overview.php` | Recruitment, Workforce, Attendance, Training, Payroll | `analytics.view` |
| Administration | User Management | `user/` | `user-profile.php` | existing | Admin (existing rule) |
| | Roles & Permissions | `rbac/` | `roles.php` | Roles, Permission matrix, User assignments | `role.assign` or `rbac.manage` |

Notes:

- Employees view their **payslips** and file their **resignation** from Self-Service. They don't get Payroll or Separation links.
- **`careers/` is not in the sidebar.** Applicants aren't staff and never see it. Link to it from:
  - the Recruitment tab bar ("Careers page ↗"), and
  - the staff login page ([login.php view](../resources/views/auth/login.php)), as "Apply for a job".

### 13.2 The five places to register every new page

| # | Where | What to add | What happens if you skip it |
| --- | --- | --- | --- |
| 1 | `$sidebarLinks` in [resources/views/layouts/navigation.php:37-53](../resources/views/layouts/navigation.php#L37-L53) | The module's sidebar link ([§13.3](#133-sidebar-code)) | Nobody can find the module |
| 2 | `app_navigation_pages()` in [app/Support/system/navigation.php:60](../app/Support/system/navigation.php#L60) | Folder and page names ([§13.4](#134-in-place-navigation-list)) | The link still works, but loads the whole page again: the sidebar flashes and the chatbot resets |
| 3 | `$modules` in `app_navigation_base_path()`, [app/Support/system/navigation.php:48](../app/Support/system/navigation.php#L48) | The folder name, e.g. `'recruitment'` | On some server setups, `app_url()` builds wrong links from pages in the new folder |
| 4 | `public/<folder>/<folder>Navbar.php` | The tab bar for the module's pages ([§13.5](#135-module-tab-bar-and-page-template)) | Users reach the landing page but not the module's other pages |
| 5 | `$SEARCH_PAGES` in [public/include/search-index.php](../public/include/search-index.php) | One entry per page ([§13.6](#136-global-search)) | Global search doesn't find the page |

Optional: call `updateModuleHeartbeat('Recruitment')` at the top of each page, the way [employee.php:9](../public/shared/employee/employee.php#L9) does, so the module appears in System Health.

### 13.3 Sidebar code

In [navigation.php](../resources/views/layouts/navigation.php), replace everything from `$dashboardPath = …` down to the end of the `User Management` `if` block (lines 37–53) with:

```php
$dashboardPath = '/hr3/timesheet/dashboard.php';

// Show a module link when the user has ANY of the listed permissions.
// Until app/Support/system/rbac.php exists, new module links are visible to Admin only.
$canSee = static function (string ...$permissions) use ($roles): bool {
    if (!function_exists('hr_can')) {
        return $roles === 'Admin';
    }
    foreach ($permissions as $permission) {
        if (hr_can($permission)) {
            return true;
        }
    }
    return false;
};
// Staff-side modules: department or all scope, not only "my own records".
$canManage = static function (string $permission) use ($roles): bool {
    if (!function_exists('hr_scope')) {
        return $roles === 'Admin';
    }
    return in_array(hr_scope($permission), ['department', 'all'], true);
};

// [label, landing page, icon, active-path prefixes, visible?]
$hr3Links = [
    ['Time & Attendance', '/hr3/time-attendance/time.php', 'clock', '/hr3/time-attendance/|/hr3/time-check/', true],
    ['Shift & Schedule', '/hr3/shift/assign-shift.php', 'calendar', '/hr3/shift/', true],
    ['Timesheet', '/hr3/timesheet/timesheet.php', 'file', '/hr3/timesheet/timesheet', true],
    ['Leave Management', '/hr3/leave/assign-leave.php', 'leave', '/hr3/leave/', true],
    ['Claims & Reimbursement', '/hr3/claims/view-assign-claim.php', 'wallet', '/hr3/claims/', true],
];
$sidebarSections = [
    'Workspace' => [
        ['Dashboard', $dashboardPath, 'home', '/hr3/timesheet/dashboard.php|/hr3/timesheet/employee_dashboard.php', true],
        ['Employees', '/shared/employee/employee.php', 'users', '/shared/employee/', $roles !== 'Employee'],
    ],
    'HR1 · Recruitment' => [
        ['Recruitment', '/hr1/recruitment/requisitions.php', 'briefcase', '/hr1/recruitment/', $canSee('recruitment.requisition.create', 'recruitment.job.manage')],
        ['Applicants', '/hr1/applicants/pipeline.php', 'user-search', '/hr1/applicants/', $canSee('recruitment.application.view')],
        ['Onboarding', '/hr1/onboarding/tasks.php', 'clipboard', '/hr1/onboarding/', $canManage('onboarding.task.view')],
        ['Probation Reviews', '/hr1/performance/probation.php', 'award', '/hr1/performance/', $canSee('probation.review.submit', 'probation.review.approve')],
        ['Recognition', '/hr1/recognition/wall.php', 'star', '/hr1/recognition/', $canSee('recognition.post')],
    ],
    'HR2 · Development' => [
        ['Competencies', '/hr2/competency/library.php', 'target', '/hr2/competency/', $canSee('competency.assess', 'competency.manage')],
        ['Learning (LMS)', '/hr2/learning/courses.php', 'book', '/hr2/learning/', $canSee('learning.course.enroll', 'learning.course.manage')],
        ['Training', '/hr2/training/sessions.php', 'graduation', '/hr2/training/', $canSee('training.session.manage', 'training.attendance.mark')],
        ['Succession', '/hr2/succession/plans.php', 'trending', '/hr2/succession/', $canSee('succession.plan.view')],
        ['Self-Service', '/hr2/ess/home.php', 'id-card', '/hr2/ess/', $canSee('ess.profile.update')],
    ],
    'HR3 · Operations' => $hr3Links,
    'HR4 · Payroll & HCM' => [
        ['Payroll', '/hr4/payroll/periods.php', 'banknote', '/hr4/payroll/', $canSee('payroll.run', 'payroll.approve', 'payroll.release')],
        ['Compensation', '/hr4/compensation/grades.php', 'percent', '/hr4/compensation/', $canSee('compensation.manage', 'compensation.approve')],
        ['Benefits', '/hr4/benefits/plans.php', 'heart', '/hr4/benefits/', $canSee('benefits.enroll', 'benefits.manage')],
        ['Separation', '/hr4/separation/requests.php', 'door', '/hr4/separation/', $canSee('separation.clearance.sign', 'separation.approve')],
        ['HR Analytics', '/hr4/analytics/overview.php', 'chart', '/hr4/analytics/', $canSee('analytics.view')],
    ],
    'Administration' => [
        ['User Management', '/shared/user/user-profile.php', 'user-plus', '/shared/user/user-profile.php|/shared/user/create-user.php|/shared/user/user-log.php|/shared/user/role-type.php', $roles === 'Admin'],
        ['Roles & Permissions', '/shared/rbac/roles.php', 'shield', '/shared/rbac/', $canSee('role.assign', 'rbac.manage')],
    ],
];
// Hide links whose landing page isn't built yet, then hide empty headings.
foreach ($sidebarSections as $heading => $links) {
    $sidebarSections[$heading] = array_values(array_filter(
        $links,
        static fn (array $link): bool => $link[4] && is_file(app_public_path($link[1]))
    ));
}
$sidebarSections = array_filter($sidebarSections);
```

In the HTML part of the same file, replace the single `Workspace` label and its loop with a loop over the sections. The `<a>` markup is unchanged:

```php
<?php foreach ($sidebarSections as $heading => $links): ?>
    <p class="sidebar-section-label"><?= $escapeSidebar($heading) ?></p>
    <?php foreach ($links as $link): $active = $isSidebarActive($link[3]); ?>
        <a href="<?= app_url() ?><?= $escapeSidebar($link[1]) ?>" class="sidebar-link<?= $active ? ' is-active' : '' ?>" data-route-prefix="<?= $escapeSidebar($link[3]) ?>" title="<?= $escapeSidebar($link[0]) ?>"<?= $active ? ' aria-current="page"' : '' ?>>
            <?= $sidebarIcon($link[2]) ?><span class="sidebar-text"><?= $escapeSidebar($link[0]) ?></span><span class="sidebar-active-dot" aria-hidden="true"></span>
        </a>
    <?php endforeach; ?>
<?php endforeach; ?>
```

The mobile bottom bar picks its links **by position** today: `array_slice($sidebarLinks, $roles !== 'Employee' ? 2 : 1, 5)`. That breaks as soon as links are added above the HR3 ones. Change it to always use the five HR3 shortcuts:

```php
<?php foreach ($hr3Links as $link): $active = $isSidebarActive($link[3]); ?>
```

How this behaves:

- **A link appears only after its landing page file exists.** You can paste the whole list now, and each link shows up when you create that module. There are never broken links.
- Before `rbac.php` exists, new module links show for `Admin` only. Afterwards, they follow permissions.
- A heading with no visible links is hidden.

Add these icons to the `$paths` array inside `$sidebarIcon`. Unknown icon names fall back to the home icon.

```php
'briefcase'   => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/>',
'user-search' => '<circle cx="10" cy="7" r="4"/><path d="M10.3 15H7a4 4 0 0 0-4 4v2"/><circle cx="17" cy="17" r="3"/><path d="m21 21-1.9-1.9"/>',
'clipboard'   => '<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/>',
'award'       => '<circle cx="12" cy="8" r="6"/><path d="M15.5 13 17 22l-5-3-5 3 1.5-9"/>',
'star'        => '<path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1Z"/>',
'target'      => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>',
'book'        => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V2H6.5A2.5 2.5 0 0 0 4 4.5Z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/>',
'graduation'  => '<path d="M22 10 12 5 2 10l10 5Z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/>',
'trending'    => '<path d="m22 7-8.5 8.5-5-5L2 17"/><path d="M16 7h6v6"/>',
'id-card'     => '<rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="8" cy="12" r="2"/><path d="M14 10h4m-4 4h4"/>',
'banknote'    => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
'percent'     => '<path d="M19 5 5 19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
'heart'       => '<path d="M19 14c1.5-1.5 3-3.2 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.8 0-3 .5-4.5 2-1.5-1.5-2.7-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4 3 5.5l7 7Z"/>',
'door'        => '<path d="M13 4h3a2 2 0 0 1 2 2v14M2 20h3m8 0h9"/><path d="M13 4.6v16.2a1 1 0 0 1-1.2 1L5 20V5.6a2 2 0 0 1 1.5-1.9l4-1A2 2 0 0 1 13 4.6Z"/><path d="M10 12v.01"/>',
'chart'       => '<path d="M3 3v18h18"/><path d="M18 17V9M13 17V5M8 17v-3"/>',
'shield'      => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
```

### 13.4 In-place navigation list

**Add a page here only after its file exists.** [tests/navigation-offline.php:70-79](../tests/navigation-offline.php#L70-L79) opens every listed page and fails if a file is missing or isn't a full HTML page. Run `php tests/navigation-offline.php` after each change.

The final list in `app_navigation_pages()` ([app/Support/system/navigation.php:60](../app/Support/system/navigation.php#L60)) will look like this. Add each line as you build that module:

```php
// Existing entry, extended with the HR4 Core HCM tabs
'employee'     => ['employee', 'addemployee', 'departmentType', 'viewPersonalDetails', 'positionType', 'jobHistory', 'governmentIds'],
// HR1
'recruitment'  => ['requisitions', 'postings'],
'applicants'   => ['pipeline', 'application', 'interviews', 'offers', 'hire'],
'onboarding'   => ['tasks', 'requirements', 'templates'],
'performance'  => ['probation'],
'recognition'  => ['wall'],
// HR2
'competency'   => ['library', 'positionRequirements', 'assessments', 'gapReport'],
'learning'     => ['courses', 'course', 'myLearning', 'certificates'],
'training'     => ['sessions', 'attendance', 'evaluations'],
'succession'   => ['plans', 'candidates'],
'ess'          => ['home', 'profileRequests', 'documents', 'payslips', 'resign'],
// HR4
'payroll'      => ['periods', 'run', 'payslips', 'contributions'],
'compensation' => ['grades', 'adjustments'],
'benefits'     => ['plans', 'enrollments', 'myBenefits'],
'separation'   => ['requests', 'clearance', 'exitInterviews', 'finalPay'],
'analytics'    => ['overview'],
// System
'rbac'         => ['roles', 'matrix', 'assignments'],
```

Don't add:

- **`careers/`**: it's public, uses its own session and has no sidebar.
- **Action-only endpoints** such as save, approve, upload, export or AJAX handlers. The comment above the function says the same.

Add the same folder names to the `$modules` list on [line 48](../app/Support/system/navigation.php#L48).

### 13.5 Module tab bar and page template

> **As built:** all module tab bars are defined in one place, `hr_module_tabs_config()` in [app/Support/system/hr.php](../app/Support/system/hr.php).
> Pages call `hr_head()`, `hr_shell_open($heading, $module)` and `hr_shell_close()` (same structure as the template below).
> The actual page list is in `app_navigation_pages()` in [app/Support/system/navigation.php](../app/Support/system/navigation.php).
> The per-folder navbar file shown below is the alternative pattern.

Example: `public/hr1/recruitment/recruitmentNavbar.php`. Every page in the folder includes it.

```php
<?php
// [file, label, Lucide icon, permission]. A tab shows only if the user may use it and the file exists.
$moduleTabs = [
    ['requisitions.php', 'Requisitions', 'file-plus', 'recruitment.requisition.create'],
    ['postings.php',     'Job Postings', 'briefcase', 'recruitment.job.manage'],
];
$currentTab = basename($_SERVER['SCRIPT_NAME'] ?? '');
?>
<nav class="module-nav flex flex-wrap relative" aria-label="Recruitment navigation">
    <?php foreach ($moduleTabs as [$file, $label, $icon, $permission]): ?>
        <?php if (!hr_can($permission) || !is_file(__DIR__ . '/' . $file)) continue; ?>
        <a href="<?= $file ?>" class="nav-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group"<?= $currentTab === $file ? ' aria-current="page"' : '' ?>>
            <i data-lucide="<?= $icon ?>" class="w-4 h-4"></i><span><?= htmlspecialchars($label) ?></span>
        </a>
    <?php endforeach; ?>
    <a href="<?= app_url('/careers/index.php') ?>" target="_blank" rel="noopener"
       class="nav-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
        <i data-lucide="external-link" class="w-4 h-4"></i><span>Careers page</span>
    </a>
</nav>
```

For Core HCM, add the new tabs (201 File, Job History, Government IDs) to the existing `employee` entry in `hr_module_tabs_config()` ([app/Support/system/hr.php](../app/Support/system/hr.php)) instead of making a new tab bar.

**Page template.** This uses the same structure as [employee.php](../public/shared/employee/employee.php). Keep that structure, because in-place navigation relies on the shell markers the sidebar include adds.

```php
<?php
require_once __DIR__ . '/../../bootstrap/app.php';
hr_require('recruitment.job.manage');   // before RBAC exists: if (($_SESSION['roles'] ?? '') !== 'Admin') { http_response_code(403); exit; }
require_once __DIR__ . '/../../config/heartbeat.php';
updateModuleHeartbeat('Recruitment');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Recruitment | Job Postings</title>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script src="https://unpkg.com/lucide@latest"></script>
  <?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden">
  <div class="flex h-full">
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>
    <div class="flex-1 flex flex-col overflow-y-auto">
      <main class="p-6 space-y-4">
        <div class="flex items-center justify-between border-b">
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Recruitment</h2>
          <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
        </div>
        <?php include __DIR__ . '/recruitmentNavbar.php'; ?>
      </main>
      <div class="page-panel bg-white shadow-md rounded-2xl p-6 w-full mx-auto">
        <!-- page content -->
      </div>
    </div>
  </div>
  <script>lucide.createIcons();</script>
</body>
</html>
```

If a page uses Tailwind classes that no existing page uses, run `npm run build:css` afterwards.

### 13.6 Global search

Add one entry per page to `$SEARCH_PAGES` in [search-index.php](../public/include/search-index.php):

```php
/* ================= HR1 RECRUITMENT ================= */
[
    "title" => "Job Postings",
    "keywords" => ["job", "posting", "vacancy", "hiring", "recruitment"],
    "url" => app_url('/hr1/recruitment/postings.php'),
    "roles" => ["Admin"],
    "permission" => "recruitment.job.manage"
],
```

[search.php](../public/include/search.php) currently filters by the single `$_SESSION['roles']` string. Once RBAC exists, update it to check the permission when an entry has one:

```php
require_once __DIR__ . '/../../app/Support/system/rbac.php';
// inside the loop, replacing the role check:
$allowed = isset($page['permission']) ? hr_can($page['permission']) : in_array($role, $page['roles'], true);
if (!$allowed) {
    continue;
}
```
