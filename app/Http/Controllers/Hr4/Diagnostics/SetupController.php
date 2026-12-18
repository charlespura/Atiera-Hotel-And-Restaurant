<?php

namespace App\Http\Controllers\Hr4\Diagnostics;

use App\Exceptions\RuleViolation;
use App\Hr4\Diagnostics\Diagnostics;
use App\Hr4\Diagnostics\SetupService;
use App\Support\Lookups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR4 Diagnostic Scheduling setup (legacy hr4/diagnostics/setup.php): partner clinic branches, check-up packages,
 * and the referral slip signatories and email copies.
 */
final class SetupController
{
    use ReadsForm;

    private const BASE = '/hr4/diagnostics/setup';

    private const TABS = ['branches' => 'Branch / location setup', 'packages' => 'Packages', 'signatories' => 'Signatories & email'];

    public function legacy(Request $request): RedirectResponse
    {
        return $this->legacyRedirect($request, self::BASE);
    }

    public function index(Request $request, SetupService $setup, Diagnostics $diagnostics): Response|RedirectResponse
    {
        $tab = isset(self::TABS[$this->text($request, 'tab')]) ? $this->text($request, 'tab') : 'branches';

        if ($request->isMethod('post')) {
            $action = $this->text($request, 'action');
            $back = self::BASE.'?'.http_build_query(['tab' => $tab]);
            try {
                if ($action === 'save_branch') {
                    $fields = array_combine(SetupService::BRANCH_FIELDS, array_map(fn (string $key): string => $this->text($request, $key), SetupService::BRANCH_FIELDS));

                    return redirect($back)->with('success', $setup->saveBranch($fields));
                }
                if (in_array($action, ['activate', 'deactivate'], true)) {
                    $message = $setup->setActive($this->text($request, 'branch_id'), $action === 'activate');

                    return $message !== null ? redirect($back)->with('success', $message) : redirect($back);
                }
                if ($action === 'save_package') {
                    $setup->savePackage($this->text($request, 'package_id'), $this->text($request, 'name'), $this->text($request, 'tests'), $request->filled('is_active'));

                    return redirect($back)->with('success', __('Package saved. New referral slips use it; slips already sent stay as they are.'));
                }
                if ($action === 'save_signatories') {
                    $keys = ['signatory_employee', 'cc_emails', 'alt_signatory_name', 'alt_signatory_title', 'clinic_inbox', 'bill_to'];
                    $files = [];
                    foreach (['signature', 'alt_signature'] as $field) {
                        $file = $request->file($field);
                        $files[$field] = $file instanceof UploadedFile ? $file : null;
                    }
                    $setup->saveSignatories(array_combine($keys, array_map(fn (string $key): string => $this->text($request, $key), $keys)), $files);

                    return redirect($back)->with('success', __('Signatories and email settings saved.'));
                }
            } catch (RuleViolation $error) {
                if ($action === 'save_branch') {
                    // Keep what was typed so the person can fix it instead of starting again.
                    $id = $this->text($request, 'branch_id');

                    return redirect(self::BASE.'?'.http_build_query(['tab' => $tab] + ($id !== '' ? ['edit' => $id] : [])))
                        ->with('danger', $error->getMessage())
                        ->with('diag_branch_form', array_combine(SetupService::BRANCH_FIELDS, array_map(fn (string $key): string => $this->text($request, $key), SetupService::BRANCH_FIELDS)));
                }

                return redirect($back)->with('danger', $error->getMessage());
            }

            return redirect($back);
        }

        $search = mb_substr($this->text($request, 'q'), 0, 80);
        $statusFilter = in_array($this->text($request, 'status'), ['active', 'inactive'], true) ? $this->text($request, 'status') : '';
        $editing = $this->text($request, 'edit') !== '' ? $setup->branch($this->text($request, 'edit')) : null;
        $settings = $setup->settings();

        return Inertia::render('hr4/diagnostics/setup', [
            'tab' => $tab,
            'tabs' => self::TABS,
            'activeCount' => $setup->activeCount(),
            'search' => $search,
            'statusFilter' => $statusFilter,
            'branches' => array_map(static fn (array $b): array => ['is_active' => (bool) $b['is_active'], 'requests' => (int) $b['requests']] + $b, $setup->branches($search, $statusFilter)),
            'editing' => $editing ? ['branch_id' => $editing['branch_id']] : null,
            'branchForm' => $request->session()->get('diag_branch_form') ?? ($editing ?: null),
            'regions' => $setup->regions(),
            'packages' => array_map(static fn (array $p): array => ['is_active' => (bool) $p['is_active']] + $p, $diagnostics->packages(false)),
            'settings' => $settings,
            'hasSignature' => $diagnostics->signaturePath($settings['signatory_signature']) !== null,
            'hasAltSignature' => $diagnostics->signaturePath($settings['alt_signature']) !== null,
            'employees' => Lookups::employees(),
            'tierHelp' => [
                'Manager' => 'Managers and up (salary grade SG-4+, or a Manager / Head / Director title)',
                'Supervisor' => 'Supervisors (SG-3, or a Supervisor / Sous Chef / Captain title)',
                'Staff' => 'Everyone else (rank-and-file, including food handlers)',
            ],
        ]);
    }
}
