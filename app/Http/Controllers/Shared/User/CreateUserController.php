<?php

namespace App\Http\Controllers\Shared\User;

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
        $creator = $request->user();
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

    public function store(Request $request, UserAccounts $accounts, AccountCreationService $creation): RedirectResponse
    {
        $creator = $request->user();
        abort_if($accounts->creatorScope($creator) === null, 403, 'You do not have permission to create accounts.');
        $bulk = $request->input('action') === 'bulk';
        $back = self::BASE.($bulk ? '?mode=bulk' : '');
        if (! StepUp::fresh($request)) {
            return StepUp::redirect(self::PURPOSE, $back);
        }
        $ids = static fn (mixed $list): array => array_values(array_unique(array_filter(array_map(
            static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', is_array($list) ? $list : []
        ), static fn (string $v): bool => $v !== '')));
        $method = $request->input('method') === 'otp' ? 'otp' : 'invite';
        try {
            if ($bulk) {
                [$results, $failures] = $creation->createMany($creator, $ids($request->input('employee_ids')), $ids($request->input('role_ids')), $method);
            } else {
                $results = [$accounts->createAccount($creator, [
                    'employee_id' => is_string($v = $request->input('employee_id')) ? $v : '',
                    'username' => is_string($v = $request->input('username')) ? $v : '',
                    'email' => is_string($v = $request->input('email')) ? $v : '',
                    'role_ids' => $ids($request->input('role_ids')),
                    'method' => $method,
                ])];
                $failures = [];
            }
        } catch (RuleViolation $error) {
            return redirect($back)->withErrors(['form' => $error->getMessage()])->withInput();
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
