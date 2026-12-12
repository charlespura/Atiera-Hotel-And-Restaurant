<?php

namespace App\Http\Controllers\Shared;

use App\Shared\Navigation\PageAccess;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * System Help (legacy public/include/system-help.php; anyone signed in): step-by-step guides (only those for pages this
 * person can open), the narrated HR3 walkthrough, the module overview and the ATIERAbot commands.
 */
final class HelpController
{
    public function legacy(Request $request): RedirectResponse
    {
        return redirect('/shared/help'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, Access $access, PageAccess $pages): Response
    {
        $user = $request->user();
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

    /** The two walkthrough videos with their chapters (assets/media/demo-preview and demo). */
    public static function demos(): array
    {
        $demos = [];
        foreach ([
            'story' => ['Story demo · 2:38', 'demo-preview', 'atiera-hr3-story-preview.mp4', false],
            'original' => ['Full walkthrough · 4:00', 'demo', 'atiera-hr3-demo.mp4', true],
        ] as $key => [$label, $dir, $file, $captions]) {
            $folder = self::media($dir);
            if ($folder === null) {
                continue;
            }
            $version = (int) @filemtime("$folder/$file");
            $demos[] = ['key' => $key, 'label' => $label, 'source' => "/assets/media/$dir/$file?v=$version", 'poster' => "/assets/media/$dir/poster.jpg?v=$version",
                'track' => $captions ? "/assets/media/$dir/captions.vtt?v=$version" : null,
                'chapters' => json_decode((string) @file_get_contents("$folder/chapters.json"), true) ?: []];
        }

        return $demos;
    }

    private static function media(string $dir): ?string
    {
        foreach ([public_path("assets/media/$dir"), base_path("legacy/public/assets/media/$dir")] as $folder) {
            if (is_dir($folder)) {
                return $folder;
            }
        }

        return null;
    }
}
