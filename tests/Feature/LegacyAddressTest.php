<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Tests\TestCase;

final class LegacyAddressTest extends TestCase
{
    public function test_old_addresses_go_to_their_laravel_page_with_the_query(): void
    {
        $this->get('/hr2/ess/payslips.php?year=2026')->assertStatus(308)->assertRedirect('/hr2/ess/payslips?year=2026');
        $this->get('/hr1/recruitment/requisitions.php')->assertStatus(308)->assertRedirect('/hr1/recruitment/requisitions');
        $this->get('/hr3/leave/leave.php?tab=mine')->assertStatus(308)->assertRedirect('/hr3/leave/assign-leave.php?tab=mine');
        $this->get('/hr3/claims/eventType.php?edit=4')->assertStatus(308)
            ->assertRedirect('/shared/settings/configurable-types.php?group=claim_event_type&edit=4');
        $this->post('/hr2/learning/myLearning.php')->assertStatus(308)->assertRedirect('/hr2/learning/my-learning');
    }

    public function test_every_old_address_points_to_a_laravel_route(): void
    {
        $routes = app('router')->getRoutes();
        // Sign-in steps and old legacy-only helpers move in Phase 8/9.
        $pending = '~^(shared/user/|include/(mark|export-table|search-index|update-fullscreen)|shared/employee/delete-employee|save-chat-history)~';
        foreach (require resource_path('data/legacy-addresses.php') as $from => $to) {
            $path = explode('?', $to)[0];
            if (preg_match($pending, $path)) {
                continue;
            }
            $routes->match(Request::create('/'.$path));
            $this->addToAssertionCount(1);
        }
    }
}
