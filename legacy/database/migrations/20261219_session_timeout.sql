-- =====================================================================
-- Session timeout set by the Super Admin (Settings > Session Timeout).
--
--   system_settings  one row per system-wide setting; session_idle_minutes is the number of minutes
--                    without activity before someone is signed out (5-60). Roles that must use 2FA
--                    (admin and money roles) are never given more than 15, see app/Support/session_timeout.php.
-- Without this table everyone keeps the 15-minute timeout. Safe to import more than once.
-- =====================================================================

CREATE TABLE IF NOT EXISTS system_settings (
  setting_key   varchar(64)  NOT NULL,
  setting_value varchar(255) NOT NULL,
  updated_by    char(36)     DEFAULT NULL,
  updated_at    datetime     NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES ('session_idle_minutes', '15');
