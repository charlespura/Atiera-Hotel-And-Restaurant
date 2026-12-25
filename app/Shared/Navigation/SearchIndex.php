<?php

namespace App\Shared\Navigation;

use App\Models\User;
use App\Shared\Settings\ConfigurableTypeService;
use App\Support\Access;

/**
 * The header search (legacy public/include/search.php and search-index.php): a fixed list of pages, never a folder scan.
 * The list is resources/data/search-pages.php plus one entry for every Configurable Types page, made from
 * ConfigurableTypeService::GROUPS and EDITORS so a new type is found without editing the list. A page is found when
 * its title or a keyword contains the search and this person may open it: its own "permission" or "access" rule, else
 * the page-access rule of its address.
 *
 * @phpstan-type SearchPage array{title: string, keywords: list<string>, url: string, access?: array<string, mixed>, permission?: string}
 */
final class SearchIndex
{
    /** @var list<SearchPage>|null */
    private static ?array $list = null;

    public function __construct(private Access $access, private PageAccess $pages) {}

    /** Where each type page belongs, by the start of its address, as the sidebar names the departments. */
    private const AREAS = [
        '/hr1/' => 'HR1 Talent Acquisition',
        '/hr2/' => 'HR2 Talent Development',
        '/hr3/' => 'HR3 Workforce',
        '/hr4/' => 'HR4 Compensation and HCM',
        '/adm/' => 'ADM Administrative',
        '/core1/' => 'CORE1 Hotel',
        '/core2/' => 'CORE2 Restaurant',
        '/log1/' => 'LOG1 Logistics',
        '/log2/' => 'LOG2 Fleet',
        '/fin/' => 'FIN Financials',
        '/shared/employee/' => 'Employee',
        '/shared/announcements/' => 'Announcements',
    ];

    /**
     * @return list<SearchPage> The listed pages and the type pages, read once. A listed page that opens a type page
     *                          (Leave Type, Add Shift) becomes that type's entry in its place and keeps its keywords, so
     *                          the search never shows one page twice.
     */
    public static function pages(): array
    {
        if (self::$list === null) {
            $list = self::listed();
            $at = [];
            foreach ($list as $i => $page) {
                $at[self::address($page['url'])] ??= $i;
            }
            foreach (self::typePages() as $page) {
                $i = $at[self::address($page['url'])] ?? null;
                if ($i === null) {
                    $list[] = $page;

                    continue;
                }
                $page['keywords'] = array_values(array_unique([...$list[$i]['keywords'], ...$page['keywords']]));
                $list[$i] = $page;
            }
            self::$list = $list;
        }

        return self::$list;
    }

    /** @return list<SearchPage> The hand-written list in resources/data/search-pages.php. */
    public static function listed(): array
    {
        /** @var list<SearchPage> $list */
        $list = require resource_path('data/search-pages.php');

        return $list;
    }

    /**
     * One entry for every Configurable Types page, titled "Menu categories · CORE2 Restaurant" and shown only to people
     * the type menu shows it to: the type's permission at its minimum scope (company-wide when none is set).
     *
     * @return list<SearchPage>
     */
    public static function typePages(): array
    {
        $pages = [];
        foreach (ConfigurableTypeService::GROUPS + ConfigurableTypeService::EDITORS as $key => $spec) {
            $area = null;
            foreach (self::AREAS as $prefix => $name) {
                if (str_starts_with($spec['path'], $prefix)) {
                    $area = $name;
                    break;
                }
            }
            $label = mb_strtolower($spec['label']);
            // "menu category" finds "Menu categories", "room type" finds "Room types and rooms".
            $singular = implode(' ', array_map(
                static fn (string $word): string => (string) preg_replace(['/ies$/', '/(?<![su])s$/'], ['y', ''], $word),
                explode(' ', $label),
            ));
            $pages[] = [
                'title' => $spec['label'].($area !== null ? ' · '.$area : ''),
                'keywords' => array_values(array_unique([$label, $singular, str_replace('_', ' ', $key), 'configurable types', 'dropdown types'])),
                'url' => $spec['path'],
                'access' => ['any' => [[$spec['permission'], $spec['minimum_scope'] ?? 'all']]],
            ];
        }

        return $pages;
    }

    /** One key per page: "/hr3/leave/leave-type.php" and "/hr3/leave/leave-type" match, the old hub follows its group. */
    private static function address(string $url): string
    {
        [$path, $query] = array_pad(explode('?', $url, 2), 2, '');
        $path = (string) preg_replace('/\.php$/', '', $path);
        parse_str($query, $params);
        $group = $params['group'] ?? null;
        if ($path === '/shared/settings/configurable-types' && is_string($group) && isset(ConfigurableTypeService::GROUPS[$group])) {
            return ConfigurableTypeService::GROUPS[$group]['path'];
        }

        return $path.($query !== '' ? '?'.$query : '');
    }

    /**
     * @param  list<SearchPage>|null  $pages  the list to search, pages() when null (the legacy comparison passes listed())
     * @return list<array{title: string, url: string}>
     */
    public function search(User $user, string $q, ?array $pages = null): array
    {
        $q = mb_strtolower(trim($q));
        if ($q === '') {
            return [];
        }
        $results = [];
        $seen = [];
        foreach ($pages ?? self::pages() as $page) {
            $match = str_contains(mb_strtolower($page['title']), $q) || array_filter($page['keywords'], static fn (string $k): bool => str_contains($k, $q));
            // Two entries can open the same page (Assign Shift, My Shift): show it once.
            if ($match && ! isset($seen[$page['url']]) && $this->allows($user, $page)) {
                $seen[$page['url']] = true;
                $results[] = ['title' => $page['title'], 'url' => $page['url']];
            }
        }

        return $results;
    }

    /** @param array<string, mixed> $page */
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
