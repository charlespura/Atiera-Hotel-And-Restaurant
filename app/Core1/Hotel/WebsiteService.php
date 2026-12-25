<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Settings;
use Illuminate\Support\Facades\DB as LaravelDB;

/** CORE1 Website: public /booking/ hotel details, photo slots, outlet summary, and waiting request counts. */
final class WebsiteService
{
    public const SLOTS = [
        'hero' => 'Landing page (first three are shown)',
        'events' => 'Events section',
    ];

    public function __construct(
        private Settings $settings,
        private AuditTrail $audit,
    ) {}

    /** @return array{tagline: string, intro: string, highlights: list<string>, events: string, address: string, phone: string, email: string, max_party: int, sample: bool} */
    public function info(): array
    {
        $rawHighlights = (string) $this->settings->get('site_highlights', '');
        $highlights = array_values(array_filter(array_map('trim', explode('|', $rawHighlights))));

        return [
            'tagline' => (string) $this->settings->get('site_tagline', 'Stay and dine, at ATIERA'),
            'intro' => (string) $this->settings->get('site_intro', ''),
            'highlights' => $highlights,
            'events' => (string) $this->settings->get('site_events_text', ''),
            'address' => (string) $this->settings->get('site_address', ''),
            'phone' => (string) $this->settings->get('site_phone', ''),
            'email' => (string) $this->settings->get('site_email', ''),
            'max_party' => max(1, (int) $this->settings->get('site_table_max_party', '12')),
            'sample' => (string) $this->settings->get('site_info_is_sample', '1') === '1',
        ];
    }

    /** @param array<mixed> $in */
    public function saveDetails(array $in): void
    {
        $text = static fn (string $key, int $max = 255): string => mb_substr(trim((string) preg_replace('/\s+/', ' ', (string) ($in[$key] ?? ''))), 0, $max);
        $highlights = array_slice(
            array_values(array_filter(array_map(
                static fn (string $line): string => mb_substr(trim(str_replace('|', '/', $line)), 0, 60),
                preg_split('/\R/', (string) ($in['highlights'] ?? '')) ?: [],
            ))),
            0,
            6,
        );

        $values = [
            'site_tagline' => $text('tagline', 80),
            'site_intro' => $text('intro'),
            'site_highlights' => mb_substr(implode('|', $highlights), 0, 255),
            'site_events_text' => $text('events_text'),
            'site_address' => $text('address', 200),
            'site_phone' => $text('phone', 40),
            'site_email' => mb_strtolower($text('email', 128)),
            'site_table_max_party' => (string) max(1, min(40, (int) ($in['max_party'] ?? 12))),
        ];
        if ($values['site_tagline'] === '' || $values['site_address'] === '' || $values['site_phone'] === '') {
            throw new RuleViolation(__('Enter the headline, address and phone number.'));
        }
        if ($values['site_email'] !== '' && ! filter_var($values['site_email'], FILTER_VALIDATE_EMAIL)) {
            throw new RuleViolation(__('Enter a valid email address.'));
        }

        foreach ($values + ['site_info_is_sample' => '0'] as $key => $value) {
            LaravelDB::table('erp_settings')->updateOrInsert(
                ['setting_key' => $key],
                ['value' => $value],
            );
        }
        $this->settings->forget();
        $this->audit->log('core1.website.save', ['tagline' => $values['site_tagline']]);
    }

    /** @return list<array<string, mixed>> */
    public function outlets(): array
    {
        return Db::all('SELECT name, show_online, takes_bookings, opens_at, closes_at FROM rest_outlets WHERE is_active = 1 ORDER BY name');
    }

    /** @return array{rooms: int, tables: int} */
    public function waiting(): array
    {
        return [
            'rooms' => (int) Db::val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Request'"),
            'tables' => (int) Db::val("SELECT COUNT(*) FROM rest_table_bookings WHERE status = 'Requested'"),
        ];
    }
}
