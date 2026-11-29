-- =====================================================================
-- Service charge (RA 11360) across CORE2, HR4 and FIN (app/Support/service_charge.php).
--
-- CORE2 adds a service charge (10%, a setting) to dine-in and room-service bills and to banquets; take-out
-- has none. It is VAT-able: FIN credits the amount without VAT to 2170 Service charges payable (it is the
-- staff's money, not revenue) and its VAT to 2200. Each regular payroll shares 100% of what was collected
-- equally among the covered (non-managerial) employees by days worked; what cannot be shared yet (rounding,
-- nobody worked) waits for the next payroll. When FIN releases the payroll it debits 2170 for the shares.
-- Import after 20261210_loans_cash_advances.sql. Safe to import more than once.
-- =====================================================================
SET NAMES utf8mb4;

ALTER TABLE rest_orders
  ADD COLUMN IF NOT EXISTS service_charge decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'Service charge, VAT included (part of total)' AFTER discount,
  ADD COLUMN IF NOT EXISTS service_charge_net decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'Service charge without VAT, owed to staff' AFTER service_charge;

ALTER TABLE rest_events
  ADD COLUMN IF NOT EXISTS service_charge decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'Service charge, VAT included (part of total)' AFTER other_charges,
  ADD COLUMN IF NOT EXISTS service_charge_net decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'Service charge without VAT, owed to staff' AFTER service_charge;

ALTER TABLE payslips
  ADD COLUMN IF NOT EXISTS service_charge decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'Share of the service charge (RA 11360)' AFTER holiday_pay,
  ADD COLUMN IF NOT EXISTS service_charge_days decimal(5,1) NOT NULL DEFAULT 0 COMMENT 'Days worked that the share is based on' AFTER service_charge;

-- Managerial employees are not covered by RA 11360. Positions with "Manager" in the title start as managerial
-- (once); change any position on Payroll → Service charge.
ALTER TABLE positions
  ADD COLUMN IF NOT EXISTS is_managerial tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = managerial: no service charge share';
UPDATE positions SET is_managerial = 1
 WHERE (title LIKE '%Manager%' OR title LIKE '%Director%')
   AND NOT EXISTS (SELECT 1 FROM erp_settings WHERE setting_key = 'service_charge_positions_seeded');

-- One row per payroll period: what was collected, what could be shared and how it was shared.
CREATE TABLE IF NOT EXISTS service_charge_pools (
  period_id     char(36)      NOT NULL,
  collected     decimal(14,2) NOT NULL DEFAULT 0,  -- service charge (without VAT) billed in the period
  available     decimal(14,2) NOT NULL DEFAULT 0,  -- collected up to the period end, minus what other payrolls shared
  distributed   decimal(14,2) NOT NULL DEFAULT 0,
  carried       decimal(14,2) NOT NULL DEFAULT 0,  -- waits for the next payroll
  covered_count int           NOT NULL DEFAULT 0,
  total_days    decimal(9,1)  NOT NULL DEFAULT 0,
  per_day       decimal(12,4) NOT NULL DEFAULT 0,
  computed_at   datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (period_id),
  CONSTRAINT fk_scp_period FOREIGN KEY (period_id) REFERENCES payroll_periods (period_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO fin_accounts (account_code, name, type, is_cash, description) VALUES
  ('2170', 'Service charges payable', 'Liability', 0, 'RA 11360: service charges collected, owed in full to covered staff');

INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('service_charge_rate',        '0.10',                 'Service charge on restaurant bills and banquets (0.10 = 10%), VAT added on top'),
  ('service_charge_order_types', 'Dine-in,Room service', 'Restaurant order types that carry the service charge'),
  ('service_charge_banquets',    '1',                    '1 = banquets and events carry the service charge'),
  ('service_charge_positions_seeded', '1',               'Managerial positions were marked once (20261211_service_charge.sql)');
