<?php

namespace App\Http\Controllers\Hr3\Shift;

use App\Exceptions\RuleViolation;
use App\Hr3\Shift\HolidayService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class HolidayController
{
    private const BASE = '/hr3/shift/holiday';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, HolidayService $service, Access $access): Response|RedirectResponse
    {
        $scope = $access->scope(User::signedIn($request), 'schedule.manage');
        abort_unless(in_array($scope, ['department', 'all'], true), 403);
        $canEdit = $scope === 'all';
        if ($request->isMethod('post')) {
            abort_unless($canEdit, 403, 'Only HR can change holidays.');

            return $this->mutate($request, $service);
        }

        $year = $request->integer('year', (int) now()->year);
        $year = $year >= 2000 && $year <= 2100 ? $year : (int) now()->year;
        $month = $request->integer('month');
        $tab = $request->input('tab') === 'types' ? 'types' : 'holidays';
        $edit = $request->string('edit')->trim()->toString();
        $editing = $canEdit && $edit !== ''
            ? ($edit === 'new' ? [] : ($tab === 'types' ? $service->findType($edit) : $service->findHoliday($edit))) : null;

        return Inertia::render('hr3/shift/holiday', [
            'year' => $year, 'thisYear' => (int) now()->year, 'month' => $month, 'tab' => $tab,
            'types' => $service->types(), 'holidays' => $service->holidays($year, $month),
            'stats' => $service->stats(), 'next' => $service->next(),
            'canEdit' => $canEdit, 'editing' => $editing, 'payRules' => HolidayService::PAY_RULES,
        ]);
    }

    private function mutate(Request $request, HolidayService $service): RedirectResponse
    {
        $request->validate([
            'action' => ['required', 'in:copy_recurring,save_holiday,delete_holiday,save_type,delete_type'],
            'holiday_id' => ['nullable', 'string', 'max:36'], 'type_id' => ['nullable', 'string', 'max:36'],
        ]);
        $action = $request->string('action')->toString();
        $userId = (string) User::signedIn($request)->user_id;
        $destination = self::BASE;
        $failure = $destination;
        try {
            if ($action === 'copy_recurring') {
                $request->validate(['year' => ['required', 'integer', 'between:2000,2100']]);
                $year = $request->integer('year');
                $copied = $service->copyRecurring($year, $userId);

                return redirect(self::BASE.'?year='.($year + 1))->with('success', __(':value1 holiday(s) copied to :value2. Add the holidays that move every year (Holy Week, the Eids, Chinese New Year, National Heroes Day) from the proclamation.', ['value1' => $copied, 'value2' => $year + 1]));
            }
            if ($action === 'save_holiday') {
                $request->validate([
                    'holiday_type_id' => ['nullable', 'string', 'max:36'], 'holiday_name' => ['nullable', 'string'],
                    'holiday_date' => ['nullable', 'date_format:Y-m-d'], 'description' => ['nullable', 'string'],
                    'is_recurring_yearly' => ['nullable', 'in:0,1'], 'status' => ['nullable', 'string'],
                ]);
                $id = $request->string('holiday_id')->trim()->toString();
                $before = $id !== '' ? $service->findHoliday($id) : null;
                $failure .= '?edit='.($before ? $id : 'new');
                $row = [
                    'holiday_type_id' => $request->string('holiday_type_id')->trim()->toString(),
                    'holiday_name' => mb_substr($request->string('holiday_name')->trim()->toString(), 0, 200),
                    'holiday_date' => $request->string('holiday_date')->toString(),
                    'description' => mb_substr($request->string('description')->trim()->toString(), 0, 1000),
                    'is_recurring_yearly' => $request->boolean('is_recurring_yearly') ? 1 : 0,
                    'status' => $request->input('status') === 'Inactive' ? 'Inactive' : 'Active',
                ];
                $message = $service->saveHoliday($before, $row, $userId);
                $destination .= '?year='.substr($row['holiday_date'], 0, 4);
            } elseif ($action === 'delete_holiday') {
                $holiday = $service->findHoliday($request->string('holiday_id')->toString());
                if (! $holiday) {
                    return redirect($destination);
                }
                $service->deleteHoliday($holiday);
                $destination .= '?year='.substr($holiday['holiday_date'], 0, 4);
                $message = 'Holiday deleted.';
            } else {
                $destination .= '?tab=types';
                $failure = $destination;
                $type = $service->findType($request->string('type_id')->trim()->toString());
                if ($action === 'delete_type') {
                    $service->deleteType($type);
                    $message = 'Holiday type deleted.';
                } else {
                    $request->validate([
                        'type_name' => ['nullable', 'string'], 'description' => ['nullable', 'string'],
                        'color_code' => ['nullable', 'string'], 'is_paid' => ['nullable', 'in:0,1'], 'pay_rule' => ['nullable', 'string'],
                    ]);
                    $failure .= '&edit='.($type ? $type['holiday_type_id'] : 'new');
                    $color = $request->string('color_code')->toString();
                    $rule = $request->string('pay_rule')->toString();
                    $message = $service->saveType($type, [
                        'type_name' => mb_substr($request->string('type_name')->trim()->toString(), 0, 100),
                        'description' => mb_substr($request->string('description')->trim()->toString(), 0, 1000),
                        'color_code' => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#3b82f6',
                        'is_paid' => $request->boolean('is_paid') ? 1 : 0,
                        'pay_rule' => isset(HolidayService::PAY_RULES[$rule]) ? $rule : 'none',
                    ]);
                }
            }

            return redirect($destination)->with('success', $message);
        } catch (RuleViolation $exception) {
            return redirect($failure)->withInput()->with('danger', $exception->getMessage());
        }
    }
}
