-- Data privacy: who read the HR data notice and who agreed to face recognition (App\Shared\User\PrivacyConsents).
-- One row per answer, never changed, so the history shows what was agreed to, which version, and when.
-- Safe to import more than once.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS privacy_consents (
  consent_id bigint unsigned NOT NULL AUTO_INCREMENT,
  user_id char(36) NOT NULL,
  notice varchar(20) NOT NULL COMMENT 'hr_data or face',
  version varchar(20) NOT NULL,
  decision varchar(20) NOT NULL COMMENT 'acknowledged, given, declined or withdrawn',
  ip_address varchar(45) DEFAULT NULL,
  decided_at datetime NOT NULL,
  PRIMARY KEY (consent_id),
  KEY privacy_latest (user_id, notice, consent_id),
  CONSTRAINT fk_privacy_consent_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
