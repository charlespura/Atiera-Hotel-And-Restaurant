<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$helpScope = hr_hr3_scope(); // from permissions: 'all' HR admin, 'department' approver, 'own'
$isAdmin = $helpScope === 'all';
$isManager = $helpScope === 'department';

/*
 * Step-by-step guides for staff. Each one follows the real screens and rules of its page; when a page's buttons,
 * tabs or rules change, update its guide here too. A guide shows only to people who can open its page.
 *   [title, who it is for, [steps], [good to know], [permissions: any one shows the guide]]
 */
$helpGuides = [
    'Hotel' => [
        ['Book a room (phone, walk-in, email)', 'Front desk / reservations', [
            'Go to <b>CORE1 · Hotel → Reservations</b>.',
            'Open the <b>Availability</b> tab to see how many rooms of each type are free per night.',
            'Open the <b>New reservation</b> tab. Enter the guest’s first and last name, phone or email, room type, arrival and departure dates, and adults and children.',
            'Choose the <b>Source</b> (phone, walk-in…). Leave <b>Agreed rate</b> blank to use the price list. Choose a company under <b>Bill to company</b> only if a company pays.',
            'Click <b>Book and confirm</b>.',
            'Open the reservation, and under <b>Deposit</b> enter the amount, method and reference, then click <b>Record deposit</b>.',
        ], [
            'A room type is never sold beyond its free rooms.',
            'To change dates, use <b>Change the stay → Save changes</b>. To cancel, write a reason and click <b>Cancel reservation</b>; you choose to refund the deposit or keep it as a fee.',
            'A guest who did not come can be marked <b>No-show</b> on or after the arrival date.',
        ], ['reservation.manage']],
        ['Confirm a booking from the guest website', 'Front desk / reservations', [
            'Go to <b>Reservations → Online requests</b>.',
            'Open the request. It shows how many rooms of that type are still free.',
            'Click <b>Confirm</b>, or write a reason and click <b>Decline</b>.',
        ], ['Nothing is charged online. Ask for the deposit after you confirm.'], ['reservation.manage']],
        ['Check in a guest', 'Front desk', [
            'Go to <b>CORE1 · Hotel → Front Desk</b>, tab <b>Arrivals</b>.',
            'Open the guest’s reservation.',
            'Under <b>Check in</b>, choose a room from <b>Room (clean and free)</b>.',
            'Enter the guest’s ID type and ID number, nationality and address.',
            'Click <b>Check in</b>. Any deposit is applied to the stay.',
        ], [
            'Only a confirmed reservation arriving today (or late) can check in.',
            'The room must be Clean or Inspected. If none is free, ask housekeeping to finish one.',
            'A guest on the blacklist cannot check in until a manager clears the guest profile.',
        ], ['frontdesk.manage']],
        ['Add a charge or payment to a guest’s bill (folio)', 'Front desk', [
            'Go to <b>Front Desk → In house</b> and open the guest.',
            'To add a charge: under <b>Post a charge</b>, choose the kind, enter the amount (VAT included) and a description, then click <b>Post charge</b>.',
            'To take a payment: under <b>Payment</b>, enter the amount and method, then click <b>Record payment</b>.',
        ], [
            'Card and bank payments need the approval or transfer reference.',
            'Restaurant bills charged to the room appear here by themselves.',
            'A big discount (<b>Give discount</b>) needs a manager’s username and 6-digit PIN.',
        ], ['frontdesk.manage']],
        ['Check out a guest', 'Front desk', [
            'Go to <b>Front Desk → Departures</b> and open the guest.',
            'Check the folio balance. Record the payment so the balance is ₱0.00, or, if a company pays, use <b>Bill to company (city ledger)</b>.',
            'If the guest paid too much, use <b>Refund overpayment</b>.',
            'Click <b>Check out</b>.',
        ], [
            'Check-out first posts any room nights not charged yet. If a balance is left, the system tells you the amount and does not check out.',
            'After check-out, the room becomes Dirty and goes to housekeeping, and you get a feedback link for the guest.',
        ], ['frontdesk.manage']],
        ['Run the night audit', 'Front desk (night shift)', [
            'Go to <b>Front Desk → Night audit</b>.',
            'Click <b>Run night audit</b> once per night.',
        ], [
            'It posts tonight’s room charge for every in-house guest and plans tomorrow’s stay-over cleaning.',
            'It cannot run for a future date.',
        ], ['frontdesk.manage']],
        ['Clean and inspect a room', 'Room attendants and housekeeping supervisor', [
            'Attendant: go to <b>CORE1 · Hotel → Housekeeping → My rooms</b>.',
            'Click <b>Start</b> when you begin a room and <b>Done</b> when it is finished.',
            'Supervisor: go to <b>Housekeeping → Tasks</b>, assign rooms to attendants, and click <b>Inspect</b> on finished rooms (or send them back to redo).',
        ], [
            'Done makes the room Clean, so it can already be checked in. Inspect makes it Inspected (ready to sell).',
            'Attendants see only their own rooms. Someone on approved leave cannot be assigned.',
        ], ['housekeeping.view', 'housekeeping.manage']],
    ],
    'Restaurant' => [
        ['Take a dine-in order', 'Servers / cashiers', [
            'Go to <b>CORE2 · Restaurant → POS</b>, tab <b>Tables and orders</b>.',
            'On a free table, enter the number of guests and click <b>Seat</b>.',
            'Under <b>Add a dish</b>, choose the dish and quantity, add a note for the kitchen if needed, then click <b>Add</b>. Repeat for each dish.',
            'Click <b>Send … to kitchen</b>. The dishes appear on the Kitchen Display.',
            'When the kitchen marks them ready, click <b>Mark ready dishes served</b>.',
        ], [
            'Before a dish is sent you can still <b>Remove</b> it. After it is sent, it can only be voided with a reason and a manager’s PIN.',
        ], ['pos.use', 'pos.supervise']],
        ['Take-out or room service', 'Servers / cashiers', [
            'In the <b>POS</b>, under <b>New take-out or room service</b>, choose the type.',
            'For take-out, enter the guest’s name. For room service, choose the in-house guest.',
            'Click <b>Open order</b>, then add dishes and send them to the kitchen as for dine-in.',
        ], [], ['pos.use', 'pos.supervise']],
        ['Take payment for a bill', 'Servers / cashiers', [
            'Open the order in the <b>POS</b>.',
            'Choose the <b>Method</b>. For cash, enter <b>Cash received</b>; for card or e-wallet, enter the reference.',
            'Click <b>Take payment</b>. The change is shown. Click <b>Print receipt</b> if the guest wants one.',
            'For a hotel guest who wants to pay at check-out, choose the room under <b>Or charge to room</b> and click <b>Charge to room</b>.',
        ], [
            'Dine-in and room-service bills include the 10% service charge, which goes to the staff.',
            'A discount needs a reason (senior, PWD, promo…). A discount above the limit needs a manager’s username and PIN.',
            'Voiding a whole order needs a reason and a manager’s PIN.',
        ], ['pos.use', 'pos.supervise']],
        ['Cook the orders (kitchen display)', 'Kitchen staff', [
            'Go to <b>CORE2 · Restaurant → Kitchen Display</b>. Orders are listed oldest first.',
            'Click <b>Start</b> when you begin a dish and <b>Ready</b> when it is done (or <b>All ready</b> for the whole order).',
        ], ['The screen refreshes every 20 seconds. An order waiting more than 15 minutes turns red.'], ['kitchen.view']],
        ['Set your manager PIN', 'Restaurant and front desk supervisors', [
            'Click your name at the top right, then <b>Sign-in &amp; security</b>.',
            'Under <b>Manager override PIN</b>, enter six digits and click <b>Save PIN</b>.',
        ], [
            'Staff ask you to type your username and PIN on their screen to approve a void, a big discount or a refund. You cannot approve your own.',
            'Five wrong PINs lock it for 15 minutes.',
        ], ['pos.supervise', 'frontdesk.supervise']],
    ],
    'Attendance, leave and pay' => [
        ['Clock in and clock out', 'Every employee', [
            'Go to the clock-in computer at the office.',
            'Look at the camera with your face in the oval, eyes open.',
            'Blink once, then turn your head a little to the left or right.',
            'When the button turns green, click <b>Clock In / Clock Out</b>.',
            'Do the same at the end of your shift. The system knows whether it is a clock-in or a clock-out.',
        ], [
            'You need a shift assigned for today. Without one, the clock refuses you; ask your manager.',
            'Clock-in opens a little before your shift starts. Arriving after the grace period counts as late.',
            'If you forgot to clock out, file an attendance correction (next guide).',
            'If face recognition is off or not working, ask HR to enter your attendance.',
        ], []],
        ['Fix a missed or wrong clock time', 'Every employee; approvers', [
            'Go to <b>HR3 · Workforce → Time &amp; Attendance → Corrections</b>.',
            'Under <b>File a correction</b>, pick the work day, enter the right clock-in and clock-out times and the reason.',
            'Click <b>Send for approval</b>.',
            'Approver: open <b>My Approvals</b> or the Corrections page, then approve, or write why and click <b>Reject correction</b>.',
        ], [
            'You can only pick your scheduled days in the open cut-off, a few days back.',
            'Nobody approves their own correction.',
        ], ['attendance.correction.request', 'attendance.correction.approve']],
        ['File leave', 'Every employee', [
            'Go to <b>HR3 · Workforce → Leave Management</b>.',
            'Click <b>+ File leave</b>.',
            'Choose the leave type, the <b>From</b> and <b>To</b> dates, and full day or half day.',
            'Write the reason, and attach a document if the leave type needs one.',
            'Click <b>File leave</b>. Your department’s approver is told.',
        ], [
            'Approved leave takes the days from your balance and shows on your timesheet.',
            'You can cancel pending leave any time, or approved leave before it starts; the days come back.',
        ], ['leave.request']],
        ['Approve or reject leave', 'Department heads and HR', [
            'Go to <b>Leave Management → To approve</b>, or open <b>My Approvals</b>.',
            'Check who else is off those days.',
            'Write a note if needed (the employee sees it) and click <b>Approve</b> or <b>Reject</b>.',
        ], [
            'In <b>My Approvals</b> you can set a backup approver for days you are away.',
        ], ['leave.approve']],
        ['Close the cut-off (before payroll)', 'HR and department heads', [
            'Go to <b>HR3 · Workforce → Timesheet &amp; Cut-off → Close the cut-off</b>.',
            'Clear every open item in the checklist: attendance exceptions (such as missing clock-outs), and corrections, leave, overtime, official business, shift requests and timesheets still waiting. Each item links to its page. Click <b>Check again</b>.',
            'When the period has ended and nothing is open, HR clicks <b>Close the cut-off</b>.',
        ], ['After closing, the attendance of that period is final and payroll is told.'], ['timesheet.approve']],
        ['Run payroll', 'Payroll officer, payroll approver, finance', [
            'Payroll officer: go to <b>HR4 → Payroll</b>, create the period (or open it) and click <b>Compute payroll from HR3</b>.',
            'Approver (a different person): open the period, check the payslips, and click <b>Approve</b>. If something is wrong, use <b>Send back</b>.',
            'Finance: go to <b>FIN · Financials → Payables &amp; Payments → Payments</b>. Approve the payroll voucher. A big amount (₱100,000 or more by default) needs a second finance approver too.',
            'Cashier: click <b>Release</b>. Employees can then see their payslips.',
        ], [
            'Payroll cannot be approved until HR3 closes the cut-off.',
            'Whoever computed the payroll cannot approve it.',
        ], ['payroll.run', 'payroll.approve', 'disbursement.approve', 'disbursement.release']],
        ['See your payslip', 'Every employee', [
            'Go to <b>HR2 · Talent Development → Self-Service → My payslips</b>.',
            'Open the payslip of the period.',
        ], ['A payslip shows only after finance releases the payroll.'], ['payslip.view']],
    ],
    'Accounts' => [
        ['Give a new employee a login', 'HR / system admin', [
            'Add the employee first under <b>Employee</b> if they are not there yet.',
            'Go to <b>Administration → User Management</b> and click <b>Create Account</b>.',
            '<b>Who</b>: choose the employee.',
            '<b>Access</b>: keep the suggested roles or tick others.',
            '<b>Sign-in</b>: check the username and email, then choose <b>Email an invite (recommended)</b>, or <b>Give a one-time password</b> if they have no email.',
            '<b>Review</b>, then create. The invite link or one-time password is shown once only; give it to the employee.',
        ], [
            'Department managers can only create accounts for their own department.',
            'To use the face clock-in, upload the employee’s face photo: in <b>User Management</b>, edit their account and set the <b>Profile Image</b>.',
        ], ['user.manage']],
    ],
];
$helpGuides = array_filter(array_map(
    static fn (array $guides): array => array_values(array_filter(
        $guides,
        static fn (array $guide): bool => $guide[4] === [] || (bool) array_filter($guide[4], static fn (string $permission): bool => hr_can($permission))
    )),
    $helpGuides
));
?>

<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('System Help'); ?>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('System Help', null); ?>
<div class="grid gap-6">
          <section class="hr-card" id="guides" aria-labelledby="guides-heading">
            <h3 id="guides-heading" class="hr-card-title">How to do your work: step by step</h3>
            <p class="text-gray-600 mb-4">Click a task to see the steps. You only see the tasks your account can do.</p>
            <style>
              .help-guide-group { margin: 0 0 18px; }
              .help-guide-group h4 { margin: 0 0 8px; font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); }
              .help-guide { border: 1px solid var(--border); border-radius: 12px; margin-bottom: 8px; background: var(--surface); }
              .help-guide summary { cursor: pointer; padding: 12px 14px; font-weight: 600; color: var(--text); display: flex; justify-content: space-between; gap: 12px; }
              .help-guide summary small { font-weight: 400; color: var(--muted); }
              .help-guide[open] summary { border-bottom: 1px solid var(--border); }
              .help-guide-body { padding: 12px 14px 14px; font-size: 14px; color: var(--text); }
              .help-guide-body ol { list-style: decimal; margin: 0 0 0 20px; padding: 0; }
              .help-guide-body ol li { margin-bottom: 6px; }
              .help-guide-body ul { list-style: disc; margin: 0 0 0 20px; padding: 0; color: var(--muted); }
              .help-guide-body ul li { margin-bottom: 4px; }
              .help-guide-note { margin: 12px 0 6px; font-weight: 600; font-size: 13px; }
            </style>
            <?php foreach ($helpGuides as $group => $guides): ?>
              <div class="help-guide-group">
                <h4><?= hr_e($group) ?></h4>
                <?php foreach ($guides as [$title, $who, $steps, $notes]): ?>
                  <details class="help-guide">
                    <summary><span><?= hr_e($title) ?></span><small><?= hr_e($who) ?></small></summary>
                    <div class="help-guide-body">
                      <ol><?php foreach ($steps as $step): ?><li><?= $step /* fixed text written above */ ?></li><?php endforeach; ?></ol>
                      <?php if ($notes): ?>
                        <p class="help-guide-note">Good to know</p>
                        <ul><?php foreach ($notes as $note): ?><li><?= $note ?></li><?php endforeach; ?></ul>
                      <?php endif; ?>
                    </div>
                  </details>
                <?php endforeach; ?>
              </div>
            <?php endforeach; ?>
            <p class="text-sm text-gray-600">Stuck? Ask ATIERAbot, or ask your supervisor.</p>
          </section>
          <section class="hr-card" aria-labelledby="demo-help-heading">
            <h3 id="demo-help-heading" class="hr-card-title">See HR3 in action</h3>
            <p class="text-gray-600 mb-4">A narrated introduction to your workspace, from attendance and schedules to leave, claims, and ATIERAbot.</p>
            <button type="button" class="ui-button ui-button-secondary demo-launch" data-demo-open aria-haspopup="dialog" aria-controls="system-demo">
              <span class="demo-launch-icon" aria-hidden="true">&#9654;</span>
              <span>Watch the HR3 walkthrough</span><span class="demo-launch-note">With narration</span>
            </button>
          </section>
          <section class="hr-card">
            <h3 class="hr-card-title">User Manual</h3>
            <p class="text-gray-600 mb-4">Quick guide to the main modules in the HR3 system.</p>
            <div class="grid md:grid-cols-2 gap-4">
              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800">Employee</p>
                <p class="text-sm text-gray-600">Manage employee profiles, departments, and positions.</p>
              </div>
              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800">Time &amp; Attendance</p>
                <p class="text-sm text-gray-600">Clock in/out, attendance logs, and anomalies.</p>
              </div>
              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800">Shift &amp; Schedule</p>
                <p class="text-sm text-gray-600">Assign shifts, review schedules, and requests.</p>
              </div>
              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800">Timesheet</p>
                <p class="text-sm text-gray-600">Review timesheets, approvals, and reports.</p>
              </div>
              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800">Leave Management</p>
                <p class="text-sm text-gray-600">Leave balances, requests, approvals, and assignments.</p>
              </div>
              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800">Claims &amp; Reimbursement</p>
                <p class="text-sm text-gray-600">Submit, approve, and track claims.</p>
              </div>
              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800">User Management</p>
                <p class="text-sm text-gray-600">Manage user accounts, roles, and access.</p>
              </div>
              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800">Dashboard</p>
                <p class="text-sm text-gray-600">View summaries and KPIs across modules.</p>
              </div>
            </div>
          </section>

          <section class="hr-card">
            <h3 class="hr-card-title">Chatbot Help</h3>
            <p class="text-gray-600 mb-4">Use these commands in ATIERAbot.</p>

            <div class="grid md:grid-cols-2 gap-4 text-sm text-gray-700">
              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800 mb-2">General</p>
                <ul class="list-disc ml-5 space-y-1">
                  <li>shift / schedule</li>
                  <li>shift tomorrow</li>
                  <li>shift YYYY-MM-DD</li>
                  <li>leave / leave balance</li>
                  <li>leave request pending</li>
                  <li>timesheet</li>
                  <li>claims</li>
                  <li>attendance</li>
                  <li>anomalies / anomaly</li>
                  <li>holiday / holidays</li>
                  <li>profile / my info</li>
                  <li>who am i</li>
                  <li>help</li>
                </ul>
              </div>

              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800 mb-2">Shift Requests</p>
                <ul class="list-disc ml-5 space-y-1">
                  <li>shift request</li>
                  <li>pending shift request</li>
                  <li>approved shift request</li>
                  <li>rejected shift request</li>
                </ul>
              </div>

              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800 mb-2">No-Shift / Absence</p>
                <ul class="list-disc ml-5 space-y-1">
                  <li>no shift &lt;date/range&gt;</li>
                  <li>absence &lt;date/range&gt;</li>
                </ul>
              </div>

              <?php if ($isAdmin || $isManager): ?>
              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800 mb-2">Admin / Manager</p>
                <ul class="list-disc ml-5 space-y-1">
                  <li>employees</li>
                  <li>departments</li>
                  <li>positions</li>
                  <li>total employees</li>
                  <li>total employees clock in</li>
                  <li>how many users</li>
                  <li>how many verified email</li>
                  <li>how many employee connected to discord</li>
                  <li>employee discord</li>
                  <li>recent login</li>
                  <li>most login</li>
                </ul>
              </div>
              <?php endif; ?>

              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800 mb-2">Links</p>
                <ul class="list-disc ml-5 space-y-1">
                  <li>open claims</li>
                  <li>open timesheet</li>
                  <li>open leave</li>
                  <li>open assign leave</li>
                  <li>open shift schedule</li>
                </ul>
              </div>

              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800 mb-2">Date Formats</p>
                <ul class="list-disc ml-5 space-y-1">
                  <li>YYYY-MM-DD</li>
                  <li>jan 1</li>
                  <li>jan 1 2026</li>
                  <li>feb 1 - feb 28</li>
                  <li>feb 1 - feb 28 2026</li>
                </ul>
              </div>
            </div>
          </section>
        </div>
      <?php hr_shell_close(); ?>
  </div>
<?php include APP_ROOT . '/resources/views/components/system-demo.php'; ?>
</body>
</html>
