<?php

namespace App\Http\Controllers\Shared\Announcements;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Shared\Announcements\AnnouncementService;
use App\Support\Access;
use App\Support\Lookups;
use App\Support\Me;
use App\Support\PrivateFile;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Announcements and policies (legacy shared/announcements/board.php). Everyone signed in reads what is addressed to
 * them and clicks "I have read this" where asked; announcement.manage posts (HR to anyone, managers to their own
 * department), archives, and sees who has acknowledged. ?file= opens the PDF attachment, ?report= the acknowledgments.
 */
final class BoardController
{
    private const BASE = '/shared/announcements/board';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, AnnouncementService $service, Access $access): Response|RedirectResponse|BinaryFileResponse
    {
        $user = User::signedIn($request);
        $me = Me::of($user);
        $manageScope = $access->scope($user, 'announcement.manage');
        $announcements = $service->for((string) ($me['department_id'] ?? ''), $manageScope);
        $text = static fn (string $key): string => is_string($v = $request->input($key)) ? trim($v) : '';

        if ($request->isMethod('post')) {
            $back = redirect(self::BASE);
            $action = $text('action');
            if ($action === 'post') {
                abort_unless($manageScope !== null, 403);
                $expires = DateTimeImmutable::createFromFormat('!Y-m-d', $text('expires_on'));
                $file = $request->file('attachment');
                try {
                    $sent = $announcements->post([
                        'title' => $text('title'), 'body' => is_string($b = $request->input('body')) ? $b : '', 'category' => $text('category'),
                        'department_id' => $text('department_id'), 'requires_ack' => $text('requires_ack') === '1',
                        'expires_on' => $expires && $expires->format('Y-m-d') === $text('expires_on') ? $text('expires_on') : null,
                    ], is_array($file) ? null : $file, $me);
                } catch (RuleViolation $error) {
                    return $back->with('danger', $error->getMessage());
                }

                return $back->with('success', __('Posted. :value1 people were notified.', ['value1' => $sent]));
            }
            if ($action === 'ack') {
                return $announcements->acknowledge($text('announcement_id'), $me['employee_id'] ?? null)
                    ? $back->with('success', __('Thank you. Your acknowledgment was recorded.'))
                    : $back->with('warning', __('This announcement is not addressed to you.'));
            }
            if ($action === 'archive') {
                $a = $announcements->find($text('announcement_id'));
                abort_unless($a && $announcements->manageable($a), 403);
                $announcements->archive($a);

                return $back->with('info', __('Archived. It no longer shows to employees.'));
            }

            return $back;
        }

        // Attachment (audience or managers only).
        if (($fileId = $request->query('file')) !== null) {
            $a = $announcements->find(is_string($fileId) ? $fileId : '');
            abort_unless($a && $a['attachment_path'] && $announcements->visible($a), 403, 'Attachment not available.');

            return PrivateFile::send($a['attachment_path'], (string) preg_replace('/\s+/', '-', $a['title']));
        }

        // Acknowledgment report for one announcement.
        $report = null;
        if (($reportId = $request->query('report')) !== null) {
            $a = $announcements->find(is_string($reportId) ? $reportId : '');
            abort_unless($a && $announcements->manageable($a), 403);
            $acks = $announcements->acknowledgments($a);
            $report = [
                'title' => $a['title'],
                'forEveryone' => $a['department_id'] === null,
                'people' => array_map(static fn (array $p): array => [
                    'employee_id' => $p['employee_id'], 'name' => $p['name'], 'department_name' => $p['department_name'],
                    'acknowledged_at' => $acks[$p['employee_id']] ?? null,
                ], $announcements->audience($a['department_id'])),
            ];
        }

        // Counts as numbers; the stored file path stays on the server (has_attachment says whether there is one).
        $rows = static fn (array $rows): array => array_map(static function (array $r): array {
            foreach (['requires_ack', 'acks', 'audience'] as $k) {
                if (array_key_exists($k, $r)) {
                    $r[$k] = (int) $r[$k];
                }
            }
            $r['has_attachment'] = (bool) $r['attachment_path'];
            unset($r['attachment_path']);

            return $r;
        }, $rows);

        return Inertia::render('shared/announcements/board', [
            'report' => $report,
            'feed' => $report ? [] : $rows($announcements->feed($me['employee_id'] ?? null, now()->format('Y-m-d'))),
            'manageScope' => $manageScope,
            'managed' => $report ? [] : $rows($announcements->managed()),
            'departments' => $report ? [] : $announcements->departments(),
            'categories' => $manageScope ? Lookups::types('announcement_category') : [],
            'today' => now()->format('Y-m-d'),
        ]);
    }
}
