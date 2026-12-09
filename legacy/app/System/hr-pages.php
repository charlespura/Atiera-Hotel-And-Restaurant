<?php

/**
 * HR1 / HR2 / HR4 pages and the RBAC permission each one needs.
 * Shared by the global search (public/include/search-index.php) and the chatbot's
 * verified links (ChatbotNavigation), so both offer the same pages to the same people.
 *
 * key => [title, search keywords, path under public/, permission]
 */
function hr_module_pages(): array
{
    return [
        // HR1: talent acquisition and onboarding
        'requisitions' => ['Manpower requisitions', ['requisition', 'manpower', 'headcount', 'hiring request'], '/hr1/recruitment/requisitions.php', 'recruitment.requisition.create'],
        'job_postings' => ['Job postings', ['job', 'posting', 'vacancy', 'hiring', 'recruitment'], '/hr1/recruitment/postings.php', 'recruitment.job.manage'],
        'applicant_pipeline' => ['Applicant pipeline', ['applicant', 'application', 'candidate', 'pipeline', 'screening'], '/hr1/applicants/pipeline.php', 'recruitment.application.view'],
        'interviews' => ['Interviews', ['interview', 'scorecard', 'panel'], '/hr1/applicants/interviews.php', 'recruitment.interview.feedback'],
        'job_offers' => ['Job offers', ['offer', 'job offer'], '/hr1/applicants/offers.php', 'recruitment.offer.create'],
        'onboarding_tasks' => ['Onboarding tasks', ['onboarding', 'new hire', 'checklist'], '/hr1/onboarding/tasks.php', 'onboarding.task.view'],
        'pre_employment' => ['Pre-employment requirements', ['requirements', 'nbi', 'sss', 'philhealth', 'pagibig', 'tin', 'documents'], '/hr1/onboarding/requirements.php', 'onboarding.document.verify'],
        'appraisals' => ['Performance appraisals', ['appraisal', 'performance', 'evaluation', 'kpi', 'goals', 'rating'], '/hr1/performance/appraisals.php', 'performance.review'],
        'my_appraisal' => ['My appraisal (self-review)', ['my appraisal', 'self review', 'self-evaluation', 'my performance', 'my rating'], '/hr1/performance/my-appraisal.php', 'performance.self'],
        'probation' => ['Probation reviews', ['probation', 'regularization', 'evaluation'], '/hr1/performance/probation.php', 'probation.review.submit'],
        'recognition' => ['Recognition wall', ['recognition', 'kudos', 'award', 'thanks'], '/hr1/recognition/wall.php', 'recognition.post'],
        // HR2: talent development and self-service
        'competencies' => ['Competencies', ['competency', 'skills', 'gap'], '/hr2/competency/assessments.php', 'competency.assess'],
        'courses' => ['Courses (LMS)', ['course', 'learning', 'lms', 'quiz', 'certificate'], '/hr2/learning/courses.php', 'learning.course.enroll'],
        'my_learning' => ['My learning', ['my courses', 'my training', 'certificate'], '/hr2/learning/my-learning.php', 'learning.course.enroll'],
        'training_sessions' => ['Training sessions', ['training', 'seminar', 'session'], '/hr2/training/sessions.php', 'training.session.manage'],
        'succession' => ['Succession plans', ['succession', 'successor', 'key position'], '/hr2/succession/plans.php', 'succession.plan.view'],
        'self_service' => ['Self-Service home', ['self service', 'ess', 'my info'], '/hr2/ess/home.php', 'ess.profile.update'],
        'documents' => ['Document requests (COE, BIR 2316, payslip copy)', ['coe', 'certificate of employment', '2316', 'bir', 'payslip copy', 'document'], '/hr2/ess/documents.php', 'document.request'],
        'profile_requests' => ['Profile change requests', ['profile change', 'update my info', 'change address'], '/hr2/ess/profile-requests.php', 'ess.profile.update'],
        // HR3: overtime (the other HR3 pages are in the search index and chatbot catalog already)
        'overtime' => ['Overtime requests', ['overtime', 'ot', 'obertaym', 'extra hours', 'file overtime'], '/hr3/overtime/requests.php', 'overtime.request'],
        'official_business' => ['Official business', ['official business', 'ob', 'field work', 'out of office'], '/hr3/overtime/official-business.php', 'ob.request'],
        'staffing_planner' => ['Staffing planner (staff needed from occupancy and banquets)', ['staffing', 'manpower plan', 'how many staff', 'occupancy', 'short staff'], '/hr3/staffing/planner.php', 'schedule.manage'],
        'gm_dashboard' => ['Owner / GM dashboard (all departments)', ['gm', 'general manager', 'owner', 'occupancy', 'adr', 'revpar', 'executive', 'kpi'], '/shared/executive/dashboard.php', 'executive.dashboard.view'],
        'live_office' => ['Live Office (3D staff and department activity)', ['live office', '3d office', 'staff activity', 'department activity', 'workflow'], '/shared/executive/live-office.php', 'executive.dashboard.view'],
        'my_approvals' => ['My approvals (everything waiting for my decision)', ['approval', 'approve', 'inbox', 'pending', 'backup approver', 'delegate'], '/shared/approvals/inbox.php', 'ess.profile.update'],
        'announcements' => ['Announcements and policies', ['announcement', 'memo', 'policy', 'handbook', 'acknowledge'], '/shared/announcements/board.php', 'ess.profile.update'],
        // HR4: compensation, payroll, benefits and separation
        'payslips' => ['My payslips', ['payslip', 'salary', 'pay'], '/hr2/ess/payslips.php', 'payslip.view'],
        'my_loans' => ['My loans and cash advances', ['loan', 'cash advance', 'vale', 'salary loan', 'borrow'], '/hr4/loans/my-loans.php', 'loan.request'],
        'loans' => ['Loans and cash advances (HR)', ['loan', 'cash advance', 'sss loan', 'pag-ibig loan', 'amortization'], '/hr4/loans/requests.php', 'loan.manage'],
        'resignation' => ['Resignation', ['resign', 'resignation', 'quit'], '/hr2/ess/resign.php', 'separation.request'],
        'my_benefits' => ['My benefits', ['benefits', 'hmo', 'insurance'], '/hr4/benefits/my-benefits.php', 'benefits.enroll'],
        'job_history' => ['201 file and job history', ['201', 'job history', 'transfer', 'promotion'], '/shared/employee/job-history.php', 'employee.status.change'],
        'government_ids' => ['Government IDs', ['government id', 'sss', 'philhealth', 'pag-ibig', 'tin', 'bank'], '/shared/employee/government-ids.php', 'employee.sensitive.view'],
        'payroll_periods' => ['Payroll periods', ['payroll', 'payrun', 'compute pay'], '/hr4/payroll/periods.php', 'payroll.run'],
        'service_charge' => ['Service charge sharing (RA 11360)', ['service charge', 'ra 11360', 'tip', 'sc share'], '/hr4/payroll/service-charge.php', 'payroll.run'],
        'remittances' => ['Government remittances (SSS R3, PhilHealth RF-1, Pag-IBIG MCRF, BIR 1601-C, alphalist)', ['remittance', 'r3', 'rf-1', 'mcrf', '1601-c', 'alphalist', 'contribution report'], '/hr4/payroll/remittances.php', 'payroll.run'],
        'payroll_rates' => ['Payroll rates and tax table', ['tax', 'contribution', 'sss rate', 'withholding'], '/hr4/payroll/contributions.php', 'payroll.run'],
        'salary_grades' => ['Salary grades', ['salary grade', 'pay scale', 'compensation'], '/hr4/compensation/grades.php', 'compensation.manage'],
        'salary_adjustments' => ['Salary adjustments', ['raise', 'increase', 'salary adjustment'], '/hr4/compensation/adjustments.php', 'compensation.manage'],
        'benefit_plans' => ['Benefit plans', ['hmo plan', 'benefit plan', 'enrollment'], '/hr4/benefits/plans.php', 'benefits.manage'],
        'diagnostic_requests' => ['Digital diagnostic scheduling (check-up requests)', ['diagnostic', 'check-up', 'checkup', 'medical exam', 'ape', 'annual physical', 'laboratory', 'x-ray', 'referral slip'], '/hr4/diagnostics/requests.php', 'diagnostic.request'],
        'diagnostic_new' => ['New diagnostic scheduling form', ['schedule check-up', 'book check-up', 'scheduling form', 'new diagnostic'], '/hr4/diagnostics/new.php', 'diagnostic.request'],
        'diagnostic_setup' => ['Diagnostic clinic setup (branches and packages)', ['clinic', 'diagnostic center', 'clinic branch', 'diagnostic package'], '/hr4/diagnostics/setup.php', 'diagnostic.setup'],
        'diagnostic_billing' => ['Diagnostic reports and billing (SOA)', ['soa', 'statement of account', 'clinic billing', 'diagnostic billing'], '/hr4/diagnostics/reports.php', 'diagnostic.bill'],
        'separations' => ['Separations and clearance', ['separation', 'clearance', 'final pay', 'offboarding', 'exit'], '/hr4/separation/requests.php', 'separation.clearance.sign'],
        'analytics' => ['HR analytics', ['analytics', 'turnover', 'headcount', 'time to hire'], '/hr4/analytics/overview.php', 'analytics.view'],
        // ADM: Administrative department
        'facilities' => ['Facilities reservation', ['facility', 'meeting room', 'function hall', 'reserve', 'training room', 'projector'], '/adm/administrative/facilities.php', 'facility.reserve'],
        'records' => ['Documents and records', ['records', 'archive', 'document management', 'file', 'permit copy'], '/adm/administrative/records.php', 'records.view'],
        'legal' => ['Legal: contracts, permits and cases', ['legal', 'contract', 'permit', 'license', 'case', 'complaint'], '/adm/administrative/legal.php', 'legal.view'],
        'visitors' => ['Visitor management', ['visitor', 'guest pass', 'front desk', 'check in visitor'], '/adm/administrative/visitors.php', 'visitor.register'],
        // LOG1: Logistics 1 (supply chain)
        'purchase_requests' => ['Purchase requests (PR)', ['purchase request', 'pr', 'buy', 'order supplies', 'requisition of supplies'], '/log1/logistics/requests.php', 'purchase.request'],
        'purchase_orders' => ['Purchase orders and receiving', ['purchase order', 'po', 'quotation', 'canvass', 'delivery', 'receiving'], '/log1/logistics/orders.php', 'purchase.order'],
        'suppliers' => ['Suppliers', ['supplier', 'vendor', 'accreditation', 'blacklist'], '/log1/logistics/suppliers.php', 'supplier.manage'],
        'inventory' => ['Inventory and storeroom requests', ['inventory', 'stock', 'storeroom', 'warehouse', 'issue slip', 'reorder', 'request items', 'supplies', 'amenities'], '/log1/logistics/inventory.php', 'inventory.view'],
        'assets' => ['Assets and maintenance', ['asset', 'equipment', 'repair', 'maintenance', 'work order', 'broken', 'aircon'], '/log1/logistics/assets.php', 'maintenance.request'],
        'logistics_documents' => ['Logistics documents', ['document tracking', 'delivery receipt', 'receiving report', 'attachment'], '/log1/logistics/documents.php', 'logistics.documents.view'],
        // CORE1: Hotel
        'frontdesk' => ['Front desk: check-in, folio, check-out', ['check in', 'check out', 'folio', 'night audit', 'front desk', 'in house'], '/core1/hotel/frontdesk.php', 'frontdesk.manage'],
        'reservations' => ['Hotel reservations and online booking requests', ['reservation', 'booking', 'availability', 'room booking', 'deposit'], '/core1/hotel/reservations.php', 'reservation.manage'],
        'rooms' => ['Rooms and rates', ['room status', 'room rate', 'room type', 'occupancy'], '/core1/hotel/rooms.php', 'room.view'],
        'housekeeping' => ['Housekeeping', ['housekeeping', 'room cleaning', 'dirty room', 'out of order', 'inspection'], '/core1/hotel/housekeeping.php', 'housekeeping.view'],
        'lost_found' => ['Lost & Found: report a found item, guest inquiries', ['lost and found', 'lost item', 'found item', 'naiwan', 'nawala', 'left behind', 'forgotten item', 'claim item'], '/core1/hotel/lost-found.php', 'lostfound.report'],
        'website' => ['Guest website: hotel details and photos', ['website', 'landing page', 'booking page', 'photos', 'hotel address', 'contact details'], '/core1/hotel/website.php', 'room.manage'],
        'guests' => ['Guests and feedback', ['guest', 'guest profile', 'vip', 'blacklist', 'feedback', 'rating'], '/core1/hotel/guests.php', 'guest.manage'],
        // CORE2: Restaurant
        'pos' => ['Restaurant POS', ['pos', 'order', 'bill', 'table order', 'room service', 'charge to room'], '/core2/restaurant/pos.php', 'pos.use'],
        'kitchen' => ['Kitchen display', ['kitchen', 'kds', 'orders to cook'], '/core2/restaurant/kitchen.php', 'kitchen.view'],
        'qr_orders' => ['QR orders: digital room service and QR table ordering', ['qr', 'qr code', 'qr order', 'scan to order', 'digital menu', 'room service order', 'table ordering'], '/core2/restaurant/qr.php', 'pos.use'],
        'tables' => ['Restaurant tables and bookings', ['table booking', 'table reservation', 'tables'], '/core2/restaurant/tables.php', 'table.manage'],
        'menu' => ['Menu and recipes', ['menu', 'recipe', 'food cost', 'price', 'dish'], '/core2/restaurant/menu.php', 'menu.manage'],
        'banquets' => ['Banquets and events', ['banquet', 'event', 'wedding', 'debut', 'catering', 'function'], '/core2/restaurant/banquets.php', 'banquet.manage'],
        // LOG2: Fleet
        'trips' => ['Vehicle trips (request a van or driver)', ['vehicle', 'van', 'driver', 'trip', 'airport pickup', 'transfer', 'service vehicle'], '/log2/fleet/trips.php', 'trip.request'],
        'vehicles' => ['Vehicles and drivers', ['fleet', 'vehicle', 'plate', 'registration', 'insurance', 'license'], '/log2/fleet/vehicles.php', 'vehicle.manage'],
        'fleet_costs' => ['Fuel and transport costs', ['fuel', 'gas', 'diesel', 'transport cost', 'mileage'], '/log2/fleet/costs.php', 'fuel.manage'],
        // FIN: Financials
        'payments' => ['Payments to release (disbursement)', ['payment', 'disbursement', 'voucher', 'release payroll', 'pay claim', 'final pay'], '/fin/financials/payables.php', 'disbursement.release'],
        'supplier_bills' => ['Supplier bills (accounts payable)', ['bill', 'supplier invoice', 'accounts payable', '3-way match'], '/fin/financials/payables.php', 'payables.manage'],
        'receivables' => ['Receivables and collections', ['receivable', 'invoice', 'collection', 'official receipt', 'city ledger', 'deposit'], '/fin/financials/receivables.php', 'receivables.manage'],
        'ledger' => ['General ledger and chart of accounts', ['ledger', 'journal entry', 'chart of accounts', 'gl'], '/fin/financials/ledger.php', 'ledger.view'],
        'budgets' => ['Budgets', ['budget', 'over budget', 'budget left'], '/fin/financials/budgets.php', 'budget.view'],
        'financial_reports' => ['Financial reports', ['income statement', 'balance sheet', 'trial balance', 'aging', 'vat', '2307'], '/fin/financials/reports.php', 'fin.reports.view'],
        'roles' => ['Roles and permissions', ['rbac', 'role', 'permission', 'access'], '/shared/rbac/assignments.php', 'role.assign'],
        'audit_trail' => ['Audit trail (user activity log)', ['audit', 'audit trail', 'activity log', 'who approved', 'who deleted', 'user actions', 'history'], '/shared/rbac/audit-trail.php', 'audit.view'],
    ];
}
