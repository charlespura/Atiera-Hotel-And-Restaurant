<?php

namespace App\Http\Controllers\Shared\User;

use App\Exceptions\RuleViolation;
use App\Hr3\TimeCheck\Hr3Files;
use App\Http\Requests\Shared\User\ManageUserRequest;
use App\Models\User;
use App\Shared\Navigation\PageAccess;
use App\Shared\User\PrivacyConsents;
use App\Shared\User\ProfileService;
use App\Shared\User\UserAccounts;
use App\Shared\User\UserAccountService;
use App\Support\Access;
use App\Support\StepUp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function index(Request $request, UserAccountService $service, UserAccounts $accounts, Access $access, PageAccess $pages, PrivacyConsents $consents): Response
    {
        $me = User::signedIn($request);
        abort_unless($pages->adminMenuScope($me) !== 'own', 403);
        $canManage = $access->scope($me, 'user.manage') === 'all';
        $superAdmin = $accounts->isSuperAdmin($me);
        $myId = (string) $me->user_id;

        $faceAnswers = $consents->faceAnswers();
        $rows = array_map(function (array $row) use ($canManage, $superAdmin, $myId, $faceAnswers): array {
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
                'face' => $faceAnswers[$id] ?? null,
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
    public function act(ManageUserRequest $request, UserAccountService $service, UserAccounts $accounts): RedirectResponse
    {
        $me = User::signedIn($request);
        $action = $request->validated('action');
        $targetId = $request->validated('user_id');
        $name = $service->username($targetId);
        if ($name === '') {
            return redirect(self::BASE)->with('danger', __('That account no longer exists.'));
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
                        ? redirect(self::BASE)->with('success', __('A new invite was emailed to :value1.', ['value1' => $name]))
                        : redirect(self::BASE)->with('warning', __('The email could not be sent from this computer. Give :value1 this link (valid :value2 hours): :value3', ['value1' => $name, 'value2' => UserAccounts::INVITE_HOURS, 'value3' => $url]));
                case 'otp':
                    $password = $accounts->issueOneTimePassword($targetId);

                    return redirect(self::BASE)->with('one_time_password', ['username' => $name, 'password' => $password, 'hours' => UserAccounts::OTP_HOURS]);
                case 'disable':
                case 'enable':
                    $accounts->setActive($targetId, $action === 'enable');

                    return redirect(self::BASE)->with('success', ($action === 'enable' ? 'Turned on ' : 'Turned off ').$name.'.'.($action === 'disable' ? ' They were signed out everywhere.' : ''));
                case 'delete':
                    $service->delete($targetId);

                    return redirect(self::BASE)->with('success', __('Deleted the account :value1.', ['value1' => $name]));
                default:
                    return $this->update($request, $service, $targetId, $name);
            }
        } catch (RuleViolation $error) {
            return redirect(self::BASE)->with('danger', $error->getMessage());
        } catch (Throwable $error) {
            Log::error('User accounts action failed: '.$error->getMessage());

            return redirect(self::BASE)->with('danger', (($action === 'delete' ? __(':value1 could not be deleted: other records still point to this account. Turn it off instead.', ['value1' => $name]) : __('Something went wrong. Please try again.'))));
        }
    }

    private function update(ManageUserRequest $request, UserAccountService $service, string $targetId, string $name): RedirectResponse
    {
        $keys = ['first_name', 'last_name', 'phone', 'address', 'timezone', 'locale'];
        $fields = $request->safe()->only($keys) + array_fill_keys($keys, null);
        $photo = $request->validated('reference_image');
        try {
            $service->update($targetId, $fields, $photo);
        } catch (RuleViolation $error) {
            return back()->withErrors([($photo ? 'reference_image' : 'edit') => $error->getMessage()])->withInput();
        }

        return redirect(self::BASE)->with('success', __('Saved :value1\'s details.', ['value1' => $name]));
    }
}
