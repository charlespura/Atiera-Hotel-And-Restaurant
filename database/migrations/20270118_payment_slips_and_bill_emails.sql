-- The payment slips printed for deposits and payments of a stay (docs/core1-core2-log2.md).
-- Import after 20270117_stay_bill_prints.sql. Safe to run more than once.
SET NAMES utf8mb4;

-- One row per printed slip, never changed. A deposit or payment keeps its slip number; later copies say "Reprint".
CREATE TABLE IF NOT EXISTS hotel_payment_slips (
  print_id   char(36)    NOT NULL,
  item_id    char(36)    NOT NULL,   -- the deposit or payment on the bill
  slip_no    varchar(20) NOT NULL,   -- PS-2027-0001
  copy_no    smallint unsigned NOT NULL,
  printed_by char(36)    DEFAULT NULL,
  printed_at datetime    NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (print_id),
  UNIQUE KEY item_copy (item_id, copy_no),
  UNIQUE KEY slip_copy (slip_no, copy_no),
  CONSTRAINT fk_payment_slip_item FOREIGN KEY (item_id) REFERENCES hotel_folio_items (item_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
