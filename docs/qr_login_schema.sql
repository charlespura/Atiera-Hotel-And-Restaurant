-- QR Code Cross-Device Login (Lazada/WhatsApp/Discord-style)
-- Run this on your MAIN DB (same DB that contains `quick_login_codes`).

CREATE TABLE IF NOT EXISTS `qr_login_tokens` (
  `id` VARCHAR(32) NOT NULL,
  `qr_token_hash` CHAR(64) NOT NULL,
  `login_token` VARCHAR(64) NOT NULL,
  `user_id` VARCHAR(64) NULL,
  `used` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  `approved_at` DATETIME NULL,
  `requester_ip` VARCHAR(45) NULL,
  `requester_user_agent` TEXT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_qr_token_hash` (`qr_token_hash`),
  UNIQUE KEY `uq_login_token` (`login_token`),
  KEY `idx_expires_used` (`expires_at`, `used`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

