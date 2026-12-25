<?php

namespace App\Http\Controllers\Hr3\Shift;

use App\Exceptions\RuleViolation;
use App\Hr3\Shift\ShiftService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AddShiftController
{
    public function legacy(Request $request): RedirectResponse
    {
        return redirect('/hr3/shift/add-shift'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ShiftService $service, Access $access): Response|RedirectResponse
    {
        $scope = $access->scope(User::signedIn($request), 'schedule.manage');
        abort_unless(in_array($scope, ['department', 'all'], true), 403);
        $canEdit = $scope === 'all';
        $base = '/hr3/shift/add-shift';

        if ($request->isMethod('post')) {
            abort_unless($canEdit, 403, 'Only HR can change shifts.');
            $request->validate([
                'action' => ['required', 'in:save,toggle_active,delete'],
                'shift_id' => ['nullable', 'string', 'max:36'],
            ]);
            $action = $request->string('action')->toString();
            $id = $request->string('shift_id')->trim()->toString();
            $current = $service->find($id);
            try {
                if ($action === 'save') {
                    $request->validate([
                        'shift_code' => ['nullable', 'string'], 'name' => ['nullable', 'string'],
                        'start_time' => ['nullable', 'string'], 'end_time' => ['nullable', 'string'],
                        'break_minutes' => ['nullable', 'integer'], 'is_overnight' => ['nullable', 'in:0,1'],
                    ]);
                    $message = $service->save($current, [
                        'shift_code' => mb_substr($request->string('shift_code')->trim()->toString(), 0, 32),
                        'name' => mb_substr($request->string('name')->trim()->toString(), 0, 64),
                        'start_time' => $request->string('start_time')->trim()->toString(),
                        'end_time' => $request->string('end_time')->trim()->toString(),
                        'break_minutes' => max(0, $request->integer('break_minutes')),
                        'is_overnight' => $request->boolean('is_overnight') ? 1 : 0,
                    ]);
                } elseif (! $current) {
                    return redirect($base)->with('danger', __('Shift not found.'));
                } elseif ($action === 'toggle_active') {
                    $message = 'Shift switched '.($service->toggleActive($current) ? 'on' : 'off').'.';
                } else {
                    $service->delete($current);
                    $message = 'Shift deleted.';
                }

                return redirect($base)->with('success', $message);
            } catch (RuleViolation $exception) {
                return redirect($base.($action === 'save' ? '?edit='.($current ? $id : 'new') : ''))
                    ->withInput()->with($exception->getCode() === 1 ? 'warning' : 'danger', $exception->getMessage());
            }
        }

        $shifts = $service->all();
        $edit = $request->string('edit')->trim()->toString();
        $editing = $canEdit && $edit !== ''
            ? ($edit === 'new' ? [] : (array_values(array_filter($shifts, fn ($shift) => $shift['shift_id'] === $edit))[0] ?? null))
            : null;

        return Inertia::render('hr3/shift/add-shift', [
            'shifts' => $shifts, 'canEdit' => $canEdit, 'editing' => $editing,
        ]);
    }
}
