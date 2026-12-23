-- Senior citizen (RA 9994) and PWD (RA 10754) discount: 20% off the price without VAT, and no VAT, on what the
-- senior or PWD uses (docs/senior-pwd-discount.md). Import after 20270112_guest_loyalty.sql. Safe to run more than once.
SET NAMES utf8mb4;

-- The discount is kept in its own account, so FIN sees sales in full and the discount as a deduction.
INSERT IGNORE INTO fin_accounts (account_code, name, type, is_cash, is_active, description) VALUES
  ('4800', 'Senior citizen and PWD discounts', 'Revenue', 0, 1, 'Taken off revenue: the 20% discount of RA 9994 and RA 10754');

-- Who the discount was given to. The BIR asks for the name and ID number of each one; the number is encrypted.
CREATE TABLE IF NOT EXISTS senior_pwd_guests (
  person_id  char(36)     NOT NULL,
  bill_type  varchar(32)  NOT NULL,   -- rest_orders or hotel_reservations
  bill_id    char(36)     NOT NULL,
  kind       enum('Senior citizen','PWD') NOT NULL,
  full_name  varchar(160) NOT NULL,
  id_no      varchar(255) NOT NULL COMMENT 'Encrypted with HR_DATA_KEY',
  created_by char(36)     DEFAULT NULL,
  created_at datetime     NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (person_id),
  KEY bill (bill_type, bill_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- A restaurant bill: how many of its diners (covers) are seniors or PWDs, and what that takes off.
ALTER TABLE rest_orders
  ADD COLUMN IF NOT EXISTS benefit_count tinyint NOT NULL DEFAULT 0 COMMENT 'Diners who are senior citizens or PWDs',
  ADD COLUMN IF NOT EXISTS benefit_net decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'Their share of the bill without VAT (VAT-exempt sale)',
  ADD COLUMN IF NOT EXISTS benefit_vat decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'VAT taken off their share',
  ADD COLUMN IF NOT EXISTS benefit_discount decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'The 20% discount on benefit_net';

-- A stay: how many of the guests sharing the room are seniors or PWDs.
ALTER TABLE hotel_reservations
  ADD COLUMN IF NOT EXISTS benefit_count tinyint NOT NULL DEFAULT 0 COMMENT 'Guests in the room who are senior citizens or PWDs',
  ADD COLUMN IF NOT EXISTS benefit_sharing tinyint NOT NULL DEFAULT 0 COMMENT 'Guests sharing the room';

-- Each charge that gets the discount has its own discount line on the folio (benefit_of: the charge it belongs to).
ALTER TABLE hotel_folio_items
  MODIFY COLUMN kind enum('Room','Restaurant','Transport','Laundry','Minibar','Other','Discount','Payment','Deposit','City ledger','Refund','Senior/PWD discount') NOT NULL,
  ADD COLUMN IF NOT EXISTS own_use tinyint(1) NOT NULL DEFAULT 0 COMMENT 'A charge only the senior or PWD used',
  ADD COLUMN IF NOT EXISTS benefit_of char(36) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS benefit_net decimal(12,2) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS benefit_vat decimal(12,2) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS benefit_discount decimal(12,2) NOT NULL DEFAULT 0,
  ADD INDEX IF NOT EXISTS benefit_of (benefit_of);
