<?php

namespace Tests\Database;

use App\Core1\Hotel\Folio;
use App\Core1\Hotel\FrontDeskService;
use App\Core1\Hotel\HotelOperations;
use App\Core1\Hotel\LoyaltyBirthdays;
use App\Core1\Hotel\LoyaltyExpiry;
use App\Core1\Hotel\LoyaltyMembers;
use App\Core1\Hotel\LoyaltyPoints;
use App\Core1\Hotel\LoyaltyReport;
use App\Core1\Hotel\ReservationService;
use App\Core2\Restaurant\PosService;
use App\Exceptions\RuleViolation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The loyalty program on the real tables: a stay and a restaurant bill that earn and use points, with their journals. */
final class Core1LoyaltyTest extends TestCase
{
    private User $clerk;

    private string $lastEmail = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ATIERA_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Enable ATIERA_MARIADB_TEST for a seeded disposable MariaDB database.');
        }
        config(['database.connections.mysql.database' => 'atiera_db_test']);
        DB::setDefaultConnection('mysql');
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->clerk = User::where('username', 'demo.admin')->firstOrFail();
        $this->actingAs($this->clerk);
        Mail::shouldReceive('html')->andReturnUsing(function (string $html): void {
            $this->lastEmail = $html;
        });
    }

    private function member(string $name): array
    {
        return app(LoyaltyMembers::class)->enroll(['first_name' => $name, 'last_name' => 'Loyal', 'email' => strtolower($name).'.loyal@example.com', 'birth_month' => 5, 'birth_day' => 6], $this->clerk->user_id);
    }

    /** Send the code and read it from the email. */
    private function code(callable $send): string
    {
        $send();
        preg_match('/code is (\d{6})/', $this->lastEmail, $match);

        return $match[1];
    }

    private function assertJournalsBalanced(): void
    {
        $this->assertSame([], DB::select('SELECT entry_id FROM fin_journal_lines GROUP BY entry_id HAVING ABS(SUM(debit) - SUM(credit)) > 0.005'));
    }

    public function test_a_stay_earns_and_uses_points(): void
    {
        $member = $this->member('Stella');
        $room = DB::table('hotel_rooms as rm')->where('rm.is_active', 1)->whereIn('rm.housekeeping_status', ['Clean', 'Inspected'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('hotel_reservations as r')->whereColumn('r.room_id', 'rm.room_id')->whereIn('r.status', ['Confirmed', 'Checked in']))->first();
        $this->assertNotNull($room, 'The seeds have a clean free room.');
        $today = date('Y-m-d');
        [$id] = app(ReservationService::class)->create(['type_id' => $room->type_id, 'arrival' => $today, 'departure' => date('Y-m-d', strtotime('+1 day')), 'adults' => 1, 'children' => 0,
            'first_name' => 'Stella', 'last_name' => 'Loyal', 'email' => 'stella.loyal@example.com', 'source' => 'Walk-in'], $this->clerk->user_id, $today);
        $desk = app(FrontDeskService::class);
        $hotel = app(HotelOperations::class);
        $desk->checkIn($hotel->findReservation($id), $room->room_id, [], $today);
        $desk->nightAudit($today, $today);
        $stay = $hotel->findReservation($id);
        $rate = (float) $stay['rate'];
        app(LoyaltyPoints::class)->add($member, 'Adjusted', 500, 0, 'manual', 'mariadb-test', 'Given by the test');

        $code = $this->code(fn () => $desk->sendPointsCode($stay, 400, $this->clerk->user_id));
        $this->assertSame(['points' => 400, 'amount' => 400.0], $desk->usePoints($stay, $code, $this->clerk->user_id));
        $this->assertSame(round($rate - 400, 2), app(Folio::class)->balance($id));
        $desk->payment($stay, $rate - 400, 'Cash', '', '1000');
        $out = $desk->checkOut($stay, date('Y-m-d', strtotime('+1 day')));

        $this->assertSame((int) floor(($rate - 400) / 100), $out['points']);
        $this->assertSame(100 + $out['points'], app(LoyaltyPoints::class)->balance($member['member_id']));
        $this->assertSame(0, app(LoyaltyPoints::class)->earnStay($stay), 'a stay earns once');
        $this->assertJournalsBalanced();
    }

    public function test_a_restaurant_bill_earns_uses_and_gives_back_points(): void
    {
        $member = $this->member('Rosa');
        app(LoyaltyPoints::class)->add($member, 'Adjusted', 300, 0, 'manual', 'mariadb-test', 'Given by the test');
        $pos = app(PosService::class);
        $outlet = (string) DB::table('rest_outlets')->where('is_active', 1)->value('outlet_id');
        $dish = DB::table('rest_menu_items')->where('is_available', 1)->where('price', '>', 0)->orderByDesc('price')->first();
        [$id] = $pos->open($outlet, ['order_type' => 'Take-out'], ['user_id' => $this->clerk->user_id]);
        $pos->add($pos->order($id), $dish->menu_item_id, (int) ceil(1000 / $dish->price), '');
        $pos->attachMember($pos->order($id), $member['member_no'], $this->clerk->user_id);
        $before = (float) $pos->order($id)['total'];

        $code = $this->code(fn () => $pos->sendPointsCode($pos->order($id), 200, $this->clerk->user_id));
        $pos->usePoints($pos->order($id), $code, $this->clerk->user_id);
        $this->assertSame(round($before - 200, 2), (float) $pos->order($id)['total']);
        $this->assertSame(200, $pos->returnPoints($pos->order($id), $this->clerk->user_id));
        $this->assertSame($before, (float) $pos->order($id)['total']);

        $code = $this->code(fn () => $pos->sendPointsCode($pos->order($id), 300, $this->clerk->user_id));
        $pos->usePoints($pos->order($id), $code, $this->clerk->user_id);
        $this->assertSame(0, app(LoyaltyPoints::class)->balance($member['member_id']));
        $closed = $pos->close($pos->order($id), 'pay', ['method' => 'Cash', 'tendered' => $before]);
        $this->assertSame('Paid', $closed['status']);
        $this->assertSame((int) floor(($before - 300) / 100), app(LoyaltyPoints::class)->balance($member['member_id']));
        $this->assertJournalsBalanced();

        $this->expectException(RuleViolation::class);
        app(LoyaltyPoints::class)->add($member, 'Used', -100000, 0, 'test', 'too-many', 'More than the balance');
    }

    public function test_points_are_warned_about_and_then_expire(): void
    {
        $member = $this->member('Xenia');
        app(LoyaltyPoints::class)->add($member, 'Adjusted', 250, 0, 'manual', 'mariadb-test', 'Given by the test');
        $expiry = fn (): LoyaltyExpiry => app(LoyaltyExpiry::class);
        $mine = fn (array $rows): array => array_values(array_filter($rows, fn (array $row): bool => $row['member_no'] === $member['member_no']));

        $this->travelTo(now()->addMonthsNoOverflow(12)->subDays(10));
        $this->assertCount(1, $mine($expiry()->warn()));
        $this->assertStringContainsString('250 points', $this->lastEmail);
        $this->assertSame([], $mine($expiry()->warn()));
        $this->travel(30)->days();
        $this->assertSame([], $mine($expiry()->expire()));
        $this->travel(1)->days();
        $this->assertSame([['member_no' => $member['member_no'], 'points' => 250]], $mine($expiry()->expire()));
        $this->assertSame(0, app(LoyaltyPoints::class)->balance($member['member_id']));
        $this->travelBack();
    }

    public function test_birthday_points_and_the_report_on_the_real_tables(): void
    {
        $member = $this->member('Bertha'); // born on May 6
        app(LoyaltyPoints::class)->add($member, 'Earned', 10, 1000, 'rest_orders', 'mariadb-test', 'Bill test');
        $this->travelTo(now()->addYear()->setDate((int) now()->addYear()->format('Y'), 5, 8));
        $mine = fn (array $rows): array => array_values(array_filter($rows, fn (array $row): bool => $row['member_no'] === $member['member_no']));
        $this->assertCount(1, $mine(app(LoyaltyBirthdays::class)->give()));
        $this->assertSame([], $mine(app(LoyaltyBirthdays::class)->give()));

        $report = app(LoyaltyReport::class)->build(now()->subYear()->toDateString(), now()->toDateString());
        $this->assertSame((int) DB::table('loyalty_points')->sum('points'), $report['months'][0]['owed']);
        $this->assertGreaterThanOrEqual(110, $report['totals']['given']);
        $this->travelBack();
    }

    public function test_the_pages_read_the_real_tables(): void
    {
        $this->withoutVite();
        $member = $this->member('Page');
        foreach (['?q=Page', '?tab=enroll&q=an', '?tab=reports', '?tab=rules', '?id='.$member['member_id']] as $query) {
            $this->get('/core1/hotel/loyalty'.$query)->assertOk();
        }
        $this->get('/core1/hotel/guests?id='.$member['guest_id'])->assertOk();
    }
}
