-- Staff sign-in security (docs/login-security.md):
--   1. Trusted browsers (no email code for 30 days) and "Remember me", one row per browser and account.
--      Only SHA-256 hashes of the cookie secrets are stored, so a copy of the database signs nobody in.
--   2. Signed-in sessions, so Settings → Sign-in & security can list them and sign them out.
--   3. Passkeys (Face ID / Touch ID / Windows Hello / security keys).
--   4. "New sign-in" alerts and their one-time "Wasn't me" links.
--   5. Email codes stop after 5 wrong tries; an authenticator code works only once.
--   6. Account and IP address locks are kept apart (one locked account no longer blocks the whole hotel network).
--   7. Quick sign-in and QR sign-in: who asked, approve or deny, and a sign-in link that works once.
--   8. The old plain-text remember-me and device tokens stop working (everyone signs in once more).
-- Import it after updating the code. Safe to run more than once.
SET NAMES utf8mb4;
USE hr3_maindbhr3;

-- 1. Trusted browsers. browser_id and the secret live in the atiera_device cookie; several accounts can trust
--    the same browser (a shared front-desk computer), each with its own row.
CREATE TABLE IF NOT EXISTS user_devices (
  device_id char(32) NOT NULL,
  browser_id char(32) NOT NULL COMMENT 'random ID in the atiera_device cookie',
  user_id char(36) NOT NULL,
  token_hash char(64) NOT NULL COMMENT 'SHA-256 of the secret in the atiera_device cookie',
  label varchar(120) NOT NULL DEFAULT 'Unknown browser',
  ip_address varchar(45) DEFAULT NULL,
  user_agent varchar(255) DEFAULT NULL,
  trusted_until datetime NOT NULL,
  remember_hash char(64) DEFAULT NULL COMMENT 'SHA-256 of the current remember-me secret; a new secret on every use',
  remember_prev_hash char(64) DEFAULT NULL COMMENT 'the secret before the last change, accepted for 60 seconds (two tabs opening at once)',
  remember_rotated_at datetime DEFAULT NULL,
  remember_until datetime DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT current_timestamp(),
  last_used_at datetime DEFAULT NULL,
  revoked_at datetime DEFAULT NULL,
  PRIMARY KEY (device_id),
  KEY idx_user_devices_browser (browser_id, user_id),
  KEY idx_user_devices_user (user_id, revoked_at),
  CONSTRAINT fk_user_devices_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2. Signed-in sessions. The PHP session ID itself is never stored, only its SHA-256.
CREATE TABLE IF NOT EXISTS user_sessions (
  session_hash char(64) NOT NULL,
  user_id char(36) NOT NULL,
  device_id char(32) DEFAULT NULL COMMENT 'user_devices row, when the browser is trusted',
  method varchar(40) NOT NULL DEFAULT 'password' COMMENT 'how this session signed in',
  label varchar(120) NOT NULL DEFAULT 'Unknown browser',
  ip_address varchar(45) DEFAULT NULL,
  user_agent varchar(255) DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT current_timestamp(),
  last_seen_at datetime NOT NULL DEFAULT current_timestamp(),
  ended_at datetime DEFAULT NULL,
  end_reason varchar(30) DEFAULT NULL COMMENT 'signed_out, timeout, signed_out_remotely, device_removed, password_changed, not_me, cookie_reused',
  PRIMARY KEY (session_hash),
  KEY idx_user_sessions_user (user_id, ended_at, last_seen_at),
  KEY idx_user_sessions_device (device_id),
  CONSTRAINT fk_user_sessions_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. Passkeys. credential_id is base64url; public_key is PEM. sign_count catches cloned security keys.
CREATE TABLE IF NOT EXISTS user_passkeys (
  passkey_id char(32) NOT NULL,
  user_id char(36) NOT NULL,
  credential_id varchar(255) NOT NULL,
  public_key text NOT NULL,
  sign_count int(10) unsigned NOT NULL DEFAULT 0,
  name varchar(80) NOT NULL,
  aaguid char(32) DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT current_timestamp(),
  last_used_at datetime DEFAULT NULL,
  PRIMARY KEY (passkey_id),
  UNIQUE KEY uq_user_passkeys_credential (credential_id),
  KEY idx_user_passkeys_user (user_id),
  CONSTRAINT fk_user_passkeys_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 4. "New sign-in" alerts. The email's "Wasn't me" link carries alert_id and a secret; only its SHA-256 is kept.
CREATE TABLE IF NOT EXISTS login_alerts (
  alert_id char(32) NOT NULL,
  user_id char(36) NOT NULL,
  token_hash char(64) NOT NULL,
  session_hash char(64) DEFAULT NULL,
  method varchar(40) DEFAULT NULL,
  label varchar(120) DEFAULT NULL,
  ip_address varchar(45) DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT current_timestamp(),
  expires_at datetime NOT NULL,
  used_at datetime DEFAULT NULL,
  PRIMARY KEY (alert_id),
  KEY idx_login_alerts_user (user_id),
  CONSTRAINT fk_login_alerts_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 5. Wrong email codes, and the last authenticator code that was accepted.
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS login_verification_attempts tinyint(3) unsigned NOT NULL DEFAULT 0
    COMMENT 'wrong tries of the current email code; 5 cancels it' AFTER login_verification_expires_at,
  ADD COLUMN IF NOT EXISTS two_factor_last_step bigint(20) DEFAULT NULL
    COMMENT '30-second step of the last accepted authenticator code: the same code never works twice' AFTER two_factor_secret;

-- 6. Which lock a row starts: account (5 wrong tries in 5 minutes) or ip (30 failed sign-ins in 15 minutes).
ALTER TABLE login_attempts
  ADD COLUMN IF NOT EXISTS lock_scope varchar(10) DEFAULT NULL COMMENT 'account or ip: what lock_expires_at locks' AFTER lock_expires_at,
  ADD INDEX IF NOT EXISTS idx_login_attempts_user_time (user_id, attempt_status, attempt_time),
  ADD INDEX IF NOT EXISTS idx_login_attempts_name_time (username_attempted, attempt_status, attempt_time),
  ADD INDEX IF NOT EXISTS idx_login_attempts_ip_time (ip_address, attempt_status, attempt_time);

-- 7. Quick sign-in and QR sign-in.
ALTER TABLE quick_login_codes
  ADD COLUMN IF NOT EXISTS requester_ip varchar(45) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS requester_user_agent varchar(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS approved_at datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS denied_at datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS consumed_at datetime DEFAULT NULL COMMENT 'the new device signed in with it: it never works again';

ALTER TABLE qr_login_tokens
  ADD COLUMN IF NOT EXISTS denied_at datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS consumed_at datetime DEFAULT NULL COMMENT 'the new device signed in with it: it never works again';

-- 8. Old plain-text tokens (the code no longer reads these columns).
UPDATE users SET remember_token = NULL, device_token = NULL, device_expires_at = NULL
 WHERE remember_token IS NOT NULL OR device_token IS NOT NULL OR device_expires_at IS NOT NULL;
