<?php

namespace Tests\Feature\Shared\Navigation;

use App\Shared\Navigation\SearchIndex;
use App\Shared\Settings\ConfigurableTypeService;
use Tests\TestCase;

/** The header search list (resources/data/search-pages.php plus the Configurable Types pages). */
final class SearchIndexTest extends TestCase
{
    public function test_every_entry_has_a_title_keywords_and_an_address(): void
    {
        $pages = SearchIndex::pages();
        $this->assertNotEmpty($pages);
        $this->assertTrue(array_is_list($pages));
        foreach ($pages as $i => $page) {
            $this->assertNotSame('', $page['title'], "Entry $i");
            $this->assertNotEmpty($page['keywords'], "Entry $i ({$page['title']})");
            foreach ($page['keywords'] as $keyword) {
                $this->assertSame(mb_strtolower($keyword), $keyword, "{$page['title']}: keywords are matched in lower case");
            }
            $this->assertStringStartsWith('/', $page['url'], $page['title']);
            $this->assertSame([], array_diff(array_keys($page), ['title', 'keywords', 'url', 'permission', 'access']), $page['title']);
        }
    }

    /** Pages added to the hand-written list after the split. */
    private const ADDED_SINCE = ['/shared/user/privacy', '/core1/hotel/loyalty.php', '/fin/financials/closing', '/fin/financials/reports?tab=senior_pwd'];

    /**
     * The hand-written list (resources/data/search-pages.php) is still exactly the list the old SearchIndex::PAGES
     * constant held, in the same order, apart from the pages in ADDED_SINCE. The type pages are added to it in code,
     * not in the file.
     */
    public function test_the_hand_written_list_is_the_one_the_class_held_before_the_split(): void
    {
        $before = json_decode((string) file_get_contents(base_path('tests/Fixtures/search-pages-before-split.json')), true);
        $this->assertCount(126, $before);
        $listed = array_values(array_filter(SearchIndex::listed(), static fn (array $page): bool => ! in_array($page['url'], self::ADDED_SINCE, true)));
        $this->assertSame($before, $listed);
    }

    /** Every Configurable Types page, a new one included, is found once, with the type menu's own rule. */
    public function test_every_type_page_is_in_the_search(): void
    {
        $pages = SearchIndex::pages();
        foreach (ConfigurableTypeService::GROUPS + ConfigurableTypeService::EDITORS as $key => $spec) {
            $found = array_values(array_filter($pages, static fn (array $page): bool => $page['url'] === $spec['path']));
            $this->assertCount(1, $found, "$key is in the search once");
            $this->assertStringStartsWith($spec['label'].' · ', $found[0]['title'], "$key is labelled with where it belongs");
            $this->assertSame(['any' => [[$spec['permission'], $spec['minimum_scope'] ?? 'all']]], $found[0]['access'] ?? null, "$key follows the type menu");
            $this->assertArrayNotHasKey('permission', $found[0], $key);
        }
        $this->assertCount(count(SearchIndex::listed()) + count(SearchIndex::typePages()) - 6, $pages, 'the six listed type pages became their type entries');
    }

    /** "Leave Type" and the old hub links open type pages: each is shown once, as its type, and keeps its old words. */
    public function test_a_listed_type_page_becomes_its_type_entry(): void
    {
        $titles = array_column(SearchIndex::pages(), 'title');
        foreach (['Leave Type', 'Add Shift', 'Shift Status Type', 'Expenses Type', 'Shift Request Type', 'Event Type'] as $old) {
            $this->assertNotContains($old, $titles);
        }
        $byUrl = array_column(SearchIndex::pages(), null, 'url');
        $this->assertSame('Leave types · HR3 Workforce', $byUrl['/hr3/leave/leave-type']['title']);
        $this->assertContains('leave type', $byUrl['/hr3/leave/leave-type']['keywords']);
        $this->assertContains('add shift', $byUrl['/hr3/shift/add-shift']['keywords']);
        $this->assertContains('expenses type', $byUrl['/hr3/claims/expenses-type']['keywords']);
        $this->assertContains('request type', $byUrl['/hr3/shift/request-types']['keywords']);
        $this->assertSame('Menu categories · CORE2 Restaurant', $byUrl['/core2/restaurant/menu-categories']['title']);
        $this->assertContains('menu category', $byUrl['/core2/restaurant/menu-categories']['keywords']);
        // The room types tab is its own entry; the Rooms page keeps its own.
        $this->assertSame('Room types and rooms · CORE1 Hotel', $byUrl['/core1/hotel/rooms?tab=types']['title']);
        $this->assertArrayHasKey('/core1/hotel/rooms.php', $byUrl);
    }
}
