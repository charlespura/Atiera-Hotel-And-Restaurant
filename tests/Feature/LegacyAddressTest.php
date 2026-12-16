<?php

namespace Tests\Feature;

use App\Shared\Navigation\PageAccess;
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
        // A page, a file, a feed or a form endpoint (a 308 keeps the POST).
        $pages = app(PageAccess::class);
        foreach (require resource_path('data/legacy-addresses.php') as $from => $to) {
            $this->assertTrue($pages->exists('/'.$to), "The old address $from goes to $to, which the app does not answer");
        }
    }
}
