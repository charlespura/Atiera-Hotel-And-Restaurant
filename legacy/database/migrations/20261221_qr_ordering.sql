-- CORE2 Digital room service and QR table ordering (docs/qr-ordering.md).
-- Every restaurant table and hotel room gets a QR code. Scanning it opens /booking/order.php?k=<qr_key>: the
-- guest's phone shows the menu and sends an order. The order waits in CORE2 → QR orders until a server accepts
-- it; accepting adds the dishes to the table's (or the room's) POS order and sends them to the kitchen display.
-- The bill is closed in the POS as usual (paid, or charged to the room's folio in CORE1).
-- qr_key is a random secret (32 hex characters) made by the system; giving a table or room a new key makes the
-- printed code stop working. Keys are filled in by CORE2 → QR orders → QR codes (PHP random_bytes), not here.

ALTER TABLE rest_tables
  ADD COLUMN IF NOT EXISTS qr_key char(32) DEFAULT NULL,
  ADD UNIQUE KEY IF NOT EXISTS rest_tables_qr_key (qr_key);

ALTER TABLE hotel_rooms
  ADD COLUMN IF NOT EXISTS qr_key char(32) DEFAULT NULL,
  ADD UNIQUE KEY IF NOT EXISTS hotel_rooms_qr_key (qr_key);

-- Where the POS order came from: staff on the POS, or a guest's QR order.
ALTER TABLE rest_orders
  ADD COLUMN IF NOT EXISTS source enum('Staff','QR') NOT NULL DEFAULT 'Staff' AFTER order_type;

-- A guest's order from a QR code, before and after the restaurant accepts it.
CREATE TABLE IF NOT EXISTS rest_qr_orders (
  qr_order_id    char(36)      NOT NULL,
  ref_no         varchar(20)   NOT NULL,
  outlet_id      char(36)      NOT NULL,
  order_type     enum('Dine-in','Room service') NOT NULL,
  table_id       char(36)      DEFAULT NULL,
  room_id        char(36)      DEFAULT NULL,
  reservation_id char(36)      DEFAULT NULL,   -- the checked-in stay that verified the room
  guest_name     varchar(120)  DEFAULT NULL,
  note           varchar(255)  DEFAULT NULL,
  subtotal       decimal(12,2) NOT NULL DEFAULT 0,   -- menu prices, VAT included, before the service charge
  status         enum('Pending','Accepted','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  reject_reason  varchar(255)  DEFAULT NULL,
  order_id       char(36)      DEFAULT NULL,   -- POS order the dishes were added to
  guest_token    char(32)      NOT NULL,       -- secret in the guest's status link
  created_at     datetime      NOT NULL DEFAULT current_timestamp(),
  handled_by     char(36)      DEFAULT NULL,
  handled_at     datetime      DEFAULT NULL,
  PRIMARY KEY (qr_order_id),
  UNIQUE KEY ref_no (ref_no),
  UNIQUE KEY guest_token (guest_token),
  KEY status (status, created_at),
  KEY table_id (table_id),
  KEY room_id (room_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS rest_qr_order_lines (
  line_id      char(36)      NOT NULL,
  qr_order_id  char(36)      NOT NULL,
  menu_item_id char(36)      NOT NULL,
  name         varchar(120)  NOT NULL,
  kind         enum('Food','Beverage') NOT NULL DEFAULT 'Food',
  qty          smallint      NOT NULL DEFAULT 1,
  unit_price   decimal(10,2) NOT NULL,
  notes        varchar(255)  DEFAULT NULL,
  PRIMARY KEY (line_id),
  KEY qr_order_id (qr_order_id),
  CONSTRAINT fk_qr_line_order FOREIGN KEY (qr_order_id) REFERENCES rest_qr_orders (qr_order_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- POS lines that came from a QR order, so the guest's status page can follow them through the kitchen.
ALTER TABLE rest_order_lines
  ADD COLUMN IF NOT EXISTS qr_order_id char(36) DEFAULT NULL AFTER order_id,
  ADD KEY IF NOT EXISTS qr_order_id (qr_order_id);

-- Settings: which outlet cooks room-service orders, and whether QR ordering is on.
INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('qr_ordering_enabled', '1', 'QR ordering: 1 lets guests order from the table and room QR codes, 0 turns it off'),
  ('qr_room_outlet', 'Room service', 'QR ordering: name of the outlet that takes room-service orders from room QR codes');
