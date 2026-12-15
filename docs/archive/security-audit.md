# Security Audit and Go-Live Plan

> **Archived on 15 December 2026.** This file was written for the old plain-PHP app (before the move to Laravel 13). Most file paths and line numbers in it no longer exist, and many items were fixed during the move. It is kept as history. The current list is [docs/improvement-guide.md](../improvement-guide.md).

**Date:** 21 November 2026
**Scope:** the whole `AtieraHotelAndRestaurant` repository on branch `main`, including uncommitted changes, plus its git history.
**Related:** [security.md](../security.md) lists the security features the system already has. This file is newer and replaces its "risks" and "recommendations" sections (9 and 10).

> **Verdict: not ready for real users yet.**
> The newer modules (HR1, HR2, HR4, Administrative, RBAC) are built safely. But the older HR3 code and its APIs have problems that let a stranger **with no account** read every password hash and login token, change employee and attendance records, and possibly run code on the server. Fix the **Critical** and **High** items below before anyone uses the system with real employee data.

---

## Contents

1. [Summary](#1-summary)
2. [How this review was done](#2-how-this-review-was-done)
3. [All findings at a glance](#3-all-findings-at-a-glance)
4. [Critical findings](#4-critical-findings)
5. [High findings](#5-high-findings)
6. [Medium findings](#6-medium-findings)
7. [Low findings](#7-low-findings)
8. [What is already done well](#8-what-is-already-done-well)
9. [Plan to make the system ready](#9-plan-to-make-the-system-ready)
10. [Production server checklist](#10-production-server-checklist)
11. [Data privacy (Philippines)](#11-data-privacy-philippines)
12. [How to check the fixes](#12-how-to-check-the-fixes)
13. [Keeping it secure after launch](#13-keeping-it-secure-after-launch)

---

## 1. Summary

The five problems that matter most:

| # | Problem | What a stranger can do today |
| --- | --- | --- |
| 1 | `api/fullApi.php` returns whole database tables with no login | Download every user's password hash, remember-me token, 2FA secret and password-reset token, then log in as anyone, including Super Admin |
| 2 | Passwords and API keys are written in the code and in git history | Anyone who sees the repository gets the **live database password**, Face++ keys, the CCTV camera password and the reCAPTCHA secret |
| 3 | The login decides it is "on localhost" from the `Host` header, which the visitor controls | Skip reCAPTCHA, email verification and device checks, and pass 2FA with **any** code |
| 4 | Many endpoints have no login check, or they trust a `user_id` sent in the request | Change salaries, attendance, timesheets, schedules and claims, approve requests as someone else, and use every mobile API as any user |
| 5 | `api/leavereqSample.php` saves any uploaded file, with its own name, in a folder where PHP can run | Probably upload a PHP file and run it on the server (read from the code, not tested) |

Fixing these five takes the system from "anyone can take it over" to "a normal web app with some clean-up left". The full plan is in [section 9](#9-plan-to-make-the-system-ready).

---

## 2. How this review was done

- **Code reading.** Login, logout, session bootstrap, RBAC, page gate, crypto, upload helpers, and the mobile, chatbot, Discord and integration APIs.
- **Scan of all 239 PHP files in `public/`.** For each file: does it check for a login, does it build SQL from request input, how does it handle uploads, does it escape output, and does it check a CSRF token.
- **Git history scan (841 commits)** for passwords, API keys and private keys. Secret values are **not** copied into this file.
- **Dependency scan** with `composer audit` and `npm audit`.
- **One live check on the local XAMPP copy:** `GET /AtieraHotelAndRestaurant/api/fullApi.php?table=users` with no login returned 15 user rows that include the columns `password_hash`, `remember_token`, `two_factor_secret`, `device_token` and `verification_token`. Only the column names were printed.

**Not done:** no test against the live server, no attempt to exploit the upload, no review of the Android/iOS app itself, and no check of the production hosting settings.

Each finding is labelled **Confirmed** (tested locally) or **From code** (read from the source, not run).

---

## 3. All findings at a glance

| ID | Severity | Finding | Status |
| --- | --- | --- | --- |
| [C1](#c1-passwords-and-api-keys-in-the-code-and-in-git-history) | Critical | Passwords and API keys in the code and in git history | From code |
| [C2](#c2-apifullapiphp-gives-out-the-users-and-password-reset-tables) | Critical | `api/fullApi.php` gives out the users and password-reset tables | **Confirmed** |
| [C3](#c3-the-host-header-turns-off-login-security) | Critical | The `Host` header turns off reCAPTCHA, 2FA, device and email checks | From code |
| [C4](#c4-endpoints-with-no-login-check) | Critical | Endpoints with no login check, or that trust a `user_id` from the request | From code |
| [C5](#c5-file-upload-that-can-run-code) | Critical | File upload that can probably run code on the server | From code |
| [H1](#h1-sql-injection) | High | SQL injection in calendar, PDF export and sample-sync code | From code |
| [H2](#h2-mobile-login-is-weak) | High | Mobile 2FA can be brute-forced, and mobile accounts can be locked by anyone | From code |
| [H3](#h3-remember-me-and-quick-login-skip-2fa-and-never-expire) | High | Remember-me skips 2FA, and quick-login links never expire | From code |
| [H4](#h4-staff-session-cookie-is-not-hardened) | High | Staff session: no ID change at login, no HttpOnly/Secure/SameSite | From code |
| [H5](#h5-password-reset-links-built-from-the-host-header) | High | Password-reset links built from the `Host` header; email enumeration | From code |
| [H6](#h6-errors-and-debug-data-are-shown-and-logged) | High | Errors shown to visitors; verification codes written to the log | From code |
| [H7](#h7-outdated-libraries-with-known-vulnerabilities) | High | PhpSpreadsheet 1.26.0 has 31 known advisories (2 critical) | **Confirmed** |
| [M1](#m1-no-csrf-protection-on-older-hr3-forms) | Medium | No CSRF protection on about 45 older HR3 forms | From code · **Fixed 29 Nov 2026** |
| [M2](#m2-cors-allows-every-website) | Medium | `Access-Control-Allow-Origin: *` on 9 APIs | From code |
| [M3](#m3-reflected-xss) | Medium | Reflected XSS in absence management filters | From code |
| [M4](#m4-attendance-can-be-faked) | Medium | Clock-in location and face check can be faked | From code |
| [M5](#m5-login-limits-are-easy-to-get-around) | Medium | Login limits count usernames only; no limit on device codes | From code |
| [M6](#m6-claim-amounts-can-be-revealed-without-the-password) | Medium | Claim amounts can be revealed without the password | From code |
| [M7](#m7-tls-certificate-checks-turned-off) | Medium | TLS certificate checks turned off in 2 API calls | From code |
| [M8](#m8-demo-accounts-with-a-shared-password) | Medium | Demo accounts, including admins, share one documented password | From code |
| [M9](#m9-no-browser-security-headers) | Medium | No CSP, clickjacking, HSTS or referrer headers | From code |
| [M10](#m10-protection-depends-on-htaccess) | Medium | Key protections only work if the server reads `.htaccess` | From code |
| [M11](#m11-old-role-checks-compare-exact-role-names) | Medium | 52 old role checks compare exact role names instead of RBAC | From code |
| [L1–L6](#7-low-findings) | Low | GET logout, third-party data sharing, unpinned CDN script, tracked `.DS_Store`, dev Docker defaults, public heartbeat | From code |

---

## 4. Critical findings

### C1. Passwords and API keys in the code and in git history

**Where** (values are not repeated here):

| File | Secret |
| --- | --- |
| [config/database/main.php:28-29](../../config/database/main.php#L28-L29) | Live database user and password |
| [config/database/employee.php:28-29](../../config/database/employee.php#L28-L29) | Same live database user and password |
| [app/Http/Controllers/Auth/LoginController.php:43](../../app/Http/Controllers/Auth/LoginController.php#L43) | Google reCAPTCHA secret key |
| [public/hr3/time-check/verify.php:17-18](../../public/hr3/time-check/verify.php#L17-L18) | Face++ API key and secret |
| [public/mobileAppApi/verifyMobile.php:17-18](../../public/mobileAppApi/verifyMobile.php#L17-L18) | Same Face++ key and secret |
| [/shared/user/create-user.php:26-27](../../public/shared/user/create-user.php#L26-L27) | A second Face++ key and secret |
| [public/hr3/time-attendance/cctvMonitoring.php:9-10](../../public/hr3/time-attendance/cctvMonitoring.php#L9-L10) | CCTV camera username and password (the page also shows the username) |
| Git history: commits `0d6e266` and `fe22755` (22 Sep 2025) | Google API keys in the old `config/firebase.php`, `index.php`, `shared/user/change-password.php`, `shared/user/forgot-password.php` and `try.php` |

The database password first entered git in commit `620e6e2`.

**Why it matters.** Everyone who can read the repository, now or in the future, has the production database password and the paid API keys. That includes collaborators, anyone with a copy of the folder, a lost laptop, or the repository becoming public. Deleting the lines now does not remove them from git history.

The good part: `.env`, `firebase-admin-key.json` and `vision-api-sa.json` are in `.gitignore` and were never committed.

**Fix:**

1. **Rotate every secret first.** Set a new database password, new Face++ keys, a new camera password and a new reCAPTCHA key pair. Restrict or regenerate the Google API keys in the Google Cloud console. Rotation is what actually protects you; cleaning history alone does not.
2. Move the values into `.env` and read them with `$_ENV` (`vlucas/phpdotenv` is already installed). For example, in `config/database/main.php`:

   ```php
   $host = $_ENV['MAIN_DB_HOST'] ?? 'localhost';
   $user = $_ENV['MAIN_DB_USER'] ?? '';
   $pass = $_ENV['MAIN_DB_PASS'] ?? '';
   $db   = $_ENV['MAIN_DB_NAME'] ?? 'hr3_maindbhr3';
   ```

   Keep one `.env` per machine: XAMPP values on your laptop, live values on the server. Then the code no longer needs to guess which server it is running on (see C3).
3. Use a **different database user per database** with only the rights the app needs (`SELECT, INSERT, UPDATE, DELETE`), not one shared user for both.
4. Optional, after rotating: remove the old values from history with `git filter-repo`, then force-push and ask every collaborator to re-clone.
5. Add a secret scanner (for example `gitleaks`) as a pre-commit hook so this does not happen again.

---

### C2. `api/fullApi.php` gives out the users and password-reset tables

**Where:** [public/api/fullApi.php](../../public/api/fullApi.php). **Status: Confirmed** on the local copy.

The file has no login check, sends `Access-Control-Allow-Origin: *`, and returns any table on its list with `SELECT *`, up to 100 rows. The list includes:

- `users`: password hashes, `remember_token`, `two_factor_secret`, `device_token`, `verification_token` (the forgot-password token) and verification codes
- `password_resets`: valid password-reset tokens
- `chat_history`, `attendance`, `leave_requests`, `timesheet` and more

**Why it matters.** This is a full takeover of every account with one request. A reset token lets an attacker set a new password. A remember-me token logs straight in without a password or 2FA (see H3). A 2FA secret lets them make valid 2FA codes.

**Fix:**

1. **Delete the file.**
2. If another subsystem (HR1, HR2, HR4, Core) really needs data, build a small endpoint for that one job. It should return only the columns needed, never secrets, and require an API key (see C4).
3. If this file was ever reachable on the live server, **assume the data is leaked** and follow the clean-up steps in [Phase 0](#phase-0--stop-the-damage-do-this-first).

---

### C3. The Host header turns off login security

**Where:** [LoginController.php:10-13](../../app/Http/Controllers/Auth/LoginController.php#L10-L13)

```php
$host = $_SERVER['HTTP_HOST'] ?? '';
$isLocal = in_array($host, ['localhost', '127.0.0.1', '::1']) ||
           strpos($host, '.local') !== false ||
           strpos($host, '192.168.') !== false;
```

`HTTP_HOST` is the `Host` header, and the visitor's browser or script chooses it. When `$isLocal` is true, the login:

- skips reCAPTCHA ([line 801](../../app/Http/Controllers/Auth/LoginController.php#L801))
- accepts **any non-empty 2FA code** ([lines 658-662](../../app/Http/Controllers/Auth/LoginController.php#L658-L662))
- trusts every device ([line 269](../../app/Http/Controllers/Auth/LoginController.php#L269))
- skips email verification ([line 883](../../app/Http/Controllers/Auth/LoginController.php#L883))
- shows the device code on screen ([line 978](../../app/Http/Controllers/Auth/LoginController.php#L978))

The same idea appears in [config/database/main.php:15-19](../../config/database/main.php#L15-L19) (uses `SERVER_NAME`, which Apache usually fills from the `Host` header), [config/database/employee.php:14-18](../../config/database/employee.php#L14-L18), and [public/api/discord/requestShift.php:41](../../public/api/discord/requestShift.php#L41).

**Why it matters.** Whether a fake `Host` reaches your site depends on the hosting setup. If the site is the server's default site, or is reached by IP address, it works. Security must not depend on that. With a stolen or guessed password, 2FA then gives no protection.

**Fix.** Decide the environment from `.env`, never from the request:

```php
// app/Support/environment.php
function app_is_local_env(): bool
{
    // Missing or unknown value = production (fail safe).
    return ($_ENV['APP_ENV'] ?? getenv('APP_ENV')) === 'local';
}
```

- Laptop `.env`: `APP_ENV=local`. Server `.env`: `APP_ENV=production`.
- Replace `$isLocal`, `hr_is_local()` ([app/System/hr.php:230](../../app/System/hr.php#L230)) and the checks in the database config files with this function.
- **Remove the "any 2FA code" shortcut completely**, even for local use. For testing, use an authenticator app or a known test secret.

---

### C4. Endpoints with no login check

**Where.** 141 of the 239 PHP files in `public/` do not load `bootstrap/app.php`. Many have their own check, but the files below have **none**, or they believe whatever `user_id` / `employee_id` the request sends.

There is also a gap in the page gate. [app/System/page-access.php:100-102](../../app/System/page-access.php#L100-L102) **returns without blocking** when no one is signed in ("the page's own login check applies"). So `hr_enforce_page_access()` gives no protection to a page that has no login check of its own, such as `shared/employee/update-employee.php`.

| What anyone can do without logging in | Files |
| --- | --- |
| Read users, tokens and reset tokens | `api/fullApi.php` (C2) |
| Change any employee record, including salary and status | `shared/employee/update-employee.php` |
| Add, change or delete attendance (this feeds payroll) | `api/TimeandAttendance.php` |
| Write timesheets | `api/timesheetApi.php`, `hr3/timesheet/timesheet_sync_api.php`, `hr3/timesheet/timesheetSyncOnline.php`, `syncOnlineToLocal/timesheetOnlineToLocal.php` |
| Write schedules | `api/scheduleApi.php` (`hr3/shift/save_note.php` was removed 2026-12-03: not used) |
| Create claims; insert or delete department budget summaries | `api/claimsApi.php`, `hr3/claims/claims-summary.php` |
| ~~Add an allowed clock-in office location~~ **Fixed:** `hr3/time-check/addGeolocation.php` was deleted; locations are saved in `hr3/time-check/set-office-location.php` (administrators only) | ~~`hr3/time-check/addGeolocation.php`~~ |
| ~~Act as any user in the legacy chatbot API (approve leave, pay claims, and more)~~ **Fixed 2026-11-29:** the mobile actions were removed; only the chatbot route remains ([login-security.md](../login-security.md)) | `api/chatbot-api.php` |
| ~~Use every mobile API as any user~~ **Fixed 2026-11-29:** `mobileAppApi/` was deleted with the retired mobile app | `mobileAppApi/` |
| Read employee names, departments, leave, schedules and attendance | `api/employeesApi.php`, `api/leaveApi.php`, `api/leaveApihr2.php`, `api/hr4ApiLeave.php`, `api/scheduleManagerApi.php` (`hr3/claims/search_employee.php` was removed 2026-12-03: not used) |
| ~~Read schedules and attendance from the HR3 reports; link any employee's profile to your Discord account~~ **Fixed 2026-12-03:** the shift report and its PDF (`hr3/shift/pdfreport.php`, `hr3/shift/exportpdf.php`, schedule managers only), `hr3/shift/shift-schedulereport.php`, `hr3/time-attendance/employee-attendance-report.php` and `hr3/time-attendance/attendance_report_pdf.php` require sign-in and show only what the person's scope covers; `hr3/shift/get_shifts.php` and `hr3/shift/get_request_types.php` require sign-in; `hr3/shift/discord-callback.php` links the signed-in employee only, with a one-time token (`app/Hr3/Shift/discord.php`) | ~~`hr3/shift/pdfreport.php`, `hr3/shift/exportpdf.php`, `hr3/shift/shift-schedulereport.php`, `hr3/time-attendance/attendance_report_pdf.php`, `hr3/shift/discord-callback.php`~~ |
| Run jobs and send Discord messages | `hr3/time-attendance/cronjob-absence.php?run_cron`, `shared/settings/cron_send_discord_notifications.php`, `shared/settings/process-discord-notifications-cron.php`, `shared/settings/send-discord-notification.php` |
| Demo code with SQL injection | everything in `sampleSync/` |

Employee IDs and user IDs are easy to get from `api/employeesApi.php` or `api/fullApi.php`, so "you need to know the ID" is not protection.

These HR3 APIs were left unchanged on purpose during the HR1–HR4 build. They are now the biggest risk in the system.

**Fix**, by type of endpoint:

1. **Delete what is not used:** `api/fullApi.php`, `api/leavereqSample.php`, `sampleSync/`, `api/leaveApihr2.php` if HR2 no longer calls it, and any `try*.php` or test file.
2. **Pages and AJAX endpoints used by the browser:** load the bootstrap, or for JSON endpoints use a small guard like this:

   ```php
   // bootstrap/api.php: for JSON endpoints called by signed-in staff
   require_once __DIR__ . '/paths.php';
   require_once APP_ROOT . '/app/System/rbac.php';
   if (session_status() === PHP_SESSION_NONE) session_start();
   if (empty($_SESSION['user_id'])) {
       http_response_code(401);
       header('Content-Type: application/json');
       exit(json_encode(['success' => false, 'message' => 'Please sign in.']));
   }
   ```

3. **Fix the page gate.** In `hr_enforce_page_access()`, when a page is in the rules list and no one is signed in, answer **401** instead of returning.
4. **Server-to-server APIs** (HR1, HR2, HR4, Core 1/2, the Discord bot): require a secret key in a header. `API_SECRET_KEY` already exists in `.env`; better still, give each partner system its own key.

   ```php
   $expected = $_ENV['API_SECRET_KEY'] ?? '';
   $sent = $_SERVER['HTTP_X_API_KEY'] ?? '';
   if ($expected === '' || !hash_equals($expected, $sent)) {
       http_response_code(401);
       exit(json_encode(['error' => 'Unauthorized']));
   }
   ```

5. **Mobile APIs:** at login, create a random token (`bin2hex(random_bytes(32))`). Store its SHA-256 hash with the user ID and an expiry date in a new `mobile_tokens` table, and return the token to the app. The app sends `Authorization: Bearer <token>` on every call. The server looks up the user **from the token**, never from a `user_id` parameter.
6. **Cron jobs:** move them to `tools/cron/` (outside the web root; that folder already exists) and run them with the `php` command from the server's cron. Remove `?run_cron`.
7. **Legacy chatbot API:** take the user from the session, as [AssistantController.php](../../app/Http/Controllers/Chat/AssistantController.php#L52-L55) already does, or delete the old actions if the mobile app no longer uses them.
8. **Discord interactions** (`api/discord/requestShift.php`): check Discord's Ed25519 request signature with `DISCORD_PUBLIC_KEY` (already in `.env`) using `sodium_crypto_sign_verify_detached`. No signature check was found in that folder.

---

### C5. File upload that can run code

**Where:** [public/api/leavereqSample.php:19-27](../../public/api/leavereqSample.php#L19-L27). **Status: From code** (not tested).

```php
$uploadDir = __DIR__ . '/uploads/leave_attachments/';          // public/api/uploads/...
$filename = uniqid() . '_' . basename($_FILES['attachment']['name']);  // keeps ".php"
```

- No login check.
- No extension or type check; the original file name is kept.
- The file is saved in `public/api/uploads/`. The "do not run uploaded scripts" rule in [public/.htaccess](../../public/.htaccess) covers `uploads/`, `picture/`, `claims/uploads/` and others, but **not `api/uploads/`**. A `.php` file there would probably run on the server.

The same weak pattern appears in two more places:

- [public/api/leaveReqApi.php:111-114](../../public/api/leaveReqApi.php#L111-L114): no login, keeps any extension.
- [/shared/user/user-profile.php:72-73](../../public/shared/user/user-profile.php#L72-L73): keeps any extension.

These save into `public/uploads/`, where `.php` is blocked, but an `.html` or `.svg` file would still be served from your domain (stored XSS).

Existing leave attachments, claim receipts and **face reference photos** in `public/uploads/` can be downloaded by anyone who knows the URL, without logging in. Face photos are biometric data (see [section 11](#11-data-privacy-philippines)).

**Fix:**

1. Delete `api/leavereqSample.php`.
2. Use the existing safe helper, `hr_store_upload()` in [app/System/hr.php:557](../../app/System/hr.php#L557), for **every** upload. It checks the extension against an allow-list, checks the real file type, uses a random name, and saves outside `public/`. Serve files with `hr_send_private_file()` after a permission check.
3. Move the existing files in `public/uploads/` (leave attachments, claim receipts, face images) into `storage/private/` and update the paths in the database.
4. On the server, turn PHP off for every writable folder. In the Apache vhost, use `php_admin_flag engine off` inside a `<Directory>` block for those folders.
5. Before going live, check the server for files that should not be there: `find public -path '*uploads*' -name '*.php*'`.

---

## 5. High findings

### H1. SQL injection

**Where:**

- ~~`public/hr3/shift/get_calendar_events.php` and `public/hr3/shift/download-calendar.php`: `$_GET['employee_id']` goes straight into SQL.~~ **Fixed:** parameters only; `get_calendar_events.php` was removed 2026-12-03 (not used).
- [public/hr3/shift/exportpdf.php:16-17](../../public/hr3/shift/exportpdf.php#L16-L17), used at lines 63 and 72 (POST `department` / `role`).
- [/hr3/shift/pdfreport.php:49-50](../../public/hr3/shift/pdfreport.php#L49-L50), used at lines 56 and 65 (GET `department` / `role`).
- `public/sampleSync/todos_sync_api.php` (`due_date` is not escaped) and `public/sampleSync/todoCrud.php`.

**Why it matters.** Any signed-in employee can read or change any table in the database. The calendar files also let any employee see anyone's schedule by changing `employee_id` (no ownership check).

**Fix.** Use prepared statements (the `hr_q()` / `hr_all()` helpers already do this), and only accept another person's `employee_id` when RBAC allows it:

```php
$employeeId = $_GET['employee_id'] ?? $_SESSION['employee_id'];
if ($employeeId !== $_SESSION['employee_id'] && !hr_scope_at_least('schedule.view', 'department')) {
    $employeeId = $_SESSION['employee_id'];
}
$stmt = $empConn->prepare("SELECT CONCAT(first_name,' ',last_name) AS fullname FROM employees WHERE employee_id = ?");
$stmt->bind_param('s', $employeeId);
```

Also validate `month` and `year` as integers. The `sampleSync/` folder should be deleted (C4).

---

### H2. Mobile login is weak

**Where:** [public/mobileAppApi/mobile_auth.php](../../public/mobileAppApi/mobile_auth.php)

- The `verify_2fa` step needs only a `user_id` and a 6-digit code. It does not check that the password step happened first, and it has **no attempt limit**, so the code can be brute-forced.
- After login, the API returns the `user_id`, and every other mobile API accepts that ID as proof of identity (C4).
- [Line 154](../../public/mobileAppApi/mobile_auth.php#L154) locks the account when `failed_login_attempts >= 5`, and the counter only resets after a successful login. Anyone can lock any employee out of the mobile app by typing wrong passwords.

**Fix.** Use the token design from C4 step 5. After a correct password, return a short-lived "2FA pending" token (5 minutes) that `verify_2fa` must present. Allow at most 5 tries per pending token. Use the same time-based lock as the web login instead of a permanent counter.

---

### H3. Remember-me and quick login skip 2FA and never expire

**Where:**

- [LoginController.php:588-593](../../app/Http/Controllers/Auth/LoginController.php#L588-L593): the remember-me token is stored as **plain text** in `users.remember_token`.
- [LoginController.php:741-759](../../app/Http/Controllers/Auth/LoginController.php#L741-L759): auto-login passes the user's own `device_token` from the database into `isDeviceTrusted()`, so the check always passes and 2FA is never asked. The cookie lasts 30 days.
- [public/shared/user/quick-login-redirect.php:28-36](../../public/shared/user/quick-login-redirect.php#L28-L36): the comment says "ignore used check", and there is no expiry check either, so a quick-login link keeps working forever.

**Fix:**

- Store only a hash of the remember-me token. Use the "selector + validator" pattern, and issue a new token each time it is used.
- Let "remember me" skip only the device check, **not** 2FA. Or limit it to 7 days.
- In quick login, require `used = 0 AND expires_at > NOW()`, then mark the code as used.
- After any password change, clear `remember_token` and `device_token` for that user.

---

### H4. Staff session cookie is not hardened

**Where:** [LoginController.php:6](../../app/Http/Controllers/Auth/LoginController.php#L6), [bootstrap/app.php:7](../../bootstrap/app.php#L7) and the many `session_start()` calls in endpoints.

- The session ID is **not changed** after login (`finalizeLogin()` has no `session_regenerate_id(true)`). This allows session fixation.
- The session cookie has no `HttpOnly`, `Secure` or `SameSite` settings, so PHP's defaults apply. An XSS bug (see M3) can then read the session cookie.

The careers portal already does this correctly: [app/Hr1/Recruitment/careers.php:11](../../app/Hr1/Recruitment/careers.php#L11) and `careers/account.php`.

**Fix.** Add one helper and use it everywhere instead of a bare `session_start()`:

```php
function hr3_session_start(): void
{
    if (session_status() !== PHP_SESSION_NONE) return;
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
```

In `finalizeLogin()`, call `session_regenerate_id(true);` before writing `$_SESSION['user_id']`.

---

### H5. Password-reset links built from the Host header

**Where:**

- [public/shared/user/forgot-password.php:131-136](../../public/shared/user/forgot-password.php#L131-L136): the reset link uses `$_SERVER['HTTP_HOST']`.
- The same pattern is in [/shared/user/create-user.php:164](../../public/shared/user/create-user.php#L164), `mobileAppApi/mobile_leaveApi.php:732`, `mobileAppApi/mobile_claimsApi.php:586`, `mobileAppApi/mobile_profileApi.php:20`, and `hr_absolute_url()` in [app/System/hr.php:237](../../app/System/hr.php#L237). The last one is used for careers emails and the HR1 "set password" link.
- [public/shared/user/forgot-password.php:362](../../public/shared/user/forgot-password.php#L362) says "No active user found with that email", which tells a stranger which emails have accounts.

**Why it matters.** An attacker requests a reset for a real employee with a fake `Host` header. The employee receives a genuine email whose link points to the attacker's site, and one click hands over the reset token.

**Fix.** Build every emailed link from `BASE_URL` in `.env` (it already exists), never from the request. Show the same message whether or not the email exists: "If that email has an account, we sent a reset link."

---

### H6. Errors and debug data are shown and logged

**Where:**

- 115 files contain `ini_set('display_errors', 1)`, including `config/database/main.php` and `employee.php`, which run on almost every page. PHP warnings then show file paths, SQL and data.
- [config/database/main.php:45-46](../../config/database/main.php#L45-L46): `die("Database connection failed: " . $conn->connect_error)` shows the database host and user.
- 10 places send `$e->getMessage()` to the browser. [public/shared/user/approve_qr_login.php](../../public/shared/user/approve_qr_login.php) also returns a `debug` block.
- [LoginController.php:306-308](../../app/Http/Controllers/Auth/LoginController.php#L306-L308), together with lines 324, 334, 348, 364 and 463, writes **device verification codes in plain text** to the PHP error log in production. Anyone who can read the log can finish someone else's login.

**Fix:**

- Delete the `ini_set('display_errors', 1)` and `error_reporting(E_ALL)` lines. On the server, set `display_errors=Off` and `log_errors=On` in `php.ini`. On your laptop, turn errors on in your local `php.ini` instead of in the code.
- Show a friendly "Something went wrong" message and log the details with `error_log()`.
- Delete every `error_log("DEBUG: ...")` line that contains a code, token or password.

---

### H7. Outdated libraries with known vulnerabilities

**Status: Confirmed** with `composer audit`.

| Package | Version | Advisories |
| --- | --- | --- |
| `phpoffice/phpspreadsheet` | 1.26.0 (pinned to `1.26.*` in [composer.json](../../composer.json)) | 31: 2 critical, 17 high, 12 medium (XXE, SSRF, remote code, denial of service) |
| `setasign/fpdi` | 2.6.4 (root and `lib/shift`) | 1 medium (denial of service) |
| npm `picomatch`, `source-map-js` | build tools only | 2 high; they affect the Tailwind build, not the live site |

No code in the app was found that reads uploaded spreadsheets with `IOFactory::load`; exports only write. That lowers the real risk, but upgrade anyway.

**Fix:**

```bash
# composer.json: "phpoffice/phpspreadsheet": "^1.30"
composer update phpoffice/phpspreadsheet setasign/fpdi --with-dependencies
composer update setasign/fpdi --working-dir=lib/shift
composer audit          # repeat until it reports no advisories
npm audit fix
```

Then test every Excel and PDF export once.

---

## 6. Medium findings

### M1. No CSRF protection on older HR3 forms

About 45 older pages accept POST without a CSRF token. Examples: `shared/employee/addemployee.php`, `update-employee.php`, `delete-employee.php`, `department-type.php`, `position-type.php`, `hr3/leave/leave-type.php`, `hr3/leave/assign-leave.php`, `hr3/shift/add-shift.php`, `hr3/shift/holiday.php`, `hr3/claims/eventType.php`, `hr3/claims/expenses-type.php`, `hr3/timesheet/timesheet15day.php`, `shared/user/role-type.php`, `shared/user/setting.php` (2FA on/off), `shared/user/change-password.php`, `shared/settings/notification-management.php`, `hr3/time-check/set-office-location.php` and `hr3/timesheet/manageAllowedLocation.php`.

A malicious web page can make a signed-in admin's browser submit these forms without the admin noticing.

**Fix:** the new modules already use `hr_csrf_field()` in forms and `hr_csrf_check()` on POST ([app/System/hr.php:173-195](../../app/System/hr.php#L173-L195)). Add the same two calls to each older form. For AJAX, send the token in an `X-CSRF-Token` header and check it with `hash_equals`.

**Done (29 Nov 2026).** One shared check covers every page instead of edits to each form ([app/System/csrf-guard.php](../../app/System/csrf-guard.php)):

- `app_csrf_guard()` runs from `bootstrap/app.php` and from `app/System/audit-request.php`, so it reaches all 142 pages that accept a POST (81 checked a token before, 61 did not). It refuses a POST, PUT, PATCH or DELETE from a signed-in session unless the `_token` field or the `X-CSRF-Token` header equals the session token (`$_SESSION['hr_csrf']`, the same value as `hr_csrf_token()`). Signed-out flows (sign-in, password reset, the clock-in kiosk) check their own codes. Booking, careers and the chatbot keep their own tokens and are listed in `app_csrf_exempt_pages()`.
- [public/assets/js/csrf.js](../../public/assets/js/csrf.js) loads first on every page and adds the token to every same-site form (also `form.submit()`), `fetch()` and `XMLHttpRequest`, never to another website. The old pages needed no change.
- Twelve actions that changed data from a plain link now need a POST: delete employee (one or many), user, role, position, department, leave type, leave balance, expense type, event type, office location, allowed location, and Discord disconnect. Their confirm buttons carry `data-hr-post`. The expense and event type deletes also stopped putting the ID straight into the SQL.
- A refused request answers "This page expired" (JSON for scripts) and is written to the audit trail as `security.csrf_blocked`. An upload over `post_max_size` gets a "too large" message instead, because PHP drops the whole form, token included.
- Tests: [tests/unit/csrf-guard.test.cjs](../../tests/unit/csrf-guard.test.cjs) (a new POST endpoint that skips both includes fails it), and the e2e sign-in tests post with the token.

### M2. CORS allows every website

`Access-Control-Allow-Origin: *` is set in `api/employeesApi.php`, `api/fullApi.php`, `api/claimsApi.php`, `api/timesheetApiOnline.php`, `api/scheduleManagerApi.php`, `mobileAppApi/verifyMobile.php`, `mobileAppApi/mobile_geoLocation.php`, `mobileAppApi/mobile_profileApi.php` and `syncOnlineToLocal/timesheetOnlineToLocal.php`. Any website can read these responses from a visitor's browser.

**Fix:** remove the header; mobile apps and server-to-server calls do not need it. If a browser app on another domain needs it, allow that exact domain only.

### M3. Reflected XSS

[/hr3/time-attendance/absence-management.php:357](../../public/hr3/time-attendance/absence-management.php#L357) and [line 360](../../public/hr3/time-attendance/absence-management.php#L360) print `$_GET['date_from']` and `$_GET['date_to']` into the page without escaping. A crafted link runs JavaScript in the victim's session.

**Fix:** use `hr_e($_GET['date_from'] ?? '')`. A Content-Security-Policy (M9) limits the damage of any XSS that is missed.

### M4. Attendance can be faked

- [public/hr3/time-check/geo-location.php:13-14](../../public/hr3/time-check/geo-location.php#L13-L14) trusts the latitude and longitude the browser sends. Anyone can send the office coordinates from home.
- The face match has no liveness check, so a photo of the employee may pass.
- ~~`hr3/time-check/addGeolocation.php` lets anyone add a new allowed location (C4).~~ Fixed: the endpoint is deleted.

**Fix:** treat GPS as a hint, not proof. Also record the IP address and device for every clock-in. Consider allowing clock-in only from the office network or a kiosk device, add a liveness step, and flag unusual clock-ins in the existing anomaly module.

### M5. Login limits are easy to get around

- `isAccountLocked()` and `thisAttemptTriggersLock()` use `if / elseif`. They are called with a username, so the **IP address is never checked**. Trying one common password on many usernames is not slowed down.
- Device verification codes (`verify_device`), forgot-password requests and mobile 2FA have no attempt limit.

**Fix:** count failed attempts per IP as well as per username. Allow at most 5 tries per device code, then require a new code. Limit forgot-password requests to a few per hour per email and per IP.

### M6. Claim amounts can be revealed without the password

`public/hr3/claims/reveal_all_amounts.php` set `$_SESSION['amounts_revealed'] = true` for any signed-in user without checking the password. That defeated `verify_money_password.php`.

**Fixed:** "Show amounts" is a form on each claims page; `hr3c_amounts_post()` in [app/Hr3/Claims/claims-lock.php](../../app/Hr3/Claims/claims-lock.php) sets the flag only after `password_verify()` succeeds. `reveal_all_amounts.php`, `hide_all_amounts.php` and `verify_money_password.php` are deleted.

### M7. TLS certificate checks turned off

`CURLOPT_SSL_VERIFYPEER, false` in [public/shared/employee/employeeNewhired.php:27](../../public/shared/employee/employeeNewhired.php#L27) and [public/syncOnlineToLocal/timesheetOnlineToLocal.php:41](../../public/syncOnlineToLocal/timesheetOnlineToLocal.php#L41). Someone on the network could feed fake employee or timesheet data.

**Fix:** delete those lines; certificate checking is on by default.

### M8. Demo accounts with a shared password

[database/seeds/20261120_full_hr_seed.sql](../../database/seeds/20261120_full_hr_seed.sql) creates staff accounts, including admin roles, that all use the password written in that file and in [full-hr-testing-guide.md](../full-hr-testing-guide.md).

**Fix:** never import demo seeds on the live server. If they were imported, run `20261120_full_hr_seed_remove.sql` and `20261121_administrative_seed_remove.sql`, then check that no account still uses the demo password.

### M9. No browser security headers

Only file downloads send `X-Content-Type-Options`. There is no Content-Security-Policy, no protection against clickjacking (another site showing your approve buttons in a hidden frame), no HSTS and no Referrer-Policy.

**Fix** (Apache vhost or `public/.htaccess`, with `mod_headers`):

```apache
Header always set X-Frame-Options "SAMEORIGIN"
Header always set X-Content-Type-Options "nosniff"
Header always set Referrer-Policy "strict-origin-when-cross-origin"
Header always set Permissions-Policy "camera=(self), geolocation=(self), microphone=()"
Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains"
# Start with Report-Only, fix what it reports, then switch to enforcing:
Header always set Content-Security-Policy-Report-Only "default-src 'self'; img-src 'self' data: blob:; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://www.google.com https://www.gstatic.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; frame-ancestors 'self'"
```

Adjust the CDN list to what the pages actually load.

### M10. Protection depends on .htaccess

Blocking `app/`, `config/`, `storage/` and the key files, plus the "do not run uploaded scripts" rule, all live in `.htaccess`. If the live server ignores `.htaccess` (Nginx, `AllowOverride None`, some hosting panels), all of these stop working.

**Fix:** set the document root to `public/`, as [public-root.md](../public-root.md) and [apache-vhost.conf](../apache-vhost.conf) describe. Keep `firebase-admin-key.json` and `vision-api-sa.json` outside the web root, ideally outside the project folder. After deploying, run the checks in [section 12](#12-how-to-check-the-fixes).

### M11. Old role checks compare exact role names

52 places compare `$roles` to an exact string. For example, [public/shared/employee/delete-employee.php:19](../../public/shared/employee/delete-employee.php#L19) allows only `'Admin'`, so a Super Admin is refused while some other pages let them in. This is not a hole by itself, but access drifts away from what the RBAC matrix says.

**Fix:** as each older page is touched, replace the string checks with `hr_require('permission.name')` or `hr_can(...)` from [app/System/rbac.php](../../app/System/rbac.php).

**Status (2026-11-24): fixed.** The role word the old pages compare is now derived per module from permissions (`hr3_module_role()` in [app/System/rbac.php](../../app/System/rbac.php)), for web pages (bootstrap), their AJAX endpoints and the mobile app API. `delete-employee.php` checks `employee.edit` with all scope. The pages' own `$roles === 'Admin'` comparisons remain, but they now mean "has this module's permission at all scope".

**Update (2026-11-30): removed.** The role word is gone: pages ask `hr_view_scope('permission')`, the role-name checks became permissions (`security.2fa.required`, `system.settings.manage`, `report.password.manage`, `separation.clearance.*`), and a session whose permissions cannot be loaded gets nothing instead of falling back to role names (pages, page gate, chatbot).

---

## 7. Low findings

| ID | Finding | Fix |
| --- | --- | --- |
| L1 | Logout works with a plain GET request, so any website can log users out | Log out with a POST form that carries a CSRF token. *Done 29 Nov 2026: the Sign out buttons post with the token (`data-hr-post`); opening `logout.php` from a link shows a "Sign out?" button.* |
| L2 | Employee data goes to outside services: chatbot questions with HR context (about 3,800 tokens per answer) to Groq, face photos to Face++ (US servers), plus Google/Firebase and Discord | List these in the privacy notice, send only the data needed, and check each provider's data-processing terms (see section 11) |
| L3 | `cctvMonitoring.php:247` loads `hls.js@latest` from a CDN, so a new release can change your page without you knowing | Pin an exact version and add a Subresource Integrity (`integrity`) hash |
| L4 | `.DS_Store` files are tracked in git (they are in `.gitignore` but were added before) and show folder and file names | `git rm --cached` every tracked `.DS_Store` |
| L5 | `docker-compose.yml` uses MariaDB root with no password and runs phpMyAdmin. Both are bound to `127.0.0.1`, which is fine for development | Never use this compose file on a server; make a separate production configuration |
| L6 | `config/heartbeat.php`, `heartbeatApi.php` and `mobile_heartbeat.php` can be reached without login | Require login or the API key, or move them behind the system health page |

---

## 8. What is already done well

These parts are solid and are a good model for fixing the rest:

- **Secret files are kept out of git.** `.env`, `firebase-admin-key.json` and `vision-api-sa.json` were never committed, and `.dockerignore` keeps them out of the Docker image.
- **The newer modules are built safely.** Every HR1, HR2, HR4, Administrative and RBAC page checks a permission with own / department / all scope, and every POST checks a CSRF token. The scan found no exception.
- **Database helpers use prepared statements** (`hr_q`, `hr_all`, `hr_one`, `hr_exec`).
- **Safe file uploads in the new modules.** `hr_store_upload()` checks the extension and the real file type, uses a random name and stores outside `public/`. `hr_send_private_file()` serves files only after a permission check, with `nosniff` and `no-store`.
- **Encryption at rest.** Government ID and bank numbers use AES-256-GCM with the key in `.env` ([app/System/crypto.php](../../app/System/crypto.php)), and only the last 4 digits are shown.
- **Passwords** are hashed with `password_hash()`. Device codes and recovery codes are hashed too, and tokens come from `random_bytes()`.
- **Sessions** time out after 15 minutes of inactivity, and deactivated users are signed out on their next request ([app/Http/Middleware/ensure-active-user.php](../../app/Http/Middleware/ensure-active-user.php)).
- **Login protection exists:** lockout, reCAPTCHA, Google Authenticator 2FA, recovery codes, device verification and login logs. Once the C3 bypass is removed, these work as intended.
- **The careers portal** changes the session ID at login and sets secure cookie flags.
- **Docker** serves only `public/` as the document root.

---

## 9. Plan to make the system ready

Work through the phases in order. Tick each box when it is done and checked.

### Phase 0: Stop the damage (do this first)

- [ ] If the live site holds real data, put it in maintenance mode or limit it to the office IP until Phase 1 is finished.
- [x] Delete `public/api/fullApi.php`, `public/api/leavereqSample.php`, `public/sampleSync/` and any test or `try*.php` file. *(Done 21 Nov 2026. No `try*.php` files were left.)*
- [x] Move all secrets into `.env`. *(Done 21 Nov 2026: database, reCAPTCHA, Face++ and CCTV values. [.env.example](../../.env.example) lists every setting the server needs.)*
- [ ] **Rotate** every secret listed in C1: new database password, Face++ keys, camera password, reCAPTCHA keys, and restricted or new Google API keys. Put the new values in `.env` on the laptop and on the server. Moving the old values into `.env` does not make them secret again, because they are still in git history.
- [x] Replace the `Host`-based `$isLocal` check with `APP_ENV` (C3), and remove the "any 2FA code" shortcut. *(Done 21 Nov 2026 in [app/System/env.php](../../app/System/env.php), the login controller, `hr_is_local()` and both database config files. A missing `APP_ENV` means production.)*
- [x] `hr3/time-attendance/cctvMonitoring.php` now loads the bootstrap, so it needs an Admin login. Before, anyone could open it and see the camera username and address. *(Done 21 Nov 2026.)*
- [ ] Deploy these changes, and add the new settings to the server's `.env` first (see the [.env.example](../../.env.example) sections for `APP_ENV`, reCAPTCHA, Face++ and CCTV). Without `RECAPTCHA_SECRET_KEY` on the server, every login fails.
- [ ] **If `fullApi.php` or `leavereqSample.php` was ever on the live server, assume a breach:**
  - [ ] Look for unknown files: `find public -path '*uploads*' -name '*.php*'`, and any PHP files you did not write.
  - [ ] Search the web server access logs for `fullApi.php` and `leavereqSample.php` requests from unknown IPs.
  - [ ] Clear every `remember_token`, `device_token`, `verification_token` and every row in `password_resets`.
  - [ ] Make every user set a new password, and reset 2FA for everyone (regenerate the secrets).
  - [ ] Check the Philippine breach-notification rules in [section 11](#11-data-privacy-philippines).

### Phase 1: Before a small pilot group uses it

- [ ] Add a login or API-key check to every endpoint in the C4 table, and make the page gate return 401 when no one is signed in.
- [ ] Switch the mobile app to bearer tokens (C4 step 5, H2).
- [ ] Move cron jobs to `tools/cron/` and run them from the server's cron (C4 step 6).
- [ ] Fix the SQL injection (H1).
- [ ] Use `hr_store_upload()` for every upload, and move old uploads to private storage (C5).
- [ ] Harden the session: secure cookie flags and a new session ID at login (H4).
- [ ] Hash remember-me tokens, require 2FA after remember-me, and fix quick-login expiry (H3).
- [x] Build emailed links from `BASE_URL`, and use the same message for known and unknown emails (H5). Done 2026-11-28: `app_app_origin()` in `app/System/env.php`, tested in `tests/unit/email-links.test.cjs`. The mobile APIs still read the Host header, but only for links in their own reply, never in an email.
- [ ] Turn off error display; delete the debug log lines (H6).
- [ ] Upgrade PhpSpreadsheet and fpdi until `composer audit` is clean (H7).

### Phase 2: Before everyone uses it

- [x] Add CSRF tokens to all older HR3 forms (M1). *(Done 29 Nov 2026 with one shared check, see M1.)*
- [ ] Remove `Access-Control-Allow-Origin: *` (M2).
- [ ] Escape the absence management filters (M3), and search for any other unescaped output.
- [ ] Add security headers; run CSP in report-only mode first (M9).
- [ ] Rate-limit by IP; limit device-code, 2FA and forgot-password attempts (M5, H2).
- [ ] Fix the claim-amount reveal (M6) and the TLS checks (M7).
- [ ] Remove the demo accounts from the live database (M8).
- [ ] Replace old string role checks with RBAC on the pages you touch (M11).
- [ ] Decide how attendance fraud will be detected (M4).
- [ ] Fix the Low items (section 7).

### Phase 3: Launch day

- [ ] Run every check in [section 12](#12-how-to-check-the-fixes) against the live URL.
- [ ] Take a database backup, restore it on another machine, and confirm `HR_DATA_KEY` decrypts the government IDs.
- [ ] Make sure at least two people can sign in as Super Admin, both with 2FA on.
- [ ] Write down who to call and what to do if something goes wrong (section 11, breach plan).

---

## 10. Production server checklist

| Area | What to set |
| --- | --- |
| HTTPS | A valid certificate; redirect all HTTP to HTTPS; HSTS header (M9) |
| Document root | `public/` only ([public-root.md](../public-root.md)); `AllowOverride` set as needed, or rules copied into the vhost |
| PHP | A supported version (8.2 or newer); `display_errors=Off`, `log_errors=On`, `expose_php=Off`; `session.cookie_secure=1`, `session.cookie_httponly=1`, `session.cookie_samesite=Lax`, `session.use_strict_mode=1` |
| Uploads | PHP turned off in every writable folder; `upload_max_filesize` set to what you need |
| `.env` | `APP_ENV=production`, the real `BASE_URL`, file permission `600`, owned by the web server user, outside the web root |
| Key files | `firebase-admin-key.json` and `vision-api-sa.json` outside the web root, permission `600` |
| Database | No remote access to MySQL (firewall port 3306); one user per database with least privilege; never `root`; strong unique passwords |
| phpMyAdmin | Not installed on the live server, or limited to the office IP with an extra password |
| Backups | Daily database backup stored off the server; `HR_DATA_KEY` backed up separately and securely; a restore tested at least once |
| Cron | Jobs run with the `php` command from `tools/cron/`, not by URL |
| Logs | PHP and Apache logs kept for at least 90 days and readable only by admins |
| Updates | Operating system and PHP security updates turned on |

---

## 11. Data privacy (Philippines)

An HR system handles **sensitive personal information** under the Data Privacy Act of 2012 (Republic Act 10173): government ID numbers, health and HMO data, payroll, and face photos (biometric data). Besides the technical fixes:

- **Privacy notice and consent.** These exist (`shared/user/privacy-policy.php` and consent at first login). Update them to name the outside services from L2: Groq, Face++, Google/Firebase and Discord.
- **Data Protection Officer.** Name a DPO for the company and check whether the company must register with the National Privacy Commission (NPC).
- **Breach plan.** NPC rules expect notification of a serious breach within **72 hours** of finding it. Write down who decides, who notifies the NPC, and how affected employees are told. If Phase 0 finds that `fullApi.php` was reachable on the live server, this plan applies.
- **Retention.** `php artisan hr1:retention` already cleans old applicant data. Set similar rules for attendance photos, chatbot history and login logs.
- **Least data.** Send outside services only what they need. For example, do not send government IDs or salaries to the chatbot provider.

---

## 12. How to check the fixes

Replace `https://hr.example.com` with the live URL. Run these from a computer that is **not** signed in.

```bash
# Removed files must be gone (expect 404)
curl -s -o /dev/null -w '%{http_code}\n' https://hr.example.com/api/fullApi.php?table=users
curl -s -o /dev/null -w '%{http_code}\n' https://hr.example.com/api/leavereqSample.php

# APIs must refuse requests without a token or key (expect 401)
curl -s -o /dev/null -w '%{http_code}\n' https://hr.example.com/api/employeesApi.php
curl -s -o /dev/null -w '%{http_code}\n' -X POST https://hr.example.com/shared/employee/update-employee.php
curl -s -o /dev/null -w '%{http_code}\n' "https://hr.example.com/mobileAppApi/mobile_profileApi.php?user_id=x"

# Private files must not be served (expect 403 or 404)
for p in .env firebase-admin-key.json vision-api-sa.json config/database/main.php composer.json storage/; do
  curl -s -o /dev/null -w "$p %{http_code}\n" "https://hr.example.com/$p"
done

# A fake Host header must not turn on "local mode": a login without a reCAPTCHA answer
# must still be refused (expect 1). If you get another site's page instead, this server
# does not route a fake Host to the app, but the code must still be fixed.
curl -s -X POST -H 'Host: localhost' -d 'username=test&password=test&terms=on' \
  https://hr.example.com/ | grep -c 'complete the reCAPTCHA'

# Security headers and cookie flags
curl -sI https://hr.example.com/ | grep -iE 'strict-transport|x-frame|content-security|referrer-policy|set-cookie'

# Dependencies
composer audit && npm audit --omit=dev
```

Also test by hand:

- Sign in as a plain employee and try to open another employee's calendar, payslip or claim by changing the ID in the URL. You must see a "no permission" message.
- Upload a `.php`, `.html` and `.svg` file as a leave or claim attachment. They must be rejected.
- Request a password reset with a wrong `Host` header (`curl -H 'Host: evil.test' ...`). The email link must still point to `BASE_URL`.
- Submit any form from a saved HTML copy on another site. It must fail the CSRF check.

---

## 13. Keeping it secure after launch

- **Monthly:** run `composer audit` and `npm audit`; review failed logins and locked accounts in the user log; remove accounts of people who have left.
- **Every change:** new pages follow the new-module pattern: `bootstrap/app.php`, `hr_require()`, `hr_csrf_check()`, `hr_q()` and `hr_store_upload()`. New APIs require a token or API key.
- **Every secret:** goes in `.env`, never in code. Keep the pre-commit secret scanner on.
- **Every six months, or after a big feature:** repeat this review, or ask someone outside the team to test the system.
