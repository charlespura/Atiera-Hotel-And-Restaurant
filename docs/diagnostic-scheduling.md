# HR4 Diagnostic Scheduling

Built on 2026-11-29. Employees book their annual physical exam (APE) or executive check-up at a partner clinic. HR approves the request, and the system emails the clinic a referral slip. HR then records the clinic's confirmation. After the check-up the employee uploads the signed routing slip, and HR encodes the clinic's statement of account (SOA). The process follows a "Digital Diagnostic Scheduling" functional specification, with ATIERA's own clinics, packages, signatories and numbering.

| Part | File |
| --- | --- |
| Rules (Ref #, package, signatory, referral slip PDF, clinic email) | [app/Hr4/Diagnostics/diagnostics.php](../app/Hr4/Diagnostics/diagnostics.php) |
| Schedule requests list and the request page with every step's action | [/hr4/diagnostics/requests.php](../public/hr4/diagnostics/requests.php) |
| New scheduling form (also edits and resubmits a returned request) | [/hr4/diagnostics/new.php](../public/hr4/diagnostics/new.php) |
| Clinic setup: branches, packages, signatories and email copies | [/hr4/diagnostics/setup.php](../public/hr4/diagnostics/setup.php) |
| Reports & billing analytics, CSV / Excel export, print | [/hr4/diagnostics/reports.php](../public/hr4/diagnostics/reports.php) |
| Referral slip, routing slip and signature downloads (checked) | [public/hr4/diagnostics/file.php](../public/hr4/diagnostics/file.php) |
| Tables, permissions, sample clinics and packages | [20261208_diagnostic_scheduling.sql](../database/migrations/20261208_diagnostic_scheduling.sql) |
| Demo requests and demo birth dates / their removal | [20261208_diagnostic_seed.sql](../database/seeds/20261208_diagnostic_seed.sql), [20261208_diagnostic_seed_remove.sql](../database/seeds/20261208_diagnostic_seed_remove.sql) |
| Tests | `tests/Feature/Hr4/Diagnostics/DiagnosticsTest.php`, `tests/Database/Hr4DiagnosticsTest.php` |

Sidebar: **HR4 · Payroll & HCM → Diagnostic Scheduling**. Employees also find it as **Self-Service → Check-ups**, and HR finds it as **Benefits → Diagnostic scheduling**.

## The process

| Step on the tracker | Status | Who | What happens |
| --- | --- | --- | --- |
| 1. Submitted | For Approval | Employee | Picks a clinic (searchable list of active branches) and a date (today or later). Name, age, gender, position, cost center, mobile and email come from the employee profile. Mobile and email can be changed for this request. The system gives it a Ref # and notifies HR. Only one open request per employee. |
| | Returned | HR | HR sends it back with remarks (required). The employee edits the form and resubmits it (back to For Approval), or cancels it (Cancelled). |
| 2. Approved & Referred | Approved - Pending Confirmation | HR | **Approve & auto-generate referral slip**: the package is picked from the position (HR can choose another), the referral slip PDF is made, and it is emailed to the clinic branch with HR and the employee in CC. A receipt shows the Ref # (with Copy), the To and the CC addresses. Nobody can approve their own request. |
| 3. Endorsed | Confirmed / Endorsed | HR | One of three actions, depending on the clinic's reply:<br>• **Confirm endorsement**: the clinic accepted the date.<br>• **Reschedule date**: either "Direct update & confirm endorsement" (new date, slip regenerated and re-sent, status Confirmed / Endorsed) or "Return to patient for confirmation" (status Returned with the proposed date filled in on the form).<br>• **Change diagnostic center**: active branches in A–Z order, an optional new date and a reason. The slip is regenerated and sent to the new branch. |
| 4. Check-up Completed | Completed | Employee | Enters the actual check-up date (today or earlier) and uploads the signed routing slip (PDF, JPG, PNG, DOC or DOCX, up to 10 MB). HR billing is notified. |
| 5. HR Billed | Billed / Closed | HR | **Save SOA details & close request**. All four fields are required: SOA number, SOA date (not before the check-up), billing amount, and payment due date (not before the SOA date). |

Every step adds a line to the request's **History**. The newest remark is shown as **Latest remarks / audit note**. The employee gets a bell notification for each step, and by email too if their notification preferences allow it. Each step is also in the audit trail (module "Diagnostic scheduling"). Every status change checks the status it expects, so two people cannot act on the same request at once.

## ATIERA's data in place of the spec's

| Spec | ATIERA |
| --- | --- |
| Hi-Precision branches | Five sample clinics: CareFirst Diagnostics (Cubao, Ortigas, BGC) and MetroScan Medical Center (Ermita, plus an inactive Alabang branch). They are fictional, and their `.example` email addresses never receive mail. HR edits them in Clinic setup. |
| Package A (managers), Package B (supervisors) | **A – Executive** (managers and up), **B – Supervisor**, and **C – Standard APE / Food handler** for rank-and-file staff. Package C covers the tests kitchen, F&B and housekeeping staff need for their health certificate. Test lists are editable. The tier comes from the salary grade (SG-4+ manager, SG-3 supervisor) and the job title, whichever is higher. |
| Ref # `DS2601010000001` | `DS` + YYMMDD + department code + 7-digit running number, e.g. `DS261129KIT0000012` (Kitchen). |
| HR Manager signs; if the HR Manager is the patient, a higher official signs | Clinic setup → Signatories: the employee who signs (default: the HR Manager) and an alternate (default: General Manager), each with an optional e-signature image (PNG/JPG). |
| Email to the clinic's endorsement inboxes, CC HR | To the branch email (plus an optional clinic corporate inbox), CC the HR addresses in Setup and the employee. The PDF `REF-<Ref #>.pdf` is attached. The queue worker sends it; if every try fails, the HR approvers get a bell notification to send the slip themselves. "Kindly bill to ATIERA Hotel & Restaurant". |
| Wilcon Omnibus profile | The ATIERA employee record (HR1/HR4 201 file). |

On localhost (`APP_ENV=local`) no email is sent. The page shows a "Local dev mode" link to the referral slip instead, the same as the other emails. Referral slips, routing slips and signatures are stored in `storage/private/hr/diagnostics/` (never under `public/`). They can be downloaded only by the employee and by HR with access to the request.

## Roles

| Permission | Who | Scope |
| --- | --- | --- |
| `diagnostic.request` | Employee role (every staff account) | own |
| `diagnostic.approve` | Admin, Super Admin | all |
| `diagnostic.setup` | Admin, Super Admin | all |
| `diagnostic.bill` | Admin, Super Admin | all |

These follow the Benefits page (`benefits.manage`). Give another role these permissions in **Roles & Permissions** if, for example, a Benefits officer should handle check-ups.

## Reports & billing analytics

Filters: date from / to on the schedule date ("Date to" earlier than "Date from" is ignored with a warning), diagnostic branch, cost center, status. The page shows:

- Totals: requests, completed / billed check-ups, unbilled (waiting for the SOA, with a link to them), and the total billed SOA amount.
- **Utilization & cost** by cost center and by diagnostic branch: requests, completed, billed total.
- **Detailed diagnostic & SOA ledger**: Ref #, patient, cost center, branch, schedule date, actual check-up, status, SOA #, SOA date, amount, due date, with the grand total.

**Export CSV** / **Excel** use the shared report export (report key `diagnostics`). Each export is logged and watermarked, and it is password-protected by default because it holds medical and billing data. Admins change this in Settings → Export protection. **Print report** prints the page without the filters.

## Install

```sh
mysql -u root atiera_db < database/migrations/20261208_diagnostic_scheduling.sql
# optional demo data (needs the HR demo seed):
mysql -u root atiera_db < database/seeds/20261208_diagnostic_seed.sql
```

Both are safe to run more than once. Signed-in users get the new permissions on their next page load, so there is no need to sign out. To try it with the demo accounts (password `Demo@12345`): sign in as `demo.employee` (Ella, Kitchen Steward, Package C) to file a request, then as `demo.admin` (Hana, HR Manager) to approve, endorse and bill it. Hana is also the signatory, so a request Hana files herself must be approved by another admin, and it is signed by the General Manager. Live servers need `MAIL_*` in `.env` for the clinic emails.

## Tests

```sh
php artisan test tests/Feature/Hr4/Diagnostics
```

These checks run in the feature tests: page guards, permissions in the migration, the Ref # / name / age / package-tier rules, the process guards (no self-approval, remarks to return, owner-only completion, SOA date order, status-checked updates), private files, and registration in the sidebar, tabs, bookmarks, notifications, audit, export and system status.
