<?php

/**
 * Shared helpers for the HR1 / HR2 / HR4 modules: database, forms, uploads,
 * audit log, notifications, email and the page shell.
 *
 * Protected pages:  require bootstrap/app.php first, then this file.
 * Careers pages:    require app/Hr1/Recruitment/careers.php (it loads this file).
 */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';
require_once APP_ROOT . '/app/System/navigation.php';
require_once APP_ROOT . '/app/System/rbac.php';
require_once APP_ROOT . '/app/System/crypto.php';
require_once APP_ROOT . '/app/System/env.php';
require_once APP_ROOT . '/app/System/db.php';
require_once APP_ROOT . '/app/Shared/Notifications/notification-writer.php';
require_once APP_ROOT . '/app/System/step-up.php';

date_default_timezone_set('Asia/Manila');

/* Database: hr_db(), hr_q(), hr_all(), hr_one(), hr_val(), hr_exec() and hr_tx() live in app/System/db.php. */

function hr_uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

function hr_setting(string $key, float $default = 0.0): float
{
    static $settings = null;
    if ($settings === null) {
        $settings = [];
        foreach (hr_all('SELECT setting_key, value FROM payroll_settings') as $row) {
            $settings[$row['setting_key']] = (float) $row['value'];
        }
    }
    return $settings[$key] ?? $default;
}

/* ======================================================================
 * Requests, forms and messages
 * ==================================================================== */

function hr_e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function hr_is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Trimmed string from POST (or GET when not posting). */
function hr_in(string $key, string $default = ''): string
{
    $source = hr_is_post() ? $_POST : $_GET;
    $value = $source[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function hr_get(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function hr_num(string $key, float $default = 0.0): float
{
    $value = hr_in($key, '');
    return is_numeric($value) ? (float) $value : $default;
}

function hr_date_in(string $key): ?string
{
    $value = hr_in($key);
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : null;
}

function hr_csrf_token(): string
{
    if (empty($_SESSION['hr_csrf'])) {
        $_SESSION['hr_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['hr_csrf'];
}

function hr_csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . hr_e(hr_csrf_token()) . '">';
}

/** Stop a POST that does not carry this session's form token. */
function hr_csrf_check(): void
{
    $sent = $_POST['_token'] ?? '';
    if (!is_string($sent) || !hash_equals(hr_csrf_token(), $sent)) {
        http_response_code(400);
        exit('This form expired. Go back, refresh the page and try again.');
    }
}

/** $type: success | info | warning | danger | dev (local-only link). */
function hr_flash(string $type, string $message, ?string $link = null): void
{
    $_SESSION['hr_flash'][] = ['type' => $type, 'message' => $message, 'link' => $link];
}

function hr_render_flashes(): void
{
    $messages = $_SESSION['hr_flash'] ?? [];
    unset($_SESSION['hr_flash']);
    $GLOBALS['hr_rendered_flashes'] = $messages; // an open edit modal repeats the errors (hr_edit_modal_open)
    foreach ($messages as $flash) {
        $type = in_array($flash['type'], ['success', 'info', 'warning', 'danger', 'dev'], true) ? $flash['type'] : 'info';
        echo '<div class="hr-alert hr-alert-' . $type . '" role="' . ($type === 'danger' ? 'alert' : 'status') . '">'
            . ($type === 'dev' ? '<strong>Local dev mode:</strong> ' : '') . hr_e($flash['message']);
        if (!empty($flash['link'])) {
            echo ' <a href="' . hr_e($flash['link']) . '" data-native-navigation>' . hr_e($flash['link']) . '</a>';
        }
        echo '</div>';
    }
}

/**
 * An add/edit form in the shared ui-modal. Place it after hr_shell_close(), filled for the
 * record in ?edit= (open) or with the new-record defaults (hidden). Links made with
 * hr_edit_attrs() open it at once (components.js); Cancel, Escape and the backdrop close it.
 * Errors from a failed save are shown inside the open modal: $error from a save handled on
 * the same request, plus any error flashes after a save that redirected back to ?edit=.
 */
function hr_edit_modal_open(string $id, string $title, bool $open = true, string $error = ''): void
{
    echo '<div id="' . hr_e($id) . '" class="ui-modal ui-modal-form fixed inset-0 bg-black/50 items-center justify-center z-50' . ($open ? '' : ' hidden') . '" data-ui-modal data-edit-dialog aria-labelledby="' . hr_e($id) . 'Title" role="dialog" aria-modal="true" tabindex="-1">'
        . '<div class="ui-modal-panel"><h2 class="ui-modal-header" id="' . hr_e($id) . 'Title">' . hr_e($title) . '</h2>';
    if (!$open) {
        return;
    }
    if ($error !== '') {
        echo '<p class="hr-alert hr-alert-danger" role="alert">' . hr_e($error) . '</p>';
    }
    foreach ($GLOBALS['hr_rendered_flashes'] ?? [] as $flash) {
        if (in_array($flash['type'], ['danger', 'warning'], true)) {
            echo '<p class="hr-alert hr-alert-' . $flash['type'] . '" role="alert">' . hr_e($flash['message']) . '</p>';
        }
    }
}

function hr_edit_modal_footer(string $closeUrl, string $saveLabel = 'Save'): string
{
    return '<div class="ui-modal-footer"><a class="ui-button ui-button-secondary" data-ui-modal-close href="' . hr_e($closeUrl) . '">Cancel</a>'
        . '<button class="ui-button ui-button-primary" type="submit">' . hr_e($saveLabel) . '</button></div>';
}

function hr_edit_modal_close(): void
{
    echo '</div></div>';
}

/**
 * Attributes for an Add or Edit link (keep its ?edit= href): open $modalId filled with $values,
 * keyed by field name. Optional keys: __lock (read-only field names), __show (data-edit-show
 * notes to show), __labels (option labels for values the select no longer lists).
 */
function hr_edit_attrs(string $modalId, string $title, array $values): string
{
    return ' data-edit-modal="' . hr_e($modalId) . '" data-edit-title="' . hr_e($title) . '" data-edit-values="'
        . hr_e((string) json_encode($values, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) . '"';
}

function hr_redirect(string $url): void
{
    header('Location: ' . $url, true, 303);
    exit;
}

/** Current page URL (without query) plus the given query values. */
function hr_self(array $query = []): string
{
    $path = strtok($_SERVER['REQUEST_URI'] ?? '', '?') ?: '';
    return $path . ($query ? '?' . http_build_query($query) : '');
}

/** Local development mode, from APP_ENV in .env (never from the Host header). */
function hr_is_local(): bool
{
    return app_is_local_env();
}

/** Absolute URL for links sent by email: BASE_URL from .env, never the request's Host header (see app_app_origin()). */
function hr_absolute_url(string $path): string
{
    return app_app_origin() . app_url($path);
}

/* ======================================================================
 * Formatting
 * ==================================================================== */

function hr_money($amount): string
{
    return '₱' . number_format((float) $amount, 2);
}

function hr_date(?string $value, string $format = 'M j, Y'): string
{
    if (!$value || str_starts_with($value, '0000')) {
        return '—';
    }
    $time = strtotime($value);
    return $time ? date($format, $time) : '—';
}

function hr_datetime(?string $value): string
{
    return hr_date($value, 'M j, Y g:i A');
}

const HR_BADGE_TONES = [
    'success' => ['Approved', 'Active', 'Verified', 'Completed', 'Hired', 'Accepted', 'Released', 'Published', 'Cleared', 'Present', 'Ready now', 'Done', 'Regularize', 'Hire', 'Ready', 'Acknowledged', 'Inside',
                  'Accredited', 'Received', 'Paid', 'Posted', 'Matched', 'In use', 'Within budget', 'Good', 'Billed / Closed', 'Confirmed', 'Checked in', 'Checked out', 'Clean', 'Inspected',
                  'Available', 'Served', 'Seated', 'Charged to room', 'Resolved', 'Fixed', 'Claimed', 'Shipped'],
    'warning' => ['Pending', 'Submitted', 'Due', 'Pending Approval', 'Screening', 'Scheduled', 'Computed', 'Clearance', 'Enrolled', 'Invited', 'Assessment', 'Hold', 'Medium', '1-2 years', 'Required', 'Conflict', 'Expected', 'Filed late', 'Self-review', 'Manager review',
                  'Budget check', 'Pending approval', 'Partially received', 'Partially issued', 'Partially paid', 'Unpaid', 'In progress', 'Under repair', 'Low stock', 'Fair', 'Dirty',
                  'For Approval', 'Requested', 'Reopened', 'No PO', 'Preparing', 'Inquiry', 'Under maintenance', 'Reported', 'For disposal'],
    'danger'  => ['Rejected', 'Declined', 'Terminated', 'Failed', 'Absent', 'Cancelled', 'Expired', 'No-show', 'Withdrawn', 'Returned', 'High', 'Reject', 'Do not regularize', 'Overdue',
                  'Blacklisted', 'Urgent', 'Over budget', 'Out of stock', 'Poor', 'Lost', 'Out of order', 'Out of service'],
    'info'    => ['New', 'Shortlisted', 'Interview', 'Offer', 'Sent', 'Open', 'Draft', 'Low', '3+ years', 'Goal setting', 'Issued', 'Ordered', 'In storage', 'Repair', 'Preventive',
                  'Approved - Pending Confirmation', 'Confirmed / Endorsed', 'Initiated', 'Endorsed', 'Dispatched', 'On trip', 'Booked', 'Explained'],
    'purple'  => ['Filled', 'Closed', 'Waived', 'Archived', 'Left', 'Disposed', 'Inactive', 'Void', 'Dismissed', 'Stopped', 'Not found'],
];

const HR_BADGE_LABELS = [
    'Pending Approval' => 'Pending', 'Pending approval' => 'Pending',
    // Diagnostic Scheduling keeps its own step names (For Approval → … → Billed / Closed) from the FSR process.
    'Request' => 'Requested', 'Done' => 'Completed',
    'sent' => 'Sent', 'failed' => 'Failed', 'pending' => 'Pending',
];

function hr_badge(?string $status): string
{
    $status = (string) $status;
    $label = HR_BADGE_LABELS[$status] ?? $status;
    $tone = 'neutral';
    foreach (HR_BADGE_TONES as $name => $values) {
        if (in_array($label, $values, true)) {
            $tone = $name;
            break;
        }
    }
    return '<span class="hr-badge hr-badge-' . $tone . '">' . hr_e($label === '' ? '—' : $label) . '</span>';
}

/** <option> tags for a plain list of values (value = label). */
function hr_options(array $values, $selected = null, bool $blank = false, string $blankLabel = 'Select…'): string
{
    return hr_options_map(array_combine(array_values($values), array_values($values)) ?: [], $selected, $blank, $blankLabel);
}

/** <option> tags for [value => label] (keys may be numeric IDs). */
function hr_options_map(array $values, $selected = null, bool $blank = false, string $blankLabel = 'Select…'): string
{
    $html = $blank ? '<option value="">' . hr_e($blankLabel) . '</option>' : '';
    foreach ($values as $value => $label) {
        $html .= '<option value="' . hr_e($value) . '"' . ((string) $selected === (string) $value ? ' selected' : '') . '>' . hr_e($label) . '</option>';
    }
    return $html;
}

/* ======================================================================
 * People and scope
 * ==================================================================== */

function hr_me(): array
{
    return [
        'user_id' => $_SESSION['user_id'] ?? null,
        'employee_id' => $_SESSION['employee_id'] ?? null,
        'department_id' => $_SESSION['department_id'] ?? null,
        'name' => $_SESSION['user_name'] ?? 'User',
    ];
}

/** One employee with department, position, contract and status names. */
function hr_employee(?string $employeeId): ?array
{
    if (!$employeeId) {
        return null;
    }
    return hr_one(
        "SELECT e.*, CONCAT(e.first_name, ' ', e.last_name) AS full_name, d.name AS department_name,
                p.title AS position_title, p.grade AS position_grade, c.name AS contract_name, s.name AS status_name,
                u.email AS user_email, u.is_active AS user_active
           FROM employees e
           LEFT JOIN departments d ON d.department_id = e.department_id
           LEFT JOIN positions p ON p.position_id = e.position_id
           LEFT JOIN contract_types c ON c.contract_type_id = e.contract_type_id
           LEFT JOIN employee_statuses s ON s.status_id = e.status
           LEFT JOIN users u ON u.user_id = e.user_id
          WHERE e.employee_id = ?",
        [$employeeId]
    );
}

/** Record owner info for hr_can() checks. */
function hr_target(?array $row, array $assigned = []): array
{
    return [
        'employee_id' => $row['employee_id'] ?? null,
        'department_id' => $row['department_id'] ?? null,
        'assigned_employee_ids' => $assigned,
    ];
}

/**
 * SQL condition limiting rows to what the user's scope for $permission allows.
 * $alias must expose employee_id and department_id columns.
 */
function hr_scope_filter(string $permission, string $alias = 'e'): array
{
    $me = $_SESSION['employee_id'] ?? '';
    switch (hr_scope($permission)) {
        case 'all':
            return ['1 = 1', []];
        case 'department':
            return ["({$alias}.department_id = ? OR {$alias}.employee_id = ?)", [$_SESSION['department_id'] ?? '', $me]];
        case 'own':
            return ["{$alias}.employee_id = ?", [$me]];
        default:
            return ['1 = 0', []];
    }
}

/** Employees the user may pick for $permission (active ones by default). */
function hr_employee_list(?string $permission = null, bool $activeOnly = true): array
{
    [$where, $params] = $permission ? hr_scope_filter($permission) : ['1 = 1', []];
    return hr_all(
        "SELECT e.employee_id, e.employee_code, e.department_id, e.user_id, e.salary_amount,
                CONCAT(e.first_name, ' ', e.last_name) AS full_name, d.name AS department_name, p.title AS position_title
           FROM employees e
           LEFT JOIN departments d ON d.department_id = e.department_id
           LEFT JOIN positions p ON p.position_id = e.position_id
          WHERE $where" . ($activeOnly ? ' AND e.status IN (1, 2)' : '') . '
          ORDER BY e.first_name, e.last_name',
        $params
    );
}

function hr_employee_options(?string $permission = null, $selected = null, bool $activeOnly = true): string
{
    $html = '<option value="">Select employee…</option>';
    foreach (hr_employee_list($permission, $activeOnly) as $row) {
        $label = $row['full_name'] . ' · ' . ($row['department_name'] ?? 'No department');
        $html .= '<option value="' . hr_e($row['employee_id']) . '"' . ((string) $selected === $row['employee_id'] ? ' selected' : '') . '>' . hr_e($label) . '</option>';
    }
    return $html;
}

function hr_department_options($selected = null, bool $blank = true): string
{
    $rows = hr_all('SELECT department_id, name FROM departments ORDER BY name');
    return hr_options_map(array_column($rows, 'name', 'department_id'), $selected, $blank, 'Select department…');
}

function hr_position_options($selected = null, bool $blank = true): string
{
    $rows = hr_all("SELECT p.position_id, CONCAT(p.title, IFNULL(CONCAT(' · ', d.name), '')) AS label
                      FROM positions p LEFT JOIN departments d ON d.department_id = p.department_id
                     ORDER BY p.title");
    return hr_options_map(array_column($rows, 'label', 'position_id'), $selected, $blank, 'Select position…');
}

/** The department a position belongs to, or null when it is open to every department. */
function hr_employee_position_department_scope(array $position): ?string
{
    $departmentId = trim((string) ($position['department_id'] ?? ''));
    return $departmentId !== '' ? $departmentId : null;
}

function hr_employee_position_matches_department(array $position, string $departmentId): bool
{
    $scope = hr_employee_position_department_scope($position);
    return $scope === null || $scope === $departmentId;
}

function hr_contract_type_id(string $name): ?string
{
    return hr_val('SELECT contract_type_id FROM contract_types WHERE name = ? LIMIT 1', [$name]);
}

function hr_probationary_contract_type_id(): ?string
{
    return hr_val("SELECT contract_type_id FROM contract_types WHERE system_key = 'probationary' AND is_active = 1 LIMIT 1")
        ?? hr_val("SELECT contract_type_id FROM contract_types WHERE is_probationary = 1 AND is_active = 1 ORDER BY name LIMIT 1");
}

function hr_regular_contract_type_id(): ?string
{
    return hr_val("SELECT contract_type_id FROM contract_types WHERE system_key = 'regular' AND is_active = 1 LIMIT 1")
        ?? hr_contract_type_id('Regular');
}

/** Business-owned dropdowns that can be safely edited without changing workflow statuses or regulated values. */
function hr_configurable_type_groups(): array
{
    return [
        'appraisal_cycle' => ['label' => 'Appraisal cycle types', 'permission' => 'performance.manage', 'uses' => [['appraisal_cycles', 'cycle_type']]],
        'recognition_badge' => ['label' => 'Recognition badges', 'permission' => 'recognition.moderate', 'uses' => [['recognitions', 'badge']]],
        'legal_type' => ['label' => 'Legal item types', 'permission' => 'legal.manage', 'uses' => [['legal_matters', 'type']], 'behaviors' => ['document' => 'Contract, permit or license', 'case' => 'Legal case']],
        'restaurant_category' => ['label' => 'Menu categories', 'permission' => 'menu.manage', 'uses' => [['rest_menu_items', 'category']], 'behaviors' => ['Food' => 'Food', 'Beverage' => 'Beverage']],
        'vehicle_type' => ['label' => 'Vehicle types', 'permission' => 'vehicle.manage', 'uses' => [['fleet_vehicles', 'type']]],
        'vehicle_fuel' => ['label' => 'Vehicle fuel types', 'permission' => 'vehicle.manage', 'uses' => [['fleet_vehicles', 'fuel_type']]],
        'fleet_trip_type' => ['label' => 'Fleet trip types', 'permission' => 'vehicle.manage', 'uses' => [['fleet_trips', 'trip_type']], 'behaviors' => ['standard' => 'Standard trip', 'guest_transfer' => 'Guest transfer (adds charge to guest folio)']],
        'record_category' => ['label' => 'Records categories', 'permission' => 'records.manage', 'uses' => [['records_documents', 'category']]],
        'facility_type' => ['label' => 'Facility types', 'permission' => 'facility.manage', 'uses' => [['facilities', 'type']]],
        'visitor_id_type' => ['label' => 'Visitor ID types', 'permission' => 'visitor.manage', 'uses' => [['visitors', 'id_type']]],
        'supplier_category' => ['label' => 'Supplier categories', 'permission' => 'supplier.manage', 'uses' => [['suppliers', 'category']]],
        'asset_category' => ['label' => 'Asset categories', 'permission' => 'asset.manage', 'uses' => [['assets', 'category']]],
        'banquet_event_type' => ['label' => 'Banquet event types', 'permission' => 'banquet.manage', 'uses' => [['rest_events', 'event_type']], 'behaviors' => ['Individual' => 'Individual customer', 'Corporate' => 'Corporate customer']],
        'competency_category' => ['label' => 'Competency categories', 'permission' => 'competency.manage', 'uses' => [['competencies', 'category']]],
        'customer_type' => ['label' => 'Customer types', 'permission' => 'receivables.manage', 'uses' => [['fin_customers', 'type']]],
        'announcement_category' => ['label' => 'Announcement types', 'permission' => 'announcement.manage', 'uses' => [['announcements', 'category']]],
        'lost_item_category' => ['label' => 'Lost & Found item categories', 'permission' => 'lostfound.manage', 'uses' => [['lost_items', 'category'], ['lost_inquiries', 'category']], 'behaviors' => ['standard' => 'Standard (shelf)', 'valuable' => 'Valuable (safe, seal number, two people)', 'cash' => 'Cash (turned over to FIN)', 'perishable' => 'Perishable (kept 1 day)']],
        'housekeeping_task' => ['label' => 'Housekeeping task types', 'permission' => 'housekeeping.manage', 'uses' => [['hotel_hk_tasks', 'kind']], 'behaviors' => ['standard' => 'Standard cleaning task', 'deep_clean' => 'Deep clean (marks room dirty)', 'turndown' => 'Turndown (does not mark room clean)']],
        'shift_request_type' => [
            'label' => 'Shift request types', 'permission' => 'schedule.manage', 'minimum_scope' => 'department',
            'uses' => [],
            'max_length' => 32, 'description' => true,
            'mirror' => ['table' => 'request_types', 'id' => 'type_id', 'name' => 'type_name', 'description' => 'description', 'behavior' => 'behavior_key', 'active' => 'is_active', 'updated_at' => 'updated_at'],
            'usage_refs' => [['table' => 'employee_shift_requests', 'column' => 'request_type_id']],
            'behaviors' => [
                'extra_shift' => 'Work an extra shift',
                'day_off' => 'Change of rest day',
                'swap' => 'Swap shifts with a co-worker',
                'half_day' => 'Half-day leave (redirect to leave request)',
            ],
            'inactive_behaviors' => ['half_day'],
        ],
        'claim_event_type' => [
            'label' => 'Claim event types', 'permission' => 'claims.approve', 'minimum_scope' => 'department',
            'uses' => [],
            'description' => true,
            'mirror' => ['table' => 'claim_event_types', 'id' => 'event_type_id', 'name' => 'event_name', 'description' => 'description', 'active' => 'is_active'],
            'usage_refs' => [['table' => 'claims', 'column' => 'event_type_id']],
        ],
    ];
}

function hr_configurable_type_values(string $group, ?string $preserveInactive = null): array
{
    if (!isset(hr_configurable_type_groups()[$group])) {
        return [];
    }
    $rows = hr_all(
        'SELECT name FROM hr_configurable_types WHERE group_key = ? AND (is_active = 1 OR name = ?) ORDER BY sort_order, name',
        [$group, $preserveInactive ?? '']
    );
    return array_values(array_column($rows, 'name'));
}

function hr_configurable_type_is_active(string $group, string $name): bool
{
    return $name !== '' && (bool) hr_val('SELECT 1 FROM hr_configurable_types WHERE group_key = ? AND name = ? AND is_active = 1', [$group, $name]);
}

function hr_configurable_type_behavior(string $group, string $name): ?string
{
    return $name !== '' ? hr_val('SELECT behavior_key FROM hr_configurable_types WHERE group_key = ? AND name = ? LIMIT 1', [$group, $name]) : null;
}

function hr_configurable_type_system_name(string $group, string $key): ?string
{
    return hr_val('SELECT name FROM hr_configurable_types WHERE group_key = ? AND system_key = ? AND is_active = 1 LIMIT 1', [$group, $key]);
}

function hr_configurable_type_usage(string $group, string $name): int
{
    $spec = hr_configurable_type_groups()[$group] ?? null;
    if (!$spec || $name === '') {
        return 0;
    }
    $count = 0;
    foreach ($spec['uses'] as [$table, $column]) {
        // Table and column names come only from the fixed registry above.
        $count += (int) hr_val("SELECT COUNT(*) FROM `$table` WHERE `$column` = ?", [$name]);
    }
    if (!empty($spec['usage_refs'])) {
        $id = hr_val('SELECT type_id FROM hr_configurable_types WHERE group_key = ? AND name = ? LIMIT 1', [$group, $name]);
        if ($id !== null) {
            foreach ($spec['usage_refs'] as $ref) {
                // The identifier columns are fixed in the registry above; each live HR3 record keeps the shared type ID.
                $count += (int) hr_val('SELECT COUNT(*) FROM `' . $ref['table'] . '` WHERE `' . $ref['column'] . '` = ?', [$id]);
            }
        }
    }
    return $count;
}

/* ======================================================================
 * Audit log and the shared ATIERA notification center
 * ==================================================================== */

/**
 * Named audit entry for the HR1/HR2/HR4 pages (see app/System/audit.php).
 * $options: description, before, after, status (see app_audit()).
 */
function hr_audit(string $action, array $details = [], ?string $targetUserId = null, array $options = []): void
{
    require_once APP_ROOT . '/app/System/audit.php';
    // Called with app_audit()'s options (a 'description' and the keys app_audit() reads): pass them on as they are,
    // so the description reaches the audit trail instead of ending up inside the details.
    $optionKeys = ['description', 'details', 'before', 'after', 'target_user_id', 'actor', 'module', 'status'];
    if (isset($details['description']) && !array_diff(array_keys($details), $optionKeys)) {
        app_audit($action, $details + ['target_user_id' => $targetUserId] + $options);
        return;
    }
    app_audit($action, ['details' => $details, 'target_user_id' => $targetUserId] + $options);
}

/**
 * Show a message in one person's header bell. $role must be 'employee' (with $recipientUserId): notifications
 * are personal; to reach the people who approve or do something, use hr_notify_permission().
 * $needsAction: work waiting for this person; it shows in the bell even if they turned the bell off for the department.
 */
function hr_notify(string $role, ?string $recipientUserId, ?string $departmentId, string $source, string $sourceId, string $title, string $message, bool $alerts = true, bool $needsAction = false): void
{
    try {
        app_notification_write(hr_db(), $role, $recipientUserId, $departmentId, $source, $sourceId, $title, $message, $alerts, $needsAction);
    } catch (Throwable $error) {
        error_log('Notification write failed: ' . $error->getMessage());
    }
}

/**
 * RBAC notification: one personal bell notification for every active user whose permission
 * covers the event: scope "all", or scope "department" when the event is in their department.
 * The person who caused the event is not notified. Returns how many people were notified.
 *
 * Options:
 *   'scope'  => 'department'  only people whose permission is limited to that department (the
 *                             department head), not everyone with company-wide access.
 *   'alerts' => false         bell only: no email or Discord alert.
 *   'once'   => true          skip people who already have this notification (same type and ID),
 *                             so a reminder job can run more than once a day safely.
 *   'action' => false         news, not work waiting for them (default: work, which always shows in the bell
 *                             even if the person turned the bell off for that department).
 */
function hr_notify_permission(string $permission, ?string $departmentId, string $source, string $sourceId, string $title, string $message, array $options = []): int
{
    try {
        $rows = hr_all(
            "SELECT ur.user_id, rp.scope, e.department_id
               FROM user_roles ur
               JOIN role_permissions rp ON rp.role_id = ur.role_id
               JOIN permissions p ON p.permission_id = rp.permission_id AND p.name = ?
               JOIN users u ON u.user_id = ur.user_id AND u.is_active = 1
               LEFT JOIN employees e ON e.user_id = ur.user_id",
            [$permission]
        );
        $onlyScope = $options['scope'] ?? null;
        $recipients = [];
        foreach ($rows as $row) {
            $covers = $row['scope'] === 'all'
                || ($row['scope'] === 'department' && $departmentId !== null && $row['department_id'] === $departmentId);
            if ($covers && ($onlyScope === null || $row['scope'] === $onlyScope) && $row['user_id'] !== ($_SESSION['user_id'] ?? null)) {
                $recipients[$row['user_id']] = true;
            }
        }
        if (!empty($options['once']) && $recipients) {
            $already = hr_all(
                "SELECT DISTINCT recipient_id FROM notifications WHERE source_table = ? AND source_id = ? AND recipient_role = 'employee'",
                [substr($source, 0, 50), substr($sourceId, 0, 100)]
            );
            foreach ($already as $row) {
                unset($recipients[$row['recipient_id']]);
            }
        }
        $alerts = (bool) ($options['alerts'] ?? true);
        $needsAction = (bool) ($options['action'] ?? true);
        foreach (array_slice(array_keys($recipients), 0, 200) as $userId) {
            hr_notify('employee', $userId, $departmentId, $source, $sourceId, $title, $message, $alerts, $needsAction);
        }
        return count($recipients);
    } catch (Throwable $error) {
        error_log('HR permission notification failed: ' . $error->getMessage());
        return 0;
    }
}

/* ======================================================================
 * Email. On localhost nothing is sent: the link is shown on screen instead,
 * the same way the login page's "LOCAL DEV MODE" works.
 * ==================================================================== */

function hr_send_link_email(string $to, string $subject, string $intro, string $buttonLabel, string $url): void
{
    $sent = false;
    if (!hr_is_local()) {
        $sent = hr_send_mail(
            $to,
            $subject,
            '<p>' . hr_e($intro) . '</p><p><a href="' . hr_e($url) . '" style="display:inline-block;padding:10px 18px;background:#315b99;color:#fff;border-radius:8px;text-decoration:none">'
            . hr_e($buttonLabel) . '</a></p><p style="color:#68758b;font-size:13px">' . hr_e($url) . '</p>'
        );
    }
    if (!$sent) {
        error_log("HR email not sent to $to ($subject): $url");
        hr_flash('dev', "Email to $to was not sent. Use this link instead:", $url);
    }
}

function hr_send_mail(string $to, string $subject, string $html): bool
{
    return hr_send_mail_to([$to], [], $subject, $html);
}

/**
 * Send one email to several people. $attachments: [absolute file path => file name shown in the email].
 * Returns false (and logs why) when mail is not configured or sending fails.
 */
function hr_send_mail_to(array $to, array $cc, string $subject, string $html, array $attachments = []): bool
{
    try {
        require_once APP_ROOT . '/vendor/autoload.php';
        if (class_exists('Dotenv\\Dotenv')) {
            Dotenv\Dotenv::createImmutable(APP_ROOT)->safeLoad();
        }
        $host = $_ENV['MAIL_HOST'] ?? getenv('MAIL_HOST');
        $user = $_ENV['MAIL_USERNAME'] ?? getenv('MAIL_USERNAME');
        $pass = $_ENV['MAIL_PASSWORD'] ?? getenv('MAIL_PASSWORD');
        if (!$host || !$user || !$pass) {
            return false;
        }
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = $pass;
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = (int) (($_ENV['MAIL_PORT'] ?? getenv('MAIL_PORT')) ?: 587);
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($user, ($_ENV['MAIL_FROM_NAME'] ?? getenv('MAIL_FROM_NAME')) ?: 'ATIERA HR');
        foreach ($to as $address) {
            $mail->addAddress($address);
        }
        foreach ($cc as $address) {
            $mail->addCC($address);
        }
        foreach ($attachments as $path => $name) {
            $mail->addAttachment($path, $name);
        }
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->send();
        return true;
    } catch (Throwable $error) {
        error_log('HR mail failed: ' . $error->getMessage());
        return false;
    }
}

/* ======================================================================
 * Private uploads: storage/private/hr/<folder>/<year>/<random>.<ext>
 * Never under public/. Served only through permission-checked handlers.
 * ==================================================================== */

const HR_UPLOAD_TYPES = [
    'pdf'  => ['application/pdf'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
];

function hr_private_path(string $relative = ''): string
{
    return APP_ROOT . '/storage/private/hr' . ($relative === '' ? '' : '/' . ltrim($relative, '/'));
}

/** Re-encode uploaded photos so metadata and data appended after the image are discarded. */
function hr_normalize_uploaded_image(string $path, string $extension): void
{
    $size = @getimagesize($path);
    $webpType = defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : -1;
    $supported = [IMAGETYPE_JPEG, IMAGETYPE_PNG];
    if (strtolower($extension) === 'webp' && $webpType > 0) {
        $supported[] = $webpType;
    }
    if (!$size || !in_array($size[2], $supported, true)
        || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > 40000000) {
        throw new RuntimeException('That image is invalid or too large to process. Please save it as a JPG or PNG and try again.');
    }
    if (!function_exists('imagecreatefromjpeg') || !function_exists('imagecreatefrompng')
        || ($size[2] === $webpType && !function_exists('imagecreatefromwebp'))) {
        throw new RuntimeException('Photo uploads need the PHP GD extension enabled so hidden photo data can be removed.');
    }
    $image = match ($size[2]) {
        IMAGETYPE_PNG => @imagecreatefrompng($path),
        $webpType => @imagecreatefromwebp($path),
        default => @imagecreatefromjpeg($path),
    };
    if (!$image) {
        throw new RuntimeException('That image could not be read. Please upload a JPG or PNG photo.');
    }
    if ($size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') && function_exists('imagerotate')) {
        $exif = @exif_read_data($path);
        $rotated = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };
        if ($rotated) {
            imagedestroy($image);
            $image = $rotated;
        }
    }
    if ($size[2] === IMAGETYPE_PNG) {
        imagealphablending($image, false);
        imagesavealpha($image, true);
    }
    $saved = match ($size[2]) {
        IMAGETYPE_PNG => imagepng($image, $path, 6),
        $webpType => imagewebp($image, $path, 90),
        default => imagejpeg($image, $path, 90),
    };
    imagedestroy($image);
    if (!$saved) {
        throw new RuntimeException('Could not clean the photo before saving it. Please try again.');
    }
}

/** Refuse active PDF features and attachments before keeping a PDF in private storage. */
function hr_validate_uploaded_pdf(string $path): void
{
    $contents = @file_get_contents($path);
    if (!is_string($contents) || !str_starts_with($contents, '%PDF-')) {
        throw new RuntimeException('This is not a readable PDF file.');
    }
    $inspection = $contents;
    if (function_exists('gzuncompress') && preg_match_all('~stream\r?\n(.*?)\r?\nendstream~s', $contents, $streams)) {
        $expanded = 0;
        foreach ($streams[1] as $stream) {
            $remaining = 50 * 1048576 - $expanded;
            if ($remaining <= 0) {
                throw new RuntimeException('This PDF has streams that expand beyond 50 MB. Save a smaller, plain PDF and upload it again.');
            }
            $decoded = @gzuncompress($stream, $remaining);
            if (!is_string($decoded) && function_exists('gzinflate')) {
                $decoded = @gzinflate($stream, $remaining);
            }
            if (is_string($decoded)) {
                $expanded += strlen($decoded);
                $inspection .= "\n" . $decoded;
            }
        }
    }
    $inspection = preg_replace_callback('~#([0-9a-f]{2})~i', static fn ($m) => chr(hexdec($m[1])), $inspection) ?? $inspection;
    // /OpenAction is not refused by itself: Word and LibreOffice use it just to open on page 1. An open action
    // that runs a script or a program still needs /JS, /JavaScript or /Launch, which are refused here.
    if (preg_match('~/(?:JavaScript|JS|Launch|EmbeddedFiles?)\b~i', $inspection)) {
        throw new RuntimeException('This PDF contains scripts or hidden files. Save it again as a plain PDF (Print → Save as PDF) and upload that.');
    }
}

/** Inspect the DOCX ZIP directory and reject macros and oversized expansion. */
function hr_validate_uploaded_docx(string $path): void
{
    if (!class_exists(ZipArchive::class)) {
        throw new RuntimeException('DOCX uploads need the PHP ZIP extension enabled.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('This DOCX file is damaged. Save it again in Word and upload it.');
    }
    try {
        if ($zip->numFiles > 500) {
            throw new RuntimeException('This DOCX contains too many internal files. Save a clean copy in Word and upload it.');
        }
        $expanded = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = (string) ($stat['name'] ?? '');
            if (preg_match('~(^|/)vbaProject\.bin$~i', $name)) {
                throw new RuntimeException('Macro-enabled documents are not accepted. Save a macro-free .docx copy and upload it.');
            }
            $expanded += (int) ($stat['size'] ?? 0);
            if ($expanded > 50 * 1048576) {
                throw new RuntimeException('This DOCX expands beyond 50 MB. Save a smaller copy and upload it.');
            }
        }
        if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName('word/document.xml') === false) {
            throw new RuntimeException('This file is not a valid DOCX document.');
        }
    } finally {
        $zip->close();
    }
}

/**
 * Scan the validated upload when the ClamAV daemon client (clamdscan) is installed; without it, nothing is scanned.
 * clamdscan asks the running clamd service and answers in milliseconds. clamscan is not used: it reloads the whole
 * virus database on every run (10–30 seconds per upload). If clamd is not running the upload is allowed and the
 * problem is logged, so a stopped service does not block every upload in the system.
 */
function hr_scan_uploaded_file(string $path): void
{
    static $scanner = null;
    if ($scanner === null) {
        $scanner = '';
        // Apache's PATH often leaves out Homebrew, so the usual places are checked first.
        foreach (['/opt/homebrew/bin/clamdscan', '/usr/local/bin/clamdscan', '/usr/bin/clamdscan'] as $candidate) {
            if (is_executable($candidate)) {
                $scanner = $candidate;
                break;
            }
        }
        if ($scanner === '' && function_exists('shell_exec')) {
            $scanner = trim((string) @shell_exec('command -v clamdscan 2>/dev/null'));
        }
    }
    if ($scanner === '' || !function_exists('proc_open')) {
        return;
    }
    $process = @proc_open([$scanner, '--fdpass', '--no-summary', '--infected', $path], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        error_log('ClamAV: clamdscan could not start; the upload was not scanned.');
        return;
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status === 1) {
        throw new RuntimeException('The uploaded file was flagged by the virus scanner. Choose a clean file.');
    }
    if ($status !== 0) {
        error_log('ClamAV scan did not finish (is clamd running?); the upload was not scanned: ' . trim((string) $stderr . ' ' . (string) $stdout));
    }
}

/** Validate and store one uploaded file. Returns its relative path. Throws RuntimeException with a user-facing message. */
function hr_store_upload($file, string $folder, array $allowedExtensions = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'], int $maxBytes = 5242880): string
{
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Please choose a file to upload.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('The upload failed. Please try again.');
    }
    if ($file['size'] > $maxBytes) {
        throw new RuntimeException('The file is larger than ' . round($maxBytes / 1048576) . ' MB.');
    }
    $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if ($extension === 'doc') {
        throw new RuntimeException('Legacy .doc files are not accepted. Save the document as .docx and upload it again.');
    }
    $allowedExtensions = array_values(array_filter($allowedExtensions, static fn ($ext) => strtolower((string) $ext) !== 'doc'));
    if (!in_array($extension, $allowedExtensions, true) || !isset(HR_UPLOAD_TYPES[$extension])) {
        throw new RuntimeException('Allowed file types: ' . strtoupper(implode(', ', $allowedExtensions)) . '.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, HR_UPLOAD_TYPES[$extension], true)) {
        throw new RuntimeException('The file content does not match its type. Please upload a real ' . strtoupper($extension) . ' file.');
    }
    if ($extension === 'pdf') {
        hr_validate_uploaded_pdf($file['tmp_name']);
    } elseif ($extension === 'docx') {
        hr_validate_uploaded_docx($file['tmp_name']);
    } elseif (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
        hr_normalize_uploaded_image($file['tmp_name'], $extension);
    }
    hr_scan_uploaded_file($file['tmp_name']);
    $folder = preg_replace('/[^a-z]/', '', $folder);
    $relative = $folder . '/' . date('Y') . '/' . bin2hex(random_bytes(16)) . '.' . $extension;
    $target = hr_private_path($relative);
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
        throw new RuntimeException('Upload storage is not writable. Ask the administrator to check storage/private/hr.');
    }
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('Could not save the file. Please try again.');
    }
    return $relative;
}

/** Stream a stored private file. Call only after a permission check. */
function hr_send_private_file(string $relative, string $downloadName): void
{
    if (!preg_match('~^[a-z]+/\d{4}/[a-f0-9]{32}\.(pdf|docx?|jpe?g|png)$~', $relative)) {
        http_response_code(404);
        exit('File not found.');
    }
    $path = hr_private_path($relative);
    if (!is_file($path)) {
        http_response_code(404);
        exit('File not found.');
    }
    $extension = pathinfo($relative, PATHINFO_EXTENSION);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
    $inline = in_array($extension, ['pdf', 'jpg', 'jpeg', 'png'], true);
    $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $downloadName) . '.' . $extension;
    while (ob_get_level() > 0) {
        ob_end_clean(); // the page-response buffer is for HTML documents only
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $safeName . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

/* ======================================================================
 * Page shell for protected module pages.
 * Each page keeps its own <!DOCTYPE html>, <html>, <head> and <body> tags;
 * these helpers fill in the shared parts.
 * ==================================================================== */

/**
 * Module navigation catalog: module => [label, [[path, label, lucide icon, permissions[], external?], ...]].
 * A tab shows when the user has ANY of its permissions.
 */
function hr_module_tabs_config(): array
{
    // Built once per request: several callers read it while one page renders.
    static $config = null;
    if ($config !== null) {
        return $config;
    }
    $tabUrl = static function (string $url, array $keep = []): string {
        $keep = array_filter($keep, static fn ($value): bool => is_scalar($value) && (string) $value !== '');
        return $keep ? $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($keep) : $url;
    };
    $config = [
        'recruitment' => ['Recruitment', [
            ['/hr1/recruitment/requisitions.php', 'Requisitions', 'file-plus', ['recruitment.requisition.create', 'recruitment.requisition.approve']],
            ['/hr1/recruitment/postings.php', 'Job postings', 'briefcase', ['recruitment.job.manage']],
            ['/careers/index.php', 'Careers page', 'external-link', ['recruitment.job.manage'], true],
        ]],
        'applicants' => ['Applicants', [
            ['/hr1/applicants/pipeline.php', 'Pipeline', 'layers', ['recruitment.application.view']],
            ['/hr1/applicants/interviews.php', 'Interviews', 'calendar-check', ['recruitment.interview.schedule', 'recruitment.interview.feedback']],
            ['/hr1/applicants/offers.php', 'Offers', 'file-check', ['recruitment.offer.create', 'recruitment.offer.approve']],
        ]],
        'onboarding' => ['Onboarding', [
            ['/hr1/onboarding/tasks.php', 'Tasks', 'list-checks', ['onboarding.task.view']],
            ['/hr1/onboarding/requirements.php', 'Requirements', 'file-text', ['onboarding.document.verify']],
            ['/hr1/onboarding/templates.php', 'Templates', 'settings', ['onboarding.template.manage']],
        ]],
        'performance' => ['Performance', [
            ['/hr1/performance/appraisals.php', 'Appraisals', 'clipboard-check', ['performance.review', 'performance.manage']],
            ['/hr1/performance/my-appraisal.php', 'My appraisal', 'user-check', ['performance.self']],
            ['/hr1/performance/probation.php', 'Probation reviews', 'award', ['probation.review.submit', 'probation.review.approve']],
        ]],
        'recognition' => ['Recognition', [
            ['/hr1/recognition/wall.php', 'Recognition wall', 'star', ['recognition.post']],
        ]],
        'competency' => ['Competencies', [
            ['/hr2/competency/library.php', 'Library and requirements', 'target', ['competency.manage', 'competency.assess']],
            ['/hr2/competency/assessments.php', 'Assessments and gaps', 'list-checks', ['competency.assess']],
        ]],
        'learning' => ['Learning', [
            ['/hr2/learning/courses.php', 'Courses', 'book-open', ['learning.course.enroll', 'learning.course.manage']],
            ['/hr2/learning/my-learning.php', 'My learning', 'graduation-cap', ['learning.course.enroll']],
        ]],
        'training' => ['Training', [
            ['/hr2/training/sessions.php', 'Sessions', 'calendar', ['training.session.manage', 'training.attendance.mark']],
        ]],
        'succession' => ['Succession', [
            ['/hr2/succession/plans.php', 'Succession plans', 'trending-up', ['succession.plan.view']],
        ]],
        'ess' => ['Self-Service', [
            ['/hr2/ess/home.php', 'Home', 'home', ['ess.profile.update']],
            ['/hr2/ess/profile-requests.php', 'Profile requests', 'user', ['ess.profile.update', 'ess.request.approve']],
            ['/hr2/ess/documents.php', 'Documents', 'file-text', ['document.request', 'document.manage']],
            ['/hr2/ess/payslips.php', 'My payslips', 'wallet', ['payslip.view']],
            ['/hr4/loans/my-loans.php', 'My loans', 'hand-coins', ['loan.request']],
            ['/hr4/benefits/my-benefits.php', 'My benefits', 'heart', ['benefits.enroll']],
            ['/hr4/diagnostics/requests.php', 'Check-ups', 'stethoscope', ['diagnostic.request']],
            ['/hr1/performance/my-appraisal.php', 'My appraisal', 'clipboard-check', ['performance.self']],
            ['/shared/employee/government-ids.php', 'Government IDs', 'shield', ['employee.sensitive.view']],
            ['/hr2/ess/resign.php', 'Resignation', 'log-out', ['separation.request']],
        ]],
        // HR3 Workforce, in the order of the flow: plan and publish the roster → clock → exceptions and requests →
        // cut-off → payroll. Every page shows them through hr_shell_open() / hr_module_tabs().
        'shift' => ['Shift & Schedule', [
            ['/hr3/staffing/planner.php', 'Staffing planner', 'trending-up', ['schedule.manage'], false, ['scope' => 'department']],
            ['/hr3/shift/assign-shift.php', 'Roster', 'calendar-range', ['schedule.manage'], false, ['scope' => 'department']],
            ['/hr3/shift/assign-shift.php', 'My schedule', 'calendar-range', ['schedule.view'], false, ['unless' => ['schedule.manage', 'department']]],
            ['/hr3/shift/shift-auto-balance.php', 'Auto-balance', 'scale', ['schedule.manage'], false, ['scope' => 'department']],
            ['/hr3/shift/publish.php', 'Publish roster', 'send', ['schedule.manage'], false, ['scope' => 'department']],
            ['/hr3/shift/view-shift.php', 'Calendar', 'calendar', ['schedule.manage'], false, ['scope' => 'department']],
            ['/hr3/shift/req-shift.php', 'Shift requests', 'repeat', ['schedule.request', 'schedule.manage']],
            ['/hr3/shift/add-shift.php', 'Shifts', 'plus-circle', ['schedule.manage'], false, ['scope' => 'department', 'configure' => true]],
            ['/hr3/shift/status-type.php', 'Status types', 'badge-check', ['schedule.manage'], false, ['scope' => 'department', 'configure' => true]],
            ['/hr3/shift/holiday.php', 'Holidays', 'calendar-heart', ['schedule.manage'], false, ['scope' => 'department', 'configure' => true]],
        ]],
        'attendance' => ['Time & Attendance', [
            ['/hr3/time-attendance/time.php', 'Attendance log', 'clock', ['attendance.view']],
            ['/hr3/time-attendance/exceptions.php', 'Exceptions', 'triangle-alert', ['attendance.view']],
            ['/hr3/time-attendance/corrections.php', 'Corrections', 'pencil-line', ['attendance.correction.request', 'attendance.correction.approve']],
            ['/hr3/time-attendance/absence-management.php', 'Absences', 'user-x', ['attendance.view'], false, ['scope' => 'all']],
            ['/hr3/time-attendance/rules.php', 'Attendance rules', 'sliders-horizontal', ['attendance.correction.approve'], false, ['scope' => 'all', 'configure' => true]],
            ['/hr3/time-check/set-office-location.php', 'Office location and kiosks', 'map-pin', ['user.manage'], false, ['scope' => 'all', 'configure' => true]],
            ['/hr3/time-check/clockin-python.php', 'Open the clock-in kiosk', 'scan-face', ['user.manage'], true, ['scope' => 'all', 'configure' => true]],
        ]],
        'leave' => ['Leave Management', [
            ['/hr3/leave/assign-leave.php', 'Leave requests', 'calendar-plus', ['leave.request', 'leave.approve']],
            ['/hr3/leave/calendar.php', 'Leave calendar', 'calendar-days', ['leave.view', 'leave.approve'], false, ['scope' => 'department']],
            ['/hr3/leave/leave-balance.php', 'Credits and leave year', 'scale', ['leave.balance.manage'], false, ['scope' => 'all']],
            ['/hr3/leave/leave-balance.php', 'My balance', 'pie-chart', ['leave.view'], false, ['unless' => ['leave.balance.manage', 'all']]],
            ['/hr3/leave/employee-leave-balance.php', 'Staff balances', 'users', ['leave.view'], false, ['scope' => 'department']],
            ['/hr3/leave/blackouts.php', 'Blackout dates', 'calendar-off', ['leave.approve'], false, ['scope' => 'all', 'configure' => true]],
        ]],
        'overtime' => ['Overtime & OB', [
            ['/hr3/overtime/requests.php', 'Overtime requests', 'timer', ['overtime.request', 'overtime.approve']],
            ['/hr3/overtime/official-business.php', 'Official business', 'map-pin', ['ob.request', 'ob.approve']],
        ]],
        'timesheet' => ['Timesheet & Cut-off', [
            ['/hr3/timesheet/timesheet.php', 'Timesheet', 'clock', ['timesheet.view']],
            ['/hr3/timesheet/timesheet15day.php', 'Cut-off review', 'calendar-days', ['timesheet.approve'], false, ['scope' => 'department']],
            ['/hr3/timesheet/cutoff.php', 'Close the cut-off', 'lock', ['timesheet.approve', 'payroll.run'], false, ['scope' => 'department']],
            ['/hr3/timesheet/timesheet-report.php', 'Report', 'bar-chart-2', ['timesheet.view'], false, ['scope' => 'department']],
        ]],
        'claims' => ['Claims & Reimbursement', [
            ['/hr3/claims/view-assign-claim.php', 'Claims to review', 'folder-open', ['claims.approve'], false, ['scope' => 'department']],
            ['/hr3/claims/view-assign-claim.php', 'My claims', 'folder-open', ['claims.view'], false, ['unless' => ['claims.approve', 'department']]],
            ['/hr3/claims/claims.php?reset=1', 'File a claim', 'file-plus', ['claims.submit', 'claims.approve']],
            ['/hr3/claims/claims-view.php', 'Budget summary', 'pie-chart', ['claims.approve'], false, ['scope' => 'department']],
        ]],
        // Department catalogs: one entry per sidebar module. hr_module_landing() and pages such as Suppliers and
        // Logistics documents use them; the section tabs inside each module are the core1_*, log1_*, fin_* … lists below.
        'administrative' => ['Administrative', [
            ['/adm/administrative/facilities.php', 'Facilities', 'building-2', ['facility.reserve', 'facility.manage']],
            ['/adm/administrative/records.php', 'Documents and records', 'archive', ['records.view', 'records.manage']],
            ['/adm/administrative/legal.php', 'Legal', 'scale', ['legal.view', 'legal.manage']],
            ['/adm/administrative/visitors.php', 'Visitors', 'id-card', ['visitor.register', 'visitor.manage']],
        ]],
        'logistics' => ['Logistics 1', [
            ['/log1/logistics/requests.php', 'Purchase requests', 'clipboard-list', ['purchase.request', 'purchase.approve', 'budget.check', 'purchase.order']],
            ['/log1/logistics/orders.php', 'Purchase orders', 'shopping-cart', ['purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage']],
            ['/log1/logistics/suppliers.php', 'Suppliers', 'store', ['supplier.manage', 'purchase.order', 'payables.manage', 'logistics.documents.view']],
            ['/log1/logistics/inventory.php', 'Inventory', 'package', ['inventory.view', 'inventory.request', 'inventory.manage']],
            ['/log1/logistics/assets.php', 'Assets and maintenance', 'wrench', ['asset.view', 'asset.manage', 'maintenance.request', 'maintenance.manage']],
            ['/log1/logistics/documents.php', 'Documents', 'folder-open', ['logistics.documents.view']],
        ]],
        'hotel' => ['Hotel', [
            ['/core1/hotel/frontdesk.php', 'Front desk', 'concierge-bell', ['frontdesk.manage']],
            ['/core1/hotel/reservations.php', 'Reservations', 'calendar-check', ['reservation.manage']],
            ['/core1/hotel/rooms.php', 'Rooms and rates', 'bed-double', ['room.view', 'room.manage']],
            ['/core1/hotel/housekeeping.php', 'Housekeeping', 'sparkles', ['housekeeping.view', 'housekeeping.manage']],
            ['/core1/hotel/lost-found.php', 'Lost & Found', 'search', ['lostfound.report', 'lostfound.manage', 'lostfound.dispose']],
            ['/core1/hotel/guests.php', 'Guests and feedback', 'users', ['guest.manage']],
            ['/core1/hotel/website.php', 'Website', 'globe', ['room.manage']],
            ['/booking/index.php', 'Guest website', 'external-link', ['reservation.manage', 'room.manage'], true],
        ]],
        'restaurant' => ['Restaurant', [
            ['/core2/restaurant/pos.php', 'POS', 'monitor', ['pos.use', 'pos.supervise']],
            ['/core2/restaurant/kitchen.php', 'Kitchen display', 'chef-hat', ['kitchen.view']],
            ['/core2/restaurant/qr.php', 'QR orders', 'qr-code', ['pos.use', 'table.manage', 'pos.supervise']],
            ['/core2/restaurant/tables.php', 'Tables', 'armchair', ['table.manage']],
            ['/core2/restaurant/menu.php', 'Menu and recipes', 'utensils', ['menu.manage']],
            ['/core2/restaurant/banquets.php', 'Banquets and events', 'party-popper', ['banquet.manage']],
        ]],
        'fleet' => ['Fleet', [
            ['/log2/fleet/trips.php', 'Trips', 'route', ['trip.request', 'trip.dispatch', 'trip.drive']],
            ['/log2/fleet/vehicles.php', 'Vehicles and drivers', 'car', ['vehicle.manage']],
            ['/log2/fleet/costs.php', 'Fuel and costs', 'fuel', ['fuel.manage', 'fleet.reports']],
        ]],
        'financials' => ['Financials', [
            ['/fin/financials/payables.php', 'Payables and payments', 'banknote', ['payables.manage', 'disbursement.approve', 'disbursement.release']],
            ['/fin/financials/receivables.php', 'Receivables', 'receipt', ['receivables.manage']],
            ['/fin/financials/ledger.php', 'General ledger', 'book-open', ['ledger.view', 'ledger.post']],
            ['/fin/financials/budgets.php', 'Budgets', 'piggy-bank', ['budget.view', 'budget.manage']],
            ['/fin/financials/reports.php', 'Reports', 'landmark', ['fin.reports.view']],
        ]],
        // ADM has one overview tab per module. The other departments use one tab for each page
        // section; query-string tabs keep their existing page URLs intact.
        'adm_facilities' => ['Facilities', [
            ['/adm/administrative/facilities.php?tab=overview', 'Bookings', 'calendar-check', ['facility.reserve', 'facility.manage']],
        ]],
        'adm_records' => ['Documents & Records', [
            ['/adm/administrative/records.php?tab=overview', 'Records', 'archive', ['records.view', 'records.manage']],
        ]],
        'adm_legal' => ['Legal', [
            ['/adm/administrative/legal.php?tab=overview', 'Legal items', 'scale', ['legal.view', 'legal.manage']],
        ]],
        'adm_visitors' => ['Visitors', [
            ['/adm/administrative/visitors.php?tab=overview', 'Visitor log', 'id-card', ['visitor.register', 'visitor.manage']],
        ]],
        // CORE1, CORE2, LOG1, LOG2 and FIN: sidebar entries are modules; these links are
        // the sections within each module. Query-string tabs keep the existing page URLs intact.
        'core1_frontdesk' => ['Front Desk', [
            ['/core1/hotel/frontdesk.php?tab=arrivals', 'Arrivals', 'log-in', ['frontdesk.manage']],
            ['/core1/hotel/frontdesk.php?tab=inhouse', 'In house', 'users', ['frontdesk.manage']],
            ['/core1/hotel/frontdesk.php?tab=departures', 'Departures', 'log-out', ['frontdesk.manage']],
            ['/core1/hotel/frontdesk.php?tab=audit', 'Night audit', 'moon', ['frontdesk.manage']],
        ]],
        'core1_reservations' => ['Reservations', [
            ['/core1/hotel/reservations.php?tab=upcoming', 'Arrivals (14 days)', 'calendar-check', ['reservation.manage']],
            ['/core1/hotel/reservations.php?tab=requests', 'Online requests', 'inbox', ['reservation.manage']],
            ['/core1/hotel/reservations.php?tab=availability', 'Availability', 'calendar-days', ['reservation.manage']],
            ['/core1/hotel/reservations.php?tab=all', 'All reservations', 'list', ['reservation.manage']],
            ['/core1/hotel/reservations.php?tab=new', 'New reservation', 'file-plus', ['reservation.manage']],
        ]],
        'core1_rooms' => ['Rooms & Rates', [
            ['/core1/hotel/rooms.php?tab=board', 'Room status', 'bed-double', ['room.view', 'room.manage']],
            ['/core1/hotel/rooms.php?tab=types', 'Room types and rooms', 'bed-double', ['room.manage']],
            ['/core1/hotel/rooms.php?tab=rates', 'Seasonal rates', 'calendar-range', ['room.manage']],
        ]],
        'core1_housekeeping' => ['Housekeeping', [
            [$tabUrl('/core1/hotel/housekeeping.php?tab=tasks', ['date' => hr_get('date')]), static fn (): string => hr_can('housekeeping.manage') ? 'Tasks' : 'My rooms', 'sparkles', ['housekeeping.view', 'housekeeping.manage']],
            [$tabUrl('/core1/hotel/housekeeping.php?tab=rooms', ['date' => hr_get('date')]), 'Room status', 'bed-double', ['housekeeping.manage']],
            [$tabUrl('/core1/hotel/housekeeping.php?tab=plan', ['date' => hr_get('date')]), 'Plan a task', 'file-plus', ['housekeeping.manage']],
        ]],
        'core1_lostfound' => ['Lost & Found', [
            ['/core1/hotel/lost-found.php?tab=storage', 'Found items', 'package', ['lostfound.manage']],
            ['/core1/hotel/lost-found.php?tab=inquiries', 'Guest inquiries', 'message-square', ['lostfound.manage']],
            ['/core1/hotel/lost-found.php?tab=disposal', 'Disposals', 'trash-2', ['lostfound.dispose']],
            ['/core1/hotel/lost-found.php?tab=history', 'History', 'history', ['lostfound.manage']],
            ['/core1/hotel/lost-found.php?tab=mine', 'My reports', 'list', ['lostfound.report']],
            ['/core1/hotel/lost-found.php?tab=report', 'Report a found item', 'file-plus', ['lostfound.report']],
        ]],
        'core1_guests' => ['Guests & Feedback', [
            ['/core1/hotel/guests.php?tab=guests', 'Guests', 'users', ['guest.manage']],
            ['/core1/hotel/guests.php?tab=feedback', 'Feedback', 'message-square', ['guest.manage']],
        ]],
        'core2_pos' => ['POS', [
            [$tabUrl('/core2/restaurant/pos.php?tab=floor', ['outlet' => hr_get('outlet')]), 'Tables and orders', 'monitor', ['pos.use', 'pos.supervise']],
            [$tabUrl('/core2/restaurant/pos.php?tab=sales', ['outlet' => hr_get('outlet')]), 'Sales', 'bar-chart-2', ['pos.supervise']],
        ]],
        'core2_qr' => ['QR Orders', [
            ['/core2/restaurant/qr.php?tab=incoming', 'Incoming', 'inbox', ['pos.use']],
            ['/core2/restaurant/qr.php?tab=codes', 'QR codes', 'qr-code', ['table.manage', 'pos.supervise']],
            ['/core2/restaurant/qr.php?tab=kiosks', 'Kiosks', 'monitor', ['table.manage', 'pos.supervise']],
        ]],
        'core2_tables' => ['Tables', [
            [$tabUrl('/core2/restaurant/tables.php?tab=bookings', ['outlet' => hr_get('outlet'), 'day' => hr_get('day')]), 'Bookings', 'calendar-check', ['table.manage']],
            [$tabUrl('/core2/restaurant/tables.php?tab=requests', ['outlet' => hr_get('outlet'), 'day' => hr_get('day')]), 'Online requests', 'inbox', ['table.manage']],
            [$tabUrl('/core2/restaurant/tables.php?tab=setup', ['outlet' => hr_get('outlet'), 'day' => hr_get('day')]), 'Tables', 'armchair', ['table.manage']],
            [$tabUrl('/core2/restaurant/tables.php?tab=new', ['outlet' => hr_get('outlet'), 'day' => hr_get('day')]), 'New booking', 'file-plus', ['table.manage']],
        ]],
        'core2_menu' => ['Menu & Recipes', [
            ['/core2/restaurant/menu.php?tab=menu', 'Menu and recipes', 'utensils', ['menu.manage']],
            ['/core2/restaurant/menu.php?tab=outlets', 'Outlets', 'store', ['menu.manage']],
        ]],
        'core2_banquets' => ['Banquets & Events', [
            ['/core2/restaurant/banquets.php?tab=upcoming', 'Upcoming', 'calendar', ['banquet.manage']],
            ['/core2/restaurant/banquets.php?tab=tobill', 'To bill', 'receipt', ['banquet.manage']],
            ['/core2/restaurant/banquets.php?tab=all', 'All events', 'list', ['banquet.manage']],
            ['/core2/restaurant/banquets.php?tab=new', 'New event inquiry', 'file-plus', ['banquet.manage']],
        ]],
        'log1_requests' => ['Purchase Requests', [
            ['/log1/logistics/requests.php?tab=list', 'Requests', 'clipboard-list', ['purchase.request']],
            ['/log1/logistics/requests.php?tab=approve', 'To approve', 'clipboard-check', ['purchase.approve']],
            ['/log1/logistics/requests.php?tab=budget', 'Budget check', 'wallet', ['budget.check']],
            ['/log1/logistics/requests.php?tab=ready', 'Ready to order', 'shopping-cart', ['purchase.order']],
            ['/log1/logistics/requests.php?tab=all', 'All requests', 'list', ['purchase.order']],
            ['/log1/logistics/requests.php?tab=new', 'New request', 'file-plus', ['purchase.request']],
        ]],
        'log1_orders' => ['Purchase Orders', [
            ['/log1/logistics/orders.php?tab=open', 'Open orders', 'shopping-cart', ['purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage']],
            ['/log1/logistics/orders.php?tab=ready', 'Ready to order', 'clipboard-list', ['purchase.order']],
            ['/log1/logistics/orders.php?tab=approve', 'To approve', 'clipboard-check', ['purchase.po.approve']],
            ['/log1/logistics/orders.php?tab=receive', 'To receive', 'package', ['inventory.manage']],
            ['/log1/logistics/orders.php?tab=all', 'All orders', 'list', ['purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage']],
        ]],
        'log1_inventory' => ['Inventory', [
            ['/log1/logistics/inventory.php?tab=stock', 'Stock levels', 'boxes', ['inventory.view', 'inventory.request', 'inventory.manage']],
            ['/log1/logistics/inventory.php?tab=requests', 'Requests', 'clipboard-list', ['inventory.request', 'inventory.manage']],
            ['/log1/logistics/inventory.php?tab=items', 'Items', 'package', ['inventory.manage']],
            ['/log1/logistics/inventory.php?tab=adjust', 'Counts and adjustments', 'scale', ['inventory.manage']],
            ['/log1/logistics/inventory.php?tab=movements', 'Movement log', 'repeat', ['inventory.view', 'inventory.request', 'inventory.manage']],
        ]],
        'log1_assets' => ['Assets & Maintenance', [
            ['/log1/logistics/assets.php?tab=register', static fn (): string => hr_scope('asset.view') === 'own' && !hr_can('asset.manage') ? 'My assets' : 'Assets', 'wrench', ['asset.view', 'asset.manage']],
            ['/log1/logistics/assets.php?tab=maintenance', 'Work orders', 'clipboard-list', ['maintenance.request', 'maintenance.manage']],
            ['/log1/logistics/assets.php?tab=preventive', 'Preventive maintenance', 'calendar', ['maintenance.manage']],
        ]],
        'log2_trips' => ['Trips', [
            ['/log2/fleet/trips.php?tab=queue', 'To approve', 'clipboard-check', ['trip.dispatch']],
            ['/log2/fleet/trips.php?tab=board', 'Dispatch board', 'route', ['trip.dispatch']],
            ['/log2/fleet/trips.php?tab=driver', 'My driving', 'car', ['trip.drive']],
            ['/log2/fleet/trips.php?tab=mine', static fn (): string => hr_scope('trip.request') === 'own' ? 'My requests' : 'Requests', 'list', ['trip.request']],
            ['/log2/fleet/trips.php?tab=all', 'All trips', 'list-checks', ['trip.dispatch']],
        ]],
        'log2_vehicles' => ['Vehicles & Drivers', [
            ['/log2/fleet/vehicles.php?tab=vehicles', 'Vehicles', 'car', ['vehicle.manage']],
            ['/log2/fleet/vehicles.php?tab=drivers', 'Drivers', 'users', ['vehicle.manage']],
        ]],
        'log2_costs' => ['Fuel & Costs', [
            ['/log2/fleet/costs.php?tab=fuel', 'Fuel log', 'fuel', ['fuel.manage']],
            ['/log2/fleet/costs.php?tab=costs', 'Transport costs', 'chart-no-axes-combined', ['fleet.reports']],
        ]],
        'fin_payables' => ['Payables & Payments', [
            ['/fin/financials/payables.php?tab=vouchers', 'Payments', 'banknote', ['disbursement.approve', 'disbursement.release', 'payables.manage']],
            ['/fin/financials/payables.php?tab=bills', 'Supplier bills', 'receipt', ['payables.manage']],
        ]],
        'fin_receivables' => ['Receivables', [
            ['/fin/financials/receivables.php?tab=invoices', 'Invoices', 'file-text', ['receivables.manage']],
            ['/fin/financials/receivables.php?tab=collections', 'Collections', 'banknote', ['receivables.manage']],
            ['/fin/financials/receivables.php?tab=customers', 'Customers', 'users', ['receivables.manage']],
        ]],
        'fin_ledger' => ['General Ledger', [
            ['/fin/financials/ledger.php?tab=journal', 'Journal', 'book-open', ['ledger.view']],
            ['/fin/financials/ledger.php?tab=new', 'New journal entry', 'file-plus', ['ledger.post']],
            ['/fin/financials/ledger.php?tab=accounts', 'Chart of accounts', 'list-tree', ['ledger.view']],
            ['/fin/financials/ledger.php?tab=gl', 'Account ledger', 'calculator', ['ledger.view']],
        ]],
        'fin_reports' => ['Financial Reports', [
            ['/fin/financials/reports.php?tab=summary', 'Summary', 'chart', ['fin.reports.view']],
            ['/fin/financials/reports.php?tab=trial', 'Trial balance', 'scale', ['fin.reports.view']],
            ['/fin/financials/reports.php?tab=income', 'Income statement', 'bar-chart-2', ['fin.reports.view']],
            ['/fin/financials/reports.php?tab=balance', 'Balance sheet', 'landmark', ['fin.reports.view']],
            ['/fin/financials/reports.php?tab=aging', 'Aging', 'timer', ['fin.reports.view']],
            ['/fin/financials/reports.php?tab=tax', 'VAT and withholding', 'receipt', ['fin.reports.view']],
        ]],
        'fin_remittances' => ['Government Remittances', [
            [$tabUrl('/hr4/payroll/remittances.php', ['module' => 'fin', 'tab' => 'sss', 'month' => hr_get('month'), 'year' => hr_get('year')]), 'SSS contributions (R3)', 'file-text', ['fin.reports.view']],
            [$tabUrl('/hr4/payroll/remittances.php', ['module' => 'fin', 'tab' => 'sss_loans', 'month' => hr_get('month'), 'year' => hr_get('year')]), 'SSS loans', 'hand-coins', ['fin.reports.view']],
            [$tabUrl('/hr4/payroll/remittances.php', ['module' => 'fin', 'tab' => 'philhealth', 'month' => hr_get('month'), 'year' => hr_get('year')]), 'PhilHealth RF-1', 'heart', ['fin.reports.view']],
            [$tabUrl('/hr4/payroll/remittances.php', ['module' => 'fin', 'tab' => 'pagibig', 'month' => hr_get('month'), 'year' => hr_get('year')]), 'Pag-IBIG MCRF', 'file-text', ['fin.reports.view']],
            [$tabUrl('/hr4/payroll/remittances.php', ['module' => 'fin', 'tab' => 'pagibig_loans', 'month' => hr_get('month'), 'year' => hr_get('year')]), 'Pag-IBIG loans', 'hand-coins', ['fin.reports.view']],
            [$tabUrl('/hr4/payroll/remittances.php', ['module' => 'fin', 'tab' => 'other_loans', 'month' => hr_get('month'), 'year' => hr_get('year')]), 'Other agency loans', 'hand-coins', ['fin.reports.view']],
            [$tabUrl('/hr4/payroll/remittances.php', ['module' => 'fin', 'tab' => 'bir', 'month' => hr_get('month'), 'year' => hr_get('year')]), 'BIR 1601-C', 'receipt', ['fin.reports.view']],
            [$tabUrl('/hr4/payroll/remittances.php', ['module' => 'fin', 'tab' => 'alphalist', 'month' => hr_get('month'), 'year' => hr_get('year')]), 'Alphalist (year)', 'users', ['fin.reports.view']],
        ]],
        'announcements' => ['Announcements', [
            ['/shared/announcements/board.php', 'Announcements and policies', 'megaphone', ['ess.profile.update', 'announcement.manage']],
        ]],
        'payroll' => ['Payroll', [
            ['/hr4/payroll/periods.php', 'Payroll periods', 'wallet', ['payroll.run', 'payroll.approve', 'payroll.release']],
            ['/hr4/payroll/contributions.php', 'Rates and tax table', 'percent', ['payroll.run', 'payroll.approve']],
            ['/hr4/payroll/service-charge.php', 'Service charge', 'heart-handshake', ['payroll.run', 'payroll.approve']],
            ['/hr4/payroll/remittances.php', 'Remittances', 'landmark', ['payroll.run', 'payroll.approve', 'fin.reports.view']],
        ]],
        'loans' => ['Loans', [
            ['/hr4/loans/requests.php', 'Loans and cash advances', 'hand-coins', ['loan.approve', 'loan.manage']],
            ['/hr4/loans/my-loans.php', 'My loans', 'wallet', ['loan.request']],
        ]],
        'compensation' => ['Compensation', [
            ['/hr4/compensation/grades.php', 'Salary grades', 'layers', ['compensation.manage', 'compensation.approve']],
            ['/hr4/compensation/adjustments.php', 'Salary adjustments', 'trending-up', ['compensation.manage', 'compensation.approve']],
        ]],
        'benefits' => ['Benefits', [
            ['/hr4/benefits/plans.php', 'Plans and enrollments', 'heart', ['benefits.manage']],
            ['/hr4/benefits/my-benefits.php', 'My benefits', 'user', ['benefits.enroll']],
            ['/hr4/diagnostics/requests.php', 'Diagnostic scheduling', 'stethoscope', ['diagnostic.approve', 'diagnostic.bill']],
        ]],
        'diagnostics' => ['Diagnostic Scheduling', [
            ['/hr4/diagnostics/requests.php', 'Schedule requests', 'list', ['diagnostic.request', 'diagnostic.approve', 'diagnostic.bill']],
            ['/hr4/diagnostics/new.php', 'New scheduling form', 'calendar-plus', ['diagnostic.request']],
            ['/hr4/diagnostics/setup.php', 'Clinic setup', 'map-pin', ['diagnostic.setup']],
            ['/hr4/diagnostics/reports.php', 'Reports & billing', 'receipt', ['diagnostic.bill']],
        ]],
        'separation' => ['Separation', [
            ['/hr4/separation/requests.php', 'Separation requests', 'log-out', ['separation.clearance.sign', 'separation.approve']],
        ]],
        'analytics' => ['HR Analytics', [
            ['/hr4/analytics/overview.php', 'Overview', 'activity', ['analytics.view']],
        ]],
        'rbac' => ['Roles & Permissions', [
            ['/shared/rbac/roles.php', 'Roles', 'shield', ['role.assign', 'rbac.manage']],
            ['/shared/rbac/matrix.php', 'Permission matrix', 'key', ['role.assign', 'rbac.manage']],
            ['/shared/rbac/assignments.php', 'User roles', 'users', ['role.assign', 'rbac.manage']],
            ['/shared/rbac/audit-trail.php', 'Audit trail', 'scroll-text', ['audit.view']],
        ]],
        // Helpdesk: requests between departments. Settings (categories, SLA rules) are for helpdesk admins.
        'shared_helpdesk' => ['Helpdesk', [
            ['/shared/helpdesk/my-tickets.php', 'My requests', 'list', ['helpdesk.create']],
            ['/shared/helpdesk/new.php', 'New request', 'file-plus', ['helpdesk.create']],
            ['/shared/helpdesk/queue.php', 'Department queue', 'inbox', ['helpdesk.handle', 'helpdesk.admin']],
            ['/shared/helpdesk/dashboard.php', 'Dashboard', 'bar-chart-2', ['helpdesk.admin']],
            ['/shared/helpdesk/admin.php', 'Categories and SLA', 'sliders-horizontal', ['helpdesk.admin'], false, ['configure' => true]],
        ]],
        // HR4 201 file. Configure (departments, positions) is for people who edit every employee.
        'employee' => ['Employee', [
            ['/shared/employee/employee.php', 'Employee masterlist', 'users', ['employee.view'], false, ['scope' => 'department']],
            ['/shared/employee/addemployee.php', 'Add employee', 'user-plus', ['employee.edit'], false, ['scope' => 'all']],
            ['/shared/employee/job-history.php', '201 file & job history', 'folder-open', ['employee.view'], false, ['scope' => 'department']],
            ['/shared/employee/government-ids.php', 'Government IDs', 'shield', ['employee.sensitive.view']],
            ['/shared/employee/department-type.php', 'Departments', 'building', ['employee.edit'], false, ['scope' => 'all', 'configure' => true]],
            ['/shared/employee/position-type.php', 'Positions', 'briefcase', ['employee.edit'], false, ['scope' => 'all', 'configure' => true]],
        ]],
        // User accounts: HR3 approvers (department) and account managers (all), as hr_admin_menu_scope() decides.
        'users' => ['User Management', [
            ['/shared/user/user-profile.php', 'User accounts', 'user', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() !== 'own']],
            ['/shared/user/user-log.php', 'User log', 'history', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() !== 'own']],
            ['/shared/rbac/audit-trail.php', 'Audit trail', 'scroll-text', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() !== 'own']],
            ['/shared/user/role-type.php', 'Role types', 'shield', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() === 'all', 'configure' => true]],
        ]],
        // System settings: export protection for approvers, the rest for account managers, session timeout for Super Admin.
        'settings' => ['Settings', [
            ['/shared/user/pdf-report-password.php', 'Export protection', 'file-lock', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() !== 'own' || hr_can('system.settings.manage')]],
            ['/shared/settings/notification-management.php', 'Notifications', 'bell', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() === 'all']],
            ['/shared/settings/email-notification.php', 'Email settings', 'mail', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() === 'all']],
            ['/shared/settings/system-health.php', 'Monitoring & maintenance', 'activity', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() === 'all']],
            ['/shared/settings/security-alerts.php', 'Security alerts', 'shield-alert', ['security.alerts.receive']],
            ['/shared/settings/discord-management-notification.php', 'Discord', 'message-square', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() === 'all']],
            ['/shared/settings/module-name.php', 'System status', 'layout-grid', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() === 'all']],
            ['/shared/settings/session-timeout.php', 'Session timeout', 'timer', [], false, ['if' => static fn (): bool => hr_can('system.settings.manage')]],
            ['/shared/settings/approval-rules.php', 'Approval limits', 'shield-check', ['system.settings.manage']],
            ['/shared/settings/chatbot-review.php', 'ATIERAbot review', 'bot', [], false, ['if' => static fn (): bool => hr_can('chatbot.review')]],
        ]],
    ];
    return $config;
}

function hr_module_tabs(string $module): void
{
    $config = hr_module_tabs_config()[$module] ?? null;
    if (!$config) {
        return;
    }
    $links = '';
    $menu = '';
    foreach ($config[1] as $tab) {
        [$path, $label, $icon, $permissions] = $tab;
        if (is_callable($label)) {
            $label = (string) $label();
        }
        $external = $tab[4] ?? false;
        $options = $tab[5] ?? [];
        if (!hr_module_tab_visible($permissions, $options) || !app_page_exists((string) $path)) {
            continue;
        }
        $link = '<a href="' . hr_e(app_url($path)) . '" class="nav-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group"'
            . ($external ? ' target="_blank" rel="noopener"' : '') . '>'
            . '<i data-lucide="' . hr_e($icon) . '" class="w-4 h-4"></i><span>' . hr_e($label) . '</span></a>';
        if (!empty($options['configure'])) {
            $menu .= $link;
        } else {
            $links .= $link;
        }
    }
    if ($menu !== '') {
        $id = 'configure-' . preg_replace('/[^a-z0-9]+/i', '-', $module);
        $links .= '<div class="module-nav-dropdown relative"><button type="button" data-module-nav-toggle aria-controls="' . $id . '" aria-expanded="false"'
            . ' class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group"><i data-lucide="settings" class="w-4 h-4"></i><span>Configure</span>'
            . '<i data-lucide="chevron-down" class="w-4 h-4 transition-transform" id="configArrow"></i></button>'
            . '<div id="' . $id . '" class="module-nav-menu hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-56 z-50">' . $menu . '</div></div>';
    }
    if ($links !== '') {
        echo '<nav class="module-nav flex flex-wrap relative" aria-label="' . hr_e($config[0]) . ' navigation">' . $links . '</nav>';
    }
}

/**
 * Is a tab shown? The user needs ANY of its permissions, at least at $options['scope'] (own by default). With
 * $options['unless'] = [permission, scope], it is hidden from people who have that permission at that scope (a
 * staff tab like "My schedule" beside the manager's "Roster" for the same page).
 */
/**
 * The page a sidebar link should open. When $path is a module tab this person cannot open (e.g. Recruitment →
 * Requisitions for a Recruiter, who may only manage job postings), it returns the first tab of that module they
 * can open, so the sidebar never leads to "Access denied". Pages that are not module tabs are returned unchanged.
 */
function hr_module_landing(string $path): string
{
    foreach (hr_module_tabs_config() as $config) {
        $tabs = $config[1];
        $paths = array_column($tabs, 0);
        if (!in_array($path, $paths, true)) {
            continue;
        }
        foreach ($tabs as $tab) {
            if ($tab[0] === $path && hr_module_tab_visible($tab[3], $tab[5] ?? [])) {
                return $path;
            }
        }
        foreach ($tabs as $tab) {
            if (empty($tab[4]) && empty(($tab[5] ?? [])['configure']) && hr_module_tab_visible($tab[3], $tab[5] ?? [])
                && app_page_exists((string) $tab[0])) {
                return $tab[0];
            }
        }
        return $path;
    }
    return $path;
}

function hr_module_tab_visible(array $permissions, array $options = []): bool
{
    if (isset($options['if'])) {
        return (bool) ($options['if'])(); // a rule that is not one permission (e.g. hr_admin_menu_scope())
    }
    $minimum = $options['scope'] ?? 'own';
    $visible = false;
    foreach ($permissions as $permission) {
        if (hr_scope_at_least($permission, $minimum)) {
            $visible = true;
            break;
        }
    }
    if ($visible && isset($options['unless'])) {
        [$permission, $scope] = $options['unless'];
        $visible = !hr_scope_at_least($permission, $scope);
    }
    return $visible;
}

/** The visible tab label for the current request, following the navigation's URL and RBAC rules. */
function hr_module_active_tab_label(string $module): ?string
{
    $config = hr_module_tabs_config()[$module] ?? null;
    if (!$config) {
        return null;
    }

    $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $requestPath = (string) (parse_url($requestUri, PHP_URL_PATH) ?? '');
    if ($requestPath === '') {
        return null;
    }
    $requestQuery = [];
    parse_str((string) (parse_url($requestUri, PHP_URL_QUERY) ?? ''), $requestQuery);
    $defaultPathTab = null;

    foreach ($config[1] as $tab) {
        [$path, $label, , $permissions] = $tab;
        $options = $tab[5] ?? [];
        if (!empty($tab[4]) || !hr_module_tab_visible($permissions, $options)
            || !app_page_exists((string) $path)) {
            continue;
        }

        $tabUrl = app_url($path);
        if (rtrim((string) (parse_url($tabUrl, PHP_URL_PATH) ?? ''), '/') !== rtrim($requestPath, '/')) {
            continue;
        }

        $tabQuery = [];
        parse_str((string) (parse_url($tabUrl, PHP_URL_QUERY) ?? ''), $tabQuery);
        $matchesQuery = true;
        foreach ($tabQuery as $key => $value) {
            if (!array_key_exists($key, $requestQuery) || !is_scalar($requestQuery[$key])
                || (string) $requestQuery[$key] !== (string) $value) {
                $matchesQuery = false;
                break;
            }
        }
        if ($matchesQuery) {
            return is_callable($label) ? (string) $label() : (string) $label;
        }

        // If the page omitted its tab parameter, its first visible module tab is the default.
        if ($defaultPathTab === null && !array_key_exists('tab', $requestQuery)) {
            $defaultPathTab = is_callable($label) ? (string) $label() : (string) $label;
        }
    }

    return $defaultPathTab;
}

/** Contents of <head>. */
function hr_head(string $title): void
{
    echo '<meta charset="UTF-8">' . "\n";
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n";
    echo '<title>' . hr_e($title) . ' | ATIERA</title>' . "\n";
    echo '<link rel="icon" type="image/png" href="' . hr_e(app_url('/picture/logo2.png')) . '">' . "\n";
    echo '<script src="https://unpkg.com/lucide@latest"></script>' . "\n";
    echo '<meta name="step-up-until" content="' . (function_exists('hr_step_up_until') ? hr_step_up_until() : '0') . '">' . "\n";
    echo '<meta name="app-base-path" content="' . hr_e(app_navigation_base_path($_SERVER, APP_ROOT)) . '">' . "\n";
    include APP_ROOT . '/resources/views/partials/assets.php';
    $css = APP_PUBLIC_ROOT . '/assets/css/hr-modules.css';
    echo '<link rel="stylesheet" href="' . hr_e(app_url('/assets/css/hr-modules.css')) . '?v=' . (is_file($css) ? filemtime($css) : 1) . '">' . "\n";
}

/** Sidebar, page heading, account header, module tabs and messages. */
function hr_shell_open(string $heading, ?string $module = null): void
{
    require_once APP_ROOT . '/config/keyboard-shortcuts.php';
    // A page that names its own "Module | Section" heading (for example a record it shows) keeps it. Otherwise the
    // heading follows the active module tab; a page that is not one of the tabs keeps its own heading.
    if ($module !== null && !str_contains($heading, ' | ')) {
        $activeTab = hr_module_active_tab_label($module);
        if ($activeTab !== null) {
            $heading = (hr_module_tabs_config()[$module][0] ?? $heading) . ' | ' . $activeTab;
        }
    }
    include APP_ROOT . '/resources/views/layouts/sidebar.php';
    echo '<div class="flex-1 flex flex-col overflow-y-auto">';
    echo '<main class="p-6 space-y-4 hr-page">';
    echo '<div class="flex items-center justify-between border-b hr-shell-header">';
    echo '<h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">' . hr_e($heading) . '</h2>';
    include APP_ROOT . '/resources/views/layouts/header.php';
    echo '</div>';
    if ($module) {
        hr_module_tabs($module);
    }
    hr_render_flashes();
}

function hr_shell_close(): void
{
    echo '</main></div>';
    echo '<script>if (window.lucide) { lucide.createIcons(); }</script>';
}

/** Empty-table row. */
function hr_empty(int $columns, string $message): string
{
    return '<tr><td colspan="' . $columns . '" class="hr-empty">' . hr_e($message) . '</td></tr>';
}
