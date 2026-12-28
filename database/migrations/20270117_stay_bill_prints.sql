-- Every hotel bill printed at the front desk (docs/core1-core2-log2.md).
-- Import after 20270116_bill_prints.sql. Safe to run more than once.
SET NAMES utf8mb4;

-- One row per printed bill, never changed. A second copy of a final bill says "Reprint".
CREATE TABLE IF NOT EXISTS hotel_bill_prints (
  print_id       char(36)      NOT NULL,
  reservation_id char(36)      NOT NULL,
  paper          enum('Bill so far','Final bill') NOT NULL,
  copy_no        smallint unsigned NOT NULL,
  total          decimal(12,2) NOT NULL,   -- the charges printed on this copy, with the nights not charged yet
  balance        decimal(12,2) NOT NULL,   -- what it says the guest still pays
  printed_by     char(36)      DEFAULT NULL,
  printed_at     datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (print_id),
  UNIQUE KEY stay_copy (reservation_id, paper, copy_no),
  CONSTRAINT fk_stay_bill_print FOREIGN KEY (reservation_id) REFERENCES hotel_reservations (reservation_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
