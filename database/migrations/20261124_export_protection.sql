-- =====================================================================
-- Report export protection (PDF, Excel, CSV): one-time password per export.
--
-- Replaces the fixed passwords in report_passwords (that table is kept but no longer used).
--   report_export_settings  protection level per report, set on Settings > Export protection
--   report_exports          one row per export: who, what, when; the one-time password is
--                           stored encrypted with HR_DATA_KEY so an admin can look it up
-- See docs/report-exports.md. Safe to import more than once.
-- =====================================================================
USE hr3_maindbhr3;

CREATE TABLE IF NOT EXISTS report_export_settings (
  report_key  varchar(64) NOT NULL,
  protection  varchar(16) NOT NULL DEFAULT 'password' COMMENT 'none | password | confirm',
  updated_by  char(36) DEFAULT NULL,
  updated_at  datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (report_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS report_exports (
  export_id          varchar(20)  NOT NULL COMMENT 'EXP-YYMMDD-XXXX, printed on the file',
  report_key         varchar(64)  NOT NULL,
  report_label       varchar(150) NOT NULL,
  format             varchar(8)   NOT NULL COMMENT 'pdf | xlsx | csv',
  protection         varchar(16)  NOT NULL,
  password_encrypted text         DEFAULT NULL,
  file_name          varchar(200) NOT NULL,
  file_path          varchar(255) DEFAULT NULL COMMENT 'Under storage/private/exports; deleted after 24 hours',
  file_sha256        char(64)     DEFAULT NULL,
  row_count          int          DEFAULT NULL,
  filters            text         DEFAULT NULL,
  page               varchar(255) DEFAULT NULL,
  exported_by        char(36)     DEFAULT NULL,
  exported_by_name   varchar(150) DEFAULT NULL,
  ip_address         varchar(45)  DEFAULT NULL,
  created_at         datetime     NOT NULL DEFAULT current_timestamp(),
  expires_at         datetime     DEFAULT NULL,
  download_count     int          NOT NULL DEFAULT 0,
  last_downloaded_at datetime     DEFAULT NULL,
  PRIMARY KEY (export_id),
  KEY idx_exports_created (created_at),
  KEY idx_exports_user (exported_by, created_at),
  KEY idx_exports_report (report_key, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
