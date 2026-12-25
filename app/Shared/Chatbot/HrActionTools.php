<?php

namespace App\Shared\Chatbot;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** AI tools prepare validated changes; only the separate confirmation endpoint writes. */
final class HrActionTools
{
    private HrActionStore $store;

    /** @var array<mixed> */
    private array $identity;

    /** @var array<mixed>|null */
    private ?array $pending = null;

    private HrWorkflowTools $workflows;

    /** @param array<mixed> $identity */
    public function __construct(HrActionStore $store, array $identity)
    {
        if (empty($identity['user_id']) || empty($identity['employee_id'])) {
            throw new InvalidArgumentException('Sign in to use HR actions.');
        }
        $this->store = $store;
        $this->identity = $identity;
        $this->workflows = new HrWorkflowTools($store, $identity);
    }

    /** RBAC decides: all-department leave approval and scheduling = admin (see ChatbotAccess). */
    private function admin(): bool
    {
        return ChatbotAccess::fromIdentity($this->identity)->authority() === 'admin';
    }

    private function allowed(bool $global = false): void
    {
        if ($this->admin()) {
            return;
        }
        if (! $global && ChatbotAccess::fromIdentity($this->identity)->authority() === 'manager') {
            return;
        }
        throw new InvalidArgumentException($global ? 'Only administrators can create holidays or shift types.' : 'Only administrators and department managers can approve leave or assign schedules.');
    }

    /** @return list<array<string, mixed>> */
    public function definitions(): array
    {
        try {
            $this->allowed();
        } catch (InvalidArgumentException $error) {
            return $this->workflows->definitions();
        }
        $string = ['type' => 'string'];
        $definitions = [];
        $add = static function ($name, $description, $properties, $required = []) use (&$definitions): void {
            $definitions[] = ['type' => 'function', 'function' => ['name' => $name, 'description' => $description,
                'parameters' => ['type' => 'object', 'properties' => $properties ?: (object) [], 'required' => $required, 'additionalProperties' => false]]];
        };
        $add('get_hr_action_options', 'List actual shift codes/hours and holiday types before preparing changes. Optionally employee_name lists exact name matches with employee IDs for disambiguation within your scope. Does not write.', ['employee_name' => $string]);
        $employee = ['employee_name' => $string, 'employee_id' => $string];
        $add(
            'prepare_leave_approval',
            'Preview approval of one pending leave request. Specify employee and an included date. If multiple requests match, ask which request_id. Does not approve.',
            $employee + ['date' => $string, 'request_id' => ['type' => 'integer']],
            ['employee_name', 'date']
        );
        $add(
            'prepare_shift_assignment',
            'Preview assigning an existing shift code across an inclusive date range. weekdays are ISO numbers: Monday=1 through Sunday=7; use [1,2,3,4,5] for weekdays only. Ask which shift if missing. Does not write or overwrite existing assignments.',
            $employee + ['shift_code' => $string, 'start_date' => $string, 'end_date' => $string,
                'weekdays' => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 7], 'minItems' => 1, 'maxItems' => 7]],
            ['employee_name', 'shift_code', 'start_date', 'end_date', 'weekdays']
        );
        if ($this->admin()) {
            $add(
                'prepare_holidays',
                'Preview adding holidays on exact ISO dates (max 31). Ask for the holiday name and actual holiday type; never invent them. Does not write.',
                ['holiday_name' => $string, 'holiday_type' => $string, 'dates' => ['type' => 'array', 'items' => $string, 'minItems' => 1, 'maxItems' => 31],
                    'description' => $string, 'recurring_yearly' => ['type' => 'boolean']],
                ['holiday_name', 'holiday_type', 'dates']
            );
            $add(
                'prepare_shift',
                'Preview creating a shift type. Ask for missing code, name, start/end hours, break minutes and overnight setting. Never invent hours for Shift D. Times are HH:MM in Asia/Manila. Does not write.',
                ['shift_code' => $string, 'name' => $string, 'start_time' => $string, 'end_time' => $string,
                    'break_minutes' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1439], 'overnight' => ['type' => 'boolean']],
                ['shift_code', 'name', 'start_time', 'end_time', 'break_minutes', 'overnight']
            );
        }

        return array_merge($definitions, $this->workflows->definitions());
    }

    /** @return array<mixed>|null */
    public function pending(): ?array
    {
        return $this->pending;
    }

    /**
     * @param array<mixed> $arguments
     * @return array<string, mixed>
     */
    public function execute(string $name, array $arguments): array
    {
        if ($this->workflows->supports($name)) {
            if (! str_starts_with($name, 'prepare_')) {
                return $this->workflows->read($name, $arguments);
            }
            $this->pending = $this->workflows->build($name, $arguments, false);

            return ['success' => true, 'requires_confirmation' => true, 'summary' => $this->pending['summary']];
        }
        $this->allowed(in_array($name, ['prepare_holidays', 'prepare_shift'], true));
        if ($name === 'get_hr_action_options') {
            $result = ['success' => true, 'shifts' => $this->store->read('SELECT shift_code, name, start_time, end_time, break_minutes, is_overnight FROM shifts ORDER BY shift_code LIMIT 100'),
                'holiday_types' => $this->store->read('SELECT type_name FROM holiday_types ORDER BY type_name LIMIT 100')];
            if (isset($arguments['employee_name'])) {
                $sql = "SELECT employee_id, employee_code, CONCAT(first_name, ' ', last_name) AS employee_name, department_id FROM employees WHERE TRIM(CONCAT(first_name, ' ', last_name)) = ?";
                $params = [self::text($arguments, 'employee_name')];
                if (! $this->admin()) {
                    $sql .= ' AND department_id = ?';
                    $params[] = $this->identity['department_id'];
                }
                $result['employees'] = $this->store->read($sql.' LIMIT 10', $params, true);
            }

            return $result;
        }
        if (! in_array($name, ['prepare_holidays', 'prepare_shift', 'prepare_leave_approval', 'prepare_shift_assignment'], true)) {
            throw new InvalidArgumentException('That HR action is unavailable.');
        }
        $this->pending = $this->build($name, $arguments);

        return ['success' => true, 'requires_confirmation' => true, 'summary' => $this->pending['summary']];
    }

    /** @param array<mixed> $input */
    private static function text(array $input, string $key, int $maximum = 100): string
    {
        $value = $input[$key] ?? null;
        if (! is_string($value) || trim($value) === '' || ! preg_match('//u', $value) || preg_match('/[\x00-\x1f\x7f]/', $value) || strlen(trim($value)) > $maximum) {
            throw new InvalidArgumentException('Please provide a valid '.str_replace('_', ' ', $key).'.');
        }

        return trim($value);
    }

    private static function date(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D', $value)) {
            throw new InvalidArgumentException('Please provide exact dates in YYYY-MM-DD format.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Manila'));
        if (! $date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('That calendar date is invalid.');
        }

        return $value;
    }

    /**
     * @param array<mixed> $arguments
     * @return array<mixed>
     */
    private function employee(array $arguments, bool $locking = false): array
    {
        $name = self::text($arguments, 'employee_name');
        $sql = "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS employee_name, department_id FROM employees WHERE TRIM(CONCAT(first_name, ' ', last_name)) = ?";
        $params = [$name];
        if (! empty($arguments['employee_id'])) {
            $sql .= ' AND employee_id = ?';
            $params[] = self::text($arguments, 'employee_id', 36);
        }
        if (! $this->admin()) {
            $sql .= ' AND department_id = ?';
            $params[] = $this->identity['department_id'];
        }
        $matches = $this->store->read($sql.' LIMIT 2'.($locking ? ' FOR UPDATE' : ''), $params, true);
        if (! $matches) {
            throw new InvalidArgumentException('No accessible employee matches that full name. Please check the name and department.');
        }
        if (count($matches) !== 1) {
            throw new InvalidArgumentException('More than one employee has that name. Use get_hr_action_options with employee_name to list matches, then ask which employee code to use.');
        }

        return $matches[0];
    }

    /**
     * @param array<mixed> $a
     * @return array<string, mixed>
     */
    private function build(string $action, array $a, bool $locking = false): array
    {
        if ($this->workflows->supports($action)) {
            return $this->workflows->build($action, $a, $locking);
        }
        $this->allowed(in_array($action, ['prepare_holidays', 'prepare_shift'], true));
        $lock = $locking ? ' FOR UPDATE' : '';
        $data = [];
        switch ($action) {
            case 'prepare_holidays':
                $name = self::text($a, 'holiday_name', 100);
                $type = self::text($a, 'holiday_type', 100);
                $types = $this->store->read('SELECT holiday_type_id, type_name FROM holiday_types WHERE type_name = ? LIMIT 2'.$lock, [$type]);
                if (count($types) !== 1) {
                    throw new InvalidArgumentException('Choose an existing holiday type from the available holiday types.');
                }
                if (! is_array($a['dates'] ?? null) || ! $a['dates'] || count($a['dates']) > 31) {
                    throw new InvalidArgumentException('Provide between 1 and 31 holiday dates.');
                }
                $dates = array_values(array_unique(array_map([self::class, 'date'], $a['dates'])));
                sort($dates);
                $description = isset($a['description']) && $a['description'] !== '' ? self::text($a, 'description', 1000) : '';
                if (isset($a['recurring_yearly']) && ! is_bool($a['recurring_yearly'])) {
                    throw new InvalidArgumentException('Recurring yearly must be true or false.');
                }
                $recurring = $a['recurring_yearly'] ?? false;
                if ($recurring && count(array_unique(array_map(static fn ($date) => substr($date, 5), $dates))) !== count($dates)) {
                    throw new InvalidArgumentException('A recurring holiday can include each month/day only once.');
                }
                foreach ($dates as $date) {
                    $sql = $recurring ? "SELECT holiday_id FROM holidays WHERE DATE_FORMAT(holiday_date, '%m-%d') = ? LIMIT 1"
                        : "SELECT holiday_id FROM holidays WHERE holiday_date = ? OR (is_recurring_yearly = 1 AND DATE_FORMAT(holiday_date, '%m-%d') = ?) LIMIT 1";
                    if ($this->store->read($sql.$lock, $recurring ? [substr($date, 5)] : [$date, substr($date, 5)])) {
                        throw new InvalidArgumentException('A holiday already exists on '.$date.'. Review it on the Holidays page.');
                    }
                }
                $a = ['holiday_name' => $name, 'holiday_type' => $types[0]['type_name'], 'dates' => $dates, 'description' => $description, 'recurring_yearly' => $recurring];
                $data = $a + ['holiday_type_id' => $types[0]['holiday_type_id']];
                $summary = 'Add '.count($dates).' active holiday(s): '.$name."\nType: ".$types[0]['type_name']."\nDates: ".implode(', ', $dates)."\nRecurring yearly: ".($recurring ? 'Yes' : 'No').($description !== '' ? "\nDescription: ".$description : '');
                break;
            case 'prepare_shift':
                $code = self::text($a, 'shift_code', 32);
                $name = self::text($a, 'name', 64);
                $start = self::text($a, 'start_time', 8);
                $end = self::text($a, 'end_time', 8);
                foreach ([$start, $end] as $time) {
                    if (! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::00)?$/D', $time)) {
                        throw new InvalidArgumentException('Shift times must use HH:MM, for example 08:00.');
                    }
                }
                $start = substr($start, 0, 5);
                $end = substr($end, 0, 5);
                if (! is_bool($a['overnight'] ?? null) || ! is_int($a['break_minutes'] ?? null)) {
                    throw new InvalidArgumentException('Please specify break minutes and whether the shift is overnight.');
                }
                $overnight = $a['overnight'];
                $minutes = $a['break_minutes'];
                if ($start === $end || ($end < $start) !== $overnight) {
                    throw new InvalidArgumentException('The overnight setting must match the start and end times; equal start/end times are not supported.');
                }
                $duration = ((int) substr($end, 0, 2) - (int) substr($start, 0, 2)) * 60 + (int) substr($end, 3, 2) - (int) substr($start, 3, 2) + ($overnight ? 1440 : 0);
                if ($minutes < 0 || $minutes >= $duration) {
                    throw new InvalidArgumentException('Break minutes must be nonnegative and shorter than the shift.');
                }
                if ($this->store->read('SELECT shift_id FROM shifts WHERE shift_code = ? LIMIT 1'.$lock, [$code])) {
                    throw new InvalidArgumentException('That shift code already exists. Choose a new code.');
                }
                $a = $data = ['shift_code' => $code, 'name' => $name, 'start_time' => $start, 'end_time' => $end, 'break_minutes' => $minutes, 'overnight' => $overnight];
                $summary = "Create shift {$code}: {$name}\nHours: {$start}–{$end} (Asia/Manila)\nBreak: {$minutes} minutes\nOvernight: ".($overnight ? 'Yes' : 'No');
                break;
            case 'prepare_leave_approval':
                $employee = $this->employee($a, $locking);
                // Nobody approves their own leave (the same rule as the Leave page, app/Hr3/Leave/leave.php).
                if ((string) $employee['employee_id'] === (string) ($this->identity['employee_id'] ?? '')) {
                    throw new InvalidArgumentException('You cannot approve your own leave. It goes to your approver.');
                }
                $date = self::date($a['date'] ?? null);
                $params = [$employee['employee_id'], $date, $date];
                $sql = "SELECT leave_request_id, employee_id, leave_type_id, start_date, end_date, total_days, status, COALESCE(balance_year, YEAR(start_date)) AS balance_year FROM leave_requests WHERE employee_id = ? AND start_date <= ? AND end_date >= ? AND status = 'Pending'";
                if (isset($a['request_id'])) {
                    if (! is_int($a['request_id']) || $a['request_id'] < 1) {
                        throw new InvalidArgumentException('Provide a valid leave request number.');
                    }
                    $sql .= ' AND leave_request_id = ?';
                    $params[] = $a['request_id'];
                }
                $requests = $this->store->read($sql.' LIMIT 2'.$lock, $params);
                if (! $requests) {
                    throw new InvalidArgumentException('No pending leave request matches that employee and date. Nothing was approved.');
                }
                if (count($requests) !== 1) {
                    throw new InvalidArgumentException('Multiple pending requests match. Please specify the leave request number: '.implode(', ', array_column($requests, 'leave_request_id')).'.');
                }
                $request = $requests[0];
                $balances = $this->store->read('SELECT id, total_days, used_days FROM employee_leave_balance WHERE employee_id = ? AND leave_type_id = ? AND year = ?'.$lock, [$employee['employee_id'], $request['leave_type_id'], (int) $request['balance_year']]);
                $days = (float) $request['total_days'];
                if (count($balances) !== 1 || $days <= 0 || (float) $balances[0]['total_days'] - (float) $balances[0]['used_days'] < $days) {
                    throw new InvalidArgumentException('The request has an unavailable or insufficient leave balance. Review the leave request and balance first.');
                }
                $types = $this->store->read('SELECT leave_name FROM leave_types WHERE leave_type_id = ?', [$request['leave_type_id']]);
                $a = ['employee_name' => $employee['employee_name'], 'employee_id' => $employee['employee_id'], 'date' => $date, 'request_id' => (int) $request['leave_request_id']];
                $data = $request + ['balance_id' => $balances[0]['id']];
                $summary = 'Approve leave request #'.$request['leave_request_id'].' for '.$employee['employee_name']."\nType: ".($types[0]['leave_name'] ?? 'Leave')."\nEntire request: ".$request['start_date'].' through '.$request['end_date']."\nDeduct ".$days.' day(s) from the remaining leave balance.';
                break;
            case 'prepare_shift_assignment':
                $employee = $this->employee($a, $locking);
                $start = self::date($a['start_date'] ?? null);
                $end = self::date($a['end_date'] ?? null);
                $code = self::text($a, 'shift_code', 32);
                $shifts = $this->store->read('SELECT shift_id, shift_code, name, start_time, end_time, break_minutes, is_overnight FROM shifts WHERE shift_code = ? LIMIT 1'.$lock, [$code]);
                if (! $shifts) {
                    throw new InvalidArgumentException('That shift code does not exist. Choose an available shift first.');
                }
                $shift = $shifts[0];
                $weekdays = $a['weekdays'] ?? null;
                if (! is_array($weekdays) || ! $weekdays || count($weekdays) > 7) {
                    throw new InvalidArgumentException('Specify which days of the week to assign.');
                }
                foreach ($weekdays as $day) {
                    if (! is_int($day) || $day < 1 || $day > 7) {
                        throw new InvalidArgumentException('Weekdays must be ISO numbers from 1 (Monday) to 7 (Sunday).');
                    }
                }
                $weekdays = array_values(array_unique($weekdays));
                sort($weekdays);
                $first = new DateTimeImmutable($start);
                $last = new DateTimeImmutable($end);
                if ($last < $first || $first->diff($last)->days > 92) {
                    throw new InvalidArgumentException('Choose an ordered schedule range of at most 93 days.');
                }
                $dates = [];
                for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
                    if (in_array((int) $day->format('N'), $weekdays, true)) {
                        $dates[] = $day->format('Y-m-d');
                    }
                }
                if (! $dates) {
                    throw new InvalidArgumentException('There are no selected weekdays in that date range.');
                }
                $existing = $this->store->read(
                    'SELECT es.work_date, es.shift_id, es.status, s.start_time, s.end_time, s.is_overnight FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?'.$lock,
                    [$employee['employee_id'], $first->modify('-1 day')->format('Y-m-d'), $last->modify('+1 day')->format('Y-m-d')]
                );
                $leaves = $this->store->read("SELECT start_date, end_date FROM leave_requests WHERE employee_id = ? AND status = 'Approved' AND start_date <= ? AND end_date >= ?".$lock, [$employee['employee_id'], $end, $start]);
                $skip = [];
                $insert = [];
                foreach ($dates as $date) {
                    foreach ($leaves as $leave) {
                        if ($date >= $leave['start_date'] && $date <= $leave['end_date']) {
                            throw new InvalidArgumentException('Approved leave conflicts with the assignment on '.$date.'.');
                        }
                    }
                    $same = false;
                    foreach ($existing as $row) {
                        if ($row['work_date'] === $date) {
                            if ($row['shift_id'] !== $shift['shift_id'] || $row['status'] !== 'scheduled') {
                                throw new InvalidArgumentException('An existing schedule or off day conflicts on '.$date.'. Chat will not overwrite it.');
                            }
                            $same = true;
                        } elseif ($row['shift_id'] && $row['status'] === 'scheduled' && self::overlaps($date, $shift, $row['work_date'], $row)) {
                            throw new InvalidArgumentException('An overnight shift overlaps the assignment on '.$date.'.');
                        }
                    }
                    if ($same) {
                        $skip[] = $date;
                    } else {
                        $insert[] = $date;
                    }
                }
                if (! $insert) {
                    throw new InvalidArgumentException('Every selected date already has this shift. No changes are needed.');
                }
                $a = ['employee_name' => $employee['employee_name'], 'employee_id' => $employee['employee_id'], 'shift_code' => $shift['shift_code'], 'start_date' => $start, 'end_date' => $end, 'weekdays' => $weekdays];
                $data = ['employee_id' => $employee['employee_id'], 'shift' => $shift, 'dates' => $insert, 'skipped' => $skip];
                $labels = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                $summary = 'Assign shift '.$shift['shift_code'].' ('.$shift['name'].') to '.$employee['employee_name']."\nHours: ".$shift['start_time'].'–'.$shift['end_time'].' (Asia/Manila); break '.$shift['break_minutes'].' minutes; overnight '.($shift['is_overnight'] ? 'Yes' : 'No')
                    ."\nRange: {$start} through {$end}\nDays: ".implode(', ', array_map(static fn ($day) => $labels[$day], $weekdays))
                    ."\nAdd ".count($insert).' schedule(s): '.implode(', ', $insert)
                    .($skip ? "\nAlready assigned, unchanged: ".implode(', ', $skip) : '');
                break;
            default: throw new InvalidArgumentException('That HR action is unavailable.');
        }

        return ['action' => $action, 'arguments' => $a, 'data' => $data, 'summary' => $summary];
    }

    /**
     * @param array<mixed> $other
     * @param array<mixed> $shift
     */
    private static function overlaps(string $date, array $shift, string $otherDate, array $other): bool
    {
        $zone = new DateTimeZone('Asia/Manila');
        $start = (new DateTimeImmutable($date.' '.$shift['start_time'], $zone))->getTimestamp();
        $end = (new DateTimeImmutable($date.' '.$shift['end_time'], $zone))->getTimestamp() + (! empty($shift['is_overnight']) ? 86400 : 0);
        $otherStart = (new DateTimeImmutable($otherDate.' '.$other['start_time'], $zone))->getTimestamp();
        $otherEnd = (new DateTimeImmutable($otherDate.' '.$other['end_time'], $zone))->getTimestamp() + (! empty($other['is_overnight']) ? 86400 : 0);

        return $start < $otherEnd && $end > $otherStart;
    }

    /**
     * Called only with a server-stored preview after an authenticated button click.
     *
     * @param array<mixed> $proposal
     * @return array<mixed>
     */
    public function confirm(array $proposal, string $token): array
    {
        if (! preg_match('/^[a-f0-9]{32}$/D', $token)) {
            throw new InvalidArgumentException('That action is invalid.');
        }
        $action = $proposal['action'] ?? '';
        if ($this->workflows->supports($action)) {
            $this->workflows->authorize($action);
        } else {
            $this->allowed(in_array($action, ['prepare_holidays', 'prepare_shift'], true));
        }

        return $this->store->transaction(function () use ($proposal, $token): array {
            // Serialize confirmations for this actor; the audit ID makes retries
            // idempotent even if the HTTP response or PHP session write is lost.
            $this->store->read('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE', [$this->identity['user_id']]);
            $saved = $this->store->read('SELECT details FROM user_audit_logs WHERE audit_id = ? AND actor_user_id = ?', [$token, $this->identity['user_id']]);
            if ($saved) {
                return ['reply' => json_decode($saved[0]['details'], true, 32, JSON_THROW_ON_ERROR)['reply']];
            }
            $fresh = $this->build($proposal['action'] ?? '', $proposal['arguments'] ?? [], true);
            if ($fresh !== $proposal) {
                throw new InvalidArgumentException('These records changed after the preview. Ask for a new preview before applying the change.');
            }
            $d = $fresh['data'];
            $extra = '';
            switch ($fresh['action']) {
                case 'prepare_holidays':
                    foreach ($d['dates'] as $date) {
                        $this->store->write(
                            "INSERT INTO holidays (holiday_id, holiday_type_id, holiday_name, holiday_date, description, is_recurring_yearly, status, created_by) VALUES (?, ?, ?, ?, ?, ?, 'Active', ?)",
                            [bin2hex(random_bytes(16)), $d['holiday_type_id'], $d['holiday_name'], $date, $d['description'], (int) $d['recurring_yearly'], $this->identity['user_id']]
                        );
                    }
                    break;
                case 'prepare_shift':
                    $this->store->write(
                        'INSERT INTO shifts (shift_id, shift_code, name, start_time, end_time, break_minutes, is_overnight) VALUES (?, ?, ?, ?, ?, ?, ?)',
                        [bin2hex(random_bytes(16)), $d['shift_code'], $d['name'], $d['start_time'], $d['end_time'], $d['break_minutes'], (int) $d['overnight']]
                    );
                    break;
                case 'prepare_leave_approval':
                    if ($this->store->write("UPDATE leave_requests SET status = 'Approved', approved_by = ?, approved_date = NOW() WHERE leave_request_id = ? AND status = 'Pending'", [$this->identity['employee_id'], $d['leave_request_id']]) !== 1) {
                        throw new InvalidArgumentException('That request is no longer pending.');
                    }
                    if ($this->store->write('UPDATE employee_leave_balance SET used_days = used_days + ? WHERE id = ? AND total_days - used_days >= ?', [(float) $d['total_days'], $d['balance_id'], (float) $d['total_days']]) !== 1) {
                        throw new InvalidArgumentException('The leave balance changed. Please request a new preview.');
                    }
                    ChatbotHr3::leaveDecided($d['leave_request_id'], $this->identity['user_id'] ?? null); // tell the employee, with the days left
                    break;
                case 'prepare_shift_assignment':
                    foreach ($d['dates'] as $date) {
                        $this->store->write("INSERT INTO employee_schedules (schedule_id, employee_id, work_date, shift_id, status) VALUES (?, ?, ?, ?, 'scheduled')", [bin2hex(random_bytes(16)), $d['employee_id'], $date, $d['shift']['shift_id']]);
                    }
                    foreach ($d['dates'] as $date) {
                        ChatbotHr3::scheduleChanged($d['employee_id'], $date, $this->identity['user_id'] ?? null);
                    }
                    break;
                default:
                    $extra = $this->workflows->apply($fresh['action'], $d, $token);
            }
            $reply = "Completed.\n".$fresh['summary'].$extra;
            $details = json_encode(['channel' => 'chatbot', 'action' => $fresh['action'], 'arguments' => $fresh['arguments'], 'reply' => $reply], JSON_THROW_ON_ERROR);
            $this->store->write('INSERT INTO user_audit_logs (audit_id, actor_user_id, action, details) VALUES (?, ?, ?, ?)', [$token, $this->identity['user_id'], 'chatbot.'.$fresh['action'], $details]);

            return ['reply' => $reply];
        });
    }
}
