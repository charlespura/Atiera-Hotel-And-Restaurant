<?php

/**
 * Guest website content shared by the public pages (/booking/) and the staff pages that edit it:
 * photos of room types (CORE1 Rooms), outlets (CORE2 Menu → Outlets) and the landing page (CORE1 Website),
 * and the hotel details kept in erp_settings (site_*).
 *
 * Photos: site_photos.file is 'asset:<name>.jpg' for the sample photos shipped in public/assets/site/photos/
 * (free Unsplash-licence photos, see docs/booking-site.md), or 'site/YYYY/<random>.jpg' for a photo uploaded by
 * staff. Uploads are kept in private storage, re-encoded as JPEG (which drops camera data such as GPS) and served
 * by /booking/photo.php.
 */
require_once dirname(__DIR__, 2) . '/Core2/core2.php';

const SITE_PHOTO_MAX = 8;               // photos per room type, outlet or landing-page slot
const SITE_PHOTO_SLOTS = ['hero' => 'Landing page (first three are shown)', 'events' => 'Events section'];
const SITE_SAMPLE_ROOM_PHOTOS = [
    'suite' => ['room-suite-1.jpg', 'room-suite-2.jpg'],
    'deluxe' => ['room-deluxe-1.jpg', 'room-deluxe-2.jpg'],
    'standard' => ['room-standard-1.jpg', 'room-standard-2.jpg'],
];

/** Browser URL of a stored photo. */
function site_photo_url(string $file): string
{
    if (str_starts_with($file, 'asset:')) {
        return app_url('/assets/site/photos/' . rawurlencode(substr($file, 6)));
    }
    return app_url('/booking/photo.php?f=' . rawurlencode($file));
}

/** Photos of one owner, in order: [['photo_id', 'file', 'caption', 'url'], ...]. */
function site_photos(string $ownerType, string $ownerId): array
{
    $rows = hr_all('SELECT photo_id, file, caption FROM site_photos WHERE owner_type = ? AND owner_id = ? ORDER BY sort_order, created_at', [$ownerType, $ownerId]);
    return array_map(static fn ($r) => $r + ['url' => site_photo_url($r['file'])], $rows);
}

/** First photo of each dish: [menu_item_id => url]. Dishes without a photo are left out. */
function site_menu_photo_urls(array $menuItemIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('strval', $menuItemIds))));
    if (!$ids) {
        return [];
    }
    $urls = [];
    $rows = hr_all("SELECT owner_id, file FROM site_photos WHERE owner_type = 'menu_item' AND owner_id IN (" . implode(', ', array_fill(0, count($ids), '?')) . ')
                    ORDER BY sort_order DESC, created_at DESC', $ids);
    foreach ($rows as $r) {
        $urls[$r['owner_id']] = site_photo_url($r['file']); // sorted last-to-first, so the first photo wins
    }
    return $urls;
}

/** Small square dish picture for staff pages, or a tile with the dish's first letter when it has no photo. */
function site_dish_thumb(?string $url, string $name, int $size = 44): string
{
    $style = 'width:' . $size . 'px;height:' . $size . 'px';
    if ($url) {
        return '<img class="rest-dish-thumb" src="' . hr_e($url) . '" alt="" loading="lazy" style="' . $style . '">';
    }
    return '<span class="rest-dish-thumb rest-dish-thumb-empty" aria-hidden="true" style="' . $style . '">' . hr_e(mb_strtoupper(mb_substr($name, 0, 1))) . '</span>';
}

/**
 * Photos for a room type. A type without photos shows sample photos picked by its name (suite, deluxe or
 * standard), flagged 'sample' so staff know to upload their own.
 */
function site_room_photos(array $type): array
{
    $photos = site_photos('room_type', $type['type_id']);
    if ($photos) {
        return $photos;
    }
    $name = mb_strtolower($type['name'] . ' ' . ($type['code'] ?? ''));
    $set = str_contains($name, 'suite') ? 'suite' : (str_contains($name, 'deluxe') || str_contains($name, 'family') ? 'deluxe' : 'standard');
    return array_map(
        static fn ($f) => ['photo_id' => null, 'file' => "asset:$f", 'caption' => $type['name'], 'url' => site_photo_url("asset:$f"), 'sample' => true],
        SITE_SAMPLE_ROOM_PHOTOS[$set]
    );
}

/** Saves an uploaded photo for an owner. Throws RuntimeException with a message for the user. */
function site_store_photo(array $upload, string $ownerType, string $ownerId, string $caption = ''): void
{
    if ((int) hr_val('SELECT COUNT(*) FROM site_photos WHERE owner_type = ? AND owner_id = ?', [$ownerType, $ownerId]) >= SITE_PHOTO_MAX) {
        throw new RuntimeException('Up to ' . SITE_PHOTO_MAX . ' photos each. Remove one first.');
    }
    $relative = hr_store_upload($upload, 'site', ['jpg', 'jpeg', 'png'], 8 * 1048576);
    $source = hr_private_path($relative);
    $target = preg_replace('/\.(png|jpe?g)$/', '.jpg', $relative);
    try {
        $size = @getimagesize($source);
        if (!$size || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) || $size[0] < 800 || $size[1] < 500) {
            throw new RuntimeException('Use a JPG or PNG photo at least 800 × 500 pixels, so it looks sharp on the website.');
        }
        $image = $size[2] === IMAGETYPE_PNG ? @imagecreatefrompng($source) : @imagecreatefromjpeg($source);
        if (!$image) {
            throw new RuntimeException('That image could not be read. Please upload a JPG or PNG photo.');
        }
        // Phones store rotation as camera data; apply it before re-encoding drops that data.
        if ($size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $orientation = (int) (@exif_read_data($source)['Orientation'] ?? 1);
            $image = match ($orientation) {
                3 => imagerotate($image, 180, 0), 6 => imagerotate($image, -90, 0), 8 => imagerotate($image, 90, 0), default => $image
            };
        }
        if (imagesx($image) > 1800) {
            $image = imagescale($image, 1800);
        }
        imageinterlace($image, true);
        if (!imagejpeg($image, hr_private_path($target), 82)) {
            throw new RuntimeException('Could not save the photo. Please try again.');
        }
    } catch (Throwable $error) {
        foreach (array_unique([$source, hr_private_path($target)]) as $file) {
            if (is_file($file)) {
                unlink($file); // rejected: keep nothing
            }
        }
        throw $error;
    }
    if ($target !== $relative && is_file($source)) {
        unlink($source);
    }
    $next = (int) hr_val('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM site_photos WHERE owner_type = ? AND owner_id = ?', [$ownerType, $ownerId]);
    hr_exec(
        'INSERT INTO site_photos (photo_id, owner_type, owner_id, file, caption, sort_order, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [hr_uuid(), $ownerType, $ownerId, $target, mb_substr($caption, 0, 160) ?: null, $next, $_SESSION['user_id'] ?? null]
    );
}

/**
 * Handles the photo forms of site_photo_manager() for one owner. Call after the page's permission check;
 * returns true when the posted action was a photo action.
 */
function site_photo_action(string $ownerType, string $ownerId): bool
{
    $action = hr_in('action');
    if (!in_array($action, ['photo_upload', 'photo_delete', 'photo_first'], true)) {
        return false;
    }
    if ($action === 'photo_upload') {
        site_store_photo($_FILES['photo'] ?? [], $ownerType, $ownerId, hr_in('caption'));
        hr_audit('site.photo.upload', ['owner' => "$ownerType:$ownerId"]);
        hr_flash('success', 'Photo added. It shows on the website now.');
        return true;
    }
    $photo = hr_one('SELECT * FROM site_photos WHERE photo_id = ? AND owner_type = ? AND owner_id = ?', [hr_in('photo_id'), $ownerType, $ownerId]);
    if (!$photo) {
        throw new RuntimeException('Photo not found.');
    }
    if ($action === 'photo_delete') {
        hr_exec('DELETE FROM site_photos WHERE photo_id = ?', [$photo['photo_id']]);
        $stored = hr_private_path($photo['file']);
        if (!str_starts_with($photo['file'], 'asset:') && preg_match('~^site/\d{4}/[a-f0-9]{32}\.jpg$~', $photo['file']) && is_file($stored)
            && !hr_val('SELECT 1 FROM site_photos WHERE file = ? LIMIT 1', [$photo['file']])) {
            @unlink($stored); // an orphan file left by a failed delete is harmless: only registered photos are served
        }
        hr_audit('site.photo.delete', ['owner' => "$ownerType:$ownerId"]);
        hr_flash('info', 'Photo removed from the website.');
    } else {
        hr_exec('UPDATE site_photos SET sort_order = sort_order + 1 WHERE owner_type = ? AND owner_id = ?', [$ownerType, $ownerId]);
        hr_exec('UPDATE site_photos SET sort_order = 0 WHERE photo_id = ?', [$photo['photo_id']]);
        hr_flash('success', 'That photo is shown first now.');
    }
    return true;
}

/** Staff photo list with upload, remove and "show first" for one owner. $hidden: extra hidden form fields. */
function site_photo_manager(string $ownerType, string $ownerId, array $hidden = [], string $emptyText = 'No photos yet.'): string
{
    $fields = hr_csrf_field();
    foreach ($hidden as $name => $value) {
        $fields .= '<input type="hidden" name="' . hr_e($name) . '" value="' . hr_e((string) $value) . '">';
    }
    $photos = site_photos($ownerType, $ownerId);
    $html = '<div class="site-photo-grid">';
    foreach ($photos as $i => $p) {
        $html .= '<figure class="site-photo-item"><img src="' . hr_e($p['url']) . '" alt="' . hr_e($p['caption'] ?? '') . '" loading="lazy">'
            . '<figcaption>' . ($i === 0 ? '<strong>First</strong> · ' : '') . hr_e($p['caption'] ?? '') . (str_starts_with($p['file'], 'asset:') ? ' <small class="hr-muted">(sample)</small>' : '') . '</figcaption>'
            . '<div class="hr-inline-form">'
            . ($i > 0 ? '<form method="post">' . $fields . '<input type="hidden" name="photo_id" value="' . hr_e($p['photo_id']) . '"><input type="hidden" name="action" value="photo_first">'
                . '<button class="ui-action" type="submit">Show first</button></form>' : '')
            . '<form method="post">' . $fields . '<input type="hidden" name="photo_id" value="' . hr_e($p['photo_id']) . '"><input type="hidden" name="action" value="photo_delete">'
            . '<button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Remove this photo from the website?" data-ui-confirm-accept="Remove">Remove</button></form></div></figure>';
    }
    $html .= '</div>';
    if (!$photos) {
        $html .= '<p class="hr-muted">' . hr_e($emptyText) . '</p>';
    }
    if (count($photos) < SITE_PHOTO_MAX) {
        $html .= '<form method="post" enctype="multipart/form-data" class="hr-form site-photo-upload">' . $fields . '<input type="hidden" name="action" value="photo_upload">'
            . '<div class="hr-form-row"><label class="hr-field"><span>Photo (JPG or PNG, at least 800 × 500)</span><input type="file" name="photo" accept="image/jpeg,image/png" required></label>'
            . '<label class="hr-field"><span>Caption</span><input name="caption" maxlength="160" placeholder="What the guest sees"></label></div>'
            . '<button class="ui-button ui-button-secondary" type="submit">Upload photo</button></form>';
    }
    return $html;
}

/** Hotel details for the website (erp_settings site_*). */
function site_info(): array
{
    return [
        'tagline' => erp_setting('site_tagline', 'Warm stays, honest food.'),
        'intro' => erp_setting('site_intro', ''),
        'highlights' => array_values(array_filter(array_map('trim', explode('|', erp_setting('site_highlights', ''))))),
        'events' => erp_setting('site_events_text', ''),
        'address' => erp_setting('site_address', ''),
        'phone' => erp_setting('site_phone', ''),
        'email' => erp_setting('site_email', ''),
        'sample' => erp_setting('site_info_is_sample', '0') === '1',
        'checkin' => erp_setting('hotel_checkin_time', '14:00'),
        'checkout' => erp_setting('hotel_checkout_time', '12:00'),
        'deposit_nights' => (int) erp_setting('hotel_deposit_nights', '1'),
        'max_party' => max(1, (int) erp_setting('site_table_max_party', '12')),
    ];
}

/** Outlets shown on the website, with their photos. */
function site_outlets(): array
{
    return array_map(
        static fn ($o) => $o + ['photos' => site_photos('outlet', $o['outlet_id'])],
        hr_all("SELECT * FROM rest_outlets WHERE is_active = 1 AND show_online = 1 ORDER BY takes_bookings DESC, name")
    );
}

/** Half-hour times a table can be requested at an outlet: from opening to one hour before closing. */
function site_table_slots(array $outlet): array
{
    if (!$outlet['opens_at'] || !$outlet['closes_at']) {
        return [];
    }
    $open = strtotime('2000-01-01 ' . $outlet['opens_at']);
    $close = strtotime('2000-01-01 ' . $outlet['closes_at']);
    $first = (int) ceil($open / 1800) * 1800;
    $slots = [];
    for ($t = $first; $t <= $close - 3600; $t += 1800) {
        $slots[] = date('H:i', $t);
    }
    return $slots;
}

/** "6:30 AM – 10:00 PM", or "Open 24 hours". */
function site_hours(array $outlet): string
{
    if (!$outlet['opens_at'] || !$outlet['closes_at']) {
        return '';
    }
    if ($outlet['opens_at'] === '00:00:00' && $outlet['closes_at'] >= '23:59:00') {
        return 'Open 24 hours';
    }
    $close = $outlet['closes_at'] >= '23:59:00' ? 'midnight' : date('g:i A', strtotime($outlet['closes_at']));
    return date('g:i A', strtotime($outlet['opens_at'])) . ' – ' . $close;
}
