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

## How entries are written (`app/Support/system/audit.php`)

1. **Named entries.** After a successful action, code calls
   `app_audit('leave.request.approve', ['description' => ..., 'details' => [...], 'before' => [...], 'after' => [...]])`.
   `hr_audit()` in `app/Support/system/hr.php` forwards to it. Only fields that changed between `before`
   and `after` are kept. Named entries exist for sign-in/out, leave, claims, timesheet and shift
   request decisions, employee add/edit/delete, and the HR1/HR2/HR4 actions that already called `hr_audit()`.
2. **Request safety net.** `bootstrap/app.php`, and `app/Support/system/audit-request.php` in endpoints
   without the bootstrap (APIs, mobile API, AJAX, sign-in flows), record every request that
   changes something: any POST/PUT/PATCH/DELETE, and GET links such as `?action=Approved` or
   `?delete=…`. Reads, searches, polling, heartbeats and chat messages are skipped. The entry
   uses the page's own success or error message (`hr_flash`, `$message`/`$messageType`, the sign-in
   page's `$errors`) and is skipped when the same request already wrote a named entry.

**New PHP endpoint without the bootstrap?** Add this as its first line, or
`tests/audit-trail.test.cjs` fails. The same line also runs the form token check
(`app/Support/system/csrf-guard.php`; refusals are logged as `security.csrf_blocked`):

```php
require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
```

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

`npm test` sets `HR3_AUDIT_DISABLED=1` (`tests/test.env`) so test runs never add entries.
