# HR3 Security Notes

The web root is `public/`; URL paths below map to files inside it unless an internal source path is given. Configuration, environment files, service-account keys, dependencies and generated reports stay outside that root. Existing public uploads retain their direct-download behavior. Apache blocks executable upload extensions, but confidential file access still needs application authorization. See [deployment instructions](public-root.md).

This document summarizes the security features and security concerns visible in the PHP code under `AtieraHotelAndRestaurant`.

## 1. Authentication Controls

### `index.php`
- Session-based login flow.
- Supports login by username or email.
- Uses Google reCAPTCHA during login.
- Uses hashed password verification.
- Logs login attempts into `login_attempts`.
- Locks login after repeated failed attempts.
- Tracks lock state by:
  - user
  - attempted username
  - IP address
- Sends device verification codes for untrusted devices.
- Supports trusted-device tokens with expiry.
- Requires email verification before access.
- Supports Google Authenticator 2FA.
- Supports 2FA recovery codes.
- Stores remember-me tokens.
- Logs successful and failed logins into `user_logins`.

### `logout.php`
- Clears session state.
- Clears remember-me token.
- Updates login records on logout.

### `mobileAppApi/mobile_auth.php`
- Supports password login for mobile.
- Supports mobile 2FA verification.
- Tracks failed login attempts.
- Locks accounts after repeated failures.
- Logs login outcomes.

## 2. Session And Access Control

### `bootstrap/app.php` and `resources/views/layouts/sidebar.php`
- Redirects unauthenticated users to login.
- Enforces 15-minute inactivity timeout.
- Destroys session after inactivity.
- Protected native pages load the shared bootstrap before request handling.

### Other protected pages
- Many pages check `$_SESSION['user_id']` before rendering.
- Many module pages check role values such as `Admin`, `Manager`, and `Employee`.
- Manager access is often scoped to the manager's own department.

### Role-based controls found in the code
- Admin-only actions in notifications, claims approval, module management, and monitoring pages.
- Manager department scoping in employee, leave, shift, claims, dashboard, and timesheet flows.
- Employee-only self-service paths for personal requests and profiles.

## 3. MFA, Device Trust, And Extra Verification

### `user/setting.php`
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
- `claims/claims.php` supports password or NFC re-verification before exposing sensitive amount data.
- Verification sessions expire after 5 minutes.

## 4. Password Handling

### Good controls
- Passwords are stored using `password_hash(...)`.
- Password checks use `password_verify(...)`.
- Password reset and change pages update hashed passwords.
- Recovery codes are hashed before storage.

### Related files
- `user/changePassword.php`
- `user/forgotPassword.php`
- `user/resetPassword.php`
- `user/createUser.php`

## 5. Email Verification And Recovery

### `user/verify-email.php`
- Verifies email via token with expiry.
- Clears token after successful verification.

### `user/forgotPassword.php`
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
- `settings/system_health.php` reports:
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

These are not protections. These are risks visible from the PHP files that should be treated seriously.

### Hardcoded secrets and credentials
- `index.php` contains a hardcoded Google reCAPTCHA secret.
- `user/createUser.php` contains hardcoded Face++ API credentials.
- `user/setting.php` contains hardcoded Discord client ID and callback details.
- `settings/system_health.php` contains live-looking database credentials directly in code.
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
  - Face++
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
- Add CSRF protection for all state-changing POST requests.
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

