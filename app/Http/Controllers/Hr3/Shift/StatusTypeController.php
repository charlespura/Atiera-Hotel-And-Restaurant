<?php

namespace App\Http\Controllers\Hr3\Shift;

use App\Hr3\Shift\RequestStatusService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class StatusTypeController
{
    private const BASE = '/hr3/shift/status-type';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, RequestStatusService $service, Access $access): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $scope = $access->scope($user, 'schedule.manage');
        abort_unless(in_array($scope, ['department', 'all'], true), 403, 'You do not manage schedules.');

        if ($request->isMethod('post')) {
            $validated = $request->validate([
                'action' => ['required', 'in:save,delete'],
                'status_id' => ['nullable', 'string', 'max:36'],
                'status_name' => ['required_if:action,save', 'nullable', 'string', 'max:32'],
                'description' => ['nullable', 'string', 'max:255'],
                'is_active' => ['nullable', 'boolean'],
            ]);
            $statusId = (string) ($validated['status_id'] ?? '');
            if ($validated['action'] === 'save') {
                $result = $service->save(
                    $statusId,
                    (string) ($validated['status_name'] ?? ''),
                    (string) ($validated['description'] ?? ''),
                    $request->boolean('is_active'),
                );

                return redirect($result['ok'] ? self::BASE : $this->editUrl($statusId))
                    ->with($result['ok'] ? 'success' : 'danger', $result['message']);
            }

            $result = $service->delete($statusId);

            return redirect(self::BASE)->with($result['ok'] ? 'success' : 'danger', $result['message']);
        }

        $edit = $request->string('edit')->trim()->toString();
        $editing = $edit === 'new'
            ? ['status_id' => '', 'status_name' => '', 'description' => '', 'is_active' => 1]
            : ($edit !== '' ? $service->find($edit) : null);

        return Inertia::render('hr3/shift/status-type', [
            'csrfToken' => $request->session()->token(),
            'editing' => $editing,
            'editingSystem' => $editing !== null && RequestStatusService::isSystem($editing),
            'statuses' => $service->all(),
        ]);
    }

    private function editUrl(string $statusId): string
    {
        return self::BASE.'?edit='.rawurlencode($statusId !== '' ? $statusId : 'new');
    }
}
