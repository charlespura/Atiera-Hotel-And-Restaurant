# Audit trail

Every change a user makes is recorded: adding, editing and deleting records, approvals and
rejections, uploads, sign-ins (including failed and blocked ones), sign-outs and session timeouts.
Admins see it under **Administration › Audit Trail** (`/shared/rbac/audit-trail.php`).

## Setup

Import `database/migrations/20261124_audit_trail.sql` once (safe to import again). It adds columns
and indexes to the existing `user_audit_logs` table, creates the `audit.view` permission for
Super Admin and Admin, and blocks editing of entries with a database trigger. Before the import,
actions are still recorded (the extra fields go into `details`) and the page shows a reminder.

Optional `.env` setting: `AUDIT_RETENTION_DAYS` (default `365`, minimum `30`, `0` keeps everything).

## How entries are written (`app/System/audit.php`)

1. **Named entries.** After a successful action, code calls
   `app_audit('leave.request.approve', ['description' => ..., 'details' => [...], 'before' => [...], 'after' => [...]])`.
   `hr_audit()` in `app/System/hr.php` forwards to it. Only fields that changed between `before`
   and `after` are kept. Named entries exist for sign-in/out, leave, claims, timesheet and shift
   request decisions, employee add/edit/delete, and the HR1/HR2/HR4 actions that already called `hr_audit()`.
2. **Request safety net.** The `AuditRequest` middleware records every request that changes something: any
   POST/PUT/PATCH/DELETE. Reads, searches, polling, heartbeats and chat messages are skipped. The entry uses the
   page's own success or error message and is skipped when the same request already wrote a named entry. Laravel's
   CSRF check guards every form; `tests/Feature/AuditTrailTest.php` covers both.

## What is never stored

- Passwords, codes (OTP, 2FA, verification, recovery), tokens, CSRF values, reCAPTCHA answers,
  PINs and the claims money password are saved as `[hidden]`.
- SSS, TIN, PhilHealth, Pag-IBIG, bank and account numbers keep only their last 4 characters.
- Uploaded files are listed by name and size only; base64 data is replaced by its length.

## Who did it

- Signed-in users: name and role at the time (kept even if the account is deleted later).
- Mobile app calls: the account whose `user_id` the app sent.
- Outside systems calling `public/api/*` without a session: "Outside system" plus the calling host.
- Scheduled jobs: "System". Visitors on the sign-in page: the username they typed.

Test runs never add entries to the live audit trail: they use their own test database.
