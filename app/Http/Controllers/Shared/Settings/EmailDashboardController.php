<?php

namespace App\Http\Controllers\Shared\Settings;

use App\Models\User;
use App\Shared\Settings\EmailLogService;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Settings > Email dashboard (legacy shared/settings/email-dashboard.php): how email notifications are delivered. */
final class EmailDashboardController
{
    public function legacy(): RedirectResponse
    {
        return redirect('/shared/settings/email-dashboard', 308);
    }

    public function index(Request $request, EmailLogService $emails, Access $access): Response
    {
        abort_unless($access->scope(User::signedIn($request), 'user.manage') === 'all', 403);

        return Inertia::render('shared/settings/email-dashboard', ['stats' => $emails->stats(), 'pending' => $emails->pendingCount()]);
    }
}
