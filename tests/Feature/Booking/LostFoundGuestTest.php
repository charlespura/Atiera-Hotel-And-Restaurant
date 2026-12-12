<?php

namespace Tests\Feature\Booking;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class LostFoundGuestTest extends TestCase
{
    private string $url = '/booking/lost-found.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        Mail::fake();
        BookingSchema::base();
        BookingSchema::lostFound();
        DB::table('hr_configurable_types')->insert(['type_id' => 'c1', 'group_key' => 'lost_item_category', 'name' => 'Electronics']);
    }

    public function test_report_then_check_the_status(): void
    {
        $this->get($this->url)->assertOk()->assertSee('Lost something?')->assertSee('<option value="Electronics"', false);
        $this->post($this->url, ['action' => 'report', 'guest_name' => 'Lia Tan', 'email' => 'lia@example.test', 'phone' => '12',
            'description' => 'Black phone'])->assertRedirect($this->url);
        $this->get($this->url)->assertSee('Check your mobile number. Philippine mobile')
            ->assertSee('Black phone</textarea>', false);

        $this->post($this->url, ['action' => 'report', 'guest_name' => 'Lia Tan', 'email' => 'Lia@Example.test', 'phone' => '0917 123 4567',
            'category' => 'Electronics', 'description' => 'Black phone', 'lost_place' => 'Pool', 'lost_on' => date('Y-m-d')])->assertRedirect($this->url.'?view=done');
        $inquiry = (array) DB::table('lost_inquiries')->first();
        $this->assertSame(['Guest website', 'lia@example.test', '+639171234567', 'Electronics', 'Open'], [$inquiry['source'], $inquiry['email'], $inquiry['phone'], $inquiry['category'], $inquiry['status']]);
        $this->get($this->url.'?view=done')->assertSee('Your reference number')->assertSee($inquiry['ref_no']);

        $this->post($this->url, ['action' => 'status', 'ref_no' => strtolower($inquiry['ref_no']), 'email' => 'LIA@example.test'])->assertRedirect($this->url.'?view=status');
        $this->get($this->url.'?view=status')->assertSee('We are still looking')->assertSee($inquiry['ref_no'].' · Black phone');
        $this->post($this->url, ['action' => 'status', 'ref_no' => $inquiry['ref_no'], 'email' => 'other@example.test']);
        $this->get($this->url.'?view=status')->assertSee('We could not find a report with that reference number and email address.');
    }

    public function test_honeypot_and_report_limit(): void
    {
        $this->post($this->url, ['action' => 'report', 'website' => 'spam', 'guest_name' => 'Bot', 'email' => 'b@example.test', 'description' => 'x'])
            ->assertRedirect($this->url.'?view=done');
        $this->assertSame(0, DB::table('lost_inquiries')->count());
        foreach (range(1, 3) as $n) {
            $this->post($this->url, ['action' => 'report', 'guest_name' => 'Lia', 'email' => 'l@example.test', 'description' => 'Item '.$n]);
        }
        $this->post($this->url, ['action' => 'report', 'guest_name' => 'Lia', 'email' => 'l@example.test', 'description' => 'Item 4'])->assertRedirect($this->url);
        $this->get($this->url)->assertSee('Too many reports from this device. Please call the front desk instead.');
        $this->assertSame(3, DB::table('lost_inquiries')->count());
    }
}
