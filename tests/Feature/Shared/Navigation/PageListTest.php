<?php

namespace Tests\Feature\Shared\Navigation;

use App\Shared\Navigation\PageAccess;
use App\Shared\Navigation\SearchIndex;
use App\Support\Access;
use App\Shared\Navigation\ModuleTabs;
use App\Shared\Navigation\NavAccess;
use App\Shared\Navigation\PageList;
use App\Shared\Navigation\Shell;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

/**
 * The one page list (resources/data/pages.php): every staff page is in it with who may open it, and every link the
 * app shows (sidebar, module tabs, search, chatbot catalog) points at a page in it. Old addresses: LegacyAddressTest.
 */
final class PageListTest extends TestCase
{
    /** Staff addresses that are not pages: files, feeds and sign-in hand-offs. */
    private const NOT_PAGES = [
        '/shared/user/profile/download',
        '/hr1/applicants/file', '/hr4/diagnostics/file', '/hr3/timesheet/dashboard',
        '/hr3/time-attendance/employee-attendance-report', '/hr3/shift/discord-connect',
        '/shared/user/setting/discord-connect', '/shared/executive/live-office/feed',
    ];

    /** Links that leave the staff app: the public sites and the clock-in kiosk. */
    private const OUTSIDE = ['/careers', '/booking', '/hr3/time-check/clockin-python'];

    /** @return array<string, Route> GET address => route */
    private function routes(): array
    {
        $routes = [];
        foreach (app(Router::class)->getRoutes() as $route) {
            if (in_array('GET', $route->methods(), true)) {
                $routes['/'.ltrim($route->uri(), '/')] = $route;
            }
        }

        return $routes;
    }

    /** @return list<string> */
    private static function permissionsOf(Route $route): array
    {
        $permissions = [];
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'permission:')) {
                $permissions = [...$permissions, ...explode(',', substr($middleware, 11))];
            }
        }

        return $permissions;
    }

    private function assertListed(string $link, string $where): void
    {
        $key = PageList::key($link);
        $this->assertTrue(PageList::find($link) !== null || in_array($key, self::OUTSIDE, true), "$where links to $link, which is not in resources/data/pages.php");
    }

    public function test_every_listed_page_opens_and_says_who_may_open_it(): void
    {
        $routes = $this->routes();
        foreach (PageList::all() as $path => [$heading, $module, $access]) {
            $route = $routes[$path] ?? $routes[$path.'.php'] ?? null;
            $this->assertNotNull($route, "$path is in the page list but the app has no such address");
            $this->assertTrue($access === 'signed-in' || isset($access['any']) || isset($access['rule']), "$path: unknown access ".json_encode($access));
            $required = self::permissionsOf($route);
            if (isset($access['any'])) {
                if ($required !== []) {
                    $this->assertEqualsCanonicalizing($required, $access['any'], "$path: the page list and the route ask for different permissions");
                }
            } elseif ($access === 'signed-in') {
                $this->assertSame([], $required, "$path is open to everyone in the page list, but its route asks for ".implode(', ', $required));
            }
        }
    }

    public function test_every_staff_page_is_in_the_list(): void
    {
        foreach ($this->routes() as $path => $route) {
            if (! preg_match('#^/(hr[1-4]|adm|core[12]|log[12]|fin|shared)/#', $path) || str_ends_with($path, '.php') || str_contains($path, '{')) {
                continue;
            }
            if (! in_array('auth', $route->gatherMiddleware(), true) || in_array($path, self::NOT_PAGES, true)) {
                continue;
            }
            $this->assertNotNull(PageList::find($path), "$path is a staff page but is not in resources/data/pages.php");
        }
    }

    public function test_every_link_points_at_a_listed_page(): void
    {
        Hr4Schema::access();
        $user = Hr4Schema::user('u-pages');
        DB::table('employees')->insert(['employee_id' => 'e-pages', 'user_id' => 'u-pages', 'department_id' => 'd']);
        $access = app(Access::class);
        $nav = new NavAccess($user, $access, app(Router::class));

        foreach ((new ModuleTabs($nav, Request::create('/shared/dashboard')))->catalog() as $module => [, $tabs]) {
            foreach ($tabs as $tab) {
                if (empty($tab[4])) { // external links (the careers page) leave the app
                    $this->assertListed((string) $tab[0], "The $module tabs");
                }
            }
        }

        $shell = new Shell($user, Request::create('/shared/dashboard'), $access, app(Router::class));
        foreach ((new ReflectionMethod($shell, 'sections'))->invoke($shell) as $heading => $links) {
            foreach ($links as $link) {
                $this->assertListed((string) $link[1], "The sidebar ($heading)");
            }
        }

        foreach (SearchIndex::pages() as $page) {
            $this->assertListed((string) $page['url'], 'Search');
        }
        foreach (require resource_path('data/hr-module-pages.php') as $key => $page) {
            $this->assertListed((string) $page[2], "The chatbot catalog ($key)");
        }
    }

    public function test_access_comes_from_the_list(): void
    {
        Hr4Schema::access();
        $nobody = Hr4Schema::user('u-none', ['ess.profile.update' => 'own']);
        $cook = Hr4Schema::user('u-cook', ['kitchen.view' => 'own']);
        $pages = app(PageAccess::class);

        // Old .php address, new address and a query all find the same row.
        foreach (['/core2/restaurant/kitchen', '/core2/restaurant/kitchen.php', 'core2/restaurant/kitchen.php?tab=done'] as $path) {
            $this->assertTrue($pages->allowed($cook, $path), $path);
            $this->assertFalse($pages->allowed($nobody, $path), $path);
        }
        $this->assertTrue($pages->allowed($nobody, '/shared/announcements/board'), 'open to every signed-in person');
    }
}
