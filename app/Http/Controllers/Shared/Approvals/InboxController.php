<?php

namespace App\Http\Controllers\Shared\Approvals;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Shared\Approvals\ApprovalInbox;
use App\Shared\Approvals\BackupApprovers;
use App\Support\Access;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My approvals (legacy shared/approvals/inbox.php): everything waiting for the signed-in person's decision, grouped by
 * department, with links to the pages that decide them; the person's backup approver; and, for approval.delegate.manage,
 * everyone's backups.
 */
final class InboxController
{
    private const BASE = '/shared/approvals/inbox';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ApprovalInbox $inbox, BackupApprovers $backups, Access $access): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        $me = (string) $user->user_id;
        $canManage = $access->can($user, 'approval.delegate.manage');
        $isApprover = (bool) $backups->permissionsOf($me);

        if ($request->isMethod('post')) {
            $text = static fn (string $key, string $default = ''): string => is_string($v = $request->input($key, $default)) ? trim($v) : '';
            $date = static fn (string $key): ?string => ($d = DateTimeImmutable::createFromFormat('!Y-m-d', $text($key))) && $d->format('Y-m-d') === $text($key) ? $text($key) : null;
            $approver = $text('approver_user_id', $me) ?: $me;
            abort_if($approver !== $me && ! $canManage, 403);
            $back = redirect(self::BASE);
            if ($text('action') === 'set_backup') {
                $backup = $text('backup_user_id');
                try {
                    $names = $backups->set($approver, $backup, $date('starts_on'), $date('ends_on'), $me);
                    $back->with('success', __(':value1 is now the backup approver for :value2.', ['value1' => $names[$backup] ?? 'The backup', 'value2' => $approver === $me ? 'you' : ($names[$approver] ?? 'this approver')]));
                } catch (RuleViolation $error) {
                    $back->with('danger', $error->getMessage());
                }
            }
            if ($text('action') === 'remove_backup' && $backups->remove($approver)) {
                $back->with('info', __('Backup approver removed.'));
            }

            return $back;
        }

        $groups = $inbox->forMe($user);
        $oldest = 0;
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                $oldest = max($oldest, ApprovalInbox::age($item['since'] ?? null));
            }
        }

        return Inertia::render('shared/approvals/inbox', [
            'groups' => array_values(array_map(static fn (array $g): array => $g + ['items' => array_map(
                static fn (array $i): array => ['who' => $i['who'] ?? null, 'what' => $i['what'] ?? '', 'amount' => $i['amount'] ?? null, 'age' => ApprovalInbox::age($i['since'] ?? null)],
                $g['items'])], $groups)),
            'total' => array_sum(array_column($groups, 'count')),
            'oldest' => $oldest,
            'escalate' => $inbox->escalationDays(),
            'covering' => $access->for($user)['covering'],
            'isApprover' => $isApprover,
            'mine' => $backups->backupOf($me),
            'coversMe' => $backups->coveredBy($me),
            'choices' => $isApprover ? $backups->choices($me) : [],
            'canManage' => $canManage,
            'delegations' => $canManage ? $backups->all() : [],
            'approvers' => $canManage ? $backups->approvers() : [],
            'staff' => $canManage ? $backups->activeStaff() : [],
        ]);
    }
}
