<?php

namespace Tests\Database;

use App\Models\User;
use App\Shared\Navigation\SearchIndex;
use App\Support\Db;
use Tests\TestCase;

final class SharedHeaderTest extends TestCase
{
    use Hr4Parity;

    public function test_search_matches_legacy(): void
    {
        $queries = ['employee', 'leave', 'claim', 'shift', 'payroll', 'user', 'report', 'room'];
        $script = '$queries = '.var_export($queries, true).";\n".<<<'PHP'
            require 'public/include/search-index.php';
            require_once APP_ROOT . '/app/System/page-access.php';
            $base = app_url('');
            foreach ($queries as $q) {
                $found = [];
                $seen = [];
                foreach ($SEARCH_PAGES as $page) {
                    $allowed = isset($page['permission']) ? hr_can($page['permission']) : hr_url_allowed($page['url'], $page['access'] ?? null);
                    // The new search shows a page once when two entries open the same address (Assign Leave, Request Leave).
                    if ($allowed && ! isset($seen[$page['url']]) && (str_contains(strtolower($page['title']), $q) || array_filter($page['keywords'], fn ($k) => str_contains($k, $q)))) {
                        $seen[$page['url']] = true;
                        $found[] = $page['title'];
                    }
                }
                $out['search'][$q] = $found;
            }
            PHP;
        foreach (['demo.admin', 'demo.employee'] as $username) {
            $expected = $this->legacy($username, $script);
            $user = User::query()->where('username', $username)->firstOrFail();
            foreach ($queries as $q) {
                // The old search had only the hand-written list; the type pages added since are checked in SearchIndexTest.
                $this->assertSame($expected['search'][$q], array_column(app(SearchIndex::class)->search($user, $q, SearchIndex::listed()), 'title'), "$username: $q");
            }
        }

        $this->assertNotNull(Db::val('SELECT 1'));
    }
}
