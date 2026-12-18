<?php

namespace App\Http\Controllers\Shared\User;

use App\Hr2\Ess\ProfileRequestService;
use App\Hr3\TimeCheck\Hr3Files;
use App\Http\Controllers\Shared\DashboardController;
use App\Models\User;
use App\Shared\Employee\EmployeeRecords;
use App\Shared\Employee\EmployeeService;
use App\Shared\User\PersonalData;
use App\Shared\User\ProfileService;
use App\Support\Access;
use App\Support\Exports\ProtectedExport;
use App\Support\Me;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My profile (legacy shared/user/profile.php; anyone signed in): the person's own account and employee record, with
 * three kinds of details: edit yourself (address, timezone, language; phone without an employee record), ask and a
 * manager approves (ess.profile.update, the Self-Service profile request), or HR / a user admin only.
 */
final class ProfileController
{
    private const BASE = '/shared/user/profile';

    public function download(Request $request, PersonalData $data, ProtectedExport $exports): never
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $dated = array_filter($request->array('sections'), fn ($key) => ! in_array($key, ['personal', 'employment'], true)) !== [];
        $input = $request->validate([
            'sections' => ['required', 'array', 'list', 'min:1'],
            'sections.*' => ['required', 'string', 'distinct', Rule::in(array_keys($data->sections($user)))],
            'format' => ['required', 'in:pdf,xlsx'],
            'from' => [Rule::requiredIf($dated), 'date_format:Y-m-d'],
            'to' => [Rule::requiredIf($dated), 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $ctx = $exports->begin('my_data', $input['format'], 'My data');
        $rows = $data->rows($user, $input['sections'], $input['from'] ?? '', $input['to'] ?? '');
        $exports->table($ctx, 'My data', ['Section', 'Date', 'Item', 'Details'], $rows,
            ['filters' => $dated ? ['From' => $input['from'], 'To' => $input['to']] : []]);
    }

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, PersonalData $data, ProfileService $profiles, ProfileRequestService $requests, Access $access): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $userId = (string) $user->user_id;
        $me = Me::of($user);
        $employeeId = (string) ($me['employee_id'] ?? '');
        $account = $profiles->account($userId);
        $employee = $employeeId !== '' ? EmployeeRecords::find($employeeId) : null;
        $canRequest = $employee !== null && $access->can($user, 'ess.profile.update');
        $text = static fn (string $key): string => is_string($v = $request->input($key)) ? trim($v) : '';

        if ($request->isMethod('post') && $account) {
            $action = $request->input('action');
            if ($action === 'save_mine') {
                $error = $profiles->saveOwnDetails($userId, $account, $employee !== null, [
                    'address' => $text('address'), 'timezone' => $text('timezone'), 'locale' => $text('locale'), 'phone' => $text('phone'),
                ]);

                return $error !== ''
                    ? back()->withErrors(['mine' => $error])->withInput()
                    : redirect(self::BASE)->with('success', __('Your details were saved.'));
            }
            if ($action === 'request') {
                [$type, $message] = $access->can($user, 'ess.profile.update')
                    ? $requests->submit($me, $text('field_name'), $text('new_value'), $text('reason'))
                    : ['danger', 'You do not have permission to request profile changes.'];

                return $type === 'danger'
                    ? back()->withErrors(['request' => $message])->withInput()
                    : redirect(self::BASE)->with($type, $message);
            }

            return redirect(self::BASE);
        }

        if (! $account) {
            $request->session()->now('danger', 'Your account could not be loaded. Sign in again.');
        }
        $account = $account ?: ['username' => 'Guest', 'email' => '', 'reference_image' => '', 'is_verified' => 0, 'created_at' => null,
            'profile_user_id' => null, 'first_name' => '', 'last_name' => '', 'phone' => '', 'address' => '', 'timezone' => 'Asia/Manila', 'locale' => 'fil_PH', 'role_names' => ''];

        $firstName = (string) ($employee['first_name'] ?? $account['first_name'] ?? '');
        $lastName = (string) ($employee['last_name'] ?? $account['last_name'] ?? '');
        $fullName = (string) preg_replace('/\s+/', ' ', trim($firstName.' '.($employee['middle_name'] ?? '').' '.$lastName)) ?: (string) $account['username'];
        $displayName = trim(trim((string) (($employee['preferred_name'] ?? '') ?: $firstName)).' '.$lastName) ?: (string) $account['username'];
        $roles = array_values(array_filter(explode(', ', (string) $account['role_names'])));
        $today = CarbonImmutable::today();

        $age = null;
        $tenure = '';
        if ($employee) {
            if (! empty($employee['dob']) && $employee['dob'] <= $today->format('Y-m-d')) {
                $age = (new \DateTime((string) $employee['dob']))->diff(new \DateTime($today->format('Y-m-d')))->y;
            }
            if (! empty($employee['hire_date']) && $employee['hire_date'] <= $today->format('Y-m-d')) {
                $diff = (new \DateTime((string) $employee['hire_date']))->diff(new \DateTime($today->format('Y-m-d')));
                $tenure = $diff->y ? $diff->y.' yr'.($diff->y > 1 ? 's' : '').($diff->m ? ' '.$diff->m.' mo' : '') : ($diff->m ? $diff->m.' mo' : 'New');
            }
        }
        $salary = isset($employee['salary_amount']) && is_numeric($employee['salary_amount'])
            ? (($employee['salary_currency'] ?? '') ?: 'PHP').' '.number_format((float) $employee['salary_amount'], 2) : '';

        $fields = array_keys(ProfileRequestService::FIELDS);

        return Inertia::render('shared/user/profile', [
            'dataSections' => $data->sections($user),
            'history' => $data->history($user),
            'today' => $today->toDateString(),
            'account' => [
                'username' => (string) $account['username'],
                'email' => (string) ($account['email'] ?? ''),
                'verified' => (int) $account['is_verified'] === 1,
                'created_at' => $account['created_at'],
                'roles' => (string) $account['role_names'],
                'phone' => (string) ($account['phone'] ?? ''),
                'address' => (string) ($account['address'] ?? ''),
                'timezone' => (string) (($account['timezone'] ?? '') ?: 'Asia/Manila'),
                'locale' => (string) (($account['locale'] ?? '') ?: 'fil_PH'),
            ],
            'employee' => $employee ? [
                'id' => $employeeId,
                'code' => (string) ($employee['employee_code'] ?? ''),
                'position' => (string) ($employee['position_title'] ?? ''),
                'department' => (string) ($employee['department_name'] ?? ''),
                'contract' => (string) ($employee['contract_name'] ?? ''),
                'status' => (string) ($employee['status_name'] ?? ''),
                'dob' => $employee['dob'] ?? null,
                'age' => $age,
                'gender' => (string) ($employee['gender'] ?? ''),
                'hire_date' => $employee['hire_date'] ?? null,
                'tenure' => $tenure,
                'end_date' => $employee['end_date'] ?? null,
                'salary' => $salary,
                'details' => array_combine($fields, array_map(static fn (string $f): string => (string) ($employee[$f] ?? ''), $fields)),
            ] : null,
            'fullName' => $fullName,
            'displayName' => $displayName,
            'initials' => strtoupper(mb_substr($firstName ?: (string) $account['username'], 0, 1).mb_substr($lastName, 0, 1)) ?: 'U',
            'displayRole' => DashboardController::displayRole($roles),
            'photoUrl' => Hr3Files::abs((string) ($account['reference_image'] ?? ''), 'faces') !== null ? '/include/hr3-file.php?kind=face&id='.rawurlencode($userId) : null,
            'pending' => $employee ? array_map(static fn (array $r): string => (string) $r['new_value'], $profiles->pendingRequests($employeeId)) : [],
            'dateProblems' => $employee ? EmployeeService::dateProblems($employee['dob'] ?? null, $employee['hire_date'] ?? null, $employee['end_date'] ?? null, $employee['status_name'] ?? null) : [],
            'canRequest' => $canRequest,
            'canEditEmployee' => $employee !== null && $access->scope($user, 'employee.edit') === 'all',
            'canManageAccount' => $access->scope($user, 'user.manage') === 'all',
            'requestLabels' => array_map(static fn (array $field): string => $field[0], ProfileRequestService::FIELDS),
            'locales' => ProfileService::LOCALES,
            'timezones' => ProfileService::timezones(),
        ]);
    }
}
