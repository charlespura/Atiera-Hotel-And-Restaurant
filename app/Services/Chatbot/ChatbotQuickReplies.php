<?php

namespace App\Services\Chatbot;

use Throwable;

/** Common requests answered with fresh scoped tools and no AI request. */
final class ChatbotQuickReplies
{
    private $execute;

    private array $allowed;

    private ChatbotNavigation $navigation;

    private ?ChatbotAccess $access;

    public function __construct(callable $execute, array $definitions, ChatbotNavigation $navigation, ?ChatbotAccess $access = null)
    {
        $this->execute = $execute;
        $this->allowed = array_column(array_column($definitions, 'function'), 'name');
        $this->navigation = $navigation;
        $this->access = $access;
    }

    public function reply(string $question, string $scope, array $clock): ?array
    {
        $plan = ChatbotIntents::match($question, $scope, $clock['date']);
        if ($plan === null) {
            return null;
        }
        if ($plan['kind'] === 'clarification') {
            return $this->response($plan['reply'], [], $clock, $plan);
        }
        if ($plan['kind'] === 'order_status' && ! ($this->access?->has('pos.use') || $this->access?->has('pos.supervise'))) {
            return $this->response('You need Restaurant POS access to check an order’s payment status.', [], $clock, $plan, false);
        }
        if (! in_array($plan['tool'], $this->allowed, true)) {
            return null;
        }
        try {
            $result = ($this->execute)($plan['tool'], $plan['arguments']);
        } catch (Throwable $error) {
            $result = ['success' => false];
        }
        $links = [];
        if ($plan['page'] !== '') {
            $destination = $this->navigation->resolve($plan['page'], $scope);
            if ($destination['success']) {
                $links[] = $destination;
            }
        }
        if (is_string($result['report_url'] ?? null) && $this->navigation->allows($result['report_url'], $scope)) {
            $links = [['page' => $plan['page'], 'title' => 'Open filtered report', 'url' => $result['report_url']]];
        }
        if (in_array($plan['kind'], ['menu', 'headcount'], true)) {
            // No match or no access: let the AI route (which must use tools) take over.
            return $this->lookup($plan, $result, $links, $clock);
        }
        if (($result['success'] ?? false) !== true) {
            $message = $plan['kind'] === 'order_status'
                ? 'Restaurant order records are temporarily unavailable. Please open Restaurant POS or try again.'
                : 'HR records are temporarily unavailable. Please open the system page or try again.';

            return $this->response($message, $links, $clock, $plan, false);
        }
        if ($plan['kind'] === 'navigation') {
            return $this->response($links ? 'Open '.$links[0]['title'].' using the link below.' : 'That system page is unavailable for your access.', $links, $clock, $plan);
        }
        if ($plan['kind'] === 'order_status') {
            $record = $result['records'][0] ?? null;
            if (! is_array($record)) {
                return $this->response('I could not find order '.$plan['arguments']['order_no'].' in the orders available to your POS role.', $links, $clock, $plan);
            }
            $orderNo = (string) ($record['order_no'] ?? $plan['arguments']['order_no']);
            $status = (string) ($record['status'] ?? 'Unknown');
            $total = '₱'.number_format((float) ($record['total'] ?? 0), 2);
            if ($status === 'Paid') {
                $reply = 'Yes. Order '.$orderNo.' is paid ('.$total.').';
                if (! empty($record['payment_method'])) {
                    $reply .= ' Payment: '.$record['payment_method'].'.';
                }
            } elseif ($status === 'Open') {
                $reply = 'No. Order '.$orderNo.' is still open and unpaid. Current total: '.$total.'.';
            } elseif ($status === 'Charged to room') {
                $reply = 'Order '.$orderNo.' is closed and charged to the room; it was not paid at the counter. Total: '.$total.'.';
            } elseif ($status === 'Void') {
                $reply = 'Order '.$orderNo.' is void and was not paid. Total: '.$total.'.';
            } else {
                $reply = 'Order '.$orderNo.' has status “'.$status.'”. Total: '.$total.'.';
            }
            if (! empty($record['closed_at'])) {
                $timestamp = strtotime((string) $record['closed_at']);
                if ($timestamp !== false) {
                    $reply .= ' Closed '.date('M j, Y g:i A', $timestamp).'.';
                }
            }

            return $this->response($reply, $links, $clock, $plan);
        }
        if ($plan['kind'] === 'statistics') {
            $stats = $result['statistics'] ?? [];
            if (! isset($stats['verified_linked_accounts'], $stats['employee_linked_accounts'])) {
                return $this->response('Account statistics are temporarily unavailable. Please try again.', [], $clock, $plan, false);
            }
            $label = ['all' => 'All accessible employees', 'department' => 'Your department', 'self' => 'Your account'][$scope];

            return $this->response('Verified linked accounts: '.(int) $stats['verified_linked_accounts'].' of '.(int) $stats['employee_linked_accounts']."\nScope: ".$label.'.', [], $clock, $plan);
        }
        if (! isset($result['total']) || ! is_array($result['records'] ?? null)) {
            return $this->response('HR records are temporarily unavailable. Please open the system page or try again.', $links, $clock, $plan, false);
        }
        if (! empty($plan['named']) && (int) $result['total'] === 0) {
            return $this->noRecords($plan, $links, $clock, $scope);
        }
        $card = ChatbotAnswerCard::make($plan, $result);

        return $this->response(ChatbotAnswerCard::textReply($card), $links, $clock, $plan) + ['card' => $card];
    }

    private function lookup(array $plan, array $result, array $links, array $clock): ?array
    {
        $records = $result['records'] ?? null;
        if (($result['success'] ?? false) !== true || ! is_array($records) || $records === []) {
            return null;
        }
        if ($plan['kind'] === 'menu') {
            $lines = [];
            foreach (array_slice($records, 0, 5) as $item) {
                $lines[] = '• '.($item['name'] ?? 'Item').(empty($item['code']) ? '' : ' ('.$item['code'].')').' – ₱'.number_format((float) ($item['price'] ?? 0), 2)
                    .(empty($item['category']) ? '' : ' · '.$item['category']).((int) ($item['is_available'] ?? 1) === 1 ? '' : ' · currently unavailable');
            }
            $total = (int) ($result['total'] ?? count($records));

            return $this->response('Menu price'.(count($lines) > 1 ? 's' : '').":\n".implode("\n", $lines).($total > count($lines) ? "\nShowing ".count($lines).' of '.$total.' matches.' : ''), $links, $clock, $plan);
        }
        $count = (int) ($result['total'] ?? count($records));
        $department = trim((string) ($records[0]['department'] ?? $plan['arguments']['department']));
        $scopeNote = $plan['scope'] === 'all' ? '' : ' (within your department access)';

        return $this->response('There '.($count === 1 ? 'is 1 employee' : 'are '.$count.' employees').' in '.$department.$scopeNote.'.', $links, $clock, $plan);
    }

    /** A named lookup with no rows: either the person is not visible to this user, or there is simply no record. */
    private function noRecords(array $plan, array $links, array $clock, string $scope): array
    {
        $name = $plan['arguments']['employee_name'];
        try {
            $found = ($this->execute)('get_employee_directory', ['employee_name' => $name, 'limit' => 1]);
        } catch (Throwable $error) {
            $found = [];
        }
        if (($found['success'] ?? false) === true && (int) ($found['total'] ?? 0) === 0) {
            return $this->response('I could not find “'.$name.'” among the employees you can access.', [], $clock, $plan);
        }
        $reply = $plan['kind'] === 'attendance'
            ? $name.' has no clock-in recorded for '.$clock['date'].' (Asia/Manila).'
            : 'No leave balance records were found for '.$name.'.';

        return $this->response($reply, $links, $clock, $plan);
    }

    private function response(string $reply, array $links, array $clock, array $plan, bool $available = true): array
    {
        return ['reply' => $reply, 'links' => $links, 'sources' => [], 'provider' => 'system', 'checked_at' => $clock['datetime'], 'intent' => $plan['kind'], 'language' => $plan['language'], 'data_available' => $available];
    }
}
