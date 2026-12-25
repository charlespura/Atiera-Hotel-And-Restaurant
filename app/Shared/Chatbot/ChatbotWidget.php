<?php

declare(strict_types=1);

namespace App\Shared\Chatbot;

use App\Http\Controllers\Shared\DashboardController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** What the ATIERAbot panel shows: the same RBAC as the sidebar and pages (resources/js/components/chatbot/chatbot-widget.tsx). */
final class ChatbotWidget
{
    /**
     * Null for guests and accounts without an employee record (the chatbot needs one). Never breaks the page.
     *
     * @return array<string, mixed>|null
     */
    public static function data(Request $request): ?array
    {
        try {
            return self::build($request);
        } catch (Throwable $error) {
            Log::warning('ATIERAbot panel could not be prepared; the page is shown without it.', ['exception' => $error]);

            return null;
        }
    }

    /** @return array<string, mixed>|null */
    private static function build(Request $request): ?array
    {
        $user = $request->user();
        $identity = $user instanceof User ? ChatbotIdentity::for($user) : null;
        if (! $identity) {
            return null;
        }
        $access = ChatbotAccess::fromIdentity($identity);
        $scope = $access->overall();

        return [
            'userId' => $identity['user_id'],
            'csrfToken' => csrf_token(),
            'basePath' => '',
            'links' => (new ChatbotNavigation(''))->links($scope),
            'shortcuts' => array_merge(ChatbotModuleTopics::shortcuts($access), ChatbotIntents::shortcuts($scope), ChatbotIntents::workflowShortcuts($scope, $access)),
            'scope' => $scope,
            'roleLabel' => $access->label(DashboardController::displayRole($access->roles() ?: ['Employee'])),
            'helpPath' => '/shared/help',
            'logoUrl' => '/picture/logo2.png',
        ];
    }
}
