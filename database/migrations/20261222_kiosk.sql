-- Self-service kiosk with an AI helper (docs/kiosk.md). Safe to run again.
-- A kiosk is a touch screen in the lobby or the restaurant that opens /kiosk/?k=<device_key>. Guests order food
-- (dine-in or take-out, pay at the counter) or request a room (the front desk confirms it and takes the deposit).
-- Nothing is paid at the kiosk. Food orders wait in CORE2 → QR orders like QR orders do, until staff accept them;
-- room requests wait in CORE1 → Reservations → Online requests.

CREATE TABLE IF NOT EXISTS guest_kiosks (
  kiosk_id     char(36)     NOT NULL,
  name         varchar(80)  NOT NULL,
  device_key   char(32)     NOT NULL,       -- random secret in the kiosk's link; a new key stops the old link
  outlet_id    char(36)     DEFAULT NULL,   -- restaurant that cooks the kiosk's food orders; NULL: no food
  takes_rooms  tinyint(1)   NOT NULL DEFAULT 1,
  is_active    tinyint(1)   NOT NULL DEFAULT 1,
  last_seen_at datetime     DEFAULT NULL,
  created_by   char(36)     DEFAULT NULL,
  created_at   datetime     NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (kiosk_id),
  UNIQUE KEY device_key (device_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Kiosk food orders use the QR order queue: no table and no room, but a kiosk and Take-out as a choice.
ALTER TABLE rest_qr_orders
  MODIFY COLUMN order_type enum('Dine-in','Take-out','Room service') NOT NULL,
  ADD COLUMN IF NOT EXISTS kiosk_id char(36) DEFAULT NULL AFTER room_id,
  ADD KEY IF NOT EXISTS kiosk_id (kiosk_id);

ALTER TABLE rest_orders
  MODIFY COLUMN source enum('Staff','QR','Kiosk') NOT NULL DEFAULT 'Staff';

ALTER TABLE hotel_reservations
  MODIFY COLUMN source enum('Walk-in','Phone','Email','Online','Travel agency','Corporate','Kiosk') NOT NULL DEFAULT 'Phone';

INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('kiosk_enabled', '1', 'Kiosk: 1 lets the lobby and restaurant kiosks take orders and room requests, 0 pauses every kiosk'),
  ('kiosk_ai_enabled', '1', 'Kiosk: 1 shows the AI helper (uses the Groq key of ATIERAbot), 0 hides it');
