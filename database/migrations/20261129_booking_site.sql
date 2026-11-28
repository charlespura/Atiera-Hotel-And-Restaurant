-- Guest website (/booking/): photos for room types, outlets and the landing page; online restaurant table
-- requests that CORE2 staff confirm; outlet details shown online; hotel details staff can edit.
-- Safe to run more than once.
SET NAMES utf8mb4;
USE hr3_employeedbhr3;

-- Photos. file = 'asset:<name>.jpg' for the sample photos shipped in public/assets/site/photos/, or a path in
-- private storage (site/YYYY/<random>.jpg) for photos uploaded by staff, served by /booking/photo.php.
CREATE TABLE IF NOT EXISTS site_photos (
  photo_id char(36) NOT NULL,
  owner_type enum('room_type','outlet','site') NOT NULL,
  owner_id varchar(64) NOT NULL,          -- hotel_room_types.type_id, rest_outlets.outlet_id, or a site slot ('hero', 'events')
  file varchar(255) NOT NULL,
  caption varchar(160) DEFAULT NULL,
  sort_order int NOT NULL DEFAULT 0,
  created_by char(36) DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (photo_id),
  KEY site_photos_owner (owner_type, owner_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Online table requests: status Requested until the restaurant confirms (Booked) or declines (Cancelled).
ALTER TABLE rest_table_bookings
  MODIFY status enum('Requested','Booked','Seated','Cancelled','No-show') NOT NULL DEFAULT 'Booked',
  MODIFY created_by char(36) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS email varchar(128) DEFAULT NULL AFTER phone,
  ADD COLUMN IF NOT EXISTS source enum('Staff','Online') NOT NULL DEFAULT 'Staff' AFTER status,
  ADD COLUMN IF NOT EXISTS review_note varchar(255) DEFAULT NULL AFTER notes;

-- What the website shows about each outlet, and whether guests can request a table online.
ALTER TABLE rest_outlets
  ADD COLUMN IF NOT EXISTS description varchar(500) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS opens_at time DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS closes_at time DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS show_online tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS takes_bookings tinyint(1) NOT NULL DEFAULT 0;

UPDATE rest_outlets SET description = 'All-day dining from our own kitchen: Filipino favourites, grills and fresh pasta, with a set lunch on weekdays.',
       opens_at = '06:30:00', closes_at = '22:00:00', show_online = 1, takes_bookings = 1
 WHERE name = 'Main restaurant' AND description IS NULL;
UPDATE rest_outlets SET description = 'Coffee in the morning, cocktails and small plates after dark, and live acoustic music on Fridays.',
       opens_at = '10:00:00', closes_at = '23:59:00', show_online = 1, takes_bookings = 1
 WHERE name = 'Lobby bar' AND description IS NULL;
UPDATE rest_outlets SET description = 'Our restaurant menu brought to your room, any time of day or night.',
       opens_at = '00:00:00', closes_at = '23:59:00', show_online = 1, takes_bookings = 0
 WHERE name = 'Room service' AND description IS NULL;

-- Hotel details for the website. They start as samples (site_info_is_sample = 1) until staff save them
-- on CORE1 → Website.
INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('site_tagline', 'Warm stays, honest food.', 'Website: headline on the landing page'),
  ('site_intro', 'A city hotel and restaurant in Metro Manila: quiet rooms, a kitchen that cooks from scratch, and halls for the days you will remember.', 'Website: one or two sentences under the headline'),
  ('site_highlights', 'Free Wi-Fi in every room|Airport transfers on request|Halls for 12 to 200 guests|Breakfast from 6:30 AM', 'Website: short highlights, separated by |'),
  ('site_events_text', 'Weddings, debuts, seminars and company parties in our function hall and meeting rooms, with menus from our own kitchen and a coordinator from the first call to the last dance.', 'Website: the events section'),
  ('site_address', '123 Sample Avenue, Quezon City, Metro Manila', 'Website: address'),
  ('site_phone', '+63 900 000 0000', 'Website: phone number'),
  ('site_email', 'stay@atiera.example', 'Website: email address'),
  ('site_info_is_sample', '1', 'Website: 1 while the details above are still the sample text'),
  ('site_table_max_party', '12', 'Website: largest party that can request a table online; bigger groups call or ask for an event');

-- Landing page photos (sample photos shipped with the system; staff can replace them).
INSERT IGNORE INTO site_photos (photo_id, owner_type, owner_id, file, caption, sort_order) VALUES
  ('site-hero-1', 'site', 'hero', 'asset:hero-room.jpg', 'A warm room at the end of the day', 1),
  ('site-hero-2', 'site', 'hero', 'asset:hero-dining.jpg', 'Dinner from our own kitchen', 2),
  ('site-hero-3', 'site', 'hero', 'asset:events-ballroom.jpg', 'The function hall set for a reception', 3),
  ('site-events-1', 'site', 'events', 'asset:events-ballroom.jpg', 'Function hall', 1),
  ('site-events-2', 'site', 'events', 'asset:events-wedding.jpg', 'A wedding table', 2);

INSERT INTO site_photos (photo_id, owner_type, owner_id, file, caption, sort_order)
SELECT UUID(), 'outlet', o.outlet_id, CASE o.name WHEN 'Main restaurant' THEN 'asset:dine-main-restaurant.jpg' WHEN 'Lobby bar' THEN 'asset:dine-lobby-bar.jpg' ELSE 'asset:hero-dining.jpg' END, o.name, 1
  FROM rest_outlets o
 WHERE o.name IN ('Main restaurant', 'Lobby bar', 'Room service')
   AND NOT EXISTS (SELECT 1 FROM site_photos p WHERE p.owner_type = 'outlet' AND p.owner_id = o.outlet_id);
