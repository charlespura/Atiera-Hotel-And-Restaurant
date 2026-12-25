<?php

namespace App\Http\Controllers\Shared;

use App\Models\User;
use App\Shared\Navigation\PageAccess;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * System Help (legacy public/include/system-help.php; anyone signed in): step-by-step guides (only those for pages this
 * person can open), the narrated Atiera demo, the module overview and the ATIERAbot commands.
 */
final class HelpController
{
    public function legacy(Request $request): RedirectResponse
    {
        return redirect('/shared/help'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, Access $access, PageAccess $pages): Response
    {
        $user = User::signedIn($request);
        $guides = [];
        foreach (require resource_path('data/help-guides.php') as $group => $list) {
            $shown = array_values(array_filter($list, static fn (array $g): bool => $g[4] === []
                || (bool) array_filter($g[4], static fn (string $permission): bool => $access->can($user, $permission))));
            if ($shown) {
                $guides[] = ['group' => $group, 'guides' => array_map(static fn (array $g): array => ['title' => $g[0], 'who' => $g[1], 'steps' => $g[2], 'notes' => $g[3]], $shown)];
            }
        }

        return Inertia::render('shared/help', [
            'guides' => $guides,
            'staffCommands' => $pages->hr3Scope($user) !== 'own',
            'demos' => self::demos(),
        ]);
    }

    /** @return list<array<string, mixed>> */
    public static function demos(): array
    {
        $path = '/assets/media/demo';
        $folder = public_path($path);
        if (! is_file("$folder/atiera.mp4")) {
            return [];
        }

        $source = PHP_SAPI === 'cli-server' ? '/demo/atiera.mp4' : "$path/atiera.mp4";
        $version = filemtime("$folder/atiera.mp4");
        $json = @file_get_contents("$folder/chapters.json");
        $chapters = $json === false ? [] : json_decode($json, true);

        return [[
            'key' => 'atiera',
            'label' => 'Atiera Hotel & Restaurant',
            'source' => "{$source}?v=$version",
            'download' => 'Atiera-Hotel-and-Restaurant.mp4',
            'poster' => "$path/poster.jpg?v=$version",
            'track' => "$path/captions.vtt?v=$version",
            'chapters' => is_array($chapters) && array_is_list($chapters) ? $chapters : [],
        ]];
    }
}
