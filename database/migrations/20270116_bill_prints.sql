-- Every restaurant bill, receipt and room slip printed at the POS (docs/core1-core2-log2.md).
-- Import after 20270115_month_closing.sql. Safe to run more than once.
SET NAMES utf8mb4;

-- One row per printed paper, never changed: copy 1 is the original, every later copy says "Reprint".
CREATE TABLE IF NOT EXISTS rest_bill_prints (
  print_id   char(36)      NOT NULL,
  order_id   char(36)      NOT NULL,
  paper      enum('Bill','Receipt','Room slip') NOT NULL,
  copy_no    smallint unsigned NOT NULL,
  total      decimal(12,2) NOT NULL,   -- the total printed on this copy
  printed_by char(36)      DEFAULT NULL,
  printed_at datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (print_id),
  UNIQUE KEY order_copy (order_id, paper, copy_no),
  CONSTRAINT fk_bill_print_order FOREIGN KEY (order_id) REFERENCES rest_orders (order_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
