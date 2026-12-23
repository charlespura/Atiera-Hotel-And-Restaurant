<?php

namespace Tests\Feature\Shared\Navigation;

use App\Shared\Navigation\ModuleTabs;
use App\Shared\Navigation\NavAccess;
use App\Shared\Notifications\NotificationRoutes;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

/**
 * PHP sends the name of an icon and components/shell/tab-icon.tsx draws it. A name missing there draws nothing, with no
 * error, so every name PHP sends must be in that file.
 */
final class IconNamesTest extends TestCase
{
    public function test_every_icon_php_names_can_be_drawn(): void
    {
        Hr4Schema::access();
        $nav = new NavAccess(Hr4Schema::user('u1'), app(Access::class), app(Router::class));
        $tabs = [];
        foreach ((new ModuleTabs($nav, Request::create('/shared/dashboard')))->catalog() as [, $list]) {
            array_push($tabs, ...array_column($list, 2));
        }
        $dashboard = [];
        foreach (['DashboardOverview', 'TodayWork'] as $class) {
            // A card, a to-do and a today list are all written as '/page.php', 'icon'.
            preg_match_all("/\\.php(?:\\?[^']*)?', '([a-z0-9-]+)'(?! =>)/", (string) file_get_contents(app_path("Shared/Dashboard/{$class}.php")), $found);
            array_push($dashboard, ...$found[1]);
        }
        $this->assertGreaterThan(40, count($tabs));
        $this->assertGreaterThan(40, count($dashboard));

        $names = array_unique([...$tabs, ...$dashboard, ...array_column(NotificationRoutes::metaMap(), 1), 'bell']);
        preg_match_all("/^    '?([a-z0-9-]+)'?: [A-Z]\\w+,$/m", (string) file_get_contents(resource_path('js/components/shell/tab-icon.tsx')), $drawn);

        $this->assertSame([], array_values(array_diff($names, $drawn[1])));
    }
}
