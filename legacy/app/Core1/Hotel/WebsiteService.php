<?php

namespace Atiera\Core1\Hotel;

use Atiera\Exceptions\ValidationException;

/**
 * CORE1 Website: what the guest website (/booking/) says about the hotel (headline, introduction, highlights,
 * events text, contact details, largest party for an online table request).
 */
final class WebsiteService
{
    /**
     * Saves the website details. $in: tagline, intro, highlights (one per line), events_text, address, phone,
     * email, max_party. Text is kept on one line and cut to the column size; the sample flag is cleared.
     */
    public function saveDetails(array $in): void
    {
        $text = static fn (string $key, int $max = 255): string => mb_substr(trim(preg_replace('/\s+/', ' ', $in[$key])), 0, $max);
        $highlights = array_slice(array_values(array_filter(array_map(static fn ($l) => mb_substr(trim(str_replace('|', '/', $l)), 0, 60), preg_split('/\R/', $in['highlights'])))), 0, 6);
        $values = [
            'site_tagline' => $text('tagline', 80),
            'site_intro' => $text('intro'),
            'site_highlights' => mb_substr(implode('|', $highlights), 0, 255),
            'site_events_text' => $text('events_text'),
            'site_address' => $text('address', 200),
            'site_phone' => $text('phone', 40),
            'site_email' => mb_strtolower($text('email', 128)),
            'site_table_max_party' => (string) max(1, min(40, (int) $in['max_party'])),
        ];
        if ($values['site_tagline'] === '' || $values['site_address'] === '' || $values['site_phone'] === '') {
            throw new ValidationException('Enter the headline, address and phone number.');
        }
        if ($values['site_email'] !== '' && !filter_var($values['site_email'], FILTER_VALIDATE_EMAIL)) {
            throw new ValidationException('Enter a valid email address.');
        }
        foreach ($values + ['site_info_is_sample' => '0'] as $key => $value) {
            hr_exec('INSERT INTO erp_settings (setting_key, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$key, $value]);
        }
        hr_audit('core1.website.save', ['tagline' => $values['site_tagline']]);
    }

    /** Active restaurant outlets as the website shows them. */
    public function outlets(): array
    {
        return hr_all('SELECT name, show_online, takes_bookings, opens_at, closes_at FROM rest_outlets WHERE is_active = 1 ORDER BY name');
    }

    /** Online requests waiting for staff: ['rooms' => n, 'tables' => n]. */
    public function waiting(): array
    {
        return ['rooms' => (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Request'"), 'tables' => (int) hr_val("SELECT COUNT(*) FROM rest_table_bookings WHERE status = 'Requested'")];
    }
}
