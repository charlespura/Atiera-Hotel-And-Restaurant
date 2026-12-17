<?php

namespace App\Http\Controllers\Shared\Settings;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Shared\Navigation\PageAccess;
use App\Shared\Settings\ConfigurableTypeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings > Dropdown types (legacy shared/settings/configurable-types.php): the options of each configurable dropdown
 * the person manages (its permission at the group's minimum scope, company-wide by default): add, rename, reorder,
 * classify, deactivate or delete.
 */
final class ConfigurableTypesController
{
    private const BASE = '/shared/settings/configurable-types';

    /** The HR3 pages with their own settings editor: [address, label, permission, minimum scope]. */
    private const RELATED = [
        ['/hr3/time-attendance/rules.php', 'Attendance rules', 'attendance.correction.approve', 'all'],
        ['/hr3/time-check/set-office-location.php', 'Office location and kiosks', 'user.manage', 'all'],
        ['/hr3/time-check/clockin-python.php', 'Open the clock-in kiosk', 'user.manage', 'all'],
        ['/hr3/leave/blackouts.php', 'Blackout dates', 'leave.approve', 'all'],
    ];

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ConfigurableTypeService $types, PageAccess $pages): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $manageable = $this->manageable($user, $pages);
        // A manager may have access only to dedicated editors, such as loan types.
        if (! $manageable && $request->isMethod('get') && ! $request->filled('group') && ! $request->route('typeGroup')) {
            foreach (ConfigurableTypeService::EDITORS as $editor) {
                if ($pages->atLeast($user, $editor['permission'], $editor['minimum_scope'] ?? 'all')) {
                    return redirect($editor['path']);
                }
            }
        }
        abort_if(! $manageable, 403, 'You do not have permission to configure dropdown types.');
        // The module route owns the group. Only the old hub accepts a group selector.
        $routeGroup = $request->route('typeGroup');
        $group = $routeGroup ?? $request->input('group');
        if ($group === null || $group === '') {
            abort_if($request->isMethod('post'), 422);
            $group = array_key_first($manageable);
        }
        abort_unless(is_string($group), 404);
        abort_unless(isset($manageable[$group]), 403, 'You do not have permission to configure this dropdown type.');
        $back = ConfigurableTypeService::GROUPS[$group]['path'];
        if (! $request->isMethod('post') && ($routeGroup === null || $request->query->has('group'))) {
            return redirect($back);
        }

        if ($request->isMethod('post')) {
            abort_if($request->input('group', $group) !== $group, 422);
            $id = is_string($v = $request->input('type_id')) ? $v : '';
            $text = static fn (string $key, string $default = ''): string => is_string($v = $request->input($key)) ? $v : $default;
            if ($request->input('action') === 'save') {
                try {
                    $message = $types->save($group, $id, [
                        'name' => $text('name'), 'description' => $text('description'), 'behavior_key' => $text('behavior_key'), 'sort_order' => $text('sort_order', '0'),
                    ], $request->boolean('is_active'));
                } catch (RuleViolation $error) {
                    return redirect($back)->withErrors(['type' => $error->getMessage()])->withInput();
                }

                return redirect($back)->with('success', $message);
            }
            if ($request->input('action') === 'remove') {
                [$type, $message] = $types->remove($group, $id);

                return redirect($back)->with($type, $message);
            }

            return redirect($back);
        }

        $spec = ConfigurableTypeService::spec($group);

        return Inertia::render('shared/settings/configurable-types', [
            'group' => $group,
            'groups' => array_map(static fn (array $s): string => $s['label'], $manageable),
            'paths' => array_map(static fn (array $s): string => $s['path'], $manageable),
            'spec' => [
                'label' => $spec['label'],
                'description' => ! empty($spec['description']),
                'behaviors' => $spec['behaviors'] ?? null,
                'inactiveBehaviors' => $spec['inactive_behaviors'] ?? [],
                'maxLength' => (int) ($spec['max_length'] ?? 100),
            ],
            'types' => array_map(static fn (array $t): array => [
                'type_id' => (string) $t['type_id'],
                'name' => (string) $t['name'],
                'description' => (string) ($t['description'] ?? ''),
                'behavior_key' => $t['behavior_key'],
                'is_active' => (int) $t['is_active'] === 1,
                'sort_order' => (int) $t['sort_order'],
                'system' => ! empty($t['system_key']),
                'used' => (int) $t['used'],
            ], $types->types($group)),
            'related' => array_values(array_map(
                static fn (array $r): array => ['href' => $r[0], 'label' => $r[1]],
                array_filter(self::RELATED, static fn (array $r): bool => $pages->atLeast($user, $r[2], $r[3]))
            )),
        ]);
    }

    /** @return array<string, array<string, mixed>> the groups $user may manage */
    private function manageable(User $user, PageAccess $pages): array
    {
        return array_filter(ConfigurableTypeService::GROUPS, static fn (array $spec): bool => $pages->atLeast($user, $spec['permission'], $spec['minimum_scope'] ?? 'all'));
    }
}
