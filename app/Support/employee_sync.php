<?php
/** Fetch and validate the HR1 feed before opening the employee database. */
function hr3_fetch_employee_feed(string $url, ?callable $transport = null): array
{
    if ($transport === null) {
        $transport = static function (string $requestUrl): array {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 12,
                    'ignore_errors' => true,
                    'follow_location' => 0,
                    'header' => "Accept: application/json\r\n",
                ],
            ]);

            // DNS, TLS and timeout failures belong in the JSON response, not PHP HTML.
            set_error_handler(static function (): bool { return true; });
            try {
                $body = file_get_contents($requestUrl, false, $context);
            } finally {
                restore_error_handler();
            }

            $status = 0;
            foreach ($http_response_header ?? [] as $header) {
                if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', $header, $match)) {
                    $status = (int) $match[1];
                }
            }
            return ['body' => $body, 'status' => $status];
        };
    }

    try {
        $response = $transport($url);
    } catch (Throwable $error) {
        throw new RuntimeException('Employee source is unavailable. Please try again later.', 502);
    }

    if (!is_array($response) || ($response['status'] ?? 0) < 200 ||
        ($response['status'] ?? 0) >= 300 || !is_string($response['body'] ?? null)) {
        throw new RuntimeException('Employee source is unavailable. Please try again later.', 502);
    }

    try {
        $employees = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new RuntimeException('Employee source returned invalid data. Please try again later.', 502);
    }

    if (!is_array($employees) || substr(ltrim($response['body']), 0, 1) !== '[') {
        throw new RuntimeException('Employee source returned invalid data. Please try again later.', 502);
    }

    foreach ($employees as $employee) {
        if (!is_array($employee) || !is_array($employee['employment_details'] ?? null)) {
            throw new RuntimeException('Employee source returned invalid data. Please try again later.', 502);
        }
        foreach (['employee_id', 'department_id', 'department_name', 'first_name', 'last_name'] as $field) {
            if (!isset($employee[$field]) || !is_scalar($employee[$field]) || trim((string) $employee[$field]) === '') {
                throw new RuntimeException('Employee source returned invalid data. Please try again later.', 502);
            }
        }
        foreach (['job_title', 'employment_type'] as $field) {
            if (!isset($employee['employment_details'][$field]) ||
                !is_scalar($employee['employment_details'][$field]) || trim((string) $employee['employment_details'][$field]) === '') {
                throw new RuntimeException('Employee source returned invalid data. Please try again later.', 502);
            }
        }
        foreach (['middle_name', 'date_of_birth', 'hire_date', 'gender', 'email', 'contact_number', 'status'] as $field) {
            if (isset($employee[$field]) && !is_scalar($employee[$field])) {
                throw new RuntimeException('Employee source returned invalid data. Please try again later.', 502);
            }
        }
        if (isset($employee['employment_details']['basic_salary']) &&
            !is_scalar($employee['employment_details']['basic_salary'])) {
            throw new RuntimeException('Employee source returned invalid data. Please try again later.', 502);
        }
    }

    return $employees;
}
