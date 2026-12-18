<?php

namespace App\Http\Controllers\Hr1\Onboarding;

use App\Exceptions\RuleViolation;
use App\Hr1\Onboarding\TemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class TemplatesController
{
    public function __construct(private TemplateService $templates) {}

    public function legacy(Request $request): RedirectResponse
    {
        return to_route('hr1.onboarding.templates.index', $request->query());
    }

    public function index(Request $request): Response|RedirectResponse
    {
        $editId = $request->string('edit')->trim()->toString();
        $editing = $editId !== '' ? $this->templates->find($editId) : null;
        if ($editId !== '' && ! $editing) {
            return redirect('/hr1/onboarding/templates')->with('warning', __('Template not found.'));
        }

        return Inertia::render('hr1/onboarding/templates', [
            'templates' => $this->templates->all(),
            'departments' => $this->templates->departments(),
            'areas' => TemplateService::AREAS,
            'editing' => $editing,
            'creating' => $request->boolean('new'),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'template_id' => ['nullable', 'string', 'max:36'],
            'title' => ['required', 'string', 'max:200'],
            'owner_area' => ['required', 'string', 'max:30'],
            'days_after_hire' => ['nullable', 'integer', 'min:0', 'max:32767'],
            'department_id' => ['nullable', 'string', 'max:36'],
            'action_url' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:-32768', 'max:32767'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        try {
            $this->templates->save((string) ($input['template_id'] ?? ''), $input + [
                'is_active' => $request->boolean('is_active'),
            ]);

            return redirect('/hr1/onboarding/templates')->with('success', __('Template saved. New hires get this task from now on.'));
        } catch (RuleViolation $exception) {
            return back()->with('danger', $exception->getMessage());
        }
    }

    public function delete(Request $request): RedirectResponse
    {
        $input = $request->validate(['template_id' => ['required', 'string', 'max:36']]);
        $this->templates->delete($input['template_id']);

        return redirect('/hr1/onboarding/templates')->with('info', __('Template deleted. Existing tasks are kept.'));
    }
}
