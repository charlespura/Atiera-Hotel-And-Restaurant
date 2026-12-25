<?php

namespace App\Http\Controllers\Shared\Settings;

use App\Models\User;
use App\Shared\Settings\NotificationPreferenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings > Notification preferences (legacy shared/settings/notification-preferences.php): where each person gets
 * their notifications, for everything and per department. Work waiting for the person always shows in the bell.
 */
final class NotificationPreferencesController
{
    private const BASE = '/shared/settings/notification-preferences';

    public function legacy(): RedirectResponse
    {
        return redirect(self::BASE, 308);
    }

    public function index(Request $request, NotificationPreferenceService $preferences): Response|RedirectResponse
    {
        $userId = (string) User::signedIn($request)->user_id;
        if ($request->isMethod('post')) {
            $all = is_array($a = $request->input('all')) ? $a : [];
            $byDepartment = is_array($d = $request->input('dept')) ? $d : [];

            return $preferences->save($userId, $all, $byDepartment)
                ? redirect(self::BASE)->with('success', __('Your notification preferences are saved.'))
                : redirect(self::BASE)->with('warning', __('Your switches for everything are saved. The per-department switches need the 20261206_notification_upgrade.sql migration.'));
        }
        [$discordConnected, $discordUsername] = $preferences->discord($preferences->employeeId($userId));
        $departments = [];
        foreach (NotificationPreferenceService::DEPARTMENTS as $code => $label) {
            // "HR1 · Talent Acquisition" shows as a code chip plus the name; one-word groups show the name only.
            $prefix = $code.' · ';
            $departments[] = str_starts_with($label, $prefix)
                ? ['code' => $code, 'chip' => $code, 'name' => substr($label, strlen($prefix))]
                : ['code' => $code, 'chip' => '', 'name' => $label];
        }

        return Inertia::render('shared/settings/notification-preferences', [
            'prefs' => $preferences->preferences($userId),
            'departments' => $departments,
            'discordConnected' => $discordConnected,
            'discordUsername' => $discordUsername,
            'signInEmail' => $preferences->signInEmail($userId),
        ]);
    }
}
