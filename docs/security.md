# Security in ATIERA

What protects the system today, for every department, and the code behind each part. This replaces the older "HR3
Security Notes", which described the plain-PHP pages from before the move to Laravel 13.

## 1. The web root

- The web server's document root is `public/`. Code, `.env`, `storage/`, `database/`, `vendor/` and the docs live
  outside it. The Docker site (`docker/apache/hr3.conf`) denies the project folder and allows only `public/`.
- For XAMPP, where the project folder itself is served, `public/.htaccess` refuses dot files, the code folders
  (`app`, `bootstrap`, `database`, `docs`, `resources`, `storage`, `tests`, `vendor` and others), `composer.json`,
  `package.json` and the old service-account key file names. [public-root.md](public-root.md) explains the layout.
- Old upload folders never run a script: `.htaccess` refuses `.php`, `.phar`, `.cgi`, `.py`, `.sh` and similar files
  there, and the old private HR upload folders answer 404.
- PHP errors go to the log, not the page, unless `APP_DEBUG=true`. Secrets (database, mail, Groq, reCAPTCHA, encryption
  keys) come from `.env`, not from the code.

## 2. Signing in

Full details: [login-security.md](login-security.md). Code: `app/Support/Auth/LoginSecurity.php`,
`app/Http/Controllers/Auth/`, `routes/auth.php`.

- **Ways in:** password, passkey (`lbuchs/webauthn`), Remember me on a trusted browser, Quick sign-in with a code
  approved from a signed-in device, and QR sign-in. All of them finish in `LoginSecurity::completeLogin()`, which
  gives the browser a new session ID.
- **Locks:** 5 wrong passwords or codes for one account in 5 minutes lock that account for 5 minutes. 30 failures from
  one IP address in 15 minutes block that address for 15 minutes.
- **reCAPTCHA** after 2 failures. If Google cannot be reached, the sign-in is refused.
- **No account guessing:** the password is checked before anything about the account is shown, and an unknown name
  takes as long as a wrong password.
- **Second step:** an authenticator code on every password sign-in when 2FA is on, or a 6-digit email code on a new
  browser when it is off. Ten one-time recovery codes are stored as hashes.
- **Required 2FA** for roles with the `security.2fa.required` permission. In the current data that is Super Admin,
  Admin, HR3 Admin, Payroll Officer, Finance, Finance Manager and Accountant. Until they set it up, they can open only
  **Sign-in & security**. The shared demo accounts (`demo.*`) are exempt.
- **Trusted browsers and Remember me:** only SHA-256 hashes of the cookie secrets are stored. The Remember me secret
  changes on every use, and an old one coming back ends that browser's sessions.
- **Alerts:** a sign-in from a new browser sends a bell notification and an email with a **This wasn't me** button,
  which signs the account out everywhere.
- **Passwords** are stored with PHP's `password_hash()`. Password reset emails are limited to 10 requests an hour per
  IP address and 3 an hour per email address.
- **Local mode** (`APP_ENV=local`) skips reCAPTCHA, email codes, the authenticator step and forced 2FA setup, so
  development stays quick. A live server must run with `APP_ENV=production`.

## 3. Sessions

Code: `app/Http/Middleware/EnsureSessionIsValid.php` (the `session.checks` middleware on every signed-in route).

- **Idle timeout:** 15 minutes by default. The Super Admin can set 5 to 60 minutes in **Settings → Session timeout**
  (saving it asks for the password again); roles that must use 2FA are capped at 15. Background polling, such as the
  notification bell, does not count as activity.
- **"Still there?" warning:** one minute before the timeout, a box shows a countdown with **Stay signed in** and
  **Sign out now**. With no answer, the browser signs out. While someone types a long form without loading a page, the
  browser sends a quiet keep-alive ping so they are not signed out mid-form
  (`resources/js/components/shell/idle-warning.tsx`, `resources/js/lib/idle-timer.ts`).
- **Ended elsewhere:** sign out, **Sign out all other sessions**, removing a trusted browser, a password change and
  "This wasn't me" end the session on its next click. Sessions are stored by the SHA-256 of the session ID.
- **Held pages:** an account that must change its password or set up 2FA can open only those pages. A turned-off
  account is signed out at once.
- **Cookies:** HttpOnly and SameSite=Lax (`config/session.php`). Set `SESSION_SECURE_COOKIE=true` on HTTPS.
- **Headers** on signed-in pages: `X-Frame-Options: SAMEORIGIN`, `frame-ancestors 'self'`, `nosniff`,
  `strict-origin-when-cross-origin`, and `Strict-Transport-Security` on HTTPS.
- **Signing out** happens only on a POST with the form token. Opening `/logout.php` as a link only shows a
  "Sign out?" button.

## 4. Form tokens (CSRF)

Laravel's CSRF check runs on every POST, PUT, PATCH and DELETE in the web routes. The React pages send the token
automatically, so a form posted from another website is refused.

## 5. Who can do what

Code: `app/Support/Access.php`, `app/Http/Middleware/RequireAnyPermission.php`, and the `permission:` middleware in
`routes/departments/*.php`.

- Every staff page and action names the permissions it needs, for example `permission:payroll.approve`. The page list
  in `resources/data/pages.php` keeps the sidebar and the routes in step.
- Each permission is held with a **scope**: the person's own records, their department, or everyone. Lists and
  searches are filtered by that scope in the database query, not only hidden on the page.
- Roles and permissions are edited in **Administration → Roles & Permissions**. The demo data has 25 roles and 158
  permissions.
- Approvals follow the same rules: nobody approves their own request, department approvers see their department, and
  an approver who is away can name a backup.
- The guest website, careers site and kiosk have their own sessions and no staff access.

## 6. Confirming identity before sensitive actions (step-up)

Code: `app/Http/Middleware/RequireStepUp.php`, `app/Http/Controllers/Shared/StepUpController.php`,
`resources/js/components/shell/step-up-dialog.tsx`.

- Some actions ask for the password again, in a dialog on the same page, before they run. A correct password is good
  for **5 minutes**. Five wrong passwords in 15 minutes block step-up for 15 minutes. Each try is in the audit trail.
- Routes with the `step-up` middleware today: posting and reversing journal entries, approving, rejecting and
  releasing payment vouchers (FIN); approving and sending back payroll, completing a separation (HR4); approving a
  purchase request or a job requisition over budget (LOG1, HR1); changing office locations, kiosks and network
  settings (HR3); changing approval limits and the session timeout (Settings).
- **HR3 claims:** claim amounts stay hidden until the person enters their login password, and the same 5-minute window
  applies (`app/Hr3/Claims/ClaimsLock.php`). Hidden amounts are never sent to the browser.

The old NFC tap and the separate claims verification page from the plain-PHP app are gone; this password confirmation
replaced them.

## 7. Report exports

Code: `app/Support/Exports/ProtectedExport.php`. Details: [report-exports.md](report-exports.md).

- Every PDF, Excel and CSV export gets an ID (`EXP-YYMMDD-XXXX`) printed on the file with the name of the person who
  made it, and is recorded.
- An admin sets each report's protection in **Settings → Export protection**: no password, a one-time password, or a
  one-time password after confirming identity.
- PDFs are locked with the password. Excel and CSV files come inside a ZIP locked with AES-256. The password is stored
  encrypted so an admin can look it up, and the locked file is deleted after 24 hours.

## 8. Files and personal data

Code: `app/Support/Files/UploadStore.php`, `app/Support/PrivateFile.php`, `app/Support/FieldCrypto.php`.

- Staff documents (leave and claim attachments, onboarding and records files) are stored outside `public/` and sent
  only after the page's permission check. Stored names are random, and only names the upload code wrote are accepted.
- Uploads are checked by extension, real file type and size. PDFs with scripts, launch actions or embedded files are
  refused, and so are macro-enabled or oversized Word files. Photos are decoded and saved again, which drops anything
  hidden in them. When ClamAV (`clamdscan`) is installed, every upload is virus-scanned.
- Government ID numbers, bank account numbers, applicant ID numbers and 2FA secrets are encrypted in the database with
  AES-256-GCM, using `HR_DATA_KEY` from `.env`. `php artisan atiera:encrypt-sensitive-data` encrypts older plain values.
- Files from the old app that are still in public folders can be moved into private storage with
  `php artisan hr3:private-files --apply`.

## 9. Audit trail

Code: `app/Support/Audit/AuditTrail.php`, `app/Http/Middleware/AuditRequest.php`. Details:
[audit-trail.md](audit-trail.md).

- Every request that changes something is recorded, plus named entries for sign-ins, sign-outs, approvals and other
  decisions, with who did it and what changed.
- Passwords, codes, tokens and similar fields are saved as `[hidden]`. SSS, TIN, PhilHealth, Pag-IBIG, bank and
  account numbers keep only their last 4 characters.
- Entries are written on a separate database connection, so they survive when the action itself is rolled back. A
  database trigger blocks edits to entries. `AUDIT_RETENTION_DAYS` (default 365) sets how long they are kept.
- Admins read it under **Administration → Audit Trail** (`audit.view` permission).

## 10. ATIERAbot and the kiosk helper

Code: `app/Http/Controllers/Shared/ChatbotController.php`, `app/Shared/Chatbot/`. Details:
[chatbot-responsible-ai.md](chatbot-responsible-ai.md).

- Only signed-in staff can use it. Messages are limited to 4,000 characters and 15 a minute per session.
- The AI cannot query the database. It can only call fixed read-only tools, which run with the signed-in person's own
  permissions and scope. Salaries, claim amounts, bank and ID numbers, passwords and addresses are left out of the
  tool results, so they never reach the AI provider.
- It never changes data by itself. A change is shown as a preview written by the server, and only the person's
  **Confirm change** button saves it, after the permission check runs again. Previews expire after 10 minutes.
- Text in documents and tool results is treated as data, not as instructions. Provider errors are replaced with plain
  messages.
- The guest kiosk's helper only reads menus, prices and free rooms. Nothing is paid at the kiosk, and the guest's own
  tap sends each order or request.

## 11. Guest sites and clock-in kiosks

- The guest website, careers site and "Sign-in help" form limit how often one browser or address can send requests.
- Face clock-in works only on registered kiosk devices. An admin can also require an allowed office network (IP
  addresses or ranges) and an office location with a radius in meters. Face clock-in tries are rate limited.
- The face service runs on the server itself (`python/face_service`), and face photos are stored privately.

## 12. Backups

Every night `php artisan backup:run` saves the whole database, compressed and encrypted with AES-256-GCM, then restores
it into a test database to prove it works. A changed, cut or swapped file is refused. Details: [backups.md](backups.md).

## 13. Before a live server

1. `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, `SESSION_SECURE_COOKIE=true`.
2. Point the document root at `public/`.
3. Set `HR_DATA_KEY` (and `BACKUP_KEY` for a separate backup key), and keep a copy of `.env` somewhere safe. Without the
   key, encrypted fields and backups cannot be read.
4. Add the reCAPTCHA keys and the `MAIL_*` settings, so reCAPTCHA, email codes and sign-in alerts work.
5. Keep the queue worker and the scheduler running ([setup.md](setup.md), part 6).
6. Install ClamAV if uploads should be virus-scanned.
7. Remove the demo data and its shared demo accounts.
8. Run `php artisan hr3:private-files --apply` once if the server still has files from the old app.

The findings from the November 2026 review of the old PHP pages are kept in
[archive/security-audit.md](archive/security-audit.md).
