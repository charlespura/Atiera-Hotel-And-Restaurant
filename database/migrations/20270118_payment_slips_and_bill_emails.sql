-- The payment slips printed for a stay, and the final bill emailed at check-out (docs/core1-core2-log2.md).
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

-- The thank-you email with the final bill, one per checked-out stay. The queue worker (php artisan queue:work) sends it;
-- until then it is Waiting, and Failed after four tries. The front desk sees which.
CREATE TABLE IF NOT EXISTS hotel_bill_emails (
  reservation_id char(36)     NOT NULL,
  email          varchar(128) NOT NULL,
  status         enum('Waiting','Sent','Failed') NOT NULL DEFAULT 'Waiting',
  queued_at      datetime     NOT NULL DEFAULT current_timestamp(),
  sent_at        datetime     DEFAULT NULL,
  PRIMARY KEY (reservation_id),
  CONSTRAINT fk_bill_email_stay FOREIGN KEY (reservation_id) REFERENCES hotel_reservations (reservation_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
