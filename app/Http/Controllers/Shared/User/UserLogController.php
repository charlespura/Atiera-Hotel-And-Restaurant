<?php

namespace App\Http\Controllers\Shared\User;

use App\Models\User;
use App\Shared\Navigation\PageAccess;
use App\Shared\User\UserLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * User log (legacy shared/user/user-log.php; admins and managers open it, the legacy page-access rule): sign-ins over
 * the last 30 days and every sign-in, newest first. Read-only.
 */
final class UserLogController
{
    private const BASE = '/shared/user/user-log';

    private const PER_PAGE = 50;

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, UserLogService $log, PageAccess $pages): Response
    {
        abort_unless($pages->adminMenuScope(User::signedIn($request)) !== 'own', 403);
        $get = static fn (string $key): string => is_string($v = $request->query($key)) ? trim($v) : '';
        $filters = [
            'q' => mb_substr($get('q'), 0, 100),
            'status' => isset(UserLogService::STATUSES[$get('status')]) ? $get('status') : '',
            'sort' => isset(UserLogService::SORTS[$get('sort')]) ? $get('sort') : 'login',
            'dir' => $get('dir') === 'asc' ? 'asc' : 'desc',
        ];
        $page = max(1, (int) $get('page'));
        $result = $log->page($filters['q'], $filters['status'], $filters['sort'], $filters['dir'], self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        $pagesCount = max(1, (int) ceil($result['total'] / self::PER_PAGE));
        if ($page > $pagesCount) {
            $page = $pagesCount;
            $result = $log->page($filters['q'], $filters['status'], $filters['sort'], $filters['dir'], self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        }

        return Inertia::render('shared/user/user-log', [
            'activity' => $log->activity(),
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'pages' => $pagesCount,
            'filters' => $filters,
            'statuses' => UserLogService::STATUSES,
        ]);
    }
}
