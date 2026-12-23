-- Moving a guest to another room during the stay (docs/core1-core2-log2.md): who moved, from where to where, the price
-- before and after, and why. Import after 20270113_senior_pwd_discount.sql. Safe to run more than once.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS hotel_room_moves (
  move_id        char(36)      NOT NULL,
  reservation_id char(36)      NOT NULL,
  from_room_id   char(36)      NOT NULL,
  to_room_id     char(36)      NOT NULL,
  old_rate       decimal(12,2) NOT NULL,
  new_rate       decimal(12,2) NOT NULL,
  reason         varchar(255)  NOT NULL,
  needs_repair   tinyint(1)    NOT NULL DEFAULT 0,   -- the room they left was put out of order
  moved_by       char(36)      DEFAULT NULL,
  moved_at       datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (move_id),
  KEY stay (reservation_id, moved_at),
  CONSTRAINT fk_move_stay FOREIGN KEY (reservation_id) REFERENCES hotel_reservations (reservation_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
