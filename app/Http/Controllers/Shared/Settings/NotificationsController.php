<?php

namespace App\Http\Controllers\Shared\Settings;

use App\Models\User;
use App\Shared\Notifications\NotificationFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Notifications (legacy shared/settings/view-notification.php; anyone signed in) and the bell's endpoints:
 *   GET  /include/get-notifications.php   the bell's list
 *   GET  /include/open-notification.php   the link in notification emails
 *   POST /shared/notifications/read, /read-all   mark read (replace include/mark-as-read.php and mark-all-as-read.php)
 */
final class NotificationsController
{
    public function legacy(Request $request): RedirectResponse
    {
        return redirect(NotificationFeed::PAGE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(): Response
    {
        return Inertia::render('shared/settings/view-notification');
    }

    public function feed(Request $request, NotificationFeed $feed): JsonResponse
    {
        try {
            return response()->json($feed->feed(User::signedIn($request), [
                'limit' => $request->query('limit'), 'before' => $request->query('before'), 'department' => is_string($d = $request->query('department')) ? $d : '',
                'unread' => $request->boolean('unread'), 'summary' => $request->boolean('summary'),
            ]));
        } catch (Throwable $error) {
            Log::error('Notifications feed failed: '.$error->getMessage());

            return response()->json(['error' => 'Notifications are unavailable right now.']);
        }
    }

    public function read(Request $request, NotificationFeed $feed): JsonResponse
    {
        $id = filter_var($request->input('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! $id) {
            return response()->json(['status' => 'error', 'message' => __('No ID provided')]);
        }

        return response()->json($feed->markRead(User::signedIn($request), (int) $id) ? ['status' => 'success'] : ['status' => 'error', 'message' => __('Notification not found')]);
    }

    public function readAll(Request $request, NotificationFeed $feed): JsonResponse
    {
        return response()->json(['status' => 'success', 'count' => $feed->markAllRead(User::signedIn($request))]);
    }

    public function open(Request $request, NotificationFeed $feed): RedirectResponse
    {
        $id = filter_var($request->query('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        try {
            return redirect($id ? $feed->open(User::signedIn($request), (int) $id) : NotificationFeed::PAGE);
        } catch (Throwable $error) {
            Log::error('openNotification failed: '.$error->getMessage());

            return redirect(NotificationFeed::PAGE);
        }
    }
}
