<?php

namespace App\Http\Controllers\Shared\Executive;

use App\Shared\Executive\LiveOffice;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Live Office (legacy shared/executive/live-office.php and live-office-feed.php; executive.dashboard.view, the route
 * middleware): the 3D floor of every department and its JSON feed, polled every few seconds. View only. The page is a
 * full Blade page (resources/views/executive/live-office.blade.php) around the legacy scene, public/assets/js/live-office.js.
 */
final class LiveOfficeController
{
    public function legacy(Request $request): RedirectResponse
    {
        return redirect('/shared/executive/live-office'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(): View
    {
        $script = public_path('assets/js/live-office.js');

        return view('executive.live-office', [
            'config' => ['feed' => route('shared.executive.live-office.feed', absolute: false), 'zones' => LiveOffice::ZONES],
            'version' => is_file($script) ? filemtime($script) : 1,
        ]);
    }

    /** ?cursor=<created_at|audit_id>: new scenes after it; no cursor: who is in today, the latest activity and a cursor. */
    public function feed(Request $request, LiveOffice $office): JsonResponse
    {
        try {
            return response()->json($office->feed(is_string($c = $request->query('cursor')) ? $c : ''), 200, ['Cache-Control' => 'no-store'],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (Throwable $error) {
            Log::error('Live Office feed failed: '.$error->getMessage());

            return response()->json(['ok' => false, 'message' => 'The Live Office feed could not be loaded.'], 500);
        }
    }
}
