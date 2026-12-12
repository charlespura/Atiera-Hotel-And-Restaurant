<?php

namespace Tests\Feature\Shared\Helpdesk;

use App\Shared\Helpdesk\SlaService;
use App\Shared\Helpdesk\TicketService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class HelpdeskTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::shared();
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$p) => implode('', array_map(fn ($v) => (string) $v, $p)));
        Schema::create('helpdesk_categories', function (Blueprint $t) {
            $t->string('category_id')->primary();
            $t->string('department_id');
            $t->string('name');
            $t->boolean('is_active')->default(true);
        });
        Schema::create('helpdesk_sla_rules', function (Blueprint $t) {
            $t->string('priority')->primary();
            $t->integer('response_hours');
            $t->integer('resolve_hours');
        });
        Schema::create('helpdesk_tickets', function (Blueprint $t) {
            $t->string('ticket_id')->primary();
            $t->string('ticket_no');
            foreach (['requester_user_id', 'requester_employee_id', 'department_id', 'category_id', 'assigned_employee_id', 'location', 'room_id', 'lost_item_id',
                'room_previous_status', 'room_previous_note', 'attachment_path'] as $c) {
                $t->string($c)->nullable();
            }
            $t->string('priority');
            $t->string('title');
            $t->text('description');
            $t->decimal('estimated_cost', 14, 2)->nullable();
            $t->string('status')->default('Open');
            foreach (['response_due_at', 'resolve_due_at', 'first_response_at', 'resolved_at', 'closed_at', 'hold_started_at', 'response_breached_at', 'resolve_breached_at'] as $c) {
                $t->dateTime($c)->nullable();
            }
            $t->integer('paused_minutes')->default(0);
            $t->boolean('is_breached')->default(false);
            $t->boolean('response_warning_sent')->default(false);
            $t->boolean('resolve_warning_sent')->default(false);
            $t->timestamp('created_at')->useCurrent();
            $t->timestamp('updated_at')->useCurrent();
        });
        Schema::create('helpdesk_history', function (Blueprint $t) {
            $t->string('history_id')->primary();
            $t->string('ticket_id');
            $t->string('actor_user_id')->nullable();
            $t->string('event_type');
            $t->string('old_value')->nullable();
            $t->string('new_value')->nullable();
            $t->text('note')->nullable();
            $t->boolean('is_internal')->default(false);
            $t->dateTime('created_at')->nullable();
        });
        Schema::create('hotel_rooms', function (Blueprint $t) {
            $t->string('room_id')->primary();
            $t->string('room_no');
            $t->string('housekeeping_status')->default('Clean');
            $t->string('status_note')->nullable();
            $t->boolean('is_active')->default(true);
        });
        Schema::create('hotel_reservations', function (Blueprint $t) {
            $t->string('reservation_id')->primary();
            $t->string('room_id')->nullable();
            $t->string('status');
        });
        Schema::create('lost_items', function (Blueprint $t) {
            $t->string('item_id')->primary();
            $t->string('tag_no');
        });
        foreach (['purchase_requests' => ['pr_id', 'pr_no'], 'stock_requests' => ['request_id', 'request_no']] as $table => [$id, $no]) {
            Schema::create($table, function (Blueprint $t) use ($id, $no) {
                $t->string($id)->primary();
                $t->string($no);
                $t->string('status');
                $t->decimal('estimated_total', 14, 2)->nullable();
                $t->string('department_id')->nullable();
                $t->string('employee_id')->nullable();
                $t->string('helpdesk_ticket_id')->nullable();
                $t->timestamp('created_at')->useCurrent();
            });
        }
        DB::table('departments')->insert([['department_id' => 'd-eng', 'name' => 'Engineering'], ['department_id' => 'd-fo', 'name' => 'Front Office']]);
        DB::table('helpdesk_sla_rules')->insert([['priority' => 'Urgent', 'response_hours' => 1, 'resolve_hours' => 4], ['priority' => 'Normal', 'response_hours' => 4, 'resolve_hours' => 24]]);
        DB::table('hotel_rooms')->insert(['room_id' => 'r205', 'room_no' => '205', 'housekeeping_status' => 'Clean']);
        DB::table('hotel_reservations')->insert(['reservation_id' => 'res1', 'room_id' => 'r205', 'status' => 'Confirmed']);
        foreach ([['u-desk', 'e-desk', 'd-fo', 'Dina', 'Desk'], ['u-tech', 'e-tech', 'd-eng', 'Toni', 'Tech'], ['u-head', 'e-head', 'd-eng', 'Hana', 'Head']] as [$u, $e, $d, $f, $l]) {
            DB::table('employees')->insert(['employee_id' => $e, 'user_id' => $u, 'department_id' => $d, 'first_name' => $f, 'last_name' => $l, 'status' => '1']);
        }
    }

    public function test_the_whole_ticket_workflow_with_a_room_out_of_order(): void
    {
        $desk = Hr4Schema::user('u-desk', ['helpdesk.create' => 'own', 'housekeeping.manage' => 'all']);
        $tech = Hr4Schema::user('u-tech', ['helpdesk.handle' => 'department']);
        $head = Hr4Schema::user('u-head', ['helpdesk.handle' => 'department', 'helpdesk.assign' => 'department']);

        $this->actingAs($desk)->get('/shared/helpdesk/new')->assertInertia(fn (AssertableInertia $page) => $page->component('shared/helpdesk/new')->has('categories', 2));
        $category = DB::table('helpdesk_categories')->where('department_id', 'd-eng')->value('category_id'); // "General request" made for every department
        $this->post('/shared/helpdesk/new', ['department_id' => 'd-eng', 'category_id' => $category, 'priority' => 'Rush', 'title' => 'Leak', 'description' => 'x'])
            ->assertRedirect('/shared/helpdesk/new')->assertSessionHas('danger', 'Choose a valid priority.');
        $response = $this->post('/shared/helpdesk/new', ['department_id' => 'd-eng', 'category_id' => $category, 'priority' => 'Urgent', 'title' => 'Leaking sink',
            'description' => 'Water on the floor', 'room_id' => 'r205', 'mark_room_out_of_order' => '1']);
        $ticket = (array) DB::table('helpdesk_tickets')->first();
        $response->assertRedirect('/shared/helpdesk/ticket?id='.$ticket['ticket_id'])->assertSessionHas('success', 'Your request was submitted.');
        $this->assertSame(['Open', 'Room 205', 'Clean'], [$ticket['status'], $ticket['location'], $ticket['room_previous_status']]);
        $this->assertDatabaseHas('hotel_rooms', ['room_id' => 'r205', 'housekeeping_status' => 'Out of order']);
        $this->assertDatabaseHas('hotel_reservations', ['reservation_id' => 'res1', 'room_id' => null]); // taken off the confirmed booking
        $url = '/shared/helpdesk/ticket?id='.$ticket['ticket_id'];

        // A handler without assignment permission may only pick up the ticket for themselves.
        $this->actingAs($tech)->get('/shared/helpdesk/queue')->assertInertia(fn (AssertableInertia $page) => $page->has('tickets', 1));
        $this->post($url, ['action' => 'assign', 'employee_id' => 'e-head'])->assertSessionHas('danger', 'You need assignment permission to choose another staff member.');
        $this->post($url, ['action' => 'assign', 'employee_id' => ''])->assertSessionHas('success', 'Ticket assignment updated.');
        $this->assertDatabaseHas('helpdesk_tickets', ['ticket_id' => $ticket['ticket_id'], 'status' => 'Assigned', 'assigned_employee_id' => 'e-tech']);
        $this->post($url, ['action' => 'status', 'status' => 'Resolved'])->assertSessionHas('danger', 'That status change is not allowed. Follow the ticket workflow.');
        $this->post($url, ['action' => 'status', 'status' => 'In Progress'])->assertSessionHas('success', 'Ticket status updated.');
        $this->post($url, ['action' => 'comment', 'comment' => 'Parts ordered', 'internal' => '1'])->assertSessionHas('success', 'Internal note saved.');
        $this->post($url, ['action' => 'status', 'status' => 'On Hold']);
        $this->travel(30)->minutes();
        $this->post($url, ['action' => 'status', 'status' => 'Resolved', 'status_note' => 'Fixed'])->assertSessionHas('success');
        $row = (array) DB::table('helpdesk_tickets')->first();
        $this->assertSame('Resolved', $row['status']);
        $this->assertGreaterThanOrEqual(30, (int) $row['paused_minutes']);
        $this->assertDatabaseHas('hotel_rooms', ['room_id' => 'r205', 'housekeeping_status' => 'Clean']); // room back to its previous status

        // The requester does not see internal notes, and confirms.
        $this->actingAs($desk)->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('isRequester', true)
            ->where('timeline', fn ($events) => collect($events)->where('event_type', 'note')->isEmpty()));
        $this->post($url, ['action' => 'confirm'])->assertSessionHas('success', 'Resolution confirmed. The ticket is closed.');
        $this->assertDatabaseHas('helpdesk_tickets', ['ticket_id' => $ticket['ticket_id'], 'status' => 'Closed']);
        $this->post($url, ['action' => 'comment', 'comment' => 'Thanks'])->assertSessionHas('danger', 'Closed or cancelled tickets cannot receive comments.');
        foreach (['create', 'assign', 'status', 'note', 'confirm'] as $event) {
            $this->assertDatabaseHas('user_audit_logs', ['action' => 'helpdesk.ticket.'.$event]);
        }

        // Someone else's ticket is not visible; old links redirect.
        $this->actingAs(Hr4Schema::user('stranger', ['helpdesk.create' => 'own']))->get($url)->assertNotFound();
        $this->get('/shared/helpdesk/ticket.php?id=x')->assertStatus(308)->assertRedirect('/shared/helpdesk/ticket?id=x');
    }

    public function test_cancel_admin_settings_and_the_sla_check(): void
    {
        $desk = Hr4Schema::user('u-desk', ['helpdesk.create' => 'own']);
        $this->actingAs($desk);
        $category = app(TicketService::class)->categories('d-eng')[0]['category_id'];
        $this->post('/shared/helpdesk/new', ['department_id' => 'd-eng', 'category_id' => $category, 'priority' => 'Urgent', 'title' => 'Light out', 'description' => 'Lobby']);
        $id = DB::table('helpdesk_tickets')->value('ticket_id');
        $this->post('/shared/helpdesk/ticket?id='.$id, ['action' => 'cancel'])->assertSessionHas('info', 'Ticket cancelled.');

        $this->post('/shared/helpdesk/new', ['department_id' => 'd-eng', 'category_id' => $category, 'priority' => 'Urgent', 'title' => 'Broken lift', 'description' => 'Floor 3']);
        $this->travel(5)->hours();
        $result = app(SlaService::class)->check(app(TicketService::class));
        $this->assertSame(1, $result['breaches']);
        $this->assertDatabaseHas('helpdesk_tickets', ['title' => 'Broken lift', 'is_breached' => 1]);
        $this->assertDatabaseHas('helpdesk_history', ['event_type' => 'sla_breach', 'note' => 'Response and resolution SLA breached']);
        $this->assertSame(0, app(SlaService::class)->check(app(TicketService::class))['breaches']); // flagged once

        $this->actingAs(Hr4Schema::user('admin', ['helpdesk.admin' => 'all']));
        $this->post('/shared/helpdesk/admin', ['action' => 'sla', 'priority' => 'Normal', 'response_hours' => '8', 'resolve_hours' => '4'])
            ->assertSessionHas('danger', 'Set response hours from 1 to 720 and resolution hours from response time up to 2,160.');
        $this->post('/shared/helpdesk/admin', ['action' => 'sla', 'priority' => 'Normal', 'response_hours' => '8', 'resolve_hours' => '48'])->assertSessionHas('success', 'SLA rule saved.');
        $this->assertDatabaseHas('helpdesk_sla_rules', ['priority' => 'Normal', 'response_hours' => 8, 'resolve_hours' => 48]);
        $this->post('/shared/helpdesk/admin', ['action' => 'category', 'category_id' => $category, 'department_id' => 'd-fo', 'name' => 'Moved', 'is_active' => '1'])
            ->assertSessionHas('danger', 'A category already used by tickets cannot be moved to another department.');
        $this->post('/shared/helpdesk/admin', ['action' => 'category', 'department_id' => 'd-eng', 'name' => 'Electrical', 'is_active' => '1'])->assertSessionHas('success', 'Category saved.');
        $this->actingAs($desk)->get('/shared/helpdesk/admin')->assertForbidden();
        $this->artisan('helpdesk:sla-check')->assertSuccessful()->expectsOutputToContain('Helpdesk SLA check complete');
    }
}
