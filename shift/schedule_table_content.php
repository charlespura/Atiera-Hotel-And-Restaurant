<?php
// schedule_table_content.php
if($selected_role && isset($employees) && $employees->num_rows > 0): ?>
<div class="flex justify-between items-center mb-2">
  <h2 class="font-semibold text-lg">Schedule</h2>
  <button onclick="openZoom()" class="bg-blue-500 hover:bg-blue-600 text-white p-2 rounded flex items-center justify-center">
    <div class="relative group">
      <svg id="zoom" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" class="w-6 h-6 cursor-pointer">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
              d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path>
      </svg>
      <span class="absolute bottom-full mb-2 left-1/2 -translate-x-1/2 w-max bg-gray-700 text-white text-xs rounded px-2 py-1 opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none">
        Toggle Fullscreen
      </span>
    </div>
  </button>
</div>
<div class=" bg-white shadow rounded-lg overflow-x-auto overflow-y-hidden p-2">
<table id="scheduleTable" class="table-fixed w-full border-collapse text-sm whitespace-nowrap min-w-[700px]">
    <thead>
      <tr class="bg-gray-100">
        <th class="px-2 py-2 text-left font-semibold w-32">Employee</th>
        <?php foreach($days as $day): ?>
          <th class="px-1 py-2 text-center font-semibold w-[12%]">
            <div class="text-xs sm:text-sm">
              <?= date('D', strtotime($day)) ?><br>
              <span class="text-[10px] text-gray-500"><?= date('m/d', strtotime($day)) ?></span>
            </div>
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
          ?>
          <td class="px-1 py-1 text-center align-middle">
            <div class="flex flex-col items-center gap-1">
              <select data-employee="<?= $emp['employee_id'] ?>" data-date="<?= $day ?>" onchange="saveShift(this)"
                class="w-full text-[10px] sm:text-xs p-1 border rounded focus:ring-1 focus:ring-blue-500"
                <?= $isLeave ? 'disabled' : '' ?>>
                <?php if ($isLeave): ?>
                  <option value="" selected>On Leave</option>
                <?php else: ?>
                  <option value="" <?= $shift_id==''?'selected':'' ?>>Off</option>
                  <?php foreach($shiftsArray as $s): ?>
                    <option value="<?= $s['shift_id'] ?>" <?= $shift_id==$s['shift_id']?'selected':'' ?>>
                      <?= $s['shift_code'] ?> (<?= substr($s['start_time'],0,5) ?>-<?= substr($s['end_time'],0,5) ?>)
                    </option>
                  <?php endforeach; ?>
                <?php endif; ?>
              </select>
              <button type="button" class="text-blue-500 hover:text-blue-700 text-lg sm:text-base"
                onclick="openNoteModal('<?= $emp['employee_id'] ?>','<?= $day ?>','<?= htmlspecialchars($note_text,ENT_QUOTES) ?>')">
                📝
              </button>
            </div>
          </td>
          <?php endforeach; ?>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>