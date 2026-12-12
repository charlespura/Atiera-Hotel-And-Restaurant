import { Link, usePage } from '@inertiajs/react';
import { Award, Bell, LayoutDashboard, BedDouble, BookOpen, Wrench, CalendarDays, CalendarRange, HandCoins, ChartColumn, ClipboardList, FileStack, Files, Fuel, Megaphone, Package, Percent, Receipt, Route, Scale, ShoppingCart, Stethoscope, Store, Truck, Users, Wallet } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { auth, unreadNotifications } = usePage().props;
    const permissions = auth?.permissions ?? [];
    const canOpenRequests = [
        'purchase.request',
        'purchase.approve',
        'budget.check',
        'purchase.order',
    ].some((permission) => permissions.includes(permission));
    const items: NavItem[] = [{ title: 'Dashboard', href: '/hr3/timesheet/dashboard', icon: LayoutDashboard }];
    if (permissions.includes('claims.view')) {
        items.push({ title: 'File a claim', href: '/hr3/claims/claims', icon: Receipt });
        items.push({ title: 'Employees with claims', href: '/hr3/claims/employee-claims-list', icon: Users });
        items.push({ title: 'Claims to review / My claims', href: '/hr3/claims/view-assign-claim', icon: ClipboardList });
    }
    if (permissions.includes('claims.approve')) {
        items.push({ title: 'Claim expense types', href: '/hr3/claims/expenses-type', icon: Receipt });
        items.push({ title: 'Claim budget summary', href: '/hr3/claims/claims-view', icon: Wallet });
    }
    if (permissions.includes('overtime.request') || permissions.includes('overtime.approve')) {
        items.push({ title: 'Overtime', href: '/hr3/overtime/requests', icon: CalendarDays });
    }
    if (permissions.includes('ob.request') || permissions.includes('ob.approve')) {
        items.push({ title: 'Official business', href: '/hr3/overtime/official-business', icon: CalendarDays });
    }
    if (permissions.includes('timesheet.view')) {
        items.push({ title: 'Timesheets', href: '/hr3/timesheet/timesheet', icon: ClipboardList });
    }
    if (permissions.includes('timesheet.approve')) {
        items.push({ title: 'Cut-off review', href: '/hr3/timesheet/timesheet15day', icon: ClipboardList });
        items.push({ title: 'Timesheet report', href: '/hr3/timesheet/timesheet-report', icon: ClipboardList });
    }
    if (permissions.includes('timesheet.approve') || permissions.includes('payroll.run')) {
        items.push({ title: 'Close the cut-off', href: '/hr3/timesheet/cutoff', icon: ClipboardList });
    }
    if (permissions.includes('schedule.view') || permissions.includes('schedule.manage')) {
        items.push({ title: 'Assign shift', href: '/hr3/shift/assign-shift', icon: CalendarDays });
    }
    if (permissions.includes('schedule.manage')) {
        items.push({ title: 'No shift', href: '/hr3/shift/no-shift', icon: CalendarDays });
        items.push({ title: 'Shifts', href: '/hr3/shift/add-shift', icon: CalendarDays });
        items.push({ title: 'Holidays', href: '/hr3/shift/holiday', icon: CalendarDays });
    }
    if (permissions.includes('recruitment.application.view')) {
        items.push({ title: 'Applicant pipeline', href: '/hr1/applicants/pipeline', icon: Users });
    }
    if (permissions.includes('recruitment.interview.schedule') || permissions.includes('recruitment.interview.feedback')) {
        items.push({ title: 'Interviews', href: '/hr1/applicants/interviews', icon: CalendarDays });
    }
    if (permissions.includes('recruitment.offer.create') || permissions.includes('recruitment.offer.approve')) {
        items.push({ title: 'Job offers', href: '/hr1/applicants/offers', icon: HandCoins });
    }
    if (permissions.includes('onboarding.document.verify')) {
        items.push({ title: 'Pre-employment requirements', href: '/hr1/onboarding/requirements', icon: Files });
    }
    if (permissions.includes('onboarding.task.view')) {
        items.push({ title: 'Onboarding tasks', href: '/hr1/onboarding/tasks', icon: ClipboardList });
    }
    if (permissions.includes('onboarding.template.manage')) {
        items.push({ title: 'Onboarding templates', href: '/hr1/onboarding/templates', icon: BookOpen });
    }
    if (permissions.includes('performance.review') || permissions.includes('performance.manage')) {
        items.push({ title: 'Performance appraisals', href: '/hr1/performance/appraisals', icon: ChartColumn });
    }
    if (permissions.includes('performance.self')) {
        items.push({ title: 'My appraisal', href: '/hr1/performance/my-appraisal', icon: Users });
    }
    if (permissions.includes('probation.review.submit') || permissions.includes('probation.review.approve')) {
        items.push({ title: 'Probation reviews', href: '/hr1/performance/probation', icon: CalendarDays });
    }
    if (permissions.includes('recognition.post')) {
        items.push({ title: 'Recognition wall', href: '/hr1/recognition/wall', icon: Award });
    }
    if (permissions.includes('loan.request')) {
        items.push({ title: 'My loans', href: '/hr4/loans/my-loans', icon: HandCoins });
    }
    if (permissions.includes('benefits.enroll')) {
        items.push({ title: 'My benefits', href: '/hr4/benefits/my-benefits', icon: HandCoins });
    }
    if (permissions.includes('benefits.manage')) {
        items.push({ title: 'Benefit plans', href: '/hr4/benefits/plans', icon: HandCoins });
        items.push({ title: 'Benefit types', href: '/hr4/benefits/types', icon: HandCoins });
    }
    if (permissions.includes('compensation.manage') || permissions.includes('compensation.approve')) {
        items.push({ title: 'Salary grades', href: '/hr4/compensation/grades', icon: Wallet });
        items.push({ title: 'Salary adjustments', href: '/hr4/compensation/adjustments', icon: Wallet });
    }
    if (permissions.includes('separation.clearance.sign') || permissions.includes('separation.approve')) {
        items.push({ title: 'Separations', href: '/hr4/separation/requests', icon: Wallet });
    }
    if (permissions.includes('separation.approve')) {
        items.push({ title: 'Separation types', href: '/hr4/separation/types', icon: Wallet });
    }
    if (permissions.includes('loan.approve') || permissions.includes('loan.manage')) {
        items.push({ title: 'Loans and cash advances', href: '/hr4/loans/requests', icon: Wallet });
    }
    if (permissions.includes('loan.manage')) {
        items.push({ title: 'Loan types', href: '/hr4/loans/types', icon: Wallet });
    }
    if (['payroll.run', 'payroll.approve', 'payroll.release'].some((permission) => permissions.includes(permission))) {
        items.push({ title: 'Payroll periods', href: '/hr4/payroll/periods', icon: CalendarRange });
    }
    if (permissions.includes('payroll.run') || permissions.includes('payroll.approve')) {
        items.push({ title: 'Payroll rates', href: '/hr4/payroll/contributions', icon: Wallet });
    }
    if (['payroll.run', 'payroll.approve', 'fin.reports.view'].some((permission) => permissions.includes(permission))) {
        items.push({ title: 'Government remittances', href: '/hr4/payroll/remittances', icon: FileStack });
    }
    if (permissions.includes('payroll.run') || permissions.includes('payroll.approve')) {
        items.push({ title: 'Service charge', href: '/hr4/payroll/service-charge', icon: Percent });
    }
    if (permissions.includes('analytics.view')) {
        items.push({ title: 'HR analytics', href: '/hr4/analytics/overview', icon: ChartColumn });
    }
    if (['diagnostic.request', 'diagnostic.approve', 'diagnostic.bill'].some((permission) => permissions.includes(permission))) {
        items.push({ title: 'Check-ups', href: '/hr4/diagnostics/requests', icon: Stethoscope });
    }
    if (permissions.includes('diagnostic.setup')) {
        items.push({ title: 'Clinic setup', href: '/hr4/diagnostics/setup', icon: Stethoscope });
    }
    if (permissions.includes('diagnostic.bill')) {
        items.push({ title: 'Check-up billing', href: '/hr4/diagnostics/reports', icon: Receipt });
    }
    if (canOpenRequests) {
        items.push({ title: 'Purchase requests', href: '/log1/logistics/requests', icon: ClipboardList });
    }
    if (['supplier.manage', 'purchase.order', 'payables.manage', 'logistics.documents.view'].some((permission) => permissions.includes(permission))) {
        items.push({ title: 'Suppliers', href: '/log1/logistics/suppliers', icon: Store });
    }
    if (['purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage'].some((permission) => permissions.includes(permission))) {
        items.push({ title: 'Purchase orders', href: '/log1/logistics/orders', icon: ShoppingCart });
    }
    if (['inventory.view', 'inventory.request', 'inventory.manage'].some((permission) => permissions.includes(permission))) {
        items.push({ title: 'Inventory', href: '/log1/logistics/inventory', icon: Package });
    }
    if (['asset.view', 'asset.manage', 'maintenance.request', 'maintenance.manage'].some((permission) => permissions.includes(permission))) {
        items.push({ title: 'Assets & maintenance', href: '/log1/logistics/assets', icon: Wrench });
    }
    if (permissions.includes('logistics.documents.view')) {
        items.push({ title: 'Logistics documents', href: '/log1/logistics/documents', icon: FileStack });
    }
    if (permissions.includes('facility.reserve') || permissions.includes('facility.manage')) {
        items.push({ title: 'Facilities', href: '/adm/administrative/facilities', icon: CalendarDays });
    }
    if (permissions.includes('legal.view') || permissions.includes('legal.manage')) {
        items.push({ title: 'Legal', href: '/adm/administrative/legal', icon: Scale });
    }
    if (permissions.includes('visitor.register') || permissions.includes('visitor.manage')) {
        items.push({ title: 'Visitors', href: '/adm/administrative/visitors', icon: Users });
    }
    if (permissions.includes('records.view') || permissions.includes('records.manage')) {
        items.push({ title: 'Documents & records', href: '/adm/administrative/records', icon: Files });
    }
    if (permissions.includes('budget.view') || permissions.includes('budget.manage')) {
        items.push({ title: 'Budgets', href: '/fin/financials/budgets', icon: Wallet });
    }
    if (permissions.includes('ledger.view') || permissions.includes('ledger.post')) {
        items.push({ title: 'General ledger', href: '/fin/financials/ledger', icon: BookOpen });
    }
    if (['payables.manage', 'disbursement.approve', 'disbursement.release'].some((permission) => permissions.includes(permission))) {
        items.push({ title: 'Payables & payments', href: '/fin/financials/payables', icon: HandCoins });
    }
    if (permissions.includes('receivables.manage')) {
        items.push({ title: 'Receivables', href: '/fin/financials/receivables', icon: Receipt });
    }
    if (permissions.includes('fin.reports.view')) {
        items.push({ title: 'Financial reports', href: '/fin/financials/reports', icon: ChartColumn });
    }
    if (permissions.includes('fuel.manage') || permissions.includes('fleet.reports')) {
        items.push({ title: 'Fuel & costs', href: '/log2/fleet/costs', icon: Fuel });
    }
    if (permissions.includes('vehicle.manage')) {
        items.push({ title: 'Vehicles & drivers', href: '/log2/fleet/vehicles', icon: Truck });
    }
    if (['trip.request', 'trip.dispatch', 'trip.drive'].some((permission) => permissions.includes(permission))) {
        items.push({ title: 'Trips', href: '/log2/fleet/trips', icon: Route });
    }
    if (permissions.includes('room.view') || permissions.includes('room.manage')) {
        items.push({ title: 'Rooms & rates', href: '/core1/hotel/rooms', icon: BedDouble });
    }
    if (permissions.includes('guest.manage')) {
        items.push({ title: 'Guests & feedback', href: '/core1/hotel/guests', icon: Users });
    }
    if (permissions.includes('employee.view')) {
        items.push({ title: 'Employees', href: '/shared/employee/employee', icon: Users });
    }
    if (permissions.includes('employee.edit')) {
        items.push({ title: 'Employment types', href: '/shared/employee/contract-type', icon: Users });
        items.push({ title: 'Departments', href: '/shared/employee/department-type', icon: Users });
        items.push({ title: 'Positions', href: '/shared/employee/position-type', icon: Users });
    }
    if (permissions.includes('executive.dashboard.view')) {
        items.push({ title: 'GM dashboard', href: '/shared/executive/dashboard', icon: ChartColumn });
        items.push({ title: 'Live Office', href: '/shared/executive/live-office', icon: Users, reload: true });
    }
    items.push({ title: unreadNotifications ? `Notifications (${unreadNotifications > 99 ? '99+' : unreadNotifications})` : 'Notifications', href: '/shared/settings/view-notification', icon: Bell });
    items.push({ title: 'Announcements', href: '/shared/announcements/board', icon: Megaphone });
    items.push({ title: 'My approvals', href: '/shared/approvals/inbox', icon: ClipboardList });
    if (permissions.includes('helpdesk.create')) {
        items.push({ title: 'Helpdesk requests', href: '/shared/helpdesk/my-tickets', icon: ClipboardList });
    }
    if (permissions.includes('helpdesk.handle') || permissions.includes('helpdesk.admin')) {
        items.push({ title: 'Helpdesk queue', href: '/shared/helpdesk/queue', icon: ClipboardList });
    }
    if (permissions.includes('helpdesk.admin')) {
        items.push({ title: 'Helpdesk dashboard', href: '/shared/helpdesk/dashboard', icon: ChartColumn });
        items.push({ title: 'Helpdesk settings', href: '/shared/helpdesk/admin', icon: Wrench });
    }
    if (permissions.includes('security.alerts.receive')) {
        items.push({ title: 'Security alerts', href: '/shared/settings/security-alerts', icon: Wrench });
    }
    if (permissions.includes('role.assign') || permissions.includes('rbac.manage')) {
        items.push({ title: 'Roles', href: '/shared/rbac/roles', icon: Users });
        items.push({ title: 'User roles', href: '/shared/rbac/assignments', icon: Users });
        items.push({ title: 'Permission matrix', href: '/shared/rbac/matrix', icon: Users });
    }
    if (permissions.includes('user.invite') || permissions.includes('user.manage')) {
        items.push({ title: 'Create account', href: '/shared/user/create-user', icon: Users });
    }
    if (permissions.includes('user.manage')) {
        items.push({ title: 'User accounts', href: '/shared/user/user-profile', icon: Users });
        items.push({ title: 'Login logs', href: '/shared/user/user-log', icon: FileStack });
        items.push({ title: 'System status', href: '/shared/settings/system-status', icon: Wrench });
        items.push({ title: 'Monitoring & Maintenance', href: '/shared/settings/system-health', icon: Wrench });
        items.push({ title: 'Email notifications', href: '/shared/settings/email-notification', icon: Wrench });
        items.push({ title: 'Discord notifications', href: '/shared/settings/discord-management-notification', icon: Wrench });
        items.push({ title: 'Notification management', href: '/shared/settings/notification-management', icon: Wrench });
    }
    if (permissions.includes('audit.view')) {
        items.push({ title: 'Audit trail', href: '/shared/rbac/audit-trail', icon: FileStack });
    }
    if (permissions.includes('system.settings.manage')) {
        items.push({ title: 'Approval limits', href: '/shared/settings/approval-rules', icon: Wrench });
    }
    const dropdownPermissions = ['performance.manage', 'recognition.moderate', 'legal.manage', 'menu.manage', 'vehicle.manage', 'records.manage', 'facility.manage',
        'visitor.manage', 'supplier.manage', 'asset.manage', 'banquet.manage', 'competency.manage', 'receivables.manage', 'announcement.manage', 'lostfound.manage',
        'housekeeping.manage', 'schedule.manage', 'claims.approve'];
    if (dropdownPermissions.some((permission) => permissions.includes(permission))) {
        items.push({ title: 'Dropdown types', href: '/shared/settings/configurable-types', icon: Wrench });
    }
    if (permissions.includes('chatbot.review')) {
        items.push({ title: 'ATIERAbot review', href: '/shared/settings/chatbot-review', icon: Wrench });
    }
    if (permissions.includes('report.password.manage')) {
        items.push({ title: 'Export protection', href: '/shared/user/pdf-report-password', icon: Wrench });
    }
    const home = items[0]?.href;

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            {home
                                ? <Link href={home} prefetch><AppLogo /></Link>
                                : <a href="/index.php"><AppLogo /></a>}
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>
            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>
            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
