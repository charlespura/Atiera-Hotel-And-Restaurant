<?php

namespace Tests\Feature\Chatbot;

use App\Http\Controllers\LegacyAddressController;
use App\Services\Chatbot\ChatbotNavigation;
use Illuminate\Http\Request;
use InvalidArgumentException;
use LogicException;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;
use Throwable;

// Ported from legacy/tests/php/chatbot-navigation.php. Laravel checks that a page exists against its routes (an old
// address that only redirects does not count), and HR1/HR2/HR4 pages against the signed-in user's permissions.

/** Each check throws LogicException with its own message when it fails. */
final class ChatbotNavigationTest extends TestCase
{
    private function routed(string $path): bool
    {
        try {
            return ! str_contains((string) app('router')->getRoutes()->match(Request::create($path))->getActionName(), class_basename(LegacyAddressController::class));
        } catch (Throwable) {
            return false;
        }
    }

    public function test_links_point_only_at_verified_pages(): void
    {
        $checks = 0;
        $check = static function (bool $condition, string $description) use (&$checks): void {
            $checks++;
            if (! $condition) {
                throw new LogicException($description);
            }
        };

        foreach (['', '/', '/AtieraHotelAndRestaurant', '/nested/hr3'] as $base) {
            $navigation = new ChatbotNavigation($base);
            $prefix = rtrim($base, '/');
            $report = $navigation->resolve('no_shifts', 'all');
            $check($report['success'] && $report['url'] === $prefix.'/hr3/shift/no-shift.php', 'No-shift links must use the actual report and deployment path.');
            $check($report['title'] === 'No Shift Employees', 'Verified links need a human label.');
            $check($navigation->resolve('shift_requests', 'all')['url'] === $prefix.'/hr3/shift/req-shift.php', 'Shift requests and no-shift reports have different destinations.');
            $check(! $navigation->allows($prefix.'/shift_requests', 'all'), 'Invented aliases must not become links.');
            $check($navigation->allows($report['url'], 'all'), 'Verified report destinations must be allowed.');
            $check($navigation->allows($report['url'].'?start_date=2026-11-08&end_date=2026-11-08', 'all'), 'The screenshot date must reach the report as supported GET filters.');
            $check($navigation->allows($report['url'].'?end_date=2026-11-08&start_date=2026-11-01#report', 'department'), 'Date query order and benign anchors do not change the report destination.');
            $check($navigation->allows($prefix.'/include/system-help.php#chatbot', 'self'), 'Known help anchors remain usable.');
            $check(! $navigation->resolve('no_shifts', 'self')['success'], 'Employees must not receive the management no-shift report.');
            $check(! $navigation->allows($report['url'], 'self'), 'Role-restricted report URLs must fail validation.');
            $check($navigation->resolve('claims', 'self')['url'] === $prefix.'/hr3/claims/employee-claims-list.php', 'Employee claims links use the employee list.');
            $check($navigation->resolve('leave_balance', 'self')['url'] === $prefix.'/hr3/leave/leave-balance.php', 'Employee leave balances use their own page.');
            $check($navigation->resolve('assign_leave', 'self')['title'] === 'Request Leave', 'Employee leave form has a role-appropriate label.');
            $check($navigation->resolve('shift_calendar', 'all')['url'] === $prefix.'/hr3/shift/view-shift.php', 'Seeded shift guide points to an existing verified staff page.');

            foreach ($navigation->links('all') as $page => $link) {
                $relative = substr($link['url'], strlen($prefix));
                $check($this->routed($relative) && $navigation->allows($link['url'], 'all'), 'Every advertised page must be a page of this installation and validate: '.$page);
            }

            foreach ([
                'https://hr3.example.com/shift_requests',
                'https://localhost'.$report['url'],
                '//hr3.example.com'.$report['url'],
                'javascript:alert(1)',
                $prefix.'/api/chatbot-api.php',
                $prefix.'/.env',
                $prefix.'/hr3/shift/../shift/no-shift.php',
                $prefix.'/hr3/shift/%6eoShift.php',
                $prefix.'//shift/no-shift.php',
                $report['url'].'?redirect=https://example.com',
                $report['url'].'?start_date=2026-11-08',
                $report['url'].'?start_date=2026-11-08&end_date=2026-11-07',
                $report['url'].'?start_date=2026-02-30&end_date=2026-03-01',
                $report['url'].'?start_date=0000-01-01&end_date=2026-11-08',
                $report['url'].'?start_date=2026-11-08&end_date=2026-11-08&start_date=2026-11-07',
                $report['url'].'?start_date[]=2026-11-08&end_date=2026-11-08',
                $report['url'].'?start_date=2026-11-08&end_date=2026-11-08&employee_id=other',
                $prefix.'/hr3/claims/claims.php?delete=1',
                $report['url'].'#<script>',
                $report['url']."\n",
            ] as $unverified) {
                $check(! $navigation->allows($unverified, 'all'), 'Unverified addresses and unsupported filters must be rejected.');
            }
        }

        foreach (['https://example.com/hr', '//example.com/hr', '/../hr', '/hr?redirect=other'] as $invalidBase) {
            try {
                new ChatbotNavigation($invalidBase);
                $check(false, 'External or ambiguous installation prefixes must be rejected.');
            } catch (InvalidArgumentException) {
                $check(true, 'Invalid installation prefix rejected.');
            }
        }
        $this->assertGreaterThan(100, $checks);
    }

    public function test_module_pages_follow_the_signed_in_users_permissions(): void
    {
        $navigation = new ChatbotNavigation('/AtieraHotelAndRestaurant');
        $this->assertArrayNotHasKey('payroll_periods', $navigation->links('all'), 'Without a signed-in user no module page is offered.');

        Hr4Schema::access();
        $this->actingAs(Hr4Schema::user('u-nav', ['payslip.view' => 'own', 'learning.course.enroll' => 'own']));
        $links = $navigation->links('self');
        // The old .php address only redirects there, so the link is the Laravel address.
        $this->assertSame('/AtieraHotelAndRestaurant/hr2/ess/payslips', $links['payslips']['url'] ?? '', 'Self-service pages are offered to employees who hold the permission.');
        $this->assertArrayHasKey('my_learning', $links);
        $this->assertArrayNotHasKey('payroll_periods', $links, 'Module pages without the permission are not offered.');
        $this->assertArrayNotHasKey('applicant_pipeline', $links);
        $this->assertTrue($navigation->allows('/AtieraHotelAndRestaurant/hr2/ess/payslips', 'self'), 'Module links validate against the same permissions.');
        $this->assertFalse($navigation->allows('/AtieraHotelAndRestaurant/hr4/payroll/periods', 'self'));
        $this->assertFalse($navigation->allows('/AtieraHotelAndRestaurant/hr4/payroll/periods.php', 'self'));
        $this->assertSame('/AtieraHotelAndRestaurant/careers/index.php', $links['careers']['url'] ?? '', 'The public careers portal is always available.');
    }
}
