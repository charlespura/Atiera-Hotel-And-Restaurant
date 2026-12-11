<?php

namespace App\Http\Controllers\Hr3\Shift;

use App\Hr3\Shift\ScheduleExportService;
use App\Models\User;
use Illuminate\Http\Request;

final class ScheduleExportController
{
    public function __invoke(Request $request, ScheduleExportService $service): void
    {
        /** @var User $user */
        $user = $request->user();
        $legacy = $request->attributes->get('atiera.legacy_session');
        abort_unless(is_array($legacy) && $legacy['user_id'] === $user->user_id, 403, 'Sign in again before exporting this report.');

        $validated = $request->validate([
            'filter_date' => ['nullable', 'date_format:Y-m-d'],
            'filter_emp' => ['nullable', 'string', 'max:80'],
            'filter_shift' => ['nullable', 'string', 'max:80'],
            'filter_status' => ['nullable', 'string', 'max:40'],
            'filter_notes' => ['nullable', 'string', 'max:160'],
        ]);
        $filters = [
            'date' => (string) ($validated['filter_date'] ?? ''),
            'employee' => trim((string) ($validated['filter_emp'] ?? '')),
            'shift' => trim((string) ($validated['filter_shift'] ?? '')),
            'status' => trim((string) ($validated['filter_status'] ?? '')),
            'notes' => trim((string) ($validated['filter_notes'] ?? '')),
        ];

        $service->sendPdf($service->rows($user, $filters), $filters);
    }
}
