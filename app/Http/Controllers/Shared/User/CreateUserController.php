<?php

namespace App\Http\Controllers\Shared\User;

use App\Models\User;
use App\Http\Requests\Shared\User\CreateUserRequest;
use App\Exceptions\RuleViolation;
use App\Shared\User\AccountCreationService;
use App\Shared\User\UserAccounts;
use App\Support\StepUp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Create account (legacy shared/user/create-user.php; user.invite for a department, or company-wide user.invite /
 * user.manage): give an employee without an account access to ATIERA. One person (who, roles suggested from the
 * department and position, username + email, emailed invite or one-time password, review) or several people with the
 * same roles. Every create needs a fresh step-up; the results (invite links, one-time passwords) are shown once.
 */
final class CreateUserController
{
    private const BASE = '/shared/user/create-user';

    private const PURPOSE = 'create a user account';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, UserAccounts $accounts, AccountCreationService $creation): Response
    {
        $creator = User::signedIn($request);
        $scope = $accounts->creatorScope($creator);
        abort_if($scope === null, 403, 'You do not have permission to create accounts.');
        $mode = $request->query('mode') === 'bulk' ? 'bulk' : 'single';
        $roles = $accounts->roles($creator);
        [$people, $departments] = $creation->employeeChoices($creator, $roles);

        return Inertia::render('shared/user/create-user', [
            'mode' => $mode,
            'scope' => $scope,
            'people' => $people,
            'departments' => $departments,
            'roles' => array_values(array_map(static fn (array $r): array => [
                'id' => (string) $r['role_id'], 'name' => (string) $r['name'], 'description' => (string) ($r['description'] ?? ''),
                'needs2fa' => (bool) $r['needs_2fa'], 'blocked' => $r['blocked'],
            ], $roles)),
            'employeeRoleId' => (string) (array_column($roles, 'role_id', 'name')['Employee'] ?? ''),
            'shown' => $request->session()->get('account_results'),
            'stepUpFresh' => StepUp::fresh($request),
            'stepUpUrl' => route('shared.user.step-up.create', ['purpose' => self::PURPOSE, 'intended' => self::BASE.($mode === 'bulk' ? '?mode=bulk' : '')]),
            'inviteHours' => UserAccounts::INVITE_HOURS,
            'otpHours' => UserAccounts::OTP_HOURS,
            'bulkLimit' => AccountCreationService::BULK_LIMIT,
        ]);
    }

    public function store(CreateUserRequest $request, UserAccounts $accounts, AccountCreationService $creation): RedirectResponse
    {
        $creator = User::signedIn($request);
        $data = $request->validated();
        $bulk = ($data['action'] ?? null) === 'bulk';
        $back = self::BASE.($bulk ? '?mode=bulk' : '');
        if (! StepUp::fresh($request)) {
            return StepUp::redirect(self::PURPOSE, $back);
        }
        $roles = array_values(array_unique($data['role_ids']));
        $method = $data['method'] ?? 'invite';
        try {
            if ($bulk) {
                [$results, $failures] = $creation->createMany($creator, array_values(array_unique($data['employee_ids'])), $roles, $method);
            } else {
                $results = [$accounts->createAccount($creator, [
                    'employee_id' => $data['employee_id'],
                    'username' => $data['username'],
                    'email' => $data['email'] ?? '',
                    'role_ids' => $roles,
                    'method' => $method,
                ])];
                $failures = [];
            }
        } catch (RuleViolation $error) {
            return redirect($back)->withErrors([($error->field ?? 'form') => $error->getMessage()])->withInput();
        }
        if (! $results && ! $failures) {
            return redirect($back);
        }

        // Shown once on the next page load, then forgotten (one-time passwords are never stored in plain text).
        return redirect($back)->with('account_results', [
            'results' => array_map(static fn (array $r): array => array_intersect_key($r, array_flip(['name', 'username', 'email', 'roles', 'method', 'invite_url', 'password', 'emailed'])), $results),
            'failures' => $failures,
        ]);
    }
}
