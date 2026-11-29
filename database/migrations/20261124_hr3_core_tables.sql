-- =====================================================================
-- HR3 tables that the code uses but that were missing from the schema snapshot (database/schema/atiera_db.sql)
-- and from every migration, so a fresh install (or Docker) did not create them:
-- sign-in logging, notifications, holidays, absences, office locations, email and
-- Discord logs, and system-health heartbeats.
--
-- Structure only, taken from the working local database on 2026-11-24. No rows are
-- included (these tables hold sign-in logs, IP addresses and personal notifications).
-- CREATE TABLE IF NOT EXISTS: an existing table is never changed, so this is safe to
-- import on a database that already has them. Safe to import more than once.
-- =====================================================================
SET FOREIGN_KEY_CHECKS = 0;

-- Sign-in history and sign-in methods
CREATE TABLE IF NOT EXISTS `user_logins` (
  `log_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` char(36) DEFAULT NULL,
  `login_time` datetime NOT NULL DEFAULT current_timestamp(),
  `logout_time` datetime DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `login_status` enum('SUCCESS','FAILED','NOT_VERIFIED') NOT NULL DEFAULT 'SUCCESS',
  PRIMARY KEY (`log_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `user_logins_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `attempt_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` char(36) DEFAULT NULL,
  `username_attempted` varchar(64) DEFAULT NULL,
  `ip_address` varchar(45) NOT NULL,
  `user_agent` text DEFAULT NULL,
  `attempt_time` datetime NOT NULL,
  `attempt_status` enum('SUCCESS','FAILED','LOCKED') NOT NULL DEFAULT 'FAILED',
  `lock_expires_at` datetime DEFAULT NULL,
  PRIMARY KEY (`attempt_id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_ip_address` (`ip_address`),
  KEY `idx_attempt_time` (`attempt_time`),
  KEY `idx_lock_expires` (`lock_expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `qr_login_tokens` (
  `id` varchar(32) NOT NULL,
  `qr_token_hash` char(64) NOT NULL,
  `login_token` varchar(64) NOT NULL,
  `user_id` varchar(64) DEFAULT NULL,
  `used` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL,
  `approved_at` datetime DEFAULT NULL,
  `requester_ip` varchar(45) DEFAULT NULL,
  `requester_user_agent` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_qr_token_hash` (`qr_token_hash`),
  UNIQUE KEY `uq_login_token` (`login_token`),
  KEY `idx_expires_used` (`expires_at`,`used`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `nfc_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `token` varchar(64) NOT NULL,
  `used` tinyint(1) DEFAULT 0,
  `used_at` datetime DEFAULT NULL,
  `user_id` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Notifications (header bell) and preferences
CREATE TABLE IF NOT EXISTS `notifications` (
  `notification_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `recipient_role` enum('admin','manager','employee') NOT NULL,
  `recipient_id` char(36) DEFAULT NULL,
  `department_id` char(36) DEFAULT NULL,
  `source_table` varchar(50) NOT NULL,
  `source_id` varchar(100) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `is_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`notification_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `notification_preferences` (
  `preference_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` char(36) NOT NULL,
  `employee_id` char(36) DEFAULT NULL,
  `is_email_enabled` tinyint(1) DEFAULT 1,
  `is_in_app_enabled` tinyint(1) DEFAULT 1,
  `is_discord_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`preference_id`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_employee_id` (`employee_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `notification_role_status` (
  `recipient_role` varchar(50) NOT NULL,
  `is_enabled` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`recipient_role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Holidays, absences and clock-in locations
CREATE TABLE IF NOT EXISTS `holiday_types` (
  `holiday_type_id` varchar(36) NOT NULL DEFAULT uuid(),
  `type_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `color_code` varchar(7) DEFAULT '#3b82f6',
  `is_paid` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`holiday_type_id`),
  UNIQUE KEY `unique_type_name` (`type_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `holidays` (
  `holiday_id` varchar(36) NOT NULL DEFAULT uuid(),
  `holiday_type_id` varchar(36) NOT NULL,
  `holiday_name` varchar(200) NOT NULL,
  `holiday_date` date NOT NULL,
  `description` text DEFAULT NULL,
  `year` int(11) GENERATED ALWAYS AS (year(`holiday_date`)) STORED,
  `month` int(11) GENERATED ALWAYS AS (month(`holiday_date`)) STORED,
  `day` int(11) GENERATED ALWAYS AS (dayofmonth(`holiday_date`)) STORED,
  `is_recurring_yearly` tinyint(1) DEFAULT 0,
  `status` enum('Active','Inactive') DEFAULT 'Active',
  `created_by` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`holiday_id`),
  KEY `holiday_type_id` (`holiday_type_id`),
  KEY `idx_holiday_date` (`holiday_date`),
  KEY `idx_year_month` (`year`,`month`),
  KEY `idx_status` (`status`),
  CONSTRAINT `holidays_ibfk_1` FOREIGN KEY (`holiday_type_id`) REFERENCES `holiday_types` (`holiday_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `absences` (
  `absence_id` char(36) NOT NULL DEFAULT uuid(),
  `schedule_id` char(36) NOT NULL,
  `employee_id` char(36) NOT NULL,
  `absence_date` date NOT NULL,
  `absence_type` enum('Unexcused','Excused','Sick-w-Cert','Sick-No-Cert','Emergency','Bereavement','Official Business','Approved Leave','Unpaid Leave') DEFAULT 'Unexcused',
  `reason` text DEFAULT NULL,
  `auto_detected` tinyint(1) DEFAULT 1,
  `penalty_applied` tinyint(1) DEFAULT 0,
  `deducted_amount` decimal(8,2) DEFAULT 0.00,
  `status` varchar(32) DEFAULT 'Recorded',
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`absence_id`),
  KEY `idx_employee` (`employee_id`),
  KEY `idx_date` (`absence_date`),
  KEY `idx_schedule` (`schedule_id`),
  KEY `idx_status` (`status`),
  KEY `idx_type` (`absence_type`),
  KEY `idx_absence_type` (`absence_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `office_locations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `office_name` varchar(100) NOT NULL,
  `latitude` decimal(10,8) NOT NULL,
  `longitude` decimal(11,8) NOT NULL,
  `allowed_radius` int(11) NOT NULL DEFAULT 100,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `geo_location_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` varchar(50) NOT NULL,
  `latitude` decimal(10,8) NOT NULL,
  `longitude` decimal(11,8) NOT NULL,
  `accuracy` float DEFAULT NULL,
  `within_radius` tinyint(1) DEFAULT 0,
  `nearest_location_id` int(11) DEFAULT NULL,
  `distance_to_nearest` float DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Claims budget summary
CREATE TABLE IF NOT EXISTS `department_budget_summary` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `department_code` varchar(20) NOT NULL,
  `period` enum('monthly','quarterly','semi-annually','annually','yearly') NOT NULL,
  `currency` char(3) NOT NULL DEFAULT 'PHP',
  `total_budget` decimal(15,2) NOT NULL DEFAULT 0.00,
  `allocated` decimal(15,2) NOT NULL DEFAULT 0.00,
  `spent` decimal(15,2) NOT NULL DEFAULT 0.00,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_dept_period` (`department_code`,`period`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Email and Discord delivery logs
CREATE TABLE IF NOT EXISTS `email_log` (
  `log_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `notification_id` bigint(20) DEFAULT NULL,
  `recipient_email` varchar(255) DEFAULT NULL,
  `recipient_id` char(36) DEFAULT NULL,
  `recipient_role` enum('admin','manager','employee') DEFAULT NULL,
  `subject` varchar(255) NOT NULL,
  `body` text DEFAULT NULL,
  `status` enum('sent','failed','pending') DEFAULT 'pending',
  `error_message` text DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`log_id`),
  KEY `idx_notification_id` (`notification_id`),
  KEY `idx_status` (`status`),
  KEY `idx_created_at` (`created_at`),
  CONSTRAINT `email_log_ibfk_1` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`notification_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `discord_log` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `notification_id` int(11) DEFAULT NULL,
  `recipient_discord_id` varchar(64) DEFAULT NULL,
  `recipient_id` char(36) DEFAULT NULL,
  `recipient_role` varchar(32) DEFAULT NULL,
  `subject` varchar(255) DEFAULT NULL,
  `body` text DEFAULT NULL,
  `status` enum('sent','failed','pending') DEFAULT 'pending',
  `error_message` text DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`log_id`),
  KEY `notification_id` (`notification_id`),
  KEY `recipient_id` (`recipient_id`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `discord_notification_log` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `notification_id` int(11) NOT NULL,
  `sent_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` varchar(20) DEFAULT 'sent',
  PRIMARY KEY (`log_id`),
  KEY `notification_id` (`notification_id`),
  KEY `sent_at` (`sent_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- System health heartbeats
CREATE TABLE IF NOT EXISTS `api_heartbeat` (
  `api_name` varchar(255) NOT NULL,
  `last_called` datetime DEFAULT NULL,
  `status` varchar(50) DEFAULT 'success',
  `ip_address` varchar(50) DEFAULT NULL,
  `method` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`api_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `mobile_api_heartbeat` (
  `api_name` varchar(100) NOT NULL,
  `php_file` varchar(255) DEFAULT NULL,
  `last_called` datetime NOT NULL,
  `status` varchar(20) DEFAULT 'success',
  `ip_address` varchar(45) DEFAULT NULL,
  `method` varchar(10) DEFAULT 'GET',
  PRIMARY KEY (`api_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `module_heartbeat` (
  `module_name` varchar(100) NOT NULL,
  `last_heartbeat` datetime NOT NULL,
  PRIMARY KEY (`module_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET FOREIGN_KEY_CHECKS = 1;
