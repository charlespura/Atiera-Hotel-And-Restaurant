# Staff sign-in security

How staff sign in to ATIERA, and what protects each step. Built 2026-11-29 (migration `database/migrations/20261207_login_security.sql`).

Local mode (`APP_ENV=local`) skips reCAPTCHA, email codes, the authenticator step and forced 2FA setup, so development stays quick. Everything else (locks, sessions, trusted browsers, passkeys, Quick/QR approval) works the same in both modes.

## Ways to sign in

| Method | What proves who you are | Where |
|---|---|---|
| Password | Password, then a second step when needed (below) | Sign-in page |
| Passkey | The device plus your face, fingerprint or PIN on it (no password, no code) | "Sign in with a passkey" on the sign-in page |
| Remember me | A cookie on a browser you already verified | Automatic, 30 days |
| Quick sign-in | A 6-character code, approved from a device where you are signed in | "Quick sign in" on the sign-in page, then **Approve a sign-in** |
| QR sign-in | A QR code scanned by your signed-in phone, then approved | "QR sign in", then **Approve a sign-in → Scan QR code** |

All of them finish in one function, `app_auth_complete_login()` in `app/System/login-security.php`. It does five things:

- Gives the browser a new session ID and drops anything stored before sign-in. This stops session fixation.
- Records the session, so it appears under **Where you're signed in**.
- Marks the browser trusted when the method proved it belongs to you.
- Sends a **new sign-in** alert if this account has not used the browser before.
- Holds 2FA-required roles on the 2FA setup page until 2FA is on.

## Password sign-in, step by step

1. **Form token.** Every form on the page carries one. A sign-in started by another website is refused.
2. **IP lock.** 30 failed sign-ins from one IP address in 15 minutes block that address for 15 minutes. The limit is high on purpose, because a whole hotel can share one address.
3. **Account lock.** 5 wrong passwords or codes for one account in 5 minutes lock it for 5 minutes. Locking one account does not block anyone else on the same network.
4. **reCAPTCHA** appears after 2 failures in 15 minutes from this IP address, or for this name. It is required from then on. If Google cannot be reached, the sign-in is refused.
5. **The password is checked before anything about the account is said.** "Turned off", "email not verified" and "no role yet" are only shown to someone who typed the right password. An unknown name runs a password check too, so it takes as long as a wrong password. Together, these stop the page from revealing which accounts exist.
6. **Second step:**
   - **2FA on:** a code from the authenticator app (or a one-time recovery code), on every password sign-in, on any browser. Each code works once. Codes from one 30-second step before or after are accepted, because phone clocks drift.
   - **2FA off, new browser:** a 6-digit code by email. It works for 10 minutes and stops after 5 wrong tries. Then the browser is trusted for 30 days.
   - **2FA off, trusted browser:** no second step.

   Wrong codes count toward the account lock.
7. Signed in.

## Trusted browsers and Remember me

- The `atiera_device` cookie identifies the browser, as `<browser id>.<secret>`. Each account that verified the browser has its own row in `user_devices`. A shared front-desk computer can be trusted by several people.
- `remember_me` is `<device id>.<secret>`. It only works together with the same browser's `atiera_device` cookie. A copied remember-me cookie alone does nothing.
- The remember-me secret changes on every use. The old secret is still accepted for 60 seconds, for two tabs opening at once. After that, an old secret coming back means someone copied the cookies: that browser is removed, its sessions end, and the person gets a bell notification.
- Only SHA-256 hashes of the secrets are stored, so a copy of the database cannot sign anyone in. The migration clears the old plain-text `remember_token` and `device_token` values, so everyone signs in once more.
- **Signing out** turns Remember me off on that browser but keeps it trusted. **The idle timeout** keeps Remember me, because that is what Remember me is for.

## Sessions

- `user_sessions` stores the SHA-256 of each PHP session ID, never the ID itself. It also stores the browser, IP address, sign-in method and last activity.
- On every signed-in page, `bootstrap/app.php` checks the row. A session ended elsewhere goes back to the sign-in page with "signed out" on its next click. Sessions end that way after:
  - **Sign out** or **Sign out all other sessions**
  - **Remove** on a trusted browser
  - a password change or reset
  - "This wasn't me"
- Session cookies are HttpOnly, SameSite=Lax and Secure on HTTPS, and run in strict mode. These are set in `app/System/session-security.php`, which `bootstrap/paths.php` loads before any session starts, and in `docker/php/hr3.ini`.
- 15 minutes without activity signs you out (the Super Admin can set 5 to 60 in *Settings → Session timeout*; roles that must use 2FA get at most 15). One minute before, a **Still there?** box offers **Stay signed in** (`resources/js/components/shell/idle-warning.tsx`); with no answer, the browser signs out and the sign-in page says after how many minutes. Opening a page counts as activity, so pages that refresh themselves (the kitchen display) stay open as before. While you are active, the browser calls `shared/user/keepalive.php` every few minutes, so the server's own timer does not expire on a page you are reading. Activity in one tab keeps the other tabs open. Signing out (by hand or after the 15 minutes) is a POST with the form token, like every change ([security.md](security.md), "Form tokens").
- Signed-in pages and the sign-in page send `X-Frame-Options: SAMEORIGIN` and `frame-ancestors 'self'`, so other websites cannot frame them. They also send `nosniff`, `strict-origin-when-cross-origin` and, on HTTPS, `Strict-Transport-Security`.

## Required 2FA

Roles with the `security.2fa.required` permission must use an authenticator app: today Super Admin, Admin, HR3 Admin, Finance, Finance Manager, Accountant and Payroll Officer (tick it for any other role in *Roles & Permissions → Matrix*). The same permission caps the idle sign-out at 15 minutes. After signing in without 2FA, they can open only **Sign-in & security** until 2FA is on. Other pages redirect there, and JSON/POST endpoints answer 403. They cannot turn 2FA off. Everyone else can turn it off with a current code.

**Shared demo accounts** (usernames starting with `demo.`, from `database/seeds/`) are exempt: they are never held on the setup page and cannot turn 2FA on. Everyone who tries the system signs in with them, and the first visitor's phone would otherwise lock out everybody else. Their other protections (locks, reCAPTCHA, email codes on new browsers in production) stay.

## Sign-in & security page (`shared/user/security.php`)

Open it from the profile menu, from Settings, or from the search box.

- **Two-factor authentication.**
  - **Setup:** the QR code is drawn in the browser, so the secret never goes to another website. A typed key is also shown for manual entry.
  - **Recovery codes:** 10 codes, shown once, with Copy and Download buttons.
  - **New recovery codes** and **turn off** both need a current code.
- **Passkeys.** Add one (asks for your password again), rename it, or remove it.
- **Where you're signed in.** Sessions active in the last 15 minutes, with **Sign out** and **Sign out all other sessions**.
- **Trusted browsers.** **Remove** makes that browser need an email code again, turns off Remember me there, and signs it out.
- **Recent sign-ins.** The last 10 attempts on the account.

## Alerts

A sign-in from a browser this account has not trusted yet creates two alerts:

- **A bell notification** (type `account_security`), which links to Sign-in & security.
- **An email** (not in local mode) with a **This wasn't me** link (`shared/user/not-me.php`).

The email link works once, for 7 days. Opening it only shows a button, because email scanners open links on their own. Pressing the button ends every session, removes every trusted browser and Remember me cookie, and sends the person to reset their password.

Adding a passkey, turning 2FA on or off, and a blocked copied cookie also notify the person. Every one of these events is in the audit trail (`auth.*`).

## Quick sign-in and QR sign-in

1. The new browser asks for a code (`generate-quick-code.php`) or a QR token (`generate-qr-login.php`). Each works for 2 minutes, with at most 5 open at once per IP address. Quick codes avoid the characters 0, O, 1 and I.
2. On a signed-in device, **Approve a sign-in** (`shared/user/quick-signin.php`) takes the code, or scans the QR with the camera. Chrome and Android use `BarcodeDetector`; iPhone Safari uses the bundled jsQR library.
3. **Is this you?** shows the other browser, its IP address and how long ago it asked, then **Approve** or **Deny**. Wrong codes are limited to 10 per 10 minutes per session.
4. The new browser polls for the result. After approval it gets a sign-in link that works **once**, at most 60 seconds after approval, and never after a denial.

## Passkeys

- The `lbuchs/webauthn` Composer library checks them (`app/System/passkeys.php`); the browser side is `public/assets/js/passkeys.js`.
- They are resident keys with user verification required. Attestation is "none": no make-and-model prompt, and nothing to check.
- The RP ID is the host from `BASE_URL` (or the request host in local mode). Browsers allow passkeys only on HTTPS and on `http://localhost`.
- The signature counter is checked, to catch cloned security keys.
- Signing in with a passkey skips the password, the email code and the authenticator code, and trusts the browser. Forced 2FA still applies to the required roles.

## Files

| File | Role |
|---|---|
| `app/System/login-security.php` | Locks, codes, trusted browsers, Remember me, sessions, alerts, `app_auth_complete_login()` |
| `app/System/passkeys.php` | Passkey registration and sign-in |
| `app/System/session-security.php` | Session cookie settings, loaded by `bootstrap/paths.php` |
| `app/Http/Controllers/Auth/LoginController.php` | The sign-in page's steps |
| `app/Http/Controllers/Auth/LogoutController.php` | Sign out (POST with the form token; a link only asks) |
| `app/System/csrf-guard.php`, `public/assets/js/csrf.js` | Form token on every POST, sent by the browser script |
| `resources/js/pages/auth/login.tsx` | Sign-in page |
| `/shared/user/security.php` | Sign-in & security page |
| `public/shared/user/quick-signin.php` | Approve a sign-in (code and camera) |
| `public/shared/user/passkey-login.php`, `passkey-register.php` | Passkey JSON endpoints |
| `public/shared/user/generate-quick-code.php`, `check-code-status.php`, `quick-login-redirect.php` | Quick sign-in |
| `public/shared/user/generate-qr-login.php`, `check-qr-login-status.php`, `qr-login-redirect.php` | QR sign-in |
| `public/shared/user/not-me.php` | "This wasn't me" |
| `shared/user/keepalive.php` (`AccountController::keepalive`), `resources/js/components/shell/idle-warning.tsx`, `resources/js/lib/idle-timer.ts` | "Still there?" and "Stay signed in" |
| `public/assets/vendor/qrcode/qrcode-generator.js` (MIT), `public/assets/vendor/jsqr/jsQR.js` (Apache-2.0) | Drawing and reading QR codes in the browser |

Removed: `public/mobileAppApi/` (the retired mobile app's endpoints, including a second password login without these protections), the mobile actions in `public/api/chatbot-api.php` (they trusted a `user_id` from the request; only the chatbot route remains), `app/Support/auth_helpers.php` (a second `finalizeLogin()`), `public/include/verify_device.php` and `public/shared/user/approve_qr_login.php`.

## Live server checklist

1. Deploy the code, then run `composer install --no-dev` (it adds `lbuchs/webauthn`).
2. Import `database/migrations/20261207_login_security.sql`. It is safe to import twice. Until it is imported, the sign-in page says so, and Settings → System status shows **Sign-in security** as needing setup.
3. Check `.env`: `APP_ENV=production`, `BASE_URL=https://…` (used for email links and as the passkey host), `RECAPTCHA_SITE_KEY` / `RECAPTCHA_SECRET_KEY`, and the `MAIL_*` settings (email codes and alerts).
4. Everyone signs in again once: old Remember me cookies stop working. People in the required roles set up 2FA at their next sign-in.

## Tests

- `php artisan test` runs the sign-in tests with the rest of the suite; `tests/Database/SignInTest.php` signs in against a real database (MariaDB suite).
- `npm run test:e2e` runs the real pages through php-cgi against the **local** database, in production mode and then in local mode. That covers:
  - passwords, reCAPTCHA, locks and email codes
  - forced 2FA, code replay and recovery codes
  - Remember me rotation and copied-cookie detection
  - remote sign-out
  - Quick and QR sign-in, approve and deny, single-use links
  - passkeys, using a software authenticator
  - "This wasn't me"

  It creates temporary accounts and a temporary MySQL user, then removes them.
