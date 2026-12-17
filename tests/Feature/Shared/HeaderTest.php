<?php

namespace Tests\Feature\Shared;

use App\Http\Controllers\Shared\HeaderController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Exports\ExportSchema;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class HeaderTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::table('users', fn (Blueprint $t) => $t->boolean('fullscreen_mode')->default(false));
        $this->root = ExportSchema::create();
        $this->travelTo('2026-12-14 07:00:00');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_search_only_finds_pages_the_person_can_open(): void
    {
        $this->actingAs(Hr4Schema::user('u-staff', ['leave.request' => 'own']));
        $titles = array_column($this->getJson('/include/search.php?q=employee')->assertOk()->json(), 'title');
        $this->assertNotContains('Employee MasterList', $titles);
        $this->getJson('/include/search.php?q=')->assertExactJson([]);

        $this->actingAs(Hr4Schema::user('u-hr', ['employee.view' => 'all', 'employee.edit' => 'all']));
        $titles = array_column($this->getJson('/include/search.php?q=employee')->json(), 'title');
        $this->assertContains('Employee MasterList', $titles);
        $this->assertContains('Add Employee', $titles);
    }

    public function test_search_finds_type_pages_for_people_who_may_edit_them(): void
    {
        $search = fn (string $q): array => array_column($this->getJson('/include/search.php?q='.urlencode($q))->assertOk()->json(), 'title');

        $this->actingAs(Hr4Schema::user('u-chef', ['menu.manage' => 'all']));
        $this->assertSame(['Menu categories · CORE2 Restaurant'], $search('menu cate'));
        $this->assertSame(['Menu categories · CORE2 Restaurant'], $search('Menu category'));

        // Menu categories need company-wide menu.manage, as in the type menu.
        $this->actingAs(Hr4Schema::user('u-sous', ['menu.manage' => 'department']));
        $this->assertSame([], $search('menu cate'));
        $this->actingAs(Hr4Schema::user('u-guest', ['leave.request' => 'own']));
        $this->assertSame([], $search('menu cate'));
        $this->assertSame([], $search('configurable types'));

        // Shift types need department-wide schedule.manage; "add shift" still finds the shift editor, once.
        $this->actingAs(Hr4Schema::user('u-sup', ['schedule.manage' => 'department']));
        $this->assertSame(['Status types · HR3 Workforce'], $search('status type'));
        $this->assertSame(['Shifts · HR3 Workforce'], $search('add shift'));
        $this->assertNotContains('Menu categories · CORE2 Restaurant', $search('configurable types'));
    }

    public function test_clock_fullscreen_and_help(): void
    {
        $this->actingAs(Hr4Schema::user('u-ana', ['claims.file' => 'own']));
        $clock = $this->getJson('/include/clock-info.php')->assertOk()->json();
        $this->assertFalse($clock['employee']);
        $this->assertSame('Some details could not be loaded.', $clock['error']); // the holiday tables are not in this test database
        $this->assertIsInt($clock['now']);

        $this->postJson('/shared/header/fullscreen', ['fullscreen' => 1])->assertJson(['success' => true, 'fullscreen' => 1]);
        $this->assertDatabaseHas('users', ['user_id' => 'u-ana', 'fullscreen_mode' => 1]);

        $this->get('/shared/help')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/help')
            ->where('staffCommands', false));
        $this->get('/include/system-help.php')->assertStatus(308)->assertRedirect('/shared/help');
    }

    public function test_help_shows_only_the_guides_for_this_person(): void
    {
        $this->actingAs(Hr4Schema::user('u-desk', ['frontdesk.manage' => 'all']));
        $titles = collect($this->get('/shared/help')->viewData('page')['props']['guides'])->pluck('guides')->flatten(1)->pluck('title');
        $this->assertTrue($titles->contains('Check in a guest'));
        $this->assertFalse($titles->contains('Book a room (phone, walk-in, email)'));
    }

    public function test_a_report_table_exports_with_the_register(): void
    {
        $this->assertSame('core1/hotel/rooms.php', HeaderController::page('http://localhost/core1/hotel/rooms?x=1'));
        $this->assertSame('rooms', HeaderController::reportFor('core1/hotel/rooms.php')[0]);
        $this->assertNull(HeaderController::reportFor('hr2/ess/home.php'));

        $this->actingAs(Hr4Schema::user('u-desk', ['room.view' => 'all']));
        DB::table('report_export_settings')->insert(['report_key' => 'rooms', 'protection' => 'none']);
        $payload = json_encode(['format' => 'csv', 'page' => '/core1/hotel/rooms', 'title' => 'Rooms', 'filters' => ['Floor' => '2'],
            'columns' => ['Room', 'Status'], 'rows' => [['201', 'Clean'], ['202', 'Dirty']]]);
        $this->post('/shared/exports/table', ['payload' => $payload], ['referer' => 'http://localhost/core1/hotel/rooms'])->assertOk();
        $this->assertDatabaseHas('report_exports', ['report_key' => 'rooms', 'row_count' => 2, 'exported_by' => 'u-desk']);

        $this->post('/shared/exports/table', ['payload' => json_encode(['page' => '/hr2/ess/home', 'columns' => [], 'rows' => []])])->assertStatus(400);
        $this->post('/shared/exports/table', ['payload' => $payload], ['referer' => 'http://localhost/fin/financials/ledger'])->assertStatus(400);
    }
}
