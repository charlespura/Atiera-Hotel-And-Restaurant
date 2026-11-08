<?php
require_once __DIR__ . '/ChatbotIntents.php';
require_once __DIR__ . '/ChatbotAnswerCard.php';

/** Common requests answered with fresh scoped tools and no AI request. */
final class ChatbotQuickReplies
{
    private $execute;
    private array $allowed;
    private ChatbotNavigation $navigation;

    public function __construct(callable $execute, array $definitions, ChatbotNavigation $navigation)
    {
        $this->execute = $execute;
        $this->allowed = array_column(array_column($definitions, 'function'), 'name');
        $this->navigation = $navigation;
    }

    public function reply(string $question, string $scope, array $clock): ?array
    {
        $plan = ChatbotIntents::match($question, $scope, $clock['date']);
        if ($plan === null) return null;
        if ($plan['kind'] === 'clarification') return $this->response($plan['reply'], [], $clock, $plan);
        if (!in_array($plan['tool'], $this->allowed, true)) return null;
        try { $result = ($this->execute)($plan['tool'], $plan['arguments']); }
        catch (Throwable $error) { $result = ['success' => false]; }
        $links = [];
        if ($plan['page'] !== '') {
            $destination = $this->navigation->resolve($plan['page'], $scope);
            if ($destination['success']) $links[] = $destination;
        }
        if (is_string($result['report_url'] ?? null) && $this->navigation->allows($result['report_url'], $scope)) {
            $links = [['page' => $plan['page'], 'title' => 'Open filtered report', 'url' => $result['report_url']]];
        }
        if (($result['success'] ?? false) !== true) return $this->response('HR records are temporarily unavailable. Please open the system page or try again.', $links, $clock, $plan, false);
        if ($plan['kind'] === 'navigation') return $this->response($links ? 'Open ' . $links[0]['title'] . ' using the link below.' : 'That system page is unavailable for your access.', $links, $clock, $plan);
        if ($plan['kind'] === 'statistics') {
            $stats = $result['statistics'] ?? [];
            if (!isset($stats['verified_linked_accounts'], $stats['employee_linked_accounts'])) return $this->response('Account statistics are temporarily unavailable. Please try again.', [], $clock, $plan, false);
            $label = ['all' => 'All accessible employees', 'department' => 'Your department', 'self' => 'Your account'][$scope];
            return $this->response('Verified linked accounts: ' . (int) $stats['verified_linked_accounts'] . ' of ' . (int) $stats['employee_linked_accounts'] . "\nScope: " . $label . '.', [], $clock, $plan);
        }
        if (!isset($result['total']) || !is_array($result['records'] ?? null)) return $this->response('HR records are temporarily unavailable. Please open the system page or try again.', $links, $clock, $plan, false);
        $card = ChatbotAnswerCard::make($plan, $result);
        return $this->response(ChatbotAnswerCard::textReply($card), $links, $clock, $plan) + ['card' => $card];
    }

    private function response(string $reply, array $links, array $clock, array $plan, bool $available = true): array
    {
        return ['reply' => $reply, 'links' => $links, 'sources' => [], 'provider' => 'system', 'checked_at' => $clock['datetime'], 'intent' => $plan['kind'], 'language' => $plan['language'], 'data_available' => $available];
    }
}
