<?php

namespace App\Http\Controllers\Shared\Settings;

use App\Exceptions\RuleViolation;
use App\Shared\Settings\ApprovalRuleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings > Approval limits (legacy shared/settings/approval-rules.php): the payment amount that needs a second FIN
 * approver and the discounts that need a manager's PIN. Saving needs system.settings.manage and a fresh step-up.
 */
final class ApprovalRulesController
{
    private const BASE = '/shared/settings/approval-rules';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE, 308);
    }

    public function index(ApprovalRuleService $rules): Response
    {
        $list = [];
        foreach (ApprovalRuleService::RULES as $key => $rule) {
            $list[] = ['key' => $key] + array_intersect_key($rule, array_flip(['label', 'short', 'unit', 'help', 'group', 'min', 'max'])) + ['unitNote' => $rule['unitNote'] ?? ''];
        }
        $groups = [];
        foreach (ApprovalRuleService::GROUPS as $key => [$title, , $text]) {
            $groups[] = ['key' => $key, 'title' => $title, 'text' => $text];
        }

        return Inertia::render('shared/settings/approval-rules', ['rules' => $list, 'groups' => $groups, 'values' => $rules->values()]);
    }

    public function save(Request $request, ApprovalRuleService $rules): RedirectResponse
    {
        $in = [];
        foreach (array_keys(ApprovalRuleService::RULES) as $key) {
            $in[$key] = is_string($v = $request->input($key)) ? trim($v) : '';
        }
        try {
            $rules->save($in);
        } catch (RuleViolation $error) {
            return redirect(self::BASE)->with('danger', $error->getMessage());
        }

        return redirect(self::BASE)->with('success', __('Payment and manager approval limits saved.'));
    }
}
