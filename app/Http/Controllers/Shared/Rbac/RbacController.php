<?php

namespace App\Http\Controllers\Shared\Rbac;

use App\Exceptions\RuleViolation;
use App\Http\Requests\Shared\Rbac\RbacRequest;
use App\Models\User;
use App\Shared\Rbac\RbacService;
use App\Support\Access;
use App\Support\StepUp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Roles & permissions (legacy shared/rbac/roles.php, matrix.php, assignments.php; role.assign or rbac.manage to view).
 *   Roles: rbac.manage creates, renames (custom roles), describes and deletes unused custom roles.
 *   Matrix: each role's scope per permission; rbac.manage edits any role but Super Admin.
 *   User roles: role.assign adds and removes roles (Admin and Super Admin need rbac.manage; never your own).
 * Creating or deleting a role, changing a role's permissions and changing someone's roles ask for a fresh step-up.
 */
final class RbacController
{
    public function __construct(private RbacService $rbac, private Access $access) {}

    public function legacy(Request $request, string $page): RedirectResponse
    {
        return redirect('/shared/rbac/'.$page.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    /** The old Settings > Role types page: the Roles page does the same with the Super Admin rules and an audit trail. */
    public function roleTypes(): RedirectResponse
    {
        return redirect('/shared/rbac/roles', 308);
    }

    public function roles(RbacRequest $request): Response|RedirectResponse
    {
        $canManage = $this->access->can(User::signedIn($request), 'rbac.manage');
        if ($request->isMethod('post')) {
            abort_unless($canManage, 403);
            $text = static fn (string $key): string => is_string($v = $request->validated($key)) ? trim($v) : '';
            $action = $text('action');
            $back = redirect('/shared/rbac/roles');
            if (in_array($action, ['create', 'delete'], true) && ! StepUp::fresh($request)) {
                return StepUp::redirect($action === 'create' ? 'create a role' : 'delete a role', '/shared/rbac/roles');
            }
            try {
                if ($action === 'create') {
                    [$id, $name] = $this->rbac->createRole($text('name'), mb_substr($text('description'), 0, 255));

                    // A new role starts with no permissions: open it in the matrix to give it some.
                    return redirect('/shared/rbac/matrix?role='.rawurlencode($id))->with('success', __('Role ":value1" created with no permissions. Choose what it can do below.', ['value1' => $name]));
                }
                if ($action === 'rename') {
                    [$from, $to] = $this->rbac->renameRole($text('role_id'), $text('name'));

                    return $back->with('success', __('Renamed ":value1" to ":value2".', ['value1' => $from, 'value2' => $to]));
                }
                if ($action === 'describe') {
                    $this->rbac->describeRole($text('role_id'), $text('description'));

                    return $back->with('success', __('Description saved.'));
                }
                if ($action === 'delete') {
                    return $back->with('info', __('Role ":value1" deleted.', ['value1' => $this->rbac->deleteRole($text('role_id'))]));
                }
            } catch (RuleViolation $error) {
                return $back->with('danger', $error->getMessage());
            }

            return $back;
        }

        return Inertia::render('shared/rbac/roles', [
            'roles' => array_map(static fn (array $r): array => [
                'role_id' => $r['role_id'], 'name' => $r['name'], 'description' => $r['description'],
                'users' => (int) $r['users'], 'perms' => (int) $r['perms'], 'builtIn' => in_array($r['name'], RbacService::BUILT_IN, true),
            ], $this->rbac->rolesWithCounts()),
            'canManage' => $canManage,
        ]);
    }

    public function matrix(RbacRequest $request): Response|RedirectResponse
    {
        $canManage = $this->access->can(User::signedIn($request), 'rbac.manage');
        if ($request->isMethod('post')) {
            abort_unless($canManage, 403);
            $roleId = is_string($r = $request->validated('role_id')) ? $r : '';
            $back = redirect('/shared/rbac/matrix?role='.rawurlencode($roleId));
            if (! StepUp::fresh($request)) {
                return StepUp::redirect('change role permissions', '/shared/rbac/matrix?role='.rawurlencode($roleId));
            }
            try {
                $role = $this->rbac->editableRole($roleId);
            } catch (RuleViolation $error) {
                return $back->with('danger', $error->getMessage());
            }
            $changes = $this->rbac->savePermissions($role, $request->validated('scope', []));

            return $back->with('success', __('Saved :value1 change(s) for :value2. They apply on the users\' next click.', ['value1' => $changes, 'value2' => $role['name']]));
        }

        $editRole = is_string($r = $request->query('role')) ? $r : '';

        return Inertia::render('shared/rbac/matrix', [
            'roles' => $this->rbac->matrixRoles(),
            'permissions' => $this->rbac->permissions(),
            'grants' => (object) $this->rbac->grants(),
            'canManage' => $canManage,
            'editRole' => $canManage ? $editRole : '',
        ]);
    }

    public function assignments(RbacRequest $request): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        $canManage = $this->access->can($user, 'rbac.manage');
        $search = is_string($q = $request->query('q')) ? trim($q) : '';
        $roleFilter = is_string($r = $request->query('role')) ? $r : '';
        $self = '/shared/rbac/assignments'.(($qs = http_build_query(array_filter(['q' => $search, 'role' => $roleFilter]))) ? '?'.$qs : '');

        if ($request->isMethod('post')) {
            $action = is_string($a = $request->validated('action')) ? $a : '';
            if (! StepUp::fresh($request)) {
                return StepUp::redirect($action === 'add' ? 'add this role' : 'remove this role', $self);
            }
            try {
                [$roleName, $username] = $this->rbac->assign(
                    is_string($u = $request->validated('user_id')) ? $u : '',
                    is_string($r = $request->validated('role_id')) ? $r : '',
                    $action,
                    (string) $user->user_id,
                    $canManage,
                );
            } catch (RuleViolation $error) {
                return redirect($self)->with('danger', $error->getMessage());
            }

            return redirect($self)->with('success', __(':value1:value2. It applies on their next click.', ['value1' => $action === 'add' ? "Added $roleName to " : "Removed $roleName from ", 'value2' => $username]));
        }

        return Inertia::render('shared/rbac/assignments', [
            'users' => array_map(static fn (array $u): array => ['is_active' => (bool) $u['is_active']] + $u, $this->rbac->users($search, $roleFilter)),
            'roles' => $this->rbac->rolesByName(),
            'protected' => RbacService::PROTECTED,
            'canManage' => $canManage,
            'canSeeAudit' => $this->access->can($user, 'audit.view'),
            'filters' => ['q' => $search, 'role' => $roleFilter],
            'me' => (string) $user->user_id,
        ]);
    }
}
