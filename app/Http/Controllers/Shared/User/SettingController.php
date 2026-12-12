<?php

namespace App\Http\Controllers\Shared\User;

use App\Hr3\Shift\DiscordLinkService;
use App\Shared\User\AccountSettingsService;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My settings (legacy shared/user/setting.php; anyone signed in): a link to Sign-in & security with the two-factor
 * status, the ATIERAbot answers this person shared for review (delete them all), and Discord (connect, disconnect).
 */
final class SettingController
{
    private const BASE = '/shared/user/setting';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, AccountSettingsService $settings, Access $access): Response|RedirectResponse
    {
        $userId = (string) $request->user()->user_id;
        $employeeId = (string) ($access->for($request->user())['employee_id'] ?? '');
        $reviewReady = $settings->reviewReady();

        if ($request->isMethod('post')) {
            $action = $request->input('action');
            if ($action === 'disconnect_discord') {
                abort_if($employeeId === '', 403, 'Your account is not linked to an employee record.');
                $settings->disconnectDiscord($employeeId);

                return redirect(self::BASE)->with('success', 'Discord account disconnected successfully.');
            }
            if ($action === 'delete_chatbot_shared' && $reviewReady) {
                $deleted = $settings->deleteSharedAnswers($userId);

                return redirect(self::BASE)->with('success', $deleted === 1 ? 'Deleted the answer you shared.' : "Deleted the $deleted answers you shared.");
            }

            return redirect(self::BASE);
        }

        $discord = $settings->discordAccount($employeeId);

        return Inertia::render('shared/user/setting', [
            'twoFactor' => $settings->twoFactorEnabled($userId),
            'reviewReady' => $reviewReady,
            'retentionDays' => AccountSettingsService::REVIEW_RETENTION_DAYS,
            'shared' => $reviewReady ? array_map(static fn (array $r): array => [
                'review_id' => $r['review_id'],
                'question' => mb_strlen((string) $r['question']) > 120 ? mb_substr((string) $r['question'], 0, 119).'…' : (string) $r['question'],
                'status' => $r['status'],
                'created_at' => $r['created_at'],
                'expires_at' => $r['expires_at'],
            ], $settings->sharedAnswers($userId)) : [],
            'hasEmployee' => $employeeId !== '',
            'discord' => ! empty($discord['discord_id']) ? ['username' => (string) ($discord['username'] ?? '')] : null,
        ]);
    }

    /** "Connect with Discord": back to this page afterwards (the callback 308s the .php address here). */
    public function discordConnect(Request $request, Access $access, DiscordLinkService $discord): RedirectResponse
    {
        abort_if((string) ($access->for($request->user())['employee_id'] ?? '') === '', 403, 'Your account is not linked to an employee record.');
        $legacy = $request->attributes->get('atiera.legacy_session');
        abort_unless(is_array($legacy), 403, 'Sign in again before connecting Discord.');

        return redirect()->away($discord->start($legacy, '/shared/user/setting.php'));
    }
}
