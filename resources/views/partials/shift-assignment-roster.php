<?php
$accessScope = hr_view_scope('schedule.manage'); // from permissions: 'all', 'department' or 'own'
$user_department_id = (string) ($_SESSION['department_id'] ?? '');
$user_department_name = (string) ($_SESSION['department_name'] ?? '');

$departmentResult = $empConn->query('SELECT department_id, name FROM departments ORDER BY name');
$departmentRows = $departmentResult ? $departmentResult->fetch_all(MYSQLI_ASSOC) : [];
$validDepartmentIds = array_map(static fn($row) => (string) $row['department_id'], $departmentRows);

$notificationFilters = [];
$notificationId = trim((string) ($_GET['id'] ?? ''));
if ($notificationId !== '') {
    $notificationStmt = $shiftConn->prepare(
        'SELECT employee_id, work_date FROM employee_schedules WHERE schedule_id = ? OR employee_id = ? ORDER BY (schedule_id = ?) DESC, work_date DESC LIMIT 1'
    );
    if ($notificationStmt) {
        $notificationStmt->bind_param('sss', $notificationId, $notificationId, $notificationId);
        $notificationStmt->execute();
        $notificationRow = $notificationStmt->get_result()->fetch_assoc();
        $notificationStmt->close();
        if ($notificationRow) {
            $notificationEmployeeStmt = $empConn->prepare('SELECT department_id, position_id FROM employees WHERE employee_id = ? LIMIT 1');
            if ($notificationEmployeeStmt) {
                $notificationEmployeeStmt->bind_param('s', $notificationRow['employee_id']);
                $notificationEmployeeStmt->execute();
                $notificationEmployee = $notificationEmployeeStmt->get_result()->fetch_assoc();
                $notificationEmployeeStmt->close();
                if ($notificationEmployee) {
                    $notificationFilters = [
                        'department' => (string) $notificationEmployee['department_id'],
                        'role' => (string) $notificationEmployee['position_id'],
                        'week_start' => date('Y-m-d', strtotime('monday this week', strtotime($notificationRow['work_date']))),
                    ];
                }
            }
        }
    }
}

$selectedDepartment = $accessScope === 'department'
    ? $user_department_id
    : (string) ($_GET['department'] ?? ($notificationFilters['department'] ?? ''));
if (!in_array($selectedDepartment, $validDepartmentIds, true)) {
    $selectedDepartment = '';
}
if ($accessScope === 'department' && !empty($notificationFilters['department']) && $notificationFilters['department'] !== $user_department_id) {
    $notificationFilters = [];
}
$selectedPosition = (string) ($_GET['role'] ?? ($notificationFilters['role'] ?? ''));
$requestedWeek = (string) ($_GET['week_start'] ?? ($notificationFilters['week_start'] ?? date('Y-m-d', strtotime('monday this week'))));
$weekDate = DateTimeImmutable::createFromFormat('!Y-m-d', $requestedWeek);
if (!$weekDate || $weekDate->format('Y-m-d') !== $requestedWeek) {
    $weekDate = new DateTimeImmutable('monday this week');
}
$weekStart = $weekDate->modify('monday this week')->format('Y-m-d');

if (!function_exists('new_assign_h')) {
    function new_assign_h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
?>

<section class="shift-roster" aria-labelledby="roster-title">
    <div class="mb-5">
        <h2 class="page-heading text-2xl font-bold">Role-Based Shift Scheduling</h2>
        <p class="mt-1 text-sm text-gray-500">Build and update the weekly roster for a department and position.</p>
    </div>
    <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div>
                        <h2 class="text-xl font-bold" id="roster-title">Weekly team roster</h2>
                        <p class="mt-1 text-sm text-gray-500">Choose a department, position, and week, then select a shift for each employee and day.</p>
                    </div>
                    <a class="na-button" href="addShift.php"><i data-lucide="settings-2" class="h-4 w-4"></i> Manage shift types</a>
                </div>

                <div class="na-filter grid grid-cols-1 gap-4 p-4 md:grid-cols-2 xl:grid-cols-4">
                    <div class="na-field">
                        <label for="departmentSelect">Department</label>
                        <?php if ($accessScope === 'department'): ?>
                            <?php
                            $managerDepartmentName = '';
                            foreach ($departmentRows as $departmentRow) {
                                if ((string) $departmentRow['department_id'] === $selectedDepartment) {
                                    $managerDepartmentName = $departmentRow['name'];
                                    break;
                                }
                            }
                            ?>
                            <select id="departmentSelect" disabled aria-label="Your department">
                                <option value="<?= new_assign_h($selectedDepartment) ?>" selected><?= new_assign_h($managerDepartmentName ?: 'Department not set') ?></option>
                            </select>
                            <input type="hidden" id="departmentHidden" value="<?= new_assign_h($selectedDepartment) ?>">
                        <?php else: ?>
                            <select id="departmentSelect">
                                <option value="">Select department</option>
                                <?php foreach ($departmentRows as $departmentRow): ?>
                                    <option value="<?= new_assign_h((string) $departmentRow['department_id']) ?>" <?= (string) $departmentRow['department_id'] === $selectedDepartment ? 'selected' : '' ?>><?= new_assign_h($departmentRow['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>
                    <div class="na-field">
                        <label for="positionSelect">Position</label>
                        <select id="positionSelect" <?= $selectedDepartment === '' ? 'disabled' : '' ?> data-initial-position="<?= new_assign_h($selectedPosition) ?>">
                            <option value="">Select position</option>
                        </select>
                    </div>
                    <div class="na-field">
                        <label for="weekStart">Week starting</label>
                        <input type="date" id="weekStart" value="<?= new_assign_h($weekStart) ?>">
                    </div>
                    <div class="na-field">
                        <span class="text-sm font-semibold" aria-hidden="true">&nbsp;</span>
                        <a id="pdfLink" class="na-button na-button-primary" href="#" target="_blank" rel="noopener" hidden><i data-lucide="file-text" class="h-4 w-4"></i> View PDF report</a>
                        <span id="filterHint" class="text-xs text-gray-500">Select a department and position to load the roster.</span>
                    </div>
                </div>

                <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3" aria-live="polite">
                    <div class="na-stat"><div class="na-stat-label">Employees in roster</div><div class="na-stat-value" id="employeeCount">—</div></div>
                    <div class="na-stat"><div class="na-stat-label">Shift assignments</div><div class="na-stat-value" id="assignmentCount">—</div></div>
                    <div class="na-stat"><div class="na-stat-label">Days off</div><div class="na-stat-value" id="offCount">—</div></div>
                </div>

                <div class="na-card mt-4 p-4" id="quickAssignPanel" hidden>
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="font-semibold">Quick assign</h3>
                            <p class="text-xs text-gray-500">Select employees and days, then apply one shift to those cells.</p>
                        </div>
                        <button type="button" class="na-button" id="copyPreviousWeek"><i data-lucide="copy" class="h-4 w-4"></i> Copy previous week</button>
                    </div>
                    <div class="na-quick-actions">
                        <div class="na-field">
                            <label for="bulkShift">Shift to apply</label>
                            <select id="bulkShift" class="na-field-select"><option value="">Off / remove shift</option></select>
                        </div>
                        <fieldset class="na-field">
                            <legend class="text-sm font-semibold">Days</legend>
                            <div class="na-day-checks" id="bulkDays"></div>
                        </fieldset>
                        <button type="button" id="applyBulk" class="na-button na-button-primary"><i data-lucide="check" class="h-4 w-4"></i> Apply to selected</button>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-3 text-xs text-gray-500">
                        <label class="inline-flex items-center gap-2"><input type="checkbox" id="selectAllEmployees" class="na-checkbox"> Select all employees</label>
                        <span id="selectedEmployeeCount">0 employees selected</span>
                        <span id="saveMessage" role="status" aria-live="polite"></span>
                    </div>
                </div>

                <div class="na-toolbar mt-6 mb-3">
                    <div>
                        <h3 class="text-lg font-semibold">Schedule</h3>
                        <p id="weekLabel" class="text-sm text-gray-500"></p>
                    </div>
                    <div class="na-week-controls">
                        <button type="button" id="expandRoster" class="na-button" aria-label="Expand schedule"><i data-lucide="maximize-2" class="h-4 w-4"></i><span class="hidden sm:inline">Expand</span></button>
                        <button type="button" id="previousWeek" class="na-button" aria-label="Previous week"><i data-lucide="chevron-left" class="h-4 w-4"></i></button>
                        <button type="button" id="thisWeek" class="na-button">This week</button>
                        <button type="button" id="nextWeek" class="na-button" aria-label="Next week"><i data-lucide="chevron-right" class="h-4 w-4"></i></button>
                    </div>
                </div>

                <div id="loadingState" class="hidden py-8 text-center text-sm text-gray-500" role="status">Loading schedule…</div>
                <div id="scheduleContainer" class="na-empty">
                    <strong>Choose a department and position</strong>
                    Your weekly employee roster will appear here.
                </div>
                <p class="mt-3 text-xs text-gray-500">Shift changes save automatically. "Rest day" is the weekly day off (a shift on it, or a 7th day in a row, is paid as rest-day work). Approved leave, days with a clock-in and approved payroll are locked; shifts need at least 8 hours of rest between them.</p>
            </section>

<div id="rosterNoteModal" class="na-roster-modal ui-modal fixed inset-0 z-[100] hidden items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="rosterNoteTitle">
    <div class="ui-modal-panel w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl">
        <div class="mb-4 flex items-start justify-between gap-4">
            <div><h2 class="text-lg font-semibold text-gray-900">Shift note</h2><p id="rosterNoteTitle" class="mt-1 text-sm text-gray-500"></p></div>
            <button type="button" id="closeRosterNote" class="na-button" aria-label="Close note editor"><i data-lucide="x" class="h-4 w-4"></i></button>
        </div>
        <label for="rosterNoteText" class="mb-2 block text-sm font-medium text-gray-700">Note</label>
        <textarea id="rosterNoteText" maxlength="2000" rows="5" class="w-full rounded-xl border border-gray-300 p-3 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Add a handover note or shift detail…"></textarea>
        <p id="rosterNoteStatus" class="mt-2 min-h-5 text-sm text-gray-600" role="status" aria-live="polite"></p>
        <div class="mt-4 flex justify-end gap-2"><button type="button" class="na-button" id="cancelRosterNote">Cancel</button><button type="button" class="na-button na-button-primary" id="saveRosterNote">Save note</button></div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    if (window.lucide) window.lucide.createIcons();

    const departmentSelect = document.getElementById('departmentSelect');
    const departmentHidden = document.getElementById('departmentHidden');
    const positionSelect = document.getElementById('positionSelect');
    const weekStart = document.getElementById('weekStart');
    const scheduleContainer = document.getElementById('scheduleContainer');
    const loadingState = document.getElementById('loadingState');
    const pdfLink = document.getElementById('pdfLink');
    const filterHint = document.getElementById('filterHint');
    const quickAssignPanel = document.getElementById('quickAssignPanel');
    const bulkShift = document.getElementById('bulkShift');
    const bulkDays = document.getElementById('bulkDays');
    const saveMessage = document.getElementById('saveMessage');
    const weekLabel = document.getElementById('weekLabel');
    const dayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    let rosterData = null;
    let requestNumber = 0;

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
    const currentDepartment = () => departmentHidden ? departmentHidden.value : departmentSelect.value;
    const formatDay = (day, options) => new Date(`${day}T00:00:00`).toLocaleDateString(undefined, options);
    const shiftTime = (value) => String(value || '').slice(0, 5);

    dayNames.forEach((name, index) => {
        const label = document.createElement('label');
        label.className = 'na-day-check';
        label.innerHTML = `<input type="checkbox" class="na-checkbox" value="${index}"> ${name}`;
        const checkbox = label.querySelector('input');
        checkbox.addEventListener('change', () => label.classList.toggle('is-selected', checkbox.checked));
        bulkDays.appendChild(label);
    });

    function showEmpty(title, detail) {
        scheduleContainer.innerHTML = `<strong>${escapeHtml(title)}</strong>${escapeHtml(detail)}`;
        scheduleContainer.classList.add('na-empty');
        scheduleContainer.classList.remove('na-table-wrap');
        quickAssignPanel.hidden = true;
        document.getElementById('employeeCount').textContent = '—';
        document.getElementById('assignmentCount').textContent = '—';
        document.getElementById('offCount').textContent = '—';
        pdfLink.hidden = true;
        weekLabel.textContent = '';
    }

    function updateWeekLabel() {
        const start = new Date(`${weekStart.value}T00:00:00`);
        const end = new Date(start);
        end.setDate(start.getDate() + 6);
        weekLabel.textContent = `${start.toLocaleDateString(undefined, {month:'short', day:'numeric'})} – ${end.toLocaleDateString(undefined, {month:'short', day:'numeric', year:'numeric'})}`;
    }

    async function loadPositions(department, initialPosition = '') {
        positionSelect.disabled = true;
        positionSelect.innerHTML = '<option value="">Loading positions…</option>';
        if (!department) {
            positionSelect.innerHTML = '<option value="">Select position</option>';
            showEmpty('Choose a department and position', 'Your weekly employee roster will appear here.');
            return;
        }
        try {
            const response = await fetch(`assignShift.php?ajax_filter=1&department=${encodeURIComponent(department)}`, {headers:{'Accept':'application/json'}});
            if (!response.ok) throw new Error('Unable to load positions.');
            const data = await response.json();
            const positions = Array.isArray(data.roles) ? data.roles : [];
            positionSelect.innerHTML = '<option value="">Select position</option>' + positions.map((position) => `<option value="${escapeHtml(position.position_id)}">${escapeHtml(position.title)}</option>`).join('');
            positionSelect.disabled = positions.length === 0;
            const wanted = String(initialPosition || '');
            if (wanted && positions.some((position) => String(position.position_id) === wanted)) {
                positionSelect.value = wanted;
                await loadSchedule();
            } else {
                showEmpty(positions.length ? 'Choose a position' : 'No positions found', positions.length ? 'Select a position to load its weekly roster.' : 'This department has no positions available for shift assignment.');
            }
        } catch (error) {
            positionSelect.innerHTML = '<option value="">Could not load positions</option>';
            showEmpty('Could not load positions', 'Please try selecting the department again.');
        }
    }

    function shiftOptions(selected, shifts, offLabel) {
        const selectedValue = String(selected ?? '');
        let options = `<option value="" ${selectedValue === '' ? 'selected' : ''}>${escapeHtml(offLabel)}</option>`
            + `<option value="rest" ${selectedValue === 'rest' ? 'selected' : ''}>Rest day</option>`;
        Object.values(shifts || {}).forEach((shift) => {
            const value = String(shift.shift_id);
            const label = `${shift.shift_code} (${shiftTime(shift.start_time)}–${shiftTime(shift.end_time)})`;
            options += `<option value="${escapeHtml(value)}" ${value === selectedValue ? 'selected' : ''}>${escapeHtml(label)}</option>`;
        });
        return options;
    }

    function renderSchedule(data, department, position, week) {
        rosterData = data;
        if (!data.has_employees || !Array.isArray(data.employees) || !data.employees.length) {
            showEmpty('No employees found', 'There are no employees assigned to this department and position.');
            filterHint.textContent = 'Choose another position to see its employees.';
            return;
        }

        const days = data.week_days || [];
        let html = '<div class="na-table-wrap" tabindex="0" role="region" aria-label="Weekly employee shift schedule. Scroll horizontally to see all days."><div class="na-fullscreen-toolbar"><strong>Weekly schedule</strong><button type="button" class="na-button" data-exit-roster-fullscreen>Exit full screen</button></div><table id="assignScheduleTable" data-no-datatable><thead><tr>';
        html += '<th class="na-employee-head"><div class="flex items-center gap-2"><input type="checkbox" id="selectAllRows" class="na-checkbox" aria-label="Select all employees"><span>Employee</span></div></th>';
        days.forEach((day, index) => {
            const holiday = data.holidays && data.holidays[day];
            const color = holiday && /^#[0-9a-f]{3,8}$/i.test(holiday.color_code || '') ? holiday.color_code : '';
            html += `<th class="na-day-head"${color ? ` style="border-top:3px solid ${color}"` : ''}><span>${formatDay(day, {weekday:'short'})}</span><br><span>${formatDay(day, {month:'2-digit',day:'2-digit'})}</span><span class="na-day-count" data-day-count="${index}">0 assigned</span>${holiday ? `<span class="block mt-1 truncate text-[10px] font-normal" title="${escapeHtml(holiday.holiday_name)}">${escapeHtml(holiday.holiday_name)}</span>` : ''}</th>`;
        });
        html += '</tr></thead><tbody>';

        data.employees.forEach((employee) => {
            const employeeId = String(employee.employee_id);
            html += `<tr><td class="na-employee-cell"><div class="flex items-center gap-2"><input type="checkbox" class="na-checkbox na-employee-check" value="${escapeHtml(employeeId)}" aria-label="Select ${escapeHtml(employee.fullname)}"><span><span class="na-employee-name">${escapeHtml(employee.fullname)}</span>${employee.employee_code ? `<span class="na-employee-code">${escapeHtml(employee.employee_code)}</span>` : ''}</span></div></td>`;
            days.forEach((day) => {
                const shiftId = data.schedules?.[employeeId]?.[day] ?? '';
                const noteText = data.notes?.[employeeId]?.[day] ?? '';
                const isLeave = Boolean(data.leaves?.[employeeId]?.[day]);
                const holiday = data.holidays?.[day];
                const isUnpaidHoliday = Boolean(holiday && !Number(holiday.is_paid));
                const locked = isLeave || isUnpaidHoliday;
                const offLabel = isLeave ? 'On leave' : isUnpaidHoliday ? 'Unpaid holiday' : holiday ? 'Holiday (paid) · Off' : 'Off';
                html += `<td><select class="na-shift-select ${shiftId ? 'is-assigned' : ''}" data-employee="${escapeHtml(employeeId)}" data-date="${escapeHtml(day)}" data-saved-value="${escapeHtml(shiftId)}" data-locked="${locked ? '1' : '0'}" aria-label="${escapeHtml(employee.fullname)} · ${formatDay(day, {weekday:'long',month:'short',day:'numeric'})}" ${locked ? 'disabled' : ''}>`;
                if (isLeave || isUnpaidHoliday) {
                    html += `<option value="">${escapeHtml(offLabel)}</option>`;
                } else {
                    html += shiftOptions(shiftId, data.shifts, offLabel);
                }
                html += `</select><span class="na-cell-status" aria-live="polite"></span><button type="button" class="na-note-button ${noteText ? 'has-note' : ''}" data-roster-note data-employee="${escapeHtml(employeeId)}" data-date="${escapeHtml(day)}" aria-label="${noteText ? 'Edit' : 'Add'} note for ${escapeHtml(employee.fullname)} on ${formatDay(day, {weekday:'long',month:'short',day:'numeric'})}" title="${noteText ? 'Edit shift note' : 'Add shift note'}"><i data-lucide="${noteText ? 'notebook-pen' : 'file-plus-2'}" aria-hidden="true"></i><span>${noteText ? 'Note' : 'Add note'}</span></button></td>`;
            });
            html += '</tr>';
        });

        html += '</tbody></table></div>';
        scheduleContainer.classList.remove('na-empty');
        scheduleContainer.innerHTML = html;
        quickAssignPanel.hidden = false;
        filterHint.textContent = 'Choose a shift in the grid to save it immediately.';
        bulkShift.innerHTML = '<option value="">Off / remove shift</option><option value="rest">Rest day</option>' + Object.values(data.shifts || {}).map((shift) => {
            const label = `${shift.shift_code} (${shiftTime(shift.start_time)}–${shiftTime(shift.end_time)})`;
            return `<option value="${escapeHtml(shift.shift_id)}">${escapeHtml(label)}</option>`;
        }).join('');
        bulkShift.value = '';
        bulkDays.querySelectorAll('input').forEach((checkbox) => {
            checkbox.checked = false;
            checkbox.closest('.na-day-check')?.classList.remove('is-selected');
        });
        document.getElementById('selectAllEmployees').checked = false;
        document.getElementById('employeeCount').textContent = data.employees.length;
        saveMessage.textContent = '';
        saveMessage.className = 'text-xs text-gray-500';
        updateSelectedEmployeeCount();
        updateRosterStats();
        updateWeekLabel();
        pdfLink.href = `pdfreport.php?department=${encodeURIComponent(department)}&role=${encodeURIComponent(position)}&week_start=${encodeURIComponent(week)}`;
        pdfLink.hidden = false;
        const selectAllRows = document.getElementById('selectAllRows');
        selectAllRows?.addEventListener('change', () => {
            document.querySelectorAll('.na-employee-check').forEach((checkbox) => { checkbox.checked = selectAllRows.checked; });
            updateSelectedEmployeeCount();
        });
        document.querySelectorAll('.na-employee-check').forEach((checkbox) => checkbox.addEventListener('change', updateSelectedEmployeeCount));
        document.querySelectorAll('.na-shift-select').forEach((select) => select.addEventListener('change', () => saveShift(select)));
        document.querySelectorAll('[data-roster-note]').forEach((button) => button.addEventListener('click', () => openRosterNote(button)));
        document.querySelector('[data-exit-roster-fullscreen]')?.addEventListener('click', () => document.exitFullscreen?.());
        updateSelectedEmployeeCount();
        if (window.lucide) window.lucide.createIcons();
    }

    // Count by data-locked, not :disabled: a cell is also disabled while its own save is running.
    const editable = (select) => select.dataset.locked !== '1';
    function updateRosterStats() {
        const assigned = [...document.querySelectorAll('.na-shift-select')].filter((select) => editable(select) && select.value).length;
        const off = [...document.querySelectorAll('.na-shift-select')].filter((select) => editable(select) && !select.value).length;
        document.getElementById('assignmentCount').textContent = assigned;
        document.getElementById('offCount').textContent = off;
        for (let index = 0; index < 7; index += 1) {
            const count = [...document.querySelectorAll(`#assignScheduleTable tbody tr td:nth-child(${index + 2}) .na-shift-select`)].filter((select) => editable(select) && select.value).length;
            const target = document.querySelector(`[data-day-count="${index}"]`);
            if (target) target.textContent = `${count} assigned`;
        }
    }

    function updateSelectedEmployeeCount() {
        const count = document.querySelectorAll('.na-employee-check:checked').length;
        document.getElementById('selectedEmployeeCount').textContent = `${count} employee${count === 1 ? '' : 's'} selected`;
        const all = document.getElementById('selectAllRows');
        const selectedAll = count > 0 && count === document.querySelectorAll('.na-employee-check').length;
        if (all) all.checked = selectedAll;
        document.getElementById('selectAllEmployees').checked = selectedAll;
    }

    async function loadSchedule() {
        const department = currentDepartment();
        const position = positionSelect.value;
        const week = weekStart.value;
        updateWeekLabel();
        if (!department || !position || !week) {
            showEmpty('Choose a department and position', 'Your weekly employee roster will appear here.');
            filterHint.textContent = 'Select a department and position to load the roster.';
            return null;
        }
        const request = ++requestNumber;
        loadingState.classList.remove('hidden');
        scheduleContainer.classList.add('hidden');
        try {
            const url = `assignShift.php?ajax_filter=1&department=${encodeURIComponent(department)}&role=${encodeURIComponent(position)}&week_start=${encodeURIComponent(week)}`;
            const response = await fetch(url, {headers:{'Accept':'application/json'}});
            if (!response.ok) throw new Error('Unable to load the schedule.');
            const data = await response.json();
            if (request !== requestNumber) return null;
            renderSchedule(data, department, position, week);
            return data;
        } catch (error) {
            if (request === requestNumber) showEmpty('Could not load the schedule', 'Please try again or choose a different week.');
            return null;
        } finally {
            if (request === requestNumber) {
                loadingState.classList.add('hidden');
                scheduleContainer.classList.remove('hidden');
            }
        }
    }

    async function saveShift(select, newValue = select.value) {
        if (select.disabled || select.dataset.locked === '1') return false;
        const previousValue = select.dataset.savedValue ?? '';
        select.value = newValue;
        const status = select.parentElement.querySelector('.na-cell-status');
        select.disabled = true;
        select.classList.toggle('is-assigned', Boolean(select.value));
        status.textContent = 'Saving…';
        status.className = 'na-cell-status';
        try {
            const response = await fetch('save_schedule.php', {
                method: 'POST',
                headers: {'Content-Type':'application/x-www-form-urlencoded', 'Accept':'application/json'},
                body: new URLSearchParams({employee_id: select.dataset.employee, work_date: select.dataset.date, shift_id: select.value})
            });
            const result = await response.json();
            if (!response.ok || result.status !== 'success') throw new Error(result.message || 'The shift could not be saved.');
            select.dataset.savedValue = select.value;
            // Warnings from the HR3 rules (rest-day work, 7th day in a row, half-day leave) stay visible.
            const warning = (result.warnings || []).join(' ');
            status.textContent = warning ? `Saved · ${warning}` : 'Saved';
            status.title = warning;
            status.classList.add('is-saved');
            if (!warning) window.setTimeout(() => { if (status.textContent === 'Saved') status.textContent = ''; }, 1800);
            updateRosterStats();
            return true;
        } catch (error) {
            select.value = previousValue;
            select.classList.toggle('is-assigned', Boolean(previousValue));
            status.textContent = error.message || 'Save failed';
            status.classList.add('is-error');
            return false;
        } finally {
            select.disabled = false;
        }
    }

    const noteModal = document.getElementById('rosterNoteModal');
    const noteText = document.getElementById('rosterNoteText');
    let currentNoteCell = null;
    document.body.appendChild(noteModal);

    function openRosterNote(button) {
        currentNoteCell = button;
        const employeeId = button.dataset.employee;
        const employee = rosterData?.employees?.find((item) => String(item.employee_id) === employeeId);
        const date = button.dataset.date;
        const note = rosterData?.notes?.[employeeId]?.[date] || '';
        document.getElementById('rosterNoteTitle').textContent = `${employee?.fullname || 'Employee'} · ${formatDay(date, {weekday:'long',month:'short',day:'numeric'})}`;
        noteText.value = note;
        document.getElementById('rosterNoteStatus').textContent = '';
        noteModal.classList.remove('hidden');
        noteModal.classList.add('flex');
        noteText.focus();
    }

    function closeRosterNote() {
        noteModal.classList.add('hidden');
        noteModal.classList.remove('flex');
        currentNoteCell = null;
    }

    document.getElementById('closeRosterNote').addEventListener('click', closeRosterNote);
    document.getElementById('cancelRosterNote').addEventListener('click', closeRosterNote);
    noteModal.addEventListener('click', (event) => { if (event.target === noteModal) closeRosterNote(); });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !noteModal.classList.contains('hidden')) closeRosterNote(); });
    document.getElementById('saveRosterNote').addEventListener('click', async () => {
        if (!currentNoteCell) return;
        const button = document.getElementById('saveRosterNote');
        const status = document.getElementById('rosterNoteStatus');
        const employeeId = currentNoteCell.dataset.employee;
        const workDate = currentNoteCell.dataset.date;
        button.disabled = true;
        status.textContent = 'Saving note…';
        try {
            const response = await fetch('save_note.php', {
                method: 'POST',
                headers: {'Content-Type':'application/x-www-form-urlencoded', 'Accept':'application/json'},
                body: new URLSearchParams({employee_id: employeeId, work_date: workDate, notes: noteText.value})
            });
            const result = await response.json();
            if (!response.ok || result.status !== 'success') throw new Error(result.message || 'The note could not be saved.');
            if (!rosterData.notes[employeeId]) rosterData.notes[employeeId] = {};
            rosterData.notes[employeeId][workDate] = noteText.value;
            currentNoteCell.classList.toggle('has-note', Boolean(noteText.value.trim()));
            currentNoteCell.title = noteText.value.trim() ? 'Edit shift note' : 'Add shift note';
            currentNoteCell.setAttribute('aria-label', `${noteText.value.trim() ? 'Edit' : 'Add'} note for ${rosterData.employees.find((item) => String(item.employee_id) === employeeId)?.fullname || 'employee'} on ${formatDay(workDate, {weekday:'long',month:'short',day:'numeric'})}`);
            currentNoteCell.innerHTML = `<i data-lucide="${noteText.value.trim() ? 'notebook-pen' : 'file-plus-2'}" aria-hidden="true"></i><span>${noteText.value.trim() ? 'Note' : 'Add note'}</span>`;
            if (window.lucide) window.lucide.createIcons();
            closeRosterNote();
        } catch (error) {
            status.textContent = error.message || 'Could not save note.';
        } finally {
            button.disabled = false;
        }
    });

    async function saveInBatches(items) {
        let succeeded = 0;
        let failed = 0;
        for (let index = 0; index < items.length; index += 4) {
            const results = await Promise.all(items.slice(index, index + 4).map(({select, value}) => saveShift(select, value)));
            results.forEach((result) => result ? succeeded++ : failed++);
        }
        saveMessage.textContent = failed ? `${succeeded} saved, ${failed} failed. Check the marked cells and retry.` : `${succeeded} shift${succeeded === 1 ? '' : 's'} saved.`;
        saveMessage.className = failed ? 'text-xs text-red-700' : 'text-xs text-green-700';
        return {succeeded, failed};
    }

    async function applyBulk(items, confirmation) {
        if (!items.length) {
            saveMessage.textContent = 'No editable schedule cells match your selection.';
            saveMessage.className = 'text-xs text-amber-700';
            return;
        }
        if (!window.confirm(confirmation)) return;
        document.getElementById('applyBulk').disabled = true;
        document.getElementById('copyPreviousWeek').disabled = true;
        saveMessage.textContent = `Saving ${items.length} schedule cells…`;
        saveMessage.className = 'text-xs text-gray-500';
        await saveInBatches(items);
        document.getElementById('applyBulk').disabled = false;
        document.getElementById('copyPreviousWeek').disabled = false;
    }

    document.getElementById('applyBulk').addEventListener('click', () => {
        const employees = new Set([...document.querySelectorAll('.na-employee-check:checked')].map((checkbox) => checkbox.value));
        const dayIndexes = new Set([...bulkDays.querySelectorAll('input:checked')].map((checkbox) => Number(checkbox.value)));
        if (!employees.size || !dayIndexes.size) {
            saveMessage.textContent = 'Select at least one employee and one day first.';
            saveMessage.className = 'text-xs text-amber-700';
            return;
        }
        const items = [...document.querySelectorAll('.na-shift-select')]
            .filter((select) => employees.has(select.dataset.employee) && dayIndexes.has(new Date(`${select.dataset.date}T00:00:00`).getDay() === 0 ? 6 : new Date(`${select.dataset.date}T00:00:00`).getDay() - 1) && !select.disabled && select.value !== bulkShift.value)
            .map((select) => ({select, value: bulkShift.value}));
        const shiftLabel = bulkShift.selectedOptions[0]?.textContent || 'selected shift';
        applyBulk(items, `Apply ${shiftLabel} to ${items.length} selected employee/day cell${items.length === 1 ? '' : 's'}? Each changed cell will save immediately.`);
    });

    document.getElementById('selectAllEmployees').addEventListener('change', (event) => {
        document.querySelectorAll('.na-employee-check').forEach((checkbox) => { checkbox.checked = event.target.checked; });
        updateSelectedEmployeeCount();
    });

    document.getElementById('copyPreviousWeek').addEventListener('click', async () => {
        if (!rosterData || !weekStart.value) return;
        const previous = new Date(`${weekStart.value}T00:00:00`);
        previous.setDate(previous.getDate() - 7);
        const previousWeek = `${previous.getFullYear()}-${String(previous.getMonth() + 1).padStart(2, '0')}-${String(previous.getDate()).padStart(2, '0')}`;
        const department = currentDepartment();
        const position = positionSelect.value;
        saveMessage.textContent = 'Loading last week…';
        saveMessage.className = 'text-xs text-gray-500';
        try {
            const url = `assignShift.php?ajax_filter=1&department=${encodeURIComponent(department)}&role=${encodeURIComponent(position)}&week_start=${encodeURIComponent(previousWeek)}`;
            const response = await fetch(url, {headers:{'Accept':'application/json'}});
            if (!response.ok) throw new Error('Could not load the previous week.');
            const previousData = await response.json();
            if (!previousData.has_employees) {
                saveMessage.textContent = 'No employees were found for the previous week.';
                saveMessage.className = 'text-xs text-amber-700';
                return;
            }
            const items = [];
            document.querySelectorAll('.na-shift-select').forEach((select) => {
                if (select.disabled) return;
                const employeeId = select.dataset.employee;
                const previousDay = new Date(`${select.dataset.date}T00:00:00`);
                previousDay.setDate(previousDay.getDate() - 7);
                const key = `${previousDay.getFullYear()}-${String(previousDay.getMonth() + 1).padStart(2, '0')}-${String(previousDay.getDate()).padStart(2, '0')}`;
                const value = String(previousData.schedules?.[employeeId]?.[key] ?? '');
                if (select.value !== value) items.push({select, value});
            });
            await applyBulk(items, `Copy last week's assignments into this week? This will update ${items.length} editable employee/day cells.`);
        } catch (error) {
            saveMessage.textContent = error.message || 'Could not copy the previous week.';
            saveMessage.className = 'text-xs text-red-700';
        }
    });

    function moveWeek(amount) {
        const date = new Date(`${weekStart.value}T00:00:00`);
        date.setDate(date.getDate() + amount * 7);
        weekStart.value = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
        loadSchedule();
    }
    document.getElementById('previousWeek').addEventListener('click', () => moveWeek(-1));
    document.getElementById('nextWeek').addEventListener('click', () => moveWeek(1));
    document.getElementById('thisWeek').addEventListener('click', () => {
        const today = new Date();
        const monday = new Date(today);
        monday.setHours(0, 0, 0, 0);
        monday.setDate(today.getDate() - ((today.getDay() + 6) % 7));
        weekStart.value = `${monday.getFullYear()}-${String(monday.getMonth() + 1).padStart(2, '0')}-${String(monday.getDate()).padStart(2, '0')}`;
        loadSchedule();
    });
    weekStart.addEventListener('change', () => {
        if (weekStart.value) {
            const date = new Date(`${weekStart.value}T00:00:00`);
            date.setDate(date.getDate() - ((date.getDay() + 6) % 7));
            weekStart.value = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
        }
        loadSchedule();
    });
    positionSelect.addEventListener('change', loadSchedule);
    departmentSelect.addEventListener('change', () => loadPositions(currentDepartment()));
    document.getElementById('expandRoster').addEventListener('click', async () => {
        const rosterTable = scheduleContainer.querySelector('.na-table-wrap');
        if (!rosterTable) return;
        try {
            if (document.fullscreenElement === rosterTable) await document.exitFullscreen();
            else await rosterTable.requestFullscreen();
        } catch (error) {
            saveMessage.textContent = 'Full-screen view is not available in this browser.';
            saveMessage.className = 'text-xs text-amber-700';
        }
    });
    updateWeekLabel();

    if (currentDepartment()) {
        loadPositions(currentDepartment(), positionSelect.dataset.initialPosition || '');
    }
});
</script>
