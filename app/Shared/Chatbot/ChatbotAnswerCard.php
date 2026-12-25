<?php

namespace App\Shared\Chatbot;

use DateTimeImmutable;
use DateTimeZone;

/** Presentation schema uses only allowlisted fields from scoped HR tools. */
final class ChatbotAnswerCard
{
    /**
     * @param array<string, mixed> $plan
     * @param array<mixed> $result
     * @return array<string, mixed>
     */
    public static function make(array $plan, array $result): array
    {
        $kind = $plan['kind'];
        $titles = ['schedule' => 'Your shifts', 'attendance' => 'Attendance', 'balance' => 'Your leave balances', 'leave' => 'Your leave requests', 'claims' => 'Your claims', 'timesheets' => 'Your timesheets', 'no_shifts' => 'Employees without shifts', 'absent' => 'Scheduled, no clock-in yet'];
        $title = $titles[$kind] ?? 'HR records';
        if ($kind === 'attendance' && $plan['scope'] === 'self') {
            $title = 'Your attendance';
        }
        if (! empty($plan['named'])) {
            $title = ['balance' => 'Leave balances', 'attendance' => 'Attendance'][$kind] ?? $title;
        }
        if (($plan['language'] ?? 'en') === 'tl') {
            $title = ['schedule' => 'Mga shift mo', 'attendance' => 'Attendance mo', 'balance' => 'Natitirang leave mo', 'leave' => 'Mga leave request mo', 'claims' => 'Mga claim mo', 'timesheets' => 'Mga timesheet mo'][$kind] ?? $title;
        }
        $scope = ['self' => 'Your records', 'department' => 'Your department', 'all' => 'All accessible employees'][$plan['scope']];
        $date = $plan['arguments']['start_date'] ?? '';
        $total = (int) $result['total'];
        $records = array_slice($result['records'], 0, 25);
        $summary = $total.' record'.($total === 1 ? '' : 's');
        if ($kind === 'no_shifts') {
            $summary = $total.' employees with zero assigned shifts in this date range.';
        }
        if (isset($plan['arguments']['status'])) {
            $summary .= ' · Status: '.$plan['arguments']['status'];
        }
        $card = ['title' => $title, 'scope' => $scope, 'date' => $date, 'summary' => $summary, 'items' => [], 'note' => ''];
        if ($total === 0) {
            $card['note'] = $kind === 'schedule' ? 'No schedule records found. This does not confirm an approved day off.' : 'No records found.';
        }
        foreach ($records as $record) {
            $fields = [];
            if ($kind === 'schedule') {
                $fields = ['Shift' => $record['shift_name'] ?? $record['shift_code'] ?? 'No assigned shift', 'Time' => self::time($record['start_time'] ?? null).' – '.self::time($record['end_time'] ?? null), 'Status' => $record['status'] ?? 'Unavailable'];
            } elseif ($kind === 'attendance') {
                $fields = ['In' => self::timestamp($record['clock_in'] ?? null), 'Out' => self::timestamp($record['clock_out'] ?? null), 'Hours' => $record['hours_worked'] ?? 'Not recorded'];
            } elseif ($kind === 'absent') {
                $fields = ['Shift' => $record['shift_code'] ?? 'Shift', 'Time' => self::time($record['start_time'] ?? null).' – '.self::time($record['end_time'] ?? null), 'Status' => $record['review_status'] ?? 'Review required'];
            } elseif ($kind === 'balance') {
                $fields = ['Leave' => $record['leave_name'] ?? 'Leave', 'Balance' => ($record['remaining_days'] ?? 'Unavailable').' days remaining (used '.($record['used_days'] ?? 'Unavailable').' of '.($record['total_days'] ?? 'Unavailable').').'];
            } elseif ($kind === 'leave') {
                $fields = ['Leave' => $record['leave_name'] ?? 'Leave', 'Dates' => ($record['start_date'] ?? 'Unavailable').' to '.($record['end_date'] ?? 'Unavailable'), 'Days' => $record['total_days'] ?? 'Unavailable', 'Status' => $record['status'] ?? 'Unavailable'];
            } elseif ($kind === 'claims') {
                $fields = ['Reference' => $record['reference_id'] ?? 'Unavailable', 'Type' => $record['claim_type'] ?? 'Claim', 'Status' => $record['status'] ?? 'Unavailable', 'Created' => $record['created_at'] ?? 'Unavailable'];
            } elseif ($kind === 'timesheets') {
                $fields = ['Period' => ($record['period_start'] ?? 'Unavailable').' to '.($record['period_end'] ?? 'Unavailable'), 'Hours' => $record['total_hours'] ?? 'Unavailable', 'Status' => $record['status'] ?? 'Unavailable'];
            }
            $item = ['heading' => $plan['scope'] === 'self' ? '' : self::text($record['employee_name'] ?? 'Employee'), 'fields' => []];
            foreach ($fields as $label => $value) {
                $item['fields'][] = ['label' => $label, 'value' => self::text($value)];
            }
            $card['items'][] = $item;
        }
        if ($total > count($records)) {
            $card['note'] = 'Showing '.count($records).' of '.$total.' records. Open the system page for more.';
        }
        if ($kind === 'absent') {
            $card['note'] = trim($card['note'].' Review candidates only: scheduled workdays without a clock-in, excluding approved leave. Today is still pending.');
        }
        if ($kind === 'claims') {
            $card['note'] .= ($card['note'] === '' ? '' : ' ').'Open Claims and complete its normal verification to view amounts.';
        }

        return $card;
    }

    /** @param array<string, mixed> $card */
    public static function textReply(array $card): string
    {
        $reply = $card['title'].($card['date'] === '' ? '' : ' for '.$card['date'].' (Asia/Manila)')."\n".$card['scope'].' · '.$card['summary'];
        foreach ($card['items'] as $item) {
            $parts = [];
            foreach ($item['fields'] as $field) {
                $parts[] = $field['label'].': '.$field['value'];
            }
            $reply .= "\n\n• ".($item['heading'] === '' ? '' : $item['heading'].' · ').implode(' | ', $parts);
        }

        return $reply.($card['note'] === '' ? '' : "\n\n".$card['note']);
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : 'Unavailable';
    }

    private static function time(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $value)) {
            return 'Not recorded';
        }

        return (new DateTimeImmutable('2000-01-01 '.$value, new DateTimeZone('Asia/Manila')))->format('g:i A');
    }

    private static function timestamp(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2} (\d{2}:\d{2}:\d{2})$/D', $value, $m)) {
            return 'Not recorded';
        }

        return substr($value, 0, 10).' '.self::time($m[1]);
    }
}
