<?php
/** Live schedule template and controller excerpts with inert records. */
function hr3_partial_review_actual_schedule(): void {
?>
<?php
// Presentation-only fragment; no controllers, database, heartbeat, or real requests.
$scheduleRoot = APP_PUBLIC_ROOT;
$scheduleSource = file_get_contents($scheduleRoot . '/shift/assignShift.php');
preg_match('~<style>(.*?)</style>~s', $scheduleSource, $scheduleStyles);
$zoomStart = strpos($scheduleSource, '          <div id="zoomModal"');
$zoomEnd = strpos($scheduleSource, '          <?php ', strpos($scheduleSource, '          <!-- Note Modal -->', $zoomStart));
$controllerStart = strpos($scheduleSource, "  document.addEventListener('DOMContentLoaded', function() {", strpos($scheduleSource, '// AJAX Filtering for Admin/Manager View'));
$controllerEnd = strpos($scheduleSource, '  // Save shift function', $controllerStart);
$controller = substr($scheduleSource, $controllerStart, $controllerEnd - $controllerStart);
$noteControllerStart = strpos($scheduleSource, '  // Note modal functions');
$noteControllerEnd = strpos($scheduleSource, '  function saveNote()', $noteControllerStart);
$noteController = substr($scheduleSource, $noteControllerStart, $noteControllerEnd - $noteControllerStart);
$days = [];
for ($i = 0; $i < 7; $i++) $days[] = date('Y-m-d', strtotime('2026-10-26 +' . $i . ' days'));
$scheduleRows = [];
for ($i = 1; $i <= 36; $i++) $scheduleRows[] = ['employee_id' => 'sample-' . $i, 'fullname' => 'Employee ' . $i . ' Long Family Name'];
$employees = new class($scheduleRows) {
    public $num_rows; private $rows; private $index = 0;
    public function __construct($rows) { $this->rows = $rows; $this->num_rows = count($rows); }
    public function data_seek($index) { $this->index = $index; }
    public function fetch_assoc() { return $this->rows[$this->index++] ?? null; }
};
$selected_role = 'admin';
$schedules = ['sample-1' => [$days[0] => 'morning']];
$notes = ['sample-1' => [$days[0] => 'Keep the existing note']];
$leaves = [];
$shiftsArray = [
    ['shift_id' => 'morning', 'shift_code' => 'AM', 'start_time' => '08:00:00', 'end_time' => '17:00:00'],
    ['shift_id' => 'evening', 'shift_code' => 'PM', 'start_time' => '16:00:00', 'end_time' => '01:00:00'],
];
$holidays_by_date = [$days[6] => ['color_code' => '#f59e0b', 'holiday_name' => "All Saints' Day", 'is_paid' => 1, 'holiday_type_id' => 'special', 'type_name' => 'Special holiday']];
$scheduleResponse = ['roles' => [['position_id' => 'admin', 'title' => 'HR3 Admin']], 'employees' => $scheduleRows, 'schedules' => $schedules, 'notes' => $notes, 'leaves' => (object)$leaves, 'shifts' => $shiftsArray, 'week_days' => $days, 'has_employees' => true, 'holidays' => $holidays_by_date];
?>
<style><?= $scheduleStyles[1] ?></style>
<div class="page-panel">
  <h2>Role-Based Shift Scheduling</h2>
  <div class="grid gap-3 md:grid-cols-3">
    <select id="departmentSelect" aria-label="Department"><option value="hr3">HR3</option></select>
    <select id="positionSelect" aria-label="Position"><option value="admin">HR3 Admin</option></select>
    <input id="weekStart" aria-label="Week start" type="date" value="2026-10-26">
  </div>
  <div id="loading" class="hidden">Loading schedule...</div>
  <div id="pdfButtonContainer"></div>
  <div id="scheduleContainer"><?php include $scheduleRoot . '/shift/schedule_table_content.php'; ?></div>
  <?= substr($scheduleSource, $zoomStart, $zoomEnd - $zoomStart) ?>
</div>
<script>
window.scheduleFixtureChanges = [];
window.scheduleFixtureNotes = [];
window.scheduleFixtureSavedNotes = [];
let currentEmployee = null;
let currentDate = null;
window.saveShift = function(select) { window.scheduleFixtureChanges.push({ employee: select.dataset.employee, date: select.dataset.date, value: select.value }); };
<?= $noteController ?>
const scheduleFixtureOriginalOpenNote = window.openNoteModal;
window.openNoteModal = function(employee, date, note) {
    window.scheduleFixtureNotes.push({ employee, date, note });
    scheduleFixtureOriginalOpenNote(employee, date, note);
};
window.saveNote = function() {
    window.scheduleFixtureSavedNotes.push({ employee: currentEmployee, date: currentDate, note: document.getElementById('noteText').value });
    closeNoteModal();
};
const scheduleFixtureResponse = <?= json_encode($scheduleResponse, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const scheduleFixtureOriginalFetch = window.fetch;
window.fetch = function(input, options) {
    if (String(input).includes('ajax_filter=1')) return Promise.resolve({ json: () => Promise.resolve(scheduleFixtureResponse) });
    return scheduleFixtureOriginalFetch.call(window, input, options);
};
<?= $controller ?>
</script>

<?php
}
