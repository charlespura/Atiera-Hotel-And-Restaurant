<?php

namespace App\Shared\Chatbot;

use Throwable;

/** Common requests answered with fresh scoped tools and no AI request. */
final class ChatbotQuickReplies
{
    /** @var callable */
    private $execute;

    /** @var array<string, mixed> */
    public array $context = [];

    /** @var array<mixed> */
    private array $allowed;

    private ChatbotNavigation $navigation;

    private ?ChatbotAccess $access;

    /** @param array<mixed> $definitions */
    public function __construct(callable $execute, array $definitions, ChatbotNavigation $navigation, ?ChatbotAccess $access = null)
    {
        $this->execute = $execute;
        $this->allowed = array_column(array_column($definitions, 'function'), 'name');
        $this->navigation = $navigation;
        $this->access = $access;
    }

    /**
     * @param  array<string, mixed>  $clock
     * @param  array<string, mixed>|null  $plan
     * @return array<string, mixed>|null
     */
    public function reply(string $question, string $scope, array $clock, ?array $plan = null): ?array
    {
        $this->context = [];
        $plan ??= ChatbotIntents::match($question, $scope, $clock['date']);
        if ($plan === null) {
            // "How do I...?" answers come from the System Help guides: verified steps, no AI request.
            $guide = (new ChatbotGuides($this->navigation, $this->access))->answer($question, $scope);

            return $guide === null ? null : $this->response($guide['reply'], $guide['links'], $clock, $guide);
        }
        if ($plan['kind'] === 'clarification') {
            return $this->response($plan['reply'], [], $clock, $plan);
        }
        if ($plan['kind'] === 'order_status' && ! ($this->access?->has('pos.use') || $this->access?->has('pos.supervise'))) {
            return $this->response('You need Restaurant POS access to check an order’s payment status.', [], $clock, $plan, false);
        }
        if (($plan['guide'] ?? '') === 'leave_filing' && $this->access?->usesRbac()
            && ! $this->access->has('leave.request') && ! $this->access->has('leave.approve')) {
            $reply = $plan['language'] === 'tl'
                ? 'Walang leave filing access ang account mo. Makipag-ugnayan sa HR o sa inyong administrator para sa tamang access.'
                : 'Your account does not have leave filing access. Contact HR or your administrator for the appropriate access.';

            return $this->response($reply, [], $clock, $plan, false);
        }
        if (! in_array($plan['tool'], $this->allowed, true)) {
            return null;
        }
        try {
            $result = ($this->execute)($plan['tool'], $plan['arguments']);
        } catch (Throwable $error) {
            $result = ['success' => false];
        }
        if (($result['success'] ?? false) === true) {
            $this->context = ChatbotConversation::lookup($plan['tool'], $plan['arguments']);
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
        if ($plan['kind'] === 'module') {
            return $this->module($plan, $result, $clock);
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
            if (($plan['guide'] ?? '') === 'leave_filing' && $links) {
                return $this->response($this->leaveFilingGuide($plan['language']), $links, $clock, $plan);
            }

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

    /** Verified against leave-guide.md and the Leave page's File leave form. No personal facts or policy assumptions. */
    private function leaveFilingGuide(string $language): string
    {
        if ($language === 'tl') {
            return "Para mag-file ng leave:\n\n"
                ."1. Buksan ang Request Leave / Assign Leave gamit ang link sa ibaba, at piliin ang File leave.\n"
                ."2. Piliin ang Leave type at tingnan ang balance at mga detalye nito. Maaari mo ring itanong ang ‘leave balance ko’ para sa live balance.\n"
                ."3. Ilagay ang From at To dates. Piliin ang Full day(s), o Half day: morning / afternoon kung naaangkop.\n"
                ."4. Ilagay ang Reason. Mag-attach ng supporting document kung kailangan ayon sa leave type at tagubilin ng HR.\n"
                ."5. I-review ang detalye at pindutin ang File leave. Sundin ang anumang validation message ng form.\n"
                ."6. Tingnan ang status sa leave request list. Ang pag-submit ay hindi awtomatikong patunay na approved ang leave; ang saved request status ang sundin.\n\n"
                .'Guide lang ito; walang leave request na na-file sa pagsagot na ito.';
        }

        return "To file leave:\n\n"
            ."1. Open Request Leave / Assign Leave using the link below, then select File leave.\n"
            ."2. Choose a Leave type and review its balance and details. You can also ask ‘My leave balance’ for your live balance.\n"
            ."3. Enter the From and To dates. Choose Full day(s), or Half day: morning / afternoon when applicable.\n"
            ."4. Enter a Reason. Attach supporting documents when required by the leave type and HR's instructions.\n"
            ."5. Review the details and select File leave. Follow any validation messages on the form.\n"
            ."6. Check the status in the leave request list. Submission alone does not confirm approval; rely on the saved request status.\n\n"
            .'This is a guide; answering this question has not filed a leave request.';
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $clock
     * @return array<string, mixed>
     */
    private function module(array $plan, array $result, array $clock): array
    {
        if (($result['success'] ?? false) !== true || ! is_array($result['records'] ?? null) || ! isset($result['total'])) {
            return $this->response('These records are unavailable or outside your account access. Open the relevant system page or try again later.', [], $clock, $plan, false);
        }
        $title = ucwords(str_replace('_', ' ', $plan['arguments']['dataset']));
        $lines = [$title.': '.(int) $result['total'].' matching records.', 'Scope: '.($result['scope'] ?? 'your authorized records').'.'];
        if (isset($result['date_range'])) {
            $lines[] = 'Dates: '.$result['date_range']['start_date'].' to '.$result['date_range']['end_date'].' (Asia/Manila).';
        }
        foreach (array_slice($result['records'], 0, 5) as $record) {
            $fields = [];
            foreach ($record as $key => $value) {
                if (is_scalar($value) && $value !== '') {
                    $display = in_array($key, ['occupied', 'is_available', 'vip', 'vat_registered'], true) ? ((bool) $value ? 'Yes' : 'No') : mb_substr((string) $value, 0, 180);
                    $fields[] = ucfirst(str_replace('_', ' ', (string) $key)).': '.$display;
                }
                if (count($fields) >= 8) {
                    break;
                }
            }
            $lines[] = '• '.implode(' · ', $fields);
        }
        if (! empty($result['status_counts'])) {
            $counts = [];
            foreach ($result['status_counts'] as $status => $count) {
                $counts[] = $status.': '.(int) $count;
            }
            $lines[] = 'Statuses: '.implode(', ', $counts).'.';
        }
        if (! empty($result['sums'])) {
            foreach ($result['sums'] as $key => $amount) {
                $lines[] = str_replace('_', ' ', $key).': '.number_format((float) $amount, 2).'.';
            }
        }
        if ((int) $result['total'] > count($result['records'])) {
            $lines[] = 'Showing '.min(5, count($result['records'])).' of '.(int) $result['total'].' matches. Open the system page for the full list.';
        }
        if (! empty($result['note'])) {
            $lines[] = $result['note'];
        }
        $links = [];
        if (! empty($result['related_page'])) {
            $link = $this->navigation->resolve($result['related_page'], $this->access?->overall() ?? 'self');
            if ($link['success']) {
                $links[] = $link;
            }
        }

        return $this->response(implode("\n", $lines), $links, $clock, $plan);
    }

    /**
     * @param array<string, mixed> $clock
     * @param list<array<string, mixed>> $links
     * @param array<string, mixed> $plan
     * @param array<mixed> $result
     * @return array<string, mixed>|null
     */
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

    /**
     * A named lookup with no rows: either the person is not visible to this user, or there is simply no record.
     *
     * @param array<string, mixed> $clock
     * @param list<array<string, mixed>> $links
     * @param array<string, mixed> $plan
     * @return array<string, mixed>
     */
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

    /**
     * @param array<string, mixed> $clock
     * @param list<array<string, mixed>> $links
     * @param array<string, mixed> $plan
     * @return array<string, mixed>
     */
    private function response(string $reply, array $links, array $clock, array $plan, bool $available = true): array
    {
        return ['reply' => $reply, 'links' => $links, 'sources' => [], 'provider' => 'system', 'checked_at' => $clock['datetime'], 'intent' => $plan['kind'], 'language' => $plan['language'], 'data_available' => $available];
    }
}
