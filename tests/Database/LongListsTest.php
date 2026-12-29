<?php

namespace Tests\Database;

use App\Adm\Administrative\RecordService;
use App\Core1\Hotel\GuestService;
use App\Core1\Hotel\LostFoundService;
use App\Core1\Hotel\LoyaltyMembers;
use App\Core2\Restaurant\BanquetService;
use App\Fin\Financials\PayablesQueries;
use App\Fin\Financials\ReceivablesQueries;
use App\Hr3\Shift\ShiftRequestService;
use App\Hr4\Diagnostics\RequestService as CheckUpRequests;
use App\Log1\Logistics\DocumentService;
use App\Log1\Logistics\LogisticsQueries;
use App\Log1\Logistics\OrderService;
use App\Log1\Logistics\RequestService as PurchaseRequests;
use App\Log2\Fleet\FleetQueries;
use App\Models\User;
use App\Shared\Helpdesk\TicketService;
use App\Support\ListPage;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every list that comes page by page (App\Support\ListPage) against the installed schema and its sample data: read two
 * rows at a time it gives the same rows as in one go, and a search for nonsense finds nothing.
 */
final class LongListsTest extends TestCase
{
    use Hr4Parity;

    /** @return array<string, array{Closure(ListPage, User): array<string, mixed>}> */
    public static function lists(): array
    {
        $lists = [
            'FIN bills' => fn (ListPage $list) => app(PayablesQueries::class)->bills($list),
            'FIN past vouchers' => fn (ListPage $list) => app(PayablesQueries::class)->pastVouchers($list),
            'FIN invoices' => fn (ListPage $list) => app(ReceivablesQueries::class)->invoices('', $list),
            'FIN customers' => fn (ListPage $list) => app(ReceivablesQueries::class)->customersWithBalance($list),
            'FIN collections' => fn (ListPage $list) => app(ReceivablesQueries::class)->collections($list),
            'LOG1 orders' => fn (ListPage $list) => app(OrderService::class)->list('all', null, $list),
            'LOG1 purchase requests' => fn (ListPage $list, User $user) => app(PurchaseRequests::class)->listForTab('all', $user, $list),
            'LOG1 documents' => fn (ListPage $list) => app(DocumentService::class)->list('', $list),
            'LOG1 stock requests' => fn (ListPage $list) => app(LogisticsQueries::class)->stockRequests('1 = 1', [], $list),
            'LOG1 work orders' => fn (ListPage $list) => app(LogisticsQueries::class)->workOrders('1 = 1', [], $list),
            'LOG2 trips' => fn (ListPage $list) => app(FleetQueries::class)->trips('1 = 1', [], false, $list),
            'HR3 shift requests' => fn (ListPage $list, User $user) => app(ShiftRequestService::class)->list('all', $user, '', $list),
            'HR4 check-ups' => fn (ListPage $list, User $user) => app(CheckUpRequests::class)->list($user, '', $list, true)[1],
            'Helpdesk queue' => fn (ListPage $list, User $user) => app(TicketService::class)->queue($user, $list),
            'CORE1 guests' => fn (ListPage $list) => app(GuestService::class)->listing($list),
            'CORE1 feedback' => fn (ListPage $list) => app(GuestService::class)->feedback($list),
            'CORE1 loyalty members' => fn (ListPage $list) => app(LoyaltyMembers::class)->listing($list),
            'CORE1 lost and found history' => fn (ListPage $list) => app(LostFoundService::class)->history('', $list),
            'CORE1 closed inquiries' => fn (ListPage $list) => app(LostFoundService::class)->closedInquiries($list),
            'CORE2 banquets' => fn (ListPage $list) => app(BanquetService::class)->list('all', $list),
            'ADM records' => fn (ListPage $list, User $user) => app(RecordService::class)->list($user, 'Active', '', $list),
        ];

        return array_map(static fn (Closure $list): array => [$list], $lists);
    }

    #[DataProvider('lists')]
    public function test_a_list_gives_the_same_rows_page_by_page_as_in_one_go(Closure $list): void
    {
        $user = User::where('username', 'demo.admin')->firstOrFail();
        $this->actingAs($user);
        $whole = $list(new ListPage(size: 10000), $user);
        $this->assertCount($whole['total'], $whole['rows']);

        $pages = min(20, max(1, (int) ceil($whole['total'] / 2)));
        $rows = [];
        for ($page = 1; $page <= $pages; $page++) {
            array_push($rows, ...$list(new ListPage(page: $page, size: 2), $user)['rows']);
        }
        $this->assertEquals(array_slice($whole['rows'], 0, $pages * 2), $rows);
        $this->assertSame(0, $list(new ListPage('zz%nothing_like_this'), $user)['total']);
    }
}
