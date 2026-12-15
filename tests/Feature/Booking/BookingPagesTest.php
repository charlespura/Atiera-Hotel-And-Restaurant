<?php

namespace Tests\Feature\Booking;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class BookingPagesTest extends TestCase
{
    use ReadsGuestPages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware(PreventRequestForgery::class);
        BookingSchema::base();
        DB::table('hotel_guests')->insert(['guest_id' => 'g1', 'first_name' => 'Lia', 'last_name' => 'Tan']);
        DB::table('hotel_room_types')->insert(['type_id' => 't1', 'name' => 'Deluxe']);
        DB::table('hotel_reservations')->insert([
            ['reservation_id' => 'r1', 'res_no' => 'RES-2026-0001', 'guest_id' => 'g1', 'type_id' => 't1', 'arrival' => '2026-12-01', 'departure' => '2026-12-03',
                'status' => 'Checked out', 'feedback_token' => str_repeat('a', 32)],
            ['reservation_id' => 'r2', 'res_no' => 'RES-2026-0002', 'guest_id' => 'g1', 'type_id' => 't1', 'arrival' => '2026-12-05', 'departure' => '2026-12-06',
                'status' => 'Confirmed', 'feedback_token' => str_repeat('b', 32)],
        ]);
    }

    public function test_feedback_once_per_stay_with_the_legacy_messages(): void
    {
        $url = '/booking/feedback.php';
        $token = str_repeat('a', 32);
        $stay = $this->props($this->get($url.'?t='.$token)->assertOk())['stay'];
        $this->assertSame(['Lia', 'Deluxe', 'Dec 1, 2026', 'Dec 3, 2026', 'RES-2026-0001', false],
            [$stay['first_name'], $stay['type_name'], $stay['arrival_text'], $stay['departure_text'], $stay['res_no'], $stay['answered']]);
        $this->assertNull($this->props($this->get($url.'?t='.str_repeat('b', 32)))['stay']);

        $this->post($url, ['t' => $token, 'rating' => 9])->assertRedirect($url.'?t='.$token);
        $this->assertSame(['Please choose a rating from 1 to 5 stars.'], $this->flashes($this->get($url.'?t='.$token)));
        $this->post($url, ['t' => $token, 'rating' => 2, 'comments' => 'Noisy room']);
        $this->assertDatabaseHas('hotel_feedback', ['reservation_id' => 'r1', 'guest_id' => 'g1', 'rating' => 2, 'comments' => 'Noisy room', 'source' => 'Guest']);
        $page = $this->get($url.'?t='.$token);
        $this->assertSame(['Thank you for your feedback.'], $this->flashes($page));
        $this->assertTrue($this->props($page)['stay']['answered']);
        $this->post($url, ['t' => $token, 'rating' => 5]);
        $this->assertSame(1, DB::table('hotel_feedback')->count());
        $this->assertSame(['This feedback link was already used or has expired.'], $this->flashes($this->get($url.'?t='.$token)));
    }

    public function test_only_registered_site_photos_are_served(): void
    {
        $private = sys_get_temp_dir().'/booking-photo-'.bin2hex(random_bytes(4));
        config(['filesystems.disks.private_files.root' => $private]);
        $file = 'site/2026/'.str_repeat('c', 32).'.jpg';
        File::ensureDirectoryExists(dirname($private.'/'.$file));
        File::put($private.'/'.$file, 'jpeg bytes');
        $this->get('/booking/photo.php?f='.$file)->assertNotFound()->assertSeeText('Photo not found.');
        DB::table('site_photos')->insert(['photo_id' => 'p1', 'owner_type' => 'room_type', 'owner_id' => 't1', 'file' => $file]);
        $this->get('/booking/photo.php?f='.$file)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/booking/photo.php?f=../../.env')->assertNotFound();
        File::deleteDirectory($private);
    }
}
