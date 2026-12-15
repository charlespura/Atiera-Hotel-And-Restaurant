# HR3 Security Notes

The web root is `public/`; URL paths below map to files inside it unless an internal source path is given. Configuration, environment files, service-account keys, dependencies and generated reports stay outside that root. Existing public uploads retain their direct-download behavior. Apache blocks executable upload extensions, but confidential file access still needs application authorization. See [deployment instructions](public-root.md).

This document summarizes the security features and security concerns visible in the PHP code under `AtieraHotelAndRestaurant`.

## 1. Authentication Controls

Staff sign-in is described in full in [login-security.md](login-security.md). In short:

- Password, passkey, Remember me, Quick sign-in and QR sign-in all finish in `app_auth_complete_login()` (`app/System/login-security.php`), which issues a new session ID.
- Separate locks per account (5 wrong passwords or codes in 5 minutes) and per IP address (30 failures in 15 minutes); reCAPTCHA after 2 failures.
- The password is checked before any account state is shown; unknown names take as long as wrong passwords.
- 2FA (authenticator app, single-use codes, recovery codes) on every password sign-in when it is on; required for Super Admin, Admin, HR3 Admin, Finance, Finance Manager, Accountant and Payroll Officer.
- Email codes for new browsers (10 minutes, 5 tries); trusted browsers and Remember me stored as SHA-256 hashes, Remember me rotated on every use with copied-cookie detection.
- Session list with remote sign-out; "This wasn't me" links in new-sign-in emails; password changes and resets sign out other sessions.
- Form tokens on every sign-in form; session cookies HttpOnly, SameSite=Lax, Secure on HTTPS, strict mode; no framing by other sites.

### `logout.php`
- Ends this session in the session list and updates the login record.
- Turns Remember me off on this browser (not on an idle timeout); the browser stays trusted.
- Signs out only on a POST with the form token. The Sign out buttons post; opening the link shows a "Sign out?" button, so other websites cannot sign anyone out.

The retired mobile app's endpoints (`mobileAppApi/`, including its separate password login) were removed on 2026-11-29.

## 2. Session And Access Control

### `bootstrap/app.php` and `resources/views/layouts/sidebar.php`
- Redirects unauthenticated users to login.
- Enforces 15-minute inactivity timeout.
- Destroys session after inactivity.
- Protected native pages load the shared bootstrap before request handling.

### Form tokens (CSRF) on every page
- `app/System/csrf-guard.php` refuses any POST from a signed-in session without the session's form token (`_token` field or `X-CSRF-Token` header). It runs from `bootstrap/app.php` and `app/System/audit-request.php`, so the old HR3 pages are covered too.
- `public/assets/js/csrf.js` adds the token to same-site forms, `fetch()` and `XMLHttpRequest`. Links marked `data-hr-post` (delete buttons, Sign out) are sent as a POST.
- Nothing changes data from a plain link. Refused requests are written to the audit trail as `security.csrf_blocked`.

### Other protected pages
- Many pages check `$_SESSION['user_id']` before rendering.
- Many module pages check role values such as `Admin`, `Manager`, and `Employee`.
- Manager access is often scoped to the manager's own department.

### Role-based controls found in the code
- Admin-only actions in notifications, claims approval, module management, and monitoring pages.
- Manager department scoping in employee, leave, shift, claims, dashboard, and timesheet flows.
- Employee-only self-service paths for personal requests and profiles.

## 3. MFA, Device Trust, And Extra Verification

### `shared/user/setting.php`
- Users can enable or disable 2FA.
- Generates Google Authenticator secret and QR code.
- Generates recovery codes and hashes them before storage.
- Deletes recovery codes when 2FA is disabled.

### Trusted-device flow
- `index.php` stores device trust data and expiry.
- `include/verify_device.php` checks trusted-device validity.
- Device verification code is emailed for new devices.

### NFC / secondary verification
- `include/nfc.php` generates one-time NFC token records.
- `include/check_nfc_status.php` validates active NFC session state.
- The claims pages (`hr3/claims/claims.php`, `view-assign-claim.php`, `employee-claims-detail.php`, `claims-view.php`) ask for the password or an NFC tap before showing claim data (`app/Hr3/Claims/claims-lock.php`), and amounts stay hidden until the password is entered again.
- Verification sessions expire after 5 minutes.

## 4. Password Handling

### Good controls
- Passwords are stored using `password_hash(...)`.
- Password checks use `password_verify(...)`.
- Password reset and change pages update hashed passwords.
- Recovery codes are hashed before storage.

### Related files
- `shared/user/change-password.php`
- `shared/user/forgot-password.php`
- `shared/user/reset-password.php`
- `shared/user/create-user.php`

## 5. Email Verification And Recovery

### `shared/user/verify-email.php`
- Verifies email via token with expiry.
- Clears token after successful verification.

### `shared/user/forgot-password.php`
- Generates password reset token.
- Stores token with expiration.
- Sends recovery email.
- Clears stale verification/reset tokens before issuing new one.

## 6. Data Access Protection

### Prepared statements
- Many critical queries use prepared statements.
- This is visible in login, leave, claims, settings, notification, and API code.

### Department scoping
- Manager views are frequently limited to the manager's department.
- This reduces overexposure of employee data.

### Sensitive report protection
- Timesheet reporting uses report password protection.
- Claims amount viewing uses password or NFC re-verification.
- Session-based reveal/hide behavior exists for claim amounts.

## 7. Notifications, Logging, And Monitoring

### Logging
- Login activity is stored in `user_logins`.
- Failed/locked login attempts are stored in `login_attempts`.
- Email notifications can be logged.
- Discord notifications can be logged.

### Monitoring
- `shared/settings/system-health.php` reports:
  - disk usage
  - memory usage
  - main DB status
  - employee DB status
  - module heartbeat
  - API heartbeat
  - mobile API heartbeat

### Module/API heartbeat
- Multiple pages call heartbeat functions.
- This gives visibility into whether modules and APIs are still active.

## 8. File Upload Security Present In Code

### Upload usage
- User reference images.
- Leave attachments.
- Claim attachments.

### Existing controls observed
- Upload handling checks for upload error codes.
- Files are moved into dedicated upload directories.

### Gaps observed
- I did not see strong server-side MIME validation everywhere.
- I did not see strict extension allowlists everywhere.
- I did not see antivirus or content scanning.
- Public upload paths may expose files directly if web server rules are loose.

## 9. Security Risks Visible In The Code

These are not protections. These are risks that were visible in the old plain-PHP files (November 2026). Most were fixed during the move to Laravel; see the [archived security audit](archive/security-audit.md) for what was found then and [improvement-guide.md](improvement-guide.md) for what is open now.

### Hardcoded secrets and credentials
- `index.php` contains a hardcoded Google reCAPTCHA secret.
- `shared/user/create-user.php` contained hardcoded Face++ API credentials. Face++ was removed on 2026-11-30; clock-in now uses the local face service in `python/face_service/`.
- `shared/user/setting.php` contains hardcoded Discord client ID and callback details.
- `shared/settings/system-health.php` contains live-looking database credentials directly in code.
- JSON key files such as `firebase-admin-key.json` and `vision-api-sa.json` remain in the private project root, outside `public/`.

### Debug mode in production-facing code
- Many files use:
  - `error_reporting(E_ALL);`
  - `ini_set('display_errors', 1);`
- If enabled in production, this can leak stack traces, SQL errors, paths, and sensitive data.

### Potential SQL injection risk in some modules
- A lot of the code uses prepared statements correctly.
- But some files also build SQL with string concatenation in places.
- Example patterns appear in dashboard filters, claims queries, and some reporting/filter logic.
- Those spots should be reviewed line by line and converted to parameterized queries.

### Secrets and backups under AtieraHotelAndRestaurant
- System-health backups are written to private `storage/backups/`.
- Secret JSON keys and `.env` are outside `public/`; the compatibility Apache rules also deny direct requests for them.
- If web server rules are misconfigured, these files could become downloadable.

### External API fallback and credential spread
- Multiple integrations exist:
  - Face++ (removed on 2026-11-30; replaced by the local face service in `python/face_service/`)
  - Firebase
  - Discord
  - email services
- Centralized secret management is not consistently applied across the codebase.

## 10. Recommended Security Improvements

### High priority
- Move all secrets out of source files and into environment variables.
- Remove or protect secret files from the web root.
- Disable `display_errors` outside local development.
- Review all raw SQL concatenation and replace it with prepared statements.
- Restrict direct access to backup files and upload directories.

### Medium priority
- Done (29 Nov 2026): CSRF protection for all state-changing POST requests (section 2, "Form tokens").
- Add stronger file upload validation:
  - extension allowlist
  - MIME verification
  - randomized safe filenames
  - storage outside web root when possible
- Add rate limiting on password reset, 2FA verification, and NFC-related flows.
- Add centralized authorization helpers instead of repeating session checks manually.

### Operational priority
- Rotate any exposed credentials that are currently hardcoded in the repository.
- Audit whether `.env`, JSON service keys, and backup files are accessible via HTTP.
- Review session cookie flags:
  - `HttpOnly`
  - `Secure`
  - `SameSite`
- Audit logging: done (2026-11-24). Every add, change, delete, approval, rejection, sign-in and sign-out is recorded; see `docs/audit-trail.md`.

## 11. Overall Assessment

The application already implements several meaningful security controls:
- login attempt tracking
- lockouts
- email verification
- trusted-device checks
- 2FA
- recovery codes
- inactivity timeouts
- role-based restrictions
- secondary verification for sensitive claims data

But the codebase also shows important security weaknesses:
- hardcoded secrets
- debug output enabled in many files
- mixed query safety practices
- existing directly served uploads requiring access review

So the system has a real security foundation, but it should not be treated as hardened until the exposed-secret and unsafe-deployment issues are fixed.

