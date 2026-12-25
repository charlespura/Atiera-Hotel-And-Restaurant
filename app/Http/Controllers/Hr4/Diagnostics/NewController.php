<?php

namespace App\Http\Controllers\Hr4\Diagnostics;

use App\Exceptions\RuleViolation;
use App\Hr4\Diagnostics\Diagnostics;
use App\Hr4\Diagnostics\RequestService;
use App\Models\User;
use App\Support\Access;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR4 Diagnostic Scheduling: the New Scheduling Form (legacy hr4/diagnostics/new.php). The employee picks a clinic
 * and a date; name, age, gender, position, cost center, mobile number and email come from their employee profile.
 * With ?id= it edits the employee's own Returned request and resubmits it for approval.
 */
final class NewController
{
    use ReadsForm;

    private const BASE = '/hr4/diagnostics/new';

    public function legacy(Request $request): RedirectResponse
    {
        return $this->legacyRedirect($request, self::BASE);
    }

    public function index(Request $request, RequestService $requests, Diagnostics $diagnostics, Access $access): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        $profile = $diagnostics->profile($access->for($user)['employee_id'] ?? null);
        $editing = null;
        if ($this->text($request, 'id') !== '') {
            $editing = $diagnostics->request($this->text($request, 'id'));
            if (! $editing || ! $diagnostics->isMine($user, $editing) || $editing['status'] !== Diagnostics::RETURNED) {
                return redirect('/hr4/diagnostics/requests')->with('warning', __('Only your own returned request can be edited.'));
            }
        }
        $open = $profile && ! $editing ? $requests->openRequest($profile['employee_id']) : null;
        $branches = $requests->activeBranches();
        $branchLabel = static fn (array $b): string => $b['name'].' ('.$b['code'].')';

        if ($request->isMethod('post')) {
            try {
                [$id, $ref] = $requests->submit($profile, $editing, $open, $this->text($request, 'branch'), $this->date($request, 'schedule_date'),
                    $this->text($request, 'mobile'), $this->text($request, 'email'), $user);

                return redirect('/hr4/diagnostics/requests?id='.rawurlencode($id))
                    ->with('success', __(':value1: :value2. HR will review it; you will be notified.', ['value1' => $editing ? 'Request resubmitted' : 'Request submitted', 'value2' => $ref]));
            } catch (RuleViolation $error) {
                return redirect(self::BASE.($editing ? '?id='.rawurlencode($editing['request_id']) : ''))
                    ->with('danger', $error->getMessage())
                    ->with('diag_form', ['branch' => $this->text($request, 'branch'), 'schedule_date' => $this->text($request, 'schedule_date'),
                        'mobile' => $this->text($request, 'mobile'), 'email' => $this->text($request, 'email')]);
            }
        }

        // Values to show: what was just typed (after an error), the returned request, or the profile.
        $old = (array) $request->session()->get('diag_form', []);
        $currentBranch = $editing ? $requests->branchName($editing['branch_id']) : null;
        $returnedDate = $editing ? ($editing['proposed_date'] ?: $editing['schedule_date']) : null;
        $package = $profile ? $diagnostics->packageForTier($profile['tier']) : null;

        return Inertia::render('hr4/diagnostics/new', [
            'profile' => $profile,
            'editing' => $editing ? [
                'request_id' => $editing['request_id'], 'ref_no' => $editing['ref_no'], 'latest_note' => $editing['latest_note'],
                'proposed_date' => $editing['proposed_date'] ? Format::date($editing['proposed_date']) : null,
            ] : null,
            'open' => $open,
            'branches' => array_map(static fn (array $b): array => ['label' => $branchLabel($b)] + $b, $branches),
            'form' => [
                'branch' => $old['branch'] ?? ($currentBranch ? $branchLabel($currentBranch) : ''),
                'schedule_date' => $old['schedule_date'] ?? ($returnedDate !== null && $returnedDate >= date('Y-m-d') ? $returnedDate : ''),
                'mobile' => $old['mobile'] ?? ($editing['mobile'] ?? $profile['mobile'] ?? ''),
                'email' => $old['email'] ?? ($editing['email'] ?? $profile['email'] ?? ''),
            ],
            'package' => $package ? ['name' => $package['name']] : null,
            'blocked' => ! $profile || $profile['missing'] || $open || ! $branches,
            'today' => date('Y-m-d'),
            'maxDate' => date('Y-m-d', (int) strtotime('+1 year')),
        ]);
    }
}
