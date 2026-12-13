<?php

namespace Tests\Feature\Shared\Notifications;

use App\Models\User;
use App\Shared\Notifications\NotificationRoutes;
use App\Shared\Settings\NotificationPreferenceService;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

/**
 * A bell notification never links to a page the viewer cannot open, and each person lands where they act (the old
 * tests/php/notification-links.php). Every notification type has its own department tag, icon and colour.
 */
final class NotificationLinksTest extends TestCase
{
    private int $users = 0;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Hr4Schema::access();
    }

    /** Sign in as a new person whose role holds $grants. */
    private function as(array $grants, ?string $department = 'dept'): void
    {
        $id = 'me'.++$this->users;
        $this->user = Hr4Schema::user($id, $grants);
        DB::table('employees')->insert(['employee_id' => 'e'.$id, 'user_id' => $id, 'department_id' => $department]);
    }

    /** $own: about this person; otherwise work waiting for them (needs_action = 1). */
    private function link(string $source, bool $own, ?string $sourceId = null): ?string
    {
        return app(NotificationRoutes::class)->link($this->user, [
            'source_table' => $source, 'source_id' => $sourceId, 'recipient_role' => 'employee',
            'recipient_id' => $this->user->user_id, 'needs_action' => $own ? 0 : 1,
        ]);
    }

    public function test_an_employee_gets_only_their_own_pages(): void
    {
        $employee = ['leave.view' => 'own', 'leave.request' => 'own', 'attendance.view' => 'own', 'schedule.view' => 'own',
            'timesheet.view' => 'own', 'claims.view' => 'own', 'payslip.view' => 'own', 'learning.course.enroll' => 'own',
            'ess.profile.update' => 'own', 'benefits.enroll' => 'own', 'separation.request' => 'own'];
        $this->as($employee);
        $this->assertSame('/hr3/leave/leave-balance.php', $this->link('employee_leave_balance', true));
        $this->assertSame('/hr3/leave/leave-balance.php', $this->link('employee_leave_balance', false), 'without department scope the balance link falls back to the own page');
        $this->assertSame('/hr3/time-attendance/exceptions.php', $this->link('attendance_exceptions', true));
        $this->assertSame('/hr3/time-attendance/exceptions.php', $this->link('attendance_anomalies', true));
        $this->assertNull($this->link('attendance_corrections', true), 'no corrections link without the correction permission');
        $this->assertNull($this->link('timesheet_cutoffs', true));
        $this->assertSame('/hr2/ess/payslips.php', $this->link('payslips', true));
        $this->assertSame('/hr4/benefits/my-benefits.php', $this->link('benefit_enrollments', true));
        $this->assertSame('/hr2/ess/resign.php', $this->link('separations', true));
        $this->assertSame('/hr2/ess/home.php', $this->link('probation_reviews', true));
        $this->assertNull($this->link('overtime_requests', true));
        $this->assertNull($this->link('job_offers', false));
        $this->assertNull($this->link('payroll_periods', false));
        $this->assertNull($this->link('unknown_table', true));
        $this->assertNull($this->link('facility_reservations', true));
        $this->assertNull($this->link('visitors', true));
        $this->assertNull($this->link('purchase_requests', true));
        $this->assertNull($this->link('fin_vouchers', false));
        $this->assertNull($this->link('fin_journal', false));

        $this->as($employee + ['attendance.correction.request' => 'own', 'maintenance.request' => 'own', 'asset.view' => 'own']);
        $this->assertSame('/hr3/time-attendance/corrections.php', $this->link('attendance_corrections', true));
        $this->assertSame('/log1/logistics/assets.php', $this->link('maintenance_orders', true));
        $this->assertSame('/log1/logistics/assets.php', $this->link('assets', true));
    }

    public function test_administrators_and_approvers_land_where_they_act(): void
    {
        $this->as(['leave.view' => 'all', 'attendance.view' => 'all', 'benefits.manage' => 'all', 'benefits.enroll' => 'own',
            'separation.approve' => 'all', 'payroll.release' => 'all', 'recruitment.offer.approve' => 'all', 'overtime.approve' => 'all',
            'facility.manage' => 'all', 'visitor.manage' => 'all']);
        $this->assertSame('/hr3/leave/employee-leave-balance.php', $this->link('employee_leave_balance', false));
        $this->assertSame('/hr3/leave/leave-balance.php', $this->link('employee_leave_balance', true), 'their own balance still opens their own page');
        $this->assertSame('/hr3/time-attendance/exceptions.php', $this->link('attendance_exceptions', false));
        $this->assertSame('/hr4/benefits/plans.php', $this->link('benefit_enrollments', true));
        $this->assertSame('/hr3/overtime/requests.php', $this->link('overtime_requests', true));
        $this->assertSame('/adm/administrative/facilities.php', $this->link('facility_reservations', true));
        $this->assertSame('/adm/administrative/visitors.php', $this->link('visitors', true));
        $this->assertSame('/hr1/applicants/offers.php', $this->link('job_offers', true));
        $this->assertSame('/hr4/payroll/periods.php', $this->link('payroll_periods', true));

        // Someone else's notification never counts as "own", whatever its flag says.
        $this->assertSame('/hr3/leave/employee-leave-balance.php', app(NotificationRoutes::class)->link($this->user, [
            'source_table' => 'employee_leave_balance', 'recipient_role' => 'employee', 'recipient_id' => 'someone-else', 'needs_action' => 0,
        ]));
    }

    public function test_logistics_finance_hotel_and_fleet_links(): void
    {
        $this->as(['disbursement.release' => 'all', 'receivables.manage' => 'all']);
        $this->assertSame('/fin/financials/payables.php', $this->link('fin_vouchers', true));
        $this->as(['payables.manage' => 'all']);
        $this->assertSame('/fin/financials/payables.php', $this->link('receiving_reports', true));
        $this->as(['inventory.manage' => 'all']);
        $this->assertSame('/log1/logistics/orders.php', $this->link('receiving_reports', true));
        $this->assertSame('/log1/logistics/inventory.php', $this->link('stock_requests', false));
        $this->as(['purchase.request' => 'department', 'purchase.approve' => 'department']);
        $this->assertSame('/log1/logistics/requests.php', $this->link('purchase_requests', false));
        $this->assertNull($this->link('purchase_orders', false), 'department heads open purchase requests, not purchase orders');

        $this->as(['reservation.manage' => 'all', 'trip.request' => 'all']);
        $this->assertSame('/core1/hotel/reservations.php', $this->link('hotel_reservations', false));
        $this->assertSame('/log2/fleet/trips.php', $this->link('fleet_trips', true));
        $this->assertNull($this->link('hotel_hk_tasks', true));
        $this->assertNull($this->link('rest_orders', false));
        $this->as(['housekeeping.view' => 'own']);
        $this->assertSame('/core1/hotel/housekeeping.php', $this->link('hotel_hk_tasks', true));
    }

    public function test_a_notification_about_one_employee_opens_that_employee(): void
    {
        $uuid = '0b6f5c1e-2d3a-4b5c-8d9e-0f1a2b3c4d5e';
        $this->as(['onboarding.task.view' => 'department', 'competency.assess' => 'department', 'succession.plan.view' => 'department']);
        $this->assertSame('/hr1/onboarding/tasks.php?employee='.$uuid, $this->link('onboarding_tasks', true, $uuid));
        $this->assertSame('/hr1/onboarding/tasks.php', $this->link('onboarding_tasks', true, 'reminder:2026-12-01:HR4:dept'));
        $this->assertSame('/hr2/competency/assessments.php?employee='.$uuid, $this->link('competency_assessments', true, $uuid));
        $this->assertSame('/hr2/succession/plans.php', $this->link('succession_plans', true, $uuid));

        $this->as(['payslip.view' => 'own']);
        $this->assertNull($this->link('onboarding_tasks', true, $uuid));
        $this->assertNull($this->link('succession_plans', true, $uuid));
    }

    public function test_every_type_has_its_own_tag_icon_colour_and_department(): void
    {
        $this->assertGreaterThan(40, count(NotificationRoutes::metaMap()));
        foreach (array_keys(NotificationRoutes::metaMap()) as $source) {
            $meta = NotificationRoutes::meta($source);
            $this->assertNotSame('bell', $meta['icon'], "$source has its own icon");
            $this->assertContains($meta['tone'], ['info', 'success', 'warning', 'danger', 'purple', 'accent', 'neutral'], "$source uses a known colour");
            $this->assertArrayHasKey($meta['department'], NotificationPreferenceService::DEPARTMENTS, "$source belongs to a department");
        }
        $this->assertSame('bell', NotificationRoutes::meta('LOG1_ignored_case_PURCHASE_REQUESTS')['icon'], 'unknown sources get the plain bell');
        $this->assertSame('LOG1', NotificationRoutes::meta('PURCHASE_REQUESTS')['department'], 'source names are matched without case');
    }
}
