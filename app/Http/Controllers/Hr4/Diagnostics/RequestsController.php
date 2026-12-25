<?php

namespace App\Http\Controllers\Hr4\Diagnostics;

use App\Exceptions\RuleViolation;
use App\Hr4\Diagnostics\Diagnostics;
use App\Hr4\Diagnostics\RequestService;
use App\Models\User;
use App\Support\Access;
use App\Support\Target;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR4 Diagnostic Scheduling (legacy hr4/diagnostics/requests.php): the schedule requests list and one request's
 * page (?id= or ?ref=), with the action for each step: HR approves or returns; HR confirms the clinic's endorsement,
 * reschedules or changes the clinic; the employee cancels a returned request or uploads the routing slip after the
 * check-up; HR encodes the SOA.
 */
final class RequestsController
{
    use ReadsForm;

    private const BASE = '/hr4/diagnostics/requests';

    public function legacy(Request $request): RedirectResponse
    {
        return $this->legacyRedirect($request, self::BASE);
    }

    public function index(Request $request, RequestService $requests, Diagnostics $diagnostics, Access $access): Response|RedirectResponse
    {
        $user = User::signedIn($request);

        if ($request->isMethod('post')) {
            return $this->act($request, $requests, $diagnostics, $access);
        }

        $view = null;
        if ($this->text($request, 'id') !== '' || $this->text($request, 'ref') !== '') {
            $view = $this->text($request, 'id') !== '' ? $diagnostics->request($this->text($request, 'id')) : $diagnostics->requestByRef($this->text($request, 'ref'));
            if (! $view || ! $diagnostics->canView($user, $view)) {
                return redirect(self::BASE)->with('danger', __('That request was not found, or it is not yours to view.'));
            }
        }
        $canRequest = $access->can($user, 'diagnostic.request');

        if ($view) {
            $mine = $diagnostics->isMine($user, $view);
            $target = Target::of($view);
            $canApprove = $access->can($user, 'diagnostic.approve', $target) && ! $mine;
            $receipt = $request->session()->get('diag_receipt');
            $profile = $view['status'] === Diagnostics::FOR_APPROVAL ? $diagnostics->profile($view['employee_id']) : null;
            $autoPackage = $profile ? $diagnostics->packageForTier($profile['tier']) : null;

            return Inertia::render('hr4/diagnostics/requests', [
                'view' => ['age' => (int) $view['age'], 'soa_amount' => $view['soa_amount'] !== null ? (float) $view['soa_amount'] : null,
                    'weekday' => date('l', (int) strtotime($view['schedule_date']))] + $view,
                'mine' => $mine,
                'canApprove' => $canApprove,
                'canBill' => $access->can($user, 'diagnostic.bill', $target),
                'canRequest' => $canRequest,
                'steps' => Diagnostics::STEPS,
                'step' => Diagnostics::step($view['status']),
                'events' => array_reverse($diagnostics->events($view['request_id'])),
                'receipt' => is_array($receipt) && ($receipt['id'] ?? null) === $view['request_id'] ? $receipt : null,
                'notices' => $request->session()->get('diag_notices', []),
                'tier' => $profile['tier'] ?? null,
                'autoPackage' => $autoPackage ? ['package_id' => $autoPackage['package_id'], 'name' => $autoPackage['name']] : null,
                'packages' => $canApprove && $view['status'] === Diagnostics::FOR_APPROVAL
                    ? array_map(static fn (array $p): array => ['package_id' => $p['package_id'], 'name' => $p['name']], $diagnostics->packages()) : [],
                'branches' => $canApprove && $view['status'] === Diagnostics::PENDING ? $requests->otherBranches($view['branch_id']) : [],
                'files' => [
                    'referral' => $view['referral_file'] ? Diagnostics::fileUrl($view, 'referral') : null,
                    'routing' => $view['routing_slip_file'] ? Diagnostics::fileUrl($view, 'routing') : null,
                ],
                'today' => date('Y-m-d'),
            ]);
        }

        $search = mb_substr($this->text($request, 'q'), 0, 80);
        $status = in_array($this->text($request, 'status'), Diagnostics::STATUSES, true) ? $this->text($request, 'status') : '';
        [$counts, $rows] = $requests->list($user, $status, $search, $access->can($user, 'diagnostic.approve'));

        return Inertia::render('hr4/diagnostics/requests', [
            'view' => null,
            'canRequest' => $canRequest,
            'search' => $search,
            'status' => $status,
            'statuses' => Diagnostics::STATUSES,
            'statusHelp' => $status !== '' ? Diagnostics::statusHelp($status) : '',
            'counts' => $counts,
            'rows' => $rows,
        ]);
    }

    private function act(Request $request, RequestService $requests, Diagnostics $diagnostics, Access $access): RedirectResponse
    {
        $user = User::signedIn($request);
        $action = $this->text($request, 'action');
        $row = $diagnostics->request($this->text($request, 'request_id'));
        if (! $row || ! $diagnostics->canView($user, $row)) {
            return redirect(self::BASE)->with('danger', __('That request was not found.'));
        }
        $back = redirect(self::BASE.'?id='.rawurlencode($row['request_id']));
        $target = Target::of($row);
        $needs = match ($action) {
            'approve', 'return', 'confirm', 'reschedule', 'change_branch' => 'diagnostic.approve',
            'bill' => 'diagnostic.bill',
            default => null,
        };
        // Checked before the step runs, like hr_require() in the legacy page.
        abort_if($needs !== null && ! $access->can($user, $needs, $target), 403);
        try {
            switch ($action) {
                case 'approve':
                    $back->with('diag_receipt', $requests->approve($row, $this->text($request, 'remarks'), $this->text($request, 'package_id'), $user));
                    break;
                case 'return':
                    $back->with('success', $requests->returnToEmployee($row, $this->text($request, 'remarks')));
                    break;
                case 'confirm':
                    $back->with('success', $requests->confirm($row, $this->text($request, 'remarks'), $user));
                    break;
                case 'reschedule':
                    $back->with('success', $requests->reschedule($row, $this->date($request, 'new_date'), $this->text($request, 'mode'), $this->text($request, 'reason'), $user));
                    break;
                case 'change_branch':
                    $newDate = $this->text($request, 'new_date') !== '' ? $this->date($request, 'new_date') : $row['schedule_date'];
                    $back->with('diag_receipt', $requests->changeBranch($row, $this->text($request, 'branch_id'), $newDate, $this->text($request, 'reason')));
                    break;
                case 'cancel':
                    $back->with('info', $requests->cancel($row, $user));
                    break;
                case 'complete':
                    $file = $request->file('routing_slip');
                    $requests->complete($row, $this->date($request, 'actual_date'), $file instanceof UploadedFile ? $file : null, $user);
                    $back->with('success', __('Thank you! Your check-up is recorded as completed. HR will handle the clinic\'s billing.'));
                    break;
                case 'bill':
                    $back->with('success', $requests->bill($row, $this->text($request, 'soa_ref'), $this->date($request, 'soa_date'), $this->number($request, 'soa_amount'), $this->date($request, 'soa_due_date'), $user));
                    break;
                default:
                    $back->with('warning', __('Unknown action.'));
            }
        } catch (RuleViolation $error) {
            $back->with('danger', $error->getMessage());
        }
        if ($diagnostics->notices()) {
            $back->with('diag_notices', $diagnostics->notices());
        }

        return $back;
    }
}
