<?php

namespace App\Shared\Navigation;

use App\Models\User;
use App\Support\Access;

/**
 * The header search (legacy public/include/search.php and search-index.php): a fixed list of pages, never a folder scan.
 * The list is resources/data/search-pages.php. A page is found when its title or a keyword contains the search and this
 * person may open it: its own "permission" or "access" rule, else the page-access rule of its address.
 *
 * @phpstan-type SearchPage array{title: string, keywords: list<string>, url: string, access?: array<string, mixed>, permission?: string}
 */
final class SearchIndex
{
    /** @var list<SearchPage>|null */
    private static ?array $list = null;

    public function __construct(private Access $access, private PageAccess $pages) {}

    /** @return list<SearchPage> The list in resources/data/search-pages.php, read once. */
    public static function pages(): array
    {
        if (self::$list === null) {
            /** @var list<SearchPage> $list */
            $list = require resource_path('data/search-pages.php');
            self::$list = $list;
        }

        return self::$list;
    }

    /** @return list<array{title: string, url: string}> */
    public function search(User $user, string $q): array
    {
        $q = mb_strtolower(trim($q));
        if ($q === '') {
            return [];
        }
        $results = [];
        $seen = [];
        foreach (self::pages() as $page) {
            $match = str_contains(mb_strtolower($page['title']), $q) || array_filter($page['keywords'], static fn (string $k): bool => str_contains($k, $q));
            // Two entries can open the same page (Assign Shift, My Shift): show it once.
            if ($match && ! isset($seen[$page['url']]) && $this->allows($user, $page)) {
                $seen[$page['url']] = true;
                $results[] = ['title' => $page['title'], 'url' => $page['url']];
            }
        }

        return $results;
    }

    private function allows(User $user, array $page): bool
    {
        if (isset($page['permission'])) {
            return $this->access->can($user, (string) $page['permission']);
        }
        if (isset($page['access'])) {
            return $this->pages->ruleAllows($user, $page['access']);
        }

        return $this->pages->allowed($user, (string) strtok((string) $page['url'], '?'));
    }
}
