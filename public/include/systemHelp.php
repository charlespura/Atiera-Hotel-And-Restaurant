<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$helpScope = hr_hr3_scope(); // from permissions: 'all' HR admin, 'department' approver, 'own'
$isAdmin = $helpScope === 'all';
$isManager = $helpScope === 'department';
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>System Help</title>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden">
  <div class="flex h-full">
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
      <main class="p-6 space-y-4">
        <div class="flex items-center justify-between border-b">
          <h2 class="text-xl font-semibold text-gray-800 mt-4">System Help</h2>
          <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
        </div>

        <div class="grid gap-6">
          <section class="bg-white shadow-md rounded-2xl p-6" aria-labelledby="demo-help-heading">
            <h3 id="demo-help-heading" class="text-lg font-semibold text-gray-800 mb-3">See HR3 in action</h3>
            <p class="text-gray-600 mb-4">A narrated introduction to your workspace, from attendance and schedules to leave, claims, and ATIERAbot.</p>
            <button type="button" class="demo-launch" data-demo-open aria-haspopup="dialog" aria-controls="system-demo">
              <span class="demo-launch-icon" aria-hidden="true">&#9654;</span>
              <span>Watch the HR3 demo</span><span class="demo-launch-note">With narration</span>
            </button>
          </section>
          <section class="bg-white shadow-md rounded-2xl p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-3">User Manual</h3>
            <p class="text-gray-600 mb-4">Quick guide to the main modules in the HR3 system.</p>
            <div class="grid md:grid-cols-2 gap-4">
              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800">Employee</p>
                <p class="text-sm text-gray-600">Manage employee profiles, departments, and positions.</p>
              </div>
              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800">Time and Attendance</p>
                <p class="text-sm text-gray-600">Clock in/out, attendance logs, and anomalies.</p>
              </div>
              <div class="border rounded-xl p-4">
                <p class="font-semibold text-gray-800">Shift and Schedule</p>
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
                <p class="font-semibold text-gray-800">Claims and Reimbursement</p>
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

          <section class="bg-white shadow-md rounded-2xl p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-3">Chatbot Help</h3>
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
      </main>
    </div>
  </div>
<?php include HR3_ROOT . '/resources/views/components/system-demo.php'; ?>
</body>
</html>
