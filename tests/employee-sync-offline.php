<?php
require __DIR__ . '/../app/Support/employee_sync.php';

// All transports below are local fakes. This test never loads a DB connection.
$employee = [
    'employee_id' => 'offline-123', 'department_id' => 'dept-1', 'department_name' => 'People',
    'first_name' => 'Test', 'last_name' => 'Employee',
    'employment_details' => ['job_title' => 'Coordinator', 'employment_type' => 'Regular'],
];

function expect_unavailable(callable $transport): void
{
    ob_start();
    try {
        hr3_fetch_employee_feed('offline://employee-feed', $transport);
        throw new LogicException('A failed feed was accepted.');
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 502 || strpos($error->getMessage(), 'offline://') !== false) {
            throw new LogicException('Failure must have a safe 502 response.');
        }
    } finally {
        $output = ob_get_clean();
        if ($output !== '') throw new LogicException('Failure leaked PHP output.');
    }
}

foreach ([
    ['status' => 0, 'body' => false],
    ['status' => 503, 'body' => '[]'],
    ['status' => 302, 'body' => '[]'],
    ['status' => 200, 'body' => '<html>Unavailable</html>'],
    ['status' => 200, 'body' => '{"error":"Unavailable"}'],
    ['status' => 200, 'body' => '{}'],
    ['status' => 200, 'body' => 'null'],
    ['status' => 200, 'body' => '[{"employee_id":"incomplete"}]'],
] as $response) {
    expect_unavailable(static fn() => $response);
}
expect_unavailable(static function () { throw new RuntimeException('DNS failure with private details'); });

$invalid = $employee;
$invalid['email'] = ['unexpected'];
expect_unavailable(static fn() => ['status' => 200, 'body' => json_encode([$invalid])]);

$actual = hr3_fetch_employee_feed('offline://employee-feed', static fn() => ['status' => 200, 'body' => json_encode([$employee])]);
if ($actual !== [$employee]) throw new LogicException('Valid feed mapping changed.');
if (hr3_fetch_employee_feed('offline://employee-feed', static fn() => ['status' => 200, 'body' => '[]']) !== []) {
    throw new LogicException('An empty valid feed must be accepted.');
}

// An unsupported local protocol exercises PHP warning suppression without a network request.
ob_start();
try {
    hr3_fetch_employee_feed('hr3-offline-unsupported://no-network');
    throw new LogicException('Unsupported transport was accepted.');
} catch (RuntimeException $error) {
    if ($error->getCode() !== 502) throw $error;
}
if (ob_get_clean() !== '') throw new LogicException('Transport failure leaked a PHP warning.');

// Exercise the actual endpoint with a local failed stream, never a remote request.
class HR3OfflineUnavailableStream
{
    public $context;
    public static bool $called = false;

    public function stream_open($path, $mode, $options, &$openedPath): bool
    {
        self::$called = true;
        $settings = stream_context_get_options($this->context);
        if (($settings['http']['timeout'] ?? null) !== 12 ||
            ($settings['http']['follow_location'] ?? null) !== 0) {
            throw new LogicException('The upstream request needs a timeout and must not follow redirects.');
        }
        trigger_error('Offline simulated DNS failure with private server details', E_USER_WARNING);
        return false;
    }
}

session_save_path(sys_get_temp_dir());
session_id('hr3-offline-test-' . bin2hex(random_bytes(6)));
session_start();
$_SESSION['user_id'] = 'offline-test';
// Syncing employees needs employee.edit with all scope (page access gate); permissions already loaded this session.
$_SESSION['rbac_loaded'] = true;
$_SESSION['permissions'] = ['employee.edit' => 'all'];
$sessionFile = session_save_path() . '/sess_' . session_id();
stream_wrapper_unregister('https');
stream_wrapper_register('https', HR3OfflineUnavailableStream::class);
ob_start();
require __DIR__ . '/../public/employee/syncEmployee.php';
$body = ob_get_clean();
stream_wrapper_restore('https');
unlink($sessionFile);

$response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
if (!HR3OfflineUnavailableStream::$called || http_response_code() !== 502 || $response['success'] !== false) {
    throw new LogicException('An unavailable source must return actual HTTP 502 JSON.');
}
if (strpos($body, 'private server details') !== false || strpos($body, '<br') !== false) {
    throw new LogicException('Endpoint exposed a raw PHP warning.');
}
foreach (get_included_files() as $included) {
    if (basename($included) === 'dbEmployee.php' ||
        strpos($included, DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR) !== false) {
        throw new LogicException('The database must not be loaded when the source is unavailable.');
    }
}

echo "Offline employee feed checks passed.\n";
