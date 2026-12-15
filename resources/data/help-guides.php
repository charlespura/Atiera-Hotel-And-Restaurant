<?php

/**
 * Step-by-step guides for System Help (legacy public/include/system-help.php): group => [title, who it is for, [steps],
 * [good to know], [permissions: any one shows the guide; none = everyone]]. Steps hold fixed HTML written here.
 * When a page's buttons, tabs or rules change, update its guide here too.
 */

return [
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
        ['File a claim (reimbursement)', 'Every employee', [
            'Go to <b>HR3 · Workforce → Claims → File a claim</b>. If the page asks for your password before it shows amounts, enter it.',
            'Under <b>Create claim request</b>, choose the <b>Event</b> and the <b>Currency</b> (PHP is chosen for you), write the <b>Remarks</b>, then click <b>Create claim</b>. This makes a draft.',
            'Open the claim. Under <b>Expenses</b>, choose the expense type, date and amount (add a note if needed) and click <b>Add expense</b>. Repeat for each expense.',
            'Under <b>Receipts and attachments</b>, choose the file, add a description and click <b>Upload receipt</b>.',
            'Under <b>What you can do</b>, click <b>Submit</b> and confirm.',
        ], [
            'Your manager endorses the claim and Finance approves it for payment.',
            'Only the actions that apply to the claim’s status are shown under <b>What you can do</b>.',
            'To see how a claim is going, open <b>My claims</b>; it lists every claim with its status.',
        ], ['claims.submit', 'claims.approve']],
    ],
    'Employees' => [
        ['Add an employee', 'HR / people managers', [
            'Go to <b>Employee</b> and click <b>Add employee</b>.',
            'Fill in <b>Personal information</b> and <b>Contact information</b>.',
            'Under <b>Employment details</b>, choose the <b>Department</b>, <b>Position</b> and <b>Status</b>. Positions shown depend on the department you pick.',
            'Under <b>Compensation</b>, enter the currency and monthly salary if you have them.',
            'If you can create accounts, tick <b>Create a sign-in account</b> to give the employee a login with the Employee role.',
            'Click <b>Add employee</b>.',
        ], [
            'With a sign-in account, an invite is emailed to the personal email. With no email, a one-time password is shown on screen.',
            'Add more roles later in <b>Administration → User Management</b> or <b>Roles &amp; Permissions</b>.',
        ], ['employee.edit']],
        ['Edit an employee’s details', 'HR / people managers', [
            'Go to <b>Employee</b>. Use the search form (name, department, position) to find the person.',
            'Click <b>Open</b> on the employee’s row.',
            'Change the <b>Personal information</b>, <b>Contact information</b> or <b>Employment details</b> (department, position, status).',
            'Click <b>Save changes</b>.',
        ], [
            'The Save changes button shows only if your account may edit that employee.',
            'The <b>Compensation</b> section shows only to people allowed to see salaries.',
        ], ['employee.edit']],
        ['Remove or deactivate an employee', 'HR / system admin', [
            'These are three different things. Pick the one you mean:',
            '<b>Employee left the company (keeps history):</b> open the employee under <b>Employee → Open</b>, set <b>Status</b> to <b>Terminated</b> and click <b>Save changes</b>. Attendance, payroll and other records stay.',
            '<b>Stop the person signing in:</b> go to <b>Administration → User Management</b> and click <b>Turn off</b> on their account (you will be asked for your password). They are signed out and cannot sign in or clock in until you click <b>Turn on</b>.',
            '<b>Delete the employee record for good:</b> on <b>Employee</b>, tick the person (or click the delete icon on the row), click <b>Delete selected</b> and confirm.',
        ], [
            'Delete cannot be undone, and only people with company-wide edit access can do it.',
            'Delete fails if the employee still has attendance, payroll or account records. Use Terminated instead.',
            'Turning off an account does not change the employee record.',
        ], ['employee.edit', 'user.manage']],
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
        ['Change your password', 'Every user', [
            'Click your name or photo at the top right and choose <b>Change Password</b>.',
            'Enter your <b>current password</b>, then the <b>new password</b> twice. The strength bar shows Weak, Medium or Strong; <b>Generate Strong Password</b> can make one for you.',
            'Click <b>Change Password</b>.',
        ], [
            'If you forgot your password, use <b>Forgot password?</b> on the sign-in page instead.',
            'If HR gave you a one-time password, you must replace it here before you can use the system.',
        ], []],
    ],
    'Requests and self-service' => [
        ['Ask for a cash advance or loan', 'Every employee', [
            'Go to <b>HR2 · Talent Development → Self-Service → My loans</b>.',
            'Under <b>Ask for a cash advance or loan</b>, choose the <b>Type</b>, enter the <b>Amount</b> and <b>Pay back over (payrolls)</b>, and write <b>What is it for?</b>.',
            'Click <b>Send to HR</b>.',
        ], ['The page shows how much you can borrow and how much is still to pay. A request that is not decided yet can be cancelled from the same page.'], ['loan.request']],
        ['Request a document (COE, BIR 2316, payslip copy)', 'Every employee', [
            'Go to <b>HR2 · Talent Development → Self-Service → Documents</b>.',
            'Under <b>Request a document</b>, choose the <b>Document</b> and write the <b>Purpose</b>. For a BIR 2316 choose the tax year; for a payslip copy choose the payroll period.',
            'Click <b>Send request</b>.',
        ], [
            'HR issues a COE and payslip copies with a verification code. HR uploads the signed BIR 2316.',
            'Under <b>My document requests</b> you see the status and can view or download the file when it is Ready. A Pending request can be cancelled.',
        ], ['document.request']],
        ['File overtime', 'Every employee', [
            'Go to <b>HR3 · Workforce → Overtime &amp; OB → Overtime requests</b>.',
            'Under <b>File overtime</b>, enter the <b>Date</b>, <b>From</b>, <b>To</b> and the <b>Reason</b>.',
            'Click <b>Send for approval</b>.',
        ], ['Your approver decides on it. You can follow it under your own requests on the same page.'], ['overtime.request']],
        ['File official business (OB)', 'Every employee', [
            'Go to <b>HR3 · Workforce → Overtime &amp; OB → Official business</b>.',
            'Under <b>File official business</b>, enter the <b>Date</b>, <b>From</b>, <b>To</b>, the <b>Destination</b> and the <b>Purpose</b>.',
            'Click <b>Send for approval</b>.',
        ], ['Your approver decides on it. You can follow it under your own requests on the same page.'], ['ob.request']],
        ['File your resignation', 'Every employee', [
            'Go to <b>HR2 · Talent Development → Self-Service → Resignation</b>.',
            'Enter your <b>Intended last working day</b> and the <b>Reason</b> (at least 10 characters).',
            'Click <b>File resignation</b>.',
        ], [
            'The Labor Code asks for at least 30 days’ written notice.',
            'After HR approves, you go through clearance. While a resignation is open, the page shows its status and a <b>Withdraw resignation</b> button when withdrawing is still allowed.',
        ], ['separation.request']],
        ['Ask to change your profile details', 'Every employee', [
            'Go to <b>HR2 · Talent Development → Self-Service → Profile requests</b>.',
            'Under <b>Request a change</b>, choose the <b>Detail</b>, enter the <b>New value</b> and a <b>Reason</b>, then click <b>Send request</b>.',
            'Follow the status under <b>My requests</b>.',
        ], ['Your details change only after the person responsible approves the request.'], ['ess.profile.update']],
    ],
    'Logistics, fleet and administrative' => [
        ['Make a purchase request', 'Any department that needs supplies', [
            'Go to <b>LOG1 · Logistics 1 → Purchase Requests → New request</b>.',
            'Choose the <b>Department</b> (if shown), the <b>Needed by</b> date and the <b>Purpose</b>.',
            'For each item, choose the <b>Stock item</b> (optional), write the <b>Description</b>, enter the <b>Quantity</b> and <b>Unit cost</b>, and choose the <b>Expense / asset account</b>. Click <b>Add line</b> for more items; the delete icon removes a line.',
            'Click <b>Send for approval</b>.',
        ], ['It then goes to the approver, then budget check, then purchasing. Follow it in the <b>Requests</b> tab.'], ['purchase.request']],
        ['Report something broken (maintenance request)', 'Any employee', [
            'Go to <b>LOG1 · Logistics 1 → Assets &amp; Maintenance</b>. The <b>Report a problem</b> box is on the side of the page.',
            'Choose the <b>Asset</b> if you know it, enter the <b>Location</b>, describe <b>What is wrong?</b> and choose the <b>Priority</b>.',
            'Click <b>Send to maintenance</b>.',
        ], ['Maintenance assigns a technician and updates the work order. You can follow it under <b>Work orders</b>.'], ['maintenance.request']],
        ['Request a vehicle (trip)', 'Any employee', [
            'Go to <b>LOG2 · Fleet → Trips → Requests</b>. The <b>Request a vehicle</b> form is on the page.',
            'Enter the <b>Passengers</b>, <b>Purpose</b>, <b>Pickup</b> and <b>Destination</b>, the <b>Departure</b> date and time and <b>Back by</b> date and time. Fill in the optional fields only if they apply.',
            'Click <b>Send request</b>.',
        ], ['Dispatch approves it and assigns a vehicle and driver. The status is shown on the trip.'], ['trip.request']],
        ['Book a facility (meeting room, hall)', 'Any employee', [
            'Go to <b>ADM · Administrative → Facilities</b>.',
            'Under <b>Book a facility</b>, choose the <b>Facility</b>, the <b>Date</b>, <b>From</b> and <b>To</b>, the number of people (optional) and the <b>Purpose</b>.',
            'Click <b>Request booking</b> (people who manage facilities see <b>Book</b>).',
        ], ['A request waits for approval under <b>Bookings to approve</b>. Your own bookings are listed under <b>My bookings</b>.'], ['facility.reserve']],
        ['Register or pre-register a visitor', 'Any employee; front desk', [
            'Go to <b>ADM · Administrative → Visitors</b>.',
            'Fill in the visitor’s details, choose the <b>Host</b> and the <b>Expected arrival</b>.',
            'Click <b>Pre-register visitor</b> (front desk sees <b>Register visitor</b>).',
            'On the day, the front desk checks the visitor in with the <b>Badge number</b> and the <b>Type of ID shown</b>.',
        ], ['Your own visitors are listed under <b>My visitors</b>.'], ['visitor.register']],
    ],
];
