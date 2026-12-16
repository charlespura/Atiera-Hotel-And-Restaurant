<?php

namespace Tests\Feature\Shared\Navigation;

use App\Shared\Navigation\SearchIndex;
use Tests\TestCase;

/** The header search list (resources/data/search-pages.php). */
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

    /**
     * One-off check for the move out of the class: the data file holds exactly the list the old SearchIndex::PAGES
     * constant held, in the same order. Delete this test and its fixture once the move is on main.
     */
    public function test_the_list_is_the_one_the_class_held_before_the_split(): void
    {
        $before = json_decode((string) file_get_contents(base_path('tests/Fixtures/search-pages-before-split.json')), true);
        $this->assertCount(126, $before);
        $this->assertSame($before, SearchIndex::pages());
    }
}
