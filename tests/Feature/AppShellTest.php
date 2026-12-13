<?php

namespace Tests\Feature;

use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

/**
 * Saved app-shell.php?page=… bookmarks (the old tests/php/navigation-offline.php): a safe local page keeps its query
 * without the old embed flag, older bookmarks open the page in its current folder, and anything else opens the dashboard.
 */
final class AppShellTest extends TestCase
{
    private const HOME = '/hr3/timesheet/dashboard.php';

    protected function setUp(): void
    {
        parent::setUp();
        Hr4Schema::access();
        $this->actingAs(Hr4Schema::user('u-shell'));
    }

    private function opens(string $page): string
    {
        return (string) $this->get('/app-shell.php?'.http_build_query(['page' => $page]))->assertRedirect()->headers->get('Location');
    }

    public function test_bookmarks_open_their_page(): void
    {
        $this->assertSame(url(self::HOME), $this->get('/app-shell.php')->headers->get('Location'));
        $this->assertSame(url(self::HOME), $this->opens(''));
        $this->assertSame(url('/shared/employee/employee.php'), $this->opens('/shared/employee/employee.php'));
        $this->assertSame(url('/shared/user/profile.php'), $this->opens('/AtieraHotelAndRestaurant/shared/user/profile.php?embed=1'));
        $this->assertSame(url('/hr3/claims/view-assign-claim.php?filters[department]=HR3&filters[status][]=pending&filters[status][]=paid&search=A%26B&status=one&status=two#claims'),
            $this->opens('/hr3/claims/view-assign-claim.php?filters[department]=HR3&filters[status][]=pending&filters[status][]=paid&search=A%26B&status=one&status=two&embed=1&%65mbed=0&embed[]=1#claims'));
        $this->assertSame(url('/shared/user/profile.php?tab=personal&embedder=yes#contact%20details'), $this->opens('/shared/user/profile.php?tab=personal&embedder=yes#contact details'));
        $this->assertSame(url('/shared/employee/employee.php?filter=../test'), $this->opens('/shared/employee/employee.php?filter=../test'));
        foreach (['/hr3/time-check/clockinPython?embed=1', '/hr3/time-check/clockin?embed=1', '/hr3/time-check/clock.php', '/timeCheck/clockin.php'] as $clock) {
            $this->assertSame(url('/hr3/time-check/clockin-python.php'), $this->opens($clock), $clock);
        }
        // Bookmarks from before the department folders open the page in its new folder.
        $this->assertSame(url('/shared/employee/employee.php?department=HR3'), $this->opens('/employee/employee.php?department=HR3'));
        $this->assertSame(url('/hr3/leave/assign-leave.php?id=4'), $this->opens('/AtieraHotelAndRestaurant/leave/assign-leave.php?id=4'));
    }

    public function test_unsafe_bookmarks_open_the_dashboard(): void
    {
        foreach ([
            'https://attacker.example/employee/employee.php', '//attacker.example/employee/employee.php',
            'javascript:alert(1)', 'http:/attacker.example/employee/employee.php',
            '/AtieraHotelAndRestaurant/../employee/employee.php', '/shared/employee/./employee.php', '/shared/employee/../user/profile.php',
            '/shared/employee/%2e%2e/user/profile.php', '/shared/employee/%252e%252e/user/profile.php',
            '/employee%2femployee.php', '/employee\\employee.php', '/employee%5cemployee.php',
            '/employee%255cemployee.php', '/shared/employee/employee.php%00',
            "/shared/employee/employee.php\r\nX-Injected: yes",
        ] as $page) {
            $this->assertSame(url(self::HOME), $this->opens($page), $page);
        }
        foreach (['/shared/employee/employee.php?x=%0d%0aX-Injected:yes', '/shared/employee/employee.php#%0aX-Injected:yes'] as $page) {
            $this->assertStringNotContainsString("\n", $this->opens($page), 'an encoded line break stays encoded');
        }
        $this->post('/app-shell.php')->assertStatus(405);
    }
}
