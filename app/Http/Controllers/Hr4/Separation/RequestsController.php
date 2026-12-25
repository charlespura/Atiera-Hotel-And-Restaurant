<?php

namespace App\Http\Controllers\Hr4\Separation;

use App\Exceptions\RuleViolation;
use App\Hr4\Separation\SeparationService;
use App\Models\User;
use App\Support\Access;
use App\Support\Format;
use App\Support\Lookups;
use App\Support\Target;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR4 Separation (legacy hr4/separation/requests.php): record and approve a separation, sign clearance, the exit
 * interview, final pay deductions, completing it and the certificate of employment. The route lets in
 * separation.clearance.sign or separation.approve; recording, approving, the exit interview, deductions and
 * completing need separation.approve. Completing has its own route with a fresh step-up. The rules are in
 * App\Hr4\Separation\SeparationService.
 */
final class RequestsController
{
    private const BASE = '/hr4/separation/requests';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, SeparationService $separations, Access $access): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        $canApprove = $access->can($user, 'separation.approve');
        [$separation, $employee] = $this->load($request, $separations, $access, $canApprove);

        if ($request->isMethod('post')) {
            $action = $this->text($request, 'action');
            $userId = (string) $user->user_id;
            $approver = fn () => abort_unless($canApprove, 403);
            try {
                if ($action === 'create') {
                    $approver();
                    $id = $separations->create($this->text($request, 'employee_id'), $this->text($request, 'type'), $this->date($request, 'last_day'),
                        $this->text($request, 'reason'), $userId);

                    return redirect(self::BASE.'?id='.rawurlencode($id))->with('success', __('Separation recorded. Approve it to start clearance.'));
                }
                if (! $separation) {
                    throw new RuleViolation(__('Separation not found.'));
                }
                $back = $this->back($separation);
                switch ($action) {
                    case 'approve':
                        $approver();
                        $separations->approve($separation, $employee, $userId);

                        return $back->with('success', __('Approved. Clearance items were created for each area.'));
                    case 'reject':
                        $approver();
                        $separations->reject($separation['separation_id']);

                        return $back->with('info', __('Separation rejected.'));
                    case 'sign':
                        $area = $this->text($request, 'area');
                        abort_unless(in_array($area, SeparationService::AREAS, true) && $separations->canSign($user, $area, $employee), 403, 'You cannot sign the '.$area.' clearance.');
                        $separations->sign($separation['separation_id'], $area, $employee, $this->text($request, 'remarks'), $userId);

                        return $back->with('success', __(':value1 clearance signed.', ['value1' => $area]));
                    case 'exit_interview':
                        $approver();
                        $separations->saveExitInterview($separation['separation_id'], [
                            'main_reason' => $this->text($request, 'main_reason'), 'rating_job' => $this->text($request, 'rating_job'),
                            'rating_manager' => $this->text($request, 'rating_manager'), 'rating_pay' => $this->text($request, 'rating_pay'),
                            'comments' => $this->text($request, 'comments'),
                        ], $request->has('would_return'));

                        return $back->with('success', __('Exit interview saved.'));
                    case 'deductions':
                        $approver();
                        $separations->setDeductions($separation['separation_id'], $this->num($request, 'other_deductions'));

                        return $back->with('success', __('Final pay deductions updated.'));
                }
            } catch (RuleViolation $error) {
                return $this->back($separation)->with('danger', $error->getMessage());
            }

            return $this->back($separation);
        }

        $types = $separations->types();
        $props = [
            'separation' => null,
            'list' => [],
            'areas' => SeparationService::AREAS,
            'mainReasons' => SeparationService::MAIN_REASONS,
            'canApprove' => $canApprove,
            'canManageTypes' => $canApprove && $access->scope($user, 'separation.approve') === 'all',
        ];
        if (! $separation) {
            $type = $this->text($request, 'type');

            return Inertia::render('hr4/separation/requests', array_merge($props, [
                'list' => $separations->list($user, $canApprove && $access->scope($user, 'separation.approve') === 'all'),
                'types' => $types,
                'employees' => $canApprove ? Lookups::employees(true) : [],
                'defaults' => [
                    'employee_id' => $this->text($request, 'employee'),
                    'type' => $type !== '' ? $type : ($separations->resignationType() ?: ($types[0] ?? '')),
                ],
            ]));
        }

        $completed = $separation['status'] === 'Completed';
        $items = $separations->items($separation['separation_id']);
        $long = static fn (?string $value): string => $value ? date('F j, Y', (int) strtotime($value)) : '';

        return Inertia::render('hr4/separation/requests', array_merge($props, [
            'separation' => $separation,
            'employee' => [
                'employee_id' => $employee['employee_id'],
                'full_name' => $employee['full_name'],
                'position_title' => $employee['position_title'],
                'department_name' => $employee['department_name'],
                'hire_date' => $employee['hire_date'],
            ],
            'coe' => $completed && $request->query('coe') === '1' ? [
                'hired' => $long($employee['hire_date']),
                'last_day' => $long($separation['last_day']),
                'issued' => date('F j, Y'),
            ] : null,
            'items' => array_map(static fn (array $item): array => [
                'area' => $item['area'], 'status' => $item['status'], 'remarks' => $item['remarks'],
                'signed_at' => $item['signed_at'], 'username' => $item['username'],
            ], array_values(array_filter(array_map(static fn (string $area) => $items[$area] ?? null, SeparationService::AREAS)))),
            'canSign' => array_combine(SeparationService::AREAS, array_map(
                static fn (string $area): bool => $separations->canSign($user, $area, $employee), SeparationService::AREAS,
            )),
            'exit' => $separations->exitInterview($separation['separation_id']),
            'finalPay' => $separations->finalPay($separation, $employee),
            'hr3Issues' => $separations->hr3Issues($employee),
            'openAssets' => $separations->openAssets($employee['employee_id']),
            'finalPayVoucher' => $completed ? $separations->finalPayVoucher($separation['separation_id']) : null,
        ]));
    }

    /** POST complete (route: separation.approve + step-up "complete a separation and deactivate the employee account"). */
    public function complete(Request $request, SeparationService $separations, Access $access): RedirectResponse
    {
        [$separation, $employee] = $this->load($request, $separations, $access, true);
        try {
            if (! $separation) {
                throw new RuleViolation(__('Separation not found.'));
            }
            $total = $separations->complete($separation, $employee, (string) User::signedIn($request)->user_id);
        } catch (RuleViolation $error) {
            return $this->back($separation)->with('danger', $error->getMessage());
        }

        return $this->back($separation)->with('success', __(':value1 is separated. Final pay :value2. Their account is deactivated, so they can no longer sign in or clock in.', ['value1' => $employee['full_name'], 'value2' => Format::money($total)]));
    }

    /**
     * The separation named by ?id= (or the posted id) and its employee. A signer only opens separations of employees
     * within their clearance scope.
     *
     * @return array{0: ?array, 1: ?array}
     * @return array{array<string, mixed>|null, array<string, mixed>|null}
     */
    private function load(Request $request, SeparationService $separations, Access $access, bool $canApprove): array
    {
        $id = $this->text($request, 'id');
        $separation = $id !== '' ? $separations->find($id) : null;
        $employee = $separation ? $separations->employee($separation['employee_id']) : null;
        abort_if($separation && ! $employee, 404);
        if ($separation && ! $canApprove && ! $access->can(User::signedIn($request), 'separation.clearance.sign', Target::of($employee))) {
            abort(403);
        }

        return [$separation, $employee];
    }

    /** @param array<string, mixed>|null $separation */
    private function back(?array $separation): RedirectResponse
    {
        return redirect(self::BASE.($separation ? '?id='.rawurlencode($separation['separation_id']) : ''));
    }

    private function text(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_string($value) ? trim($value) : '';
    }

    /** legacy hr_num(): a number, or 0 when the field is not numeric. */
    private function num(Request $request, string $key): float
    {
        $value = $this->text($request, $key);

        return is_numeric($value) ? (float) $value : 0.0;
    }

    /** hr_date_in(): a Y-m-d form value, or null when it is not a valid date. */
    private function date(Request $request, string $key): ?string
    {
        $value = $this->text($request, $key);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
