<?php

namespace App\Http\Controllers\Shared\User;

use App\Hr3\TimeCheck\Hr3Files;
use App\Exceptions\RuleViolation;
use App\Shared\Navigation\PageAccess;
use App\Shared\User\ProfileService;
use App\Shared\User\UserAccounts;
use App\Shared\User\UserAccountService;
use App\Support\Access;
use App\Support\StepUp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * User accounts (legacy shared/user/user-profile.php; admins and managers open it, the legacy page-access rule): every
 * account with its status. Company-wide user.manage edits the profile and face photo, resends invites, gives one-time
 * passwords, turns accounts off / on and deletes them (UserAccountService::blockReason() on every action); department
 * managers only view.
 */
final class UserProfileController
{
    private const BASE = '/shared/user/user-profile';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, UserAccountService $service, UserAccounts $accounts, Access $access, PageAccess $pages): Response
    {
        $me = $request->user();
        abort_unless($pages->adminMenuScope($me) !== 'own', 403);
        $canManage = $access->scope($me, 'user.manage') === 'all';
        $superAdmin = $accounts->isSuperAdmin($me);
        $myId = (string) $me->user_id;

        $rows = array_map(function (array $row) use ($canManage, $superAdmin, $myId): array {
            $id = (string) $row['user_id'];
            [$label, $tone, $detail] = UserAccountService::status($row);
            $block = static fn (string $action): ?string => UserAccountService::blockReason($action, $id, $row['roles'], $myId, $superAdmin);

            return [
                'user_id' => $id,
                'username' => (string) $row['username'],
                'email' => (string) ($row['email'] ?? ''),
                'first_name' => (string) ($row['first_name'] ?? ''),
                'last_name' => (string) ($row['last_name'] ?? ''),
                'phone' => (string) ($row['phone'] ?? ''),
                'address' => (string) ($row['address'] ?? ''),
                'timezone' => (string) ($row['timezone'] ?? ''),
                'locale' => (string) ($row['locale'] ?? ''),
                'roles' => implode(', ', $row['roles']),
                'photo' => Hr3Files::abs((string) ($row['reference_image'] ?? ''), 'faces') !== null ? '/include/hr3-file.php?kind=face&id='.rawurlencode($id) : null,
                'status' => $label,
                'tone' => $tone,
                'status_detail' => $detail,
                'active' => (int) ($row['is_active'] ?? 1) === 1,
                'can' => $canManage ? [
                    'edit' => $block('edit') === null,
                    'invite' => $id !== $myId && (int) ($row['is_active'] ?? 1) === 1 && ($row['email'] ?? '') !== '' && empty($row['last_login']) && $block('invite') === null,
                    'otp' => $id !== $myId && $block('otp') === null,
                    'toggle' => $id !== $myId && $block('disable') === null,
                    'delete' => $block('delete') === null,
                ] : null,
                'blocked' => $canManage ? $block('edit') : null,
            ];
        }, $service->all());

        return Inertia::render('shared/user/user-profile', [
            'rows' => $rows,
            'totals' => $service->totals(),
            'canManage' => $canManage,
            'canInvite' => $accounts->creatorScope($me) !== null,
            'locales' => ProfileService::LOCALES,
            'timezones' => ProfileService::timezones(),
            'inviteHours' => UserAccounts::INVITE_HOURS,
            'otpHours' => UserAccounts::OTP_HOURS,
            'oneTime' => $request->session()->get('one_time_password'),
        ]);
    }

    /** One account action: invite, otp, disable, enable, update or delete. */
    public function act(Request $request, UserAccountService $service, UserAccounts $accounts, Access $access): RedirectResponse
    {
        $me = $request->user();
        abort_unless($access->scope($me, 'user.manage') === 'all', 403, 'You do not have permission to change user accounts.');
        $action = is_string($a = $request->input('action')) ? $a : '';
        $targetId = is_string($t = $request->input('user_id')) ? $t : '';
        if (! in_array($action, ['invite', 'otp', 'disable', 'enable', 'update', 'delete'], true)) {
            return redirect(self::BASE)->with('danger', 'Unknown account action.');
        }
        $name = $service->username($targetId);
        if ($name === '') {
            return redirect(self::BASE)->with('danger', 'That account no longer exists.');
        }
        if ($blocked = $service->manageBlockReason($me, $action === 'update' ? 'edit' : $action, $targetId)) {
            return redirect(self::BASE)->with('danger', $blocked);
        }
        $purpose = ['otp' => 'give a one-time password', 'disable' => 'turn off an account', 'enable' => 'turn on an account', 'delete' => 'delete a user account'][$action] ?? null;
        if ($purpose !== null && ! StepUp::fresh($request)) {
            return StepUp::redirect($purpose, self::BASE);
        }

        try {
            switch ($action) {
                case 'invite':
                    [$url, $emailed] = $accounts->sendInvite($targetId);

                    return $emailed
                        ? redirect(self::BASE)->with('success', "A new invite was emailed to $name.")
                        : redirect(self::BASE)->with('warning', "The email could not be sent from this computer. Give $name this link (valid ".UserAccounts::INVITE_HOURS.' hours): '.$url);
                case 'otp':
                    $password = $accounts->issueOneTimePassword($targetId);

                    return redirect(self::BASE)->with('one_time_password', ['username' => $name, 'password' => $password, 'hours' => UserAccounts::OTP_HOURS]);
                case 'disable':
                case 'enable':
                    $accounts->setActive($targetId, $action === 'enable');

                    return redirect(self::BASE)->with('success', ($action === 'enable' ? 'Turned on ' : 'Turned off ').$name.'.'.($action === 'disable' ? ' They were signed out everywhere.' : ''));
                case 'delete':
                    $service->delete($targetId);

                    return redirect(self::BASE)->with('success', "Deleted the account $name.");
                default:
                    return $this->update($request, $service, $targetId, $name);
            }
        } catch (RuleViolation $error) {
            return redirect(self::BASE)->with('danger', $error->getMessage());
        } catch (Throwable $error) {
            Log::error('User accounts action failed: '.$error->getMessage());

            return redirect(self::BASE)->with('danger', $action === 'delete'
                ? "$name could not be deleted: other records still point to this account. Turn it off instead."
                : 'Something went wrong. Please try again.');
        }
    }

    private function update(Request $request, UserAccountService $service, string $targetId, string $name): RedirectResponse
    {
        $text = static fn (string $key, int $max): ?string => is_string($v = $request->input($key)) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : null;
        $fields = [
            'first_name' => $text('first_name', 100), 'last_name' => $text('last_name', 100), 'phone' => $text('phone', 11),
            'address' => $text('address', 500), 'timezone' => $text('timezone', 64), 'locale' => $text('locale', 10),
        ];
        $error = match (true) {
            $fields['phone'] !== null && ! preg_match('/^\d{11}$/', $fields['phone']) => 'Enter an 11-digit phone number, such as 09171234567.',
            $fields['timezone'] !== null && ! in_array($fields['timezone'], ProfileService::timezones(), true) => 'Choose a timezone from the list.',
            default => null,
        };
        if ($error !== null) {
            return back()->withErrors(['edit' => $error])->withInput();
        }
        $photo = $request->file('reference_image');
        try {
            $service->update($targetId, $fields, $photo instanceof UploadedFile ? $photo : null);
        } catch (RuleViolation $error) {
            return back()->withErrors(['edit' => $error->getMessage()])->withInput();
        }

        return redirect(self::BASE)->with('success', "Saved $name's details.");
    }
}
