<?php

namespace App\Http\Controllers\Shared\Rbac;

use App\Shared\Rbac\AuditTrailService;
use App\Support\StepUp;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Audit trail (legacy shared/rbac/audit-trail.php; audit.view): every add, change, delete, approve, reject, sign-in
 * and sign-out, by whom and when. Read-only. ?id= shows one entry; ?export=pdf|xlsx|csv sends the filtered list
 * through the protected export (password, watermark, export register).
 */
final class AuditTrailController
{
    private const BASE = '/shared/rbac/audit-trail';

    private const PER_PAGE = 50;

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, AuditTrailService $audit): Response|RedirectResponse
    {
        $get = static fn (string $key): string => is_string($v = $request->query($key)) ? trim($v) : '';
        $channels = $audit->channels();
        $validDate = static fn (string $value): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false;
        $today = CarbonImmutable::now();
        $from = $validDate($get('from')) ? $get('from') : $today->subDays(29)->format('Y-m-d');
        $to = $validDate($get('to')) ? $get('to') : $today->format('Y-m-d');
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $filters = [
            'q' => mb_substr($get('q'), 0, 100),
            'actor' => $get('actor'),
            'module' => $get('module'),
            'group' => $get('group'),
            'status' => in_array($get('status'), ['success', 'failed'], true) ? $get('status') : '',
            'channel' => array_key_exists($get('channel'), $channels) ? $get('channel') : '',
            'from' => $from,
            'to' => $to,
        ];
        $ready = $audit->ready();
        $base = ['ready' => $ready, 'filters' => $filters, 'channels' => $channels, 'groups' => AuditTrailService::GROUPS];
        if (! $ready) {
            return Inertia::render('shared/rbac/audit-trail', $base + ['entry' => null, 'rows' => [], 'stats' => null, 'users' => [], 'modules' => [], 'page' => 1, 'pages' => 1]);
        }
        [$whereSql, $params] = $audit->where($filters);

        $export = $get('export');
        if (in_array($export, ['csv', 'pdf', 'xlsx'], true)) {
            // The audit trail export asks "confirm it's you"; the Laravel step-up page does that (and tells the
            // legacy session), so the legacy password form never has to post back to this GET-only page.
            if (! StepUp::fresh($request)) {
                return StepUp::redirect('export the audit trail', $request->getRequestUri());
            }
            $this->export($audit, $export, $filters, $whereSql, $params, $channels);
        }

        if ($get('id') !== '') {
            [$entry, $names] = $audit->entry($get('id'));
            if ($entry) {
                return Inertia::render('shared/rbac/audit-trail', $base + [
                    'entry' => $this->row($entry) + ['details' => (object) $entry['details'], 'names' => $names],
                    'rows' => [], 'stats' => null, 'users' => [], 'modules' => [], 'page' => 1, 'pages' => 1,
                ]);
            }
        }

        $stats = $audit->stats($whereSql, $params);
        $pages = max(1, (int) ceil($stats['total'] / self::PER_PAGE));
        $page = min($pages, max(1, (int) $get('page')));

        return Inertia::render('shared/rbac/audit-trail', $base + [
            'entry' => null,
            'rows' => array_map(fn (array $r): array => $this->row($r), $audit->entries($whereSql, $params, self::PER_PAGE, ($page - 1) * self::PER_PAGE)),
            'stats' => $stats,
            'users' => $audit->users(),
            'modules' => $audit->modules(),
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    /** One entry with its labels, for the list and the detail view. */
    private function row(array $r): array
    {
        return [
            'audit_id' => $r['audit_id'], 'created_at' => $r['created_at'], 'actor_user_id' => $r['actor_user_id'], 'target_user_id' => $r['target_user_id'],
            'who' => (string) ($r['actor_name'] ?: ($r['actor_user_id'] ?: 'Unknown')), 'actor_role' => $r['actor_role'], 'actor_type' => $r['actor_type'],
            'action' => $r['action'], 'group' => $r['action_group'], 'group_label' => AuditTrailService::groupLabel($r['action_group']),
            'module_label' => AuditTrailService::moduleLabel($r['module']), 'description' => $r['description'] ?: $r['action'], 'status' => $r['status'],
            'method' => $r['method'], 'page' => $r['page'], 'ip_address' => $r['ip_address'], 'user_agent' => $r['user_agent'],
        ];
    }

    /** Sends the filtered list as a protected PDF, Excel or CSV file (the legacy export library; ends the request). */
    private function export(AuditTrailService $audit, string $format, array $filters, string $whereSql, array $params, array $channels): void
    {
        require_once base_path('legacy/app/System/export.php');
        if (! function_exists('hr_export_begin') || ! function_exists('hr_export_table')) {
            throw new RuntimeException('The protected export is not available.');
        }
        $export = hr_export_begin('audit_trail', $format, 'Audit trail');
        $table = [];
        foreach ($audit->entries($whereSql, $params, $format === 'pdf' ? 2000 : 20000) as $r) {
            $table[] = [
                date('Y-m-d H:i:s', (int) strtotime($r['created_at'])), (string) ($r['actor_name'] ?: ($r['actor_user_id'] ?: 'Unknown')).($r['actor_role'] ? "\n".$r['actor_role'] : ''),
                $channels[$r['actor_type']] ?? $r['actor_type'], AuditTrailService::groupLabel($r['action_group']), AuditTrailService::moduleLabel($r['module']),
                (string) $r['description'], $r['status'] === 'failed' ? 'Failed' : 'Success', (string) $r['ip_address'],
            ];
        }
        $labels = ['q' => 'Search', 'actor' => 'User', 'module' => 'Module', 'group' => 'Action type', 'status' => 'Result', 'channel' => 'Channel', 'from' => 'From', 'to' => 'To'];
        $users = $filters['actor'] !== '' ? $audit->users() : [];
        $shown = [];
        foreach (array_filter($filters) as $name => $value) {
            $shown[$labels[$name]] = match ($name) {
                'actor' => $users[$value] ?? $value,
                'module' => AuditTrailService::moduleLabel($value),
                default => $value,
            };
        }
        hr_export_table($export, 'Audit trail', ['Date and time', 'User', 'Channel', 'Action type', 'Module', 'What happened', 'Result', 'IP address'], $table, [
            'filters' => $shown,
            'subtitle' => date('M j, Y', (int) strtotime($filters['from'])).' to '.date('M j, Y', (int) strtotime($filters['to'])),
        ]);
    }
}
