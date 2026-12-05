-- Make employment/contract types configurable while keeping HR workflow meaning explicit.
ALTER TABLE contract_types
  ADD COLUMN IF NOT EXISTS is_active tinyint(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS is_probationary tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS system_key varchar(50) DEFAULT NULL,
  ADD UNIQUE KEY IF NOT EXISTS uq_contract_types_system_key (system_key);

INSERT IGNORE INTO contract_types (contract_type_id, name, description)
VALUES
  (UUID(), 'Probationary', 'New hire during probation (max 6 months)'),
  (UUID(), 'Regular', 'Regular employee after probation');

UPDATE contract_types
   SET is_active = 1, is_probationary = 1, system_key = 'probationary'
 WHERE name = 'Probationary' AND (system_key IS NULL OR system_key = 'probationary');

UPDATE contract_types
   SET is_active = 1, system_key = 'regular', is_probationary = 0
 WHERE name = 'Regular' AND (system_key IS NULL OR system_key = 'regular');
