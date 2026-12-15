<?php

/**
 * How ATIERAbot finds a System Help guide (resources/data/help-guides.php) without an AI request.
 * Guide title => [page key in ChatbotNavigation, action, topic phrases].
 *
 * action: create | edit | remove | use (use = a task that is not about adding, changing or removing a record).
 * topic: phrases (regex fragments, whole words, case-insensitive, hyphens read as spaces). English, Tagalog and Taglish.
 * Steps, links and permissions come only from the guide itself: an alias never adds a step.
 * Every guide must have exactly one entry here (tests/Feature/Chatbot/ChatbotGuidesTest.php checks it).
 */

return [
    'Book a room (phone, walk-in, email)' => ['reservations', 'create', ['book(?:ing)? (?:a |the )?room', 'room (?:booking|reservation)', 'hotel (?:booking|reservation)', 'reservation', 'reserbasyon', 'walk in', 'mag ?book ng (?:room|kuwarto)', 'kuwarto']],
    'Confirm a booking from the guest website' => ['reservations', 'use', ['online (?:booking|request|reservation)s?', 'booking requests?', 'website booking', 'guest website', 'confirm (?:a )?booking']],
    'Check in a guest' => ['frontdesk', 'use', ['check ?in (?:a |the )?guests?', 'guest check ?in', 'check ?in', 'mag ?check ?in ng (?:guest|bisita)']],
    'Add a charge or payment to a guest’s bill (folio)' => ['frontdesk', 'use', ['folio', 'guest(?:\'?s)? bill', 'charge to (?:a )?(?:guest|room)', 'post (?:a )?charge', 'guest payment']],
    'Check out a guest' => ['frontdesk', 'use', ['check ?out', 'guest check ?out', 'mag ?check ?out ng (?:guest|bisita)']],
    'Run the night audit' => ['frontdesk', 'use', ['night audit']],
    'Clean and inspect a room' => ['housekeeping', 'use', ['housekeeping', 'clean (?:a |the )?room', 'inspect (?:a |the )?room', 'room cleaning', 'dirty room', 'linisin ang (?:room|kuwarto)']],
    'Take a dine-in order' => ['pos', 'use', ['dine in', 'take (?:an |the )?order', 'restaurant order', 'pos order', 'table order', 'order sa (?:table|restaurant)']],
    'Take-out or room service' => ['pos', 'use', ['take ?out', 'room service', 'to go', 'takeaway']],
    'Take payment for a bill' => ['pos', 'use', ['take payment', 'restaurant (?:bill|payment)', 'pay (?:a |the )?(?:bill|order)', 'settle (?:a |the )?bill', 'cashier', 'bayad sa (?:order|bill)']],
    'Cook the orders (kitchen display)' => ['kitchen', 'use', ['kitchen display', 'kds', 'kitchen orders?', 'cook (?:the )?orders?']],
    'Set your manager PIN' => ['pos', 'use', ['manager pin', 'supervisor pin', '6 digit pin', 'pin']],
    'Clock in and clock out' => ['attendance', 'use', ['clock ?in', 'clock ?out', 'time ?in', 'time ?out', 'mag ?clock', 'pumasok', 'attendance']],
    'Fix a missed or wrong clock time' => ['attendance', 'edit', ['missed clock', 'wrong clock', 'clock (?:in|out) (?:correction|fix)', 'attendance correction', 'correct (?:my )?(?:attendance|clock)', 'nakalimutan (?:kong )?(?:mag ?)?clock', 'forgot to clock']],
    'File leave' => ['assign_leave', 'create', ['leave', 'leave request', 'bakasyon', 'vacation leave', 'sick leave']],
    'Approve or reject leave' => ['leave', 'use', ['approve (?:a |the )?leave', 'reject (?:a |the )?leave', 'leave approval', 'approve leave requests?']],
    'Close the cut-off (before payroll)' => ['timesheet', 'use', ['cut ?off', 'close (?:the )?cut ?off', 'timesheet approval']],
    'Run payroll' => ['payroll_periods', 'use', ['run payroll', 'process payroll', 'payroll run', 'payroll', 'compute payroll', 'release payroll']],
    'See your payslip' => ['payslips', 'use', ['payslips?', 'pay slips?', 'salary slip', 'sweldo', 'sahod']],
    'File a claim (reimbursement)' => ['claims', 'create', ['claims?', 'reimburse(?:ment)?', 'expense claim', 'file (?:a )?claim', 'refund ng gastos', 'reimbursement']],
    'Add an employee' => ['employees', 'create', ['employees?', 'empleyado', 'staff', 'new hire', 'bagong empleyado', 'bagong employee']],
    'Edit an employee’s details' => ['employees', 'edit', ['employees?', 'empleyado', 'staff', 'employee details?', 'employee information']],
    'Remove or deactivate an employee' => ['employees', 'remove', ['employees?', 'empleyado', 'staff', 'user account', 'account ng employee']],
    'Give a new employee a login' => ['employees', 'create', ['login', 'sign ?in account', 'user account', 'create account', 'account para sa employee', 'username']],
    'Change your password' => ['change_password', 'edit', ['password', 'pasword', 'passcode']],
    'Ask for a cash advance or loan' => ['my_loans', 'create', ['loans?', 'cash advance', 'vale', 'salary loan', 'utang', 'umutang']],
    'Request a document (COE, BIR 2316, payslip copy)' => ['documents', 'create', ['coe', 'certificate of employment', 'bir 2316', '2316', 'payslip copy', 'document request', 'dokumento']],
    'File overtime' => ['overtime', 'create', ['overtime', 'ot', 'obertaym']],
    'File official business (OB)' => ['official_business', 'create', ['official business', 'ob', 'field work', 'lakad']],
    'File your resignation' => ['resignation', 'create', ['resign(?:ation)?', 'mag ?resign', 'quit', 'umalis sa trabaho']],
    'Ask to change your profile details' => ['profile_requests', 'edit', ['profile', 'profile details?', 'my details', 'my address', 'contact details?', 'personal details?', 'address', 'phone number']],
    'Make a purchase request' => ['purchase_requests', 'create', ['purchase requests?', 'purchase request', 'pr', 'buy supplies', 'order supplies', 'bumili ng supplies', 'supplies']],
    'Report something broken (maintenance request)' => ['assets', 'create', ['maintenance', 'maintenance request', 'broken', 'sira', 'repair', 'work order', 'problem', 'sirang', 'aircon']],
    'Request a vehicle (trip)' => ['trips', 'create', ['vehicle', 'van', 'trip', 'driver', 'sasakyan', 'biyahe', 'service vehicle']],
    'Book a facility (meeting room, hall)' => ['facilities', 'create', ['facilit(?:y|ies)', 'meeting room', 'function hall', 'training room', 'projector', 'conference room']],
    'Register or pre-register a visitor' => ['visitors', 'create', ['visitors?', 'bisita', 'guest pass', 'visitor pass']],
];
