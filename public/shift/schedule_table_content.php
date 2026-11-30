<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// schedule_table_content.php

if($selected_role && isset($employees) && $employees->num_rows > 0): ?>
<div class="flex justify-between items-center mb-2">
  <h2 class="font-semibold text-lg">Schedule</h2>
  <button type="button" onclick="openZoom(this)" aria-label="Expand schedule" aria-haspopup="dialog" aria-controls="zoomModal" aria-expanded="false" class="ui-action ui-action-view ui-action-icon">
    <div class="relative group">
      <svg id="zoom" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" class="w-6 h-6 cursor-pointer">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
              d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path>
      </svg>
      <span class="absolute bottom-full mb-2 left-1/2 -translate-x-1/2 w-max bg-gray-700 text-white text-xs rounded px-2 py-1 opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none">
        Expand schedule
      </span>
    </div>
  </button>
</div>

<!-- Holiday Banner for the Week -->
<?php if (!empty($holidays_by_date)): ?>
<div class="mb-4 p-3 bg-gradient-to-r from-red-50 to-orange-50 rounded-lg">
  <h3 class="text-sm font-semibold text-gray-700 flex items-center mb-2">
    <i data-lucide="calendar-check" class="w-4 h-4 mr-1 text-red-500"></i>
    Holidays This Week:
  </h3>
  <div class="flex flex-wrap gap-2">
    <?php foreach ($holidays_by_date as $date => $holiday): ?>
    <div class="holiday-badge flex items-center px-3 py-1.5 rounded-full text-xs font-medium text-white shadow-sm" 
         style="background-color: <?= $holiday['color_code'] ?>">
      <span><?= date('M d', strtotime($date)) ?>: <?= htmlspecialchars($holiday['holiday_name']) ?></span>
      <?php if ($holiday['is_paid']): ?>
        <span class="ml-2 px-1.5 py-0.5 bg-white/30 rounded-full text-[10px]">Paid</span>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div class="schedule-table-scroll bg-white shadow rounded-lg overflow-x-auto overflow-y-hidden p-2" tabindex="0" role="region" aria-label="Weekly schedule, scroll to see all days">
<table id="scheduleTable" data-no-datatable class="ui-table table-fixed w-full border-collapse text-sm whitespace-nowrap min-w-[700px]">
    <thead>
      <tr class="bg-gray-100">
        <th class="px-2 py-2 text-left font-semibold w-32">Employee</th>
        <?php foreach($days as $day): 
          $isHoliday = isset($holidays_by_date[$day]);
          $holiday = $isHoliday ? $holidays_by_date[$day] : null;
        ?>
          <th class="px-1 py-2 text-center font-semibold w-[12%] <?= $isHoliday ? 'border-t-4' : '' ?>" 
              <?= $isHoliday ? 'style="border-top-color: '.$holiday['color_code'].'"' : '' ?>>
            <div class="text-xs sm:text-sm">
              <?= date('D', strtotime($day)) ?><br>
              <span class="text-[10px] text-gray-500"><?= date('m/d', strtotime($day)) ?></span>
            </div>
            <?php if ($isHoliday): ?>
            <div class="text-[8px] sm:text-[10px] font-normal text-white mt-1 px-1 py-0.5 rounded truncate max-w-full holiday-badge"
                 style="background-color: <?= $holiday['color_code'] ?>; opacity: 0.9;">
              <?= htmlspecialchars($holiday['holiday_name']) ?>
            </div>
            <?php endif; ?>
          </th>
        <?php endforeach; ?>
      </tr>
    </thead>
    <tbody class="divide-y">
      <?php 
      $employees->data_seek(0); // Reset pointer
      while($emp=$employees->fetch_assoc()): ?>
        <tr>
          <td class="px-2 py-1 font-medium text-xs sm:text-sm whitespace-nowrap"><?= htmlspecialchars($emp['fullname']) ?></td>
          <?php foreach($days as $day): 
            $shift_id = $schedules[$emp['employee_id']][$day] ?? '';
            $note_text = $notes[$emp['employee_id']][$day] ?? '';
            $isLeave = isset($leaves[$emp['employee_id']][$day]);
            $isHoliday = isset($holidays_by_date[$day]);
            $holiday = $isHoliday ? $holidays_by_date[$day] : null;
            
            // Determine cell background based on holiday
            $cellStyle = '';
            if ($isHoliday && !$isLeave) {
                $cellStyle = 'style="background-color: ' . $holiday['color_code'] . '10;"';
            }
          ?>
          <td class="px-1 py-1 text-center align-middle holiday-cell" <?= $cellStyle ?>>
            <div class="flex flex-col items-center gap-1">
              <?php if ($isHoliday && !$isLeave): ?>
              <!-- Holiday indicator - shows holiday name -->
              <div class="text-[8px] sm:text-[10px] font-medium text-gray-600 mb-1">
                <?= htmlspecialchars($holiday['holiday_name']) ?>
                <?php if ($holiday['is_paid']): ?>
                  <span class="text-green-600">(Paid)</span>
                <?php endif; ?>
              </div>
              <?php endif; ?>
              
              <select data-employee="<?= $emp['employee_id'] ?>" data-date="<?= $day ?>" onchange="saveShift(this)"
                class="w-full text-[10px] sm:text-xs p-1 border rounded focus:ring-1 focus:ring-blue-500
                <?= ($isHoliday && !$holiday['is_paid']) ? 'bg-gray-100' : '' ?>"
                <?= ($isLeave || ($isHoliday && !$holiday['is_paid'])) ? 'disabled' : '' ?>>
                
                <?php if ($isLeave): ?>
                  <option value="" selected>On Leave</option>
                <?php elseif ($isHoliday && !$holiday['is_paid']): ?>
                  <!-- Unpaid holiday - no work, treated like day off -->
                  <option value="" selected>Holiday (Unpaid)</option>
                <?php else: ?>
                  <option value="" <?= $shift_id==''?'selected':'' ?>>
                    <?= $isHoliday ? 'Holiday (Paid)' : 'Off' ?>
                  </option>
                  <?php foreach($shiftsArray as $s): ?>
                    <option value="<?= $s['shift_id'] ?>" <?= $shift_id==$s['shift_id']?'selected':'' ?>>
                      <?= $s['shift_code'] ?> (<?= substr($s['start_time'],0,5) ?>-<?= substr($s['end_time'],0,5) ?>)
                    </option>
                  <?php endforeach; ?>
                <?php endif; ?>
              </select>
              
              <?php if (!$isLeave): ?>
              <button type="button" class="ui-action-icon ui-action ui-action-edit text-blue-500 hover:text-blue-700 text-lg sm:text-base"
                onclick="openNoteModal('<?= $emp['employee_id'] ?>','<?= $day ?>','<?= htmlspecialchars($note_text,ENT_QUOTES) ?>')" data-ui-action="edit" title="Edit shift note" aria-label="Edit shift note">
                <i data-lucide="pencil" aria-hidden="true"></i>
              </button>
              <?php endif; ?>
            </div>
          </td>
          <?php endforeach; ?>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>
</div>

<!-- Legend for Holiday Types -->
<?php if (!empty($holidays_by_date)): ?>
<div class="mt-4 p-3 bg-gray-50 rounded-lg">
  <h4 class="text-xs font-semibold text-gray-700 mb-2 flex items-center">
    <i data-lucide="info" class="w-3 h-3 mr-1"></i>
    Holiday Legend:
  </h4>
  <div class="flex flex-wrap gap-3 text-xs">
    <?php 
    $unique_holidays = [];
    foreach ($holidays_by_date as $holiday) {
        $unique_holidays[$holiday['holiday_type_id']] = $holiday;
    }
    foreach ($unique_holidays as $holiday): 
    ?>
    <div class="flex items-center gap-1">
      <span class="w-3 h-3 rounded-full" style="background-color: <?= $holiday['color_code'] ?>"></span>
      <span><?= htmlspecialchars($holiday['type_name']) ?>:</span>
      <span class="text-gray-600"><?= $holiday['is_paid'] ? 'Paid' : 'Unpaid' ?></span>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php endif; ?>
