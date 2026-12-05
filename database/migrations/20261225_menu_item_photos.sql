-- =====================================================================
-- Dish photos (CORE2 Menu and recipes). Safe to import more than once.
--
-- Menu items keep their photos in site_photos like room types and outlets (owner_type 'menu_item',
-- owner_id = rest_menu_items.menu_item_id). The first photo shows on the guest QR menu, the kiosk, the POS,
-- the kitchen display and incoming QR orders, so guests and staff see the dish, not only its name.
-- =====================================================================
SET NAMES utf8mb4;

ALTER TABLE site_photos
  MODIFY owner_type enum('room_type','outlet','site','menu_item') NOT NULL;

-- Sample photos for the demo dishes (free Unsplash-licence photos in public/assets/site/photos/, sources in
-- docs/booking-site.md). Staff replace them under Menu and recipes; only dishes that exist and have no photo get one.
INSERT IGNORE INTO site_photos (photo_id, owner_type, owner_id, file, caption, sort_order)
SELECT CONCAT('photo-', m.menu_item_id), 'menu_item', m.menu_item_id, s.file, m.name, 1
  FROM (SELECT 'menu-adobo' AS id, 'asset:dish-adobo.jpg' AS file
        UNION ALL SELECT 'menu-friedrice', 'asset:dish-garlic-rice.jpg'
        UNION ALL SELECT 'menu-grill', 'asset:dish-grilled-chicken.jpg'
        UNION ALL SELECT 'menu-halo', 'asset:dish-halo-halo.jpg'
        UNION ALL SELECT 'menu-brewed', 'asset:dish-brewed-coffee.jpg'
        UNION ALL SELECT 'menu-iced', 'asset:dish-iced-coffee.jpg'
        UNION ALL SELECT 'menu-shake', 'asset:dish-mango-shake.jpg') s
  JOIN rest_menu_items m ON m.menu_item_id = s.id
 WHERE NOT EXISTS (SELECT 1 FROM site_photos p WHERE p.owner_type = 'menu_item' AND p.owner_id = m.menu_item_id);
