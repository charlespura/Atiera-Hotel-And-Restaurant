import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { DataTable } from '@/components/erp';
import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Employee = {
    employee_id: string;
    employee_name: string;
    department_name: string | null;
    pending_claims: number;
    approved_claims: number;
    paid_claims: number;
    rejected_claims: number;
    total_claims: number;
    total_amount: string | number;
};

export default function EmployeeClaimsList({
    employees,
}: {
    employees: Employee[];
}) {
    return (
        <>
            <Head title={translate("Employees with claims")} />
            <div className="space-y-6">
                <header className="space-y-3">
                    <PageTitle title={translate("Employees with claims")} fallback />
                    {/* The module tabs are in main's tab row above the page (components/shell). */}
                </header>
                <Card>
                    <CardHeader>
                        <CardTitle>{translate("Employees with claims")}</CardTitle>
                        <p className="text-sm text-muted-foreground">
                            {translate("Click a name to see their claims.")}</p>
                    </CardHeader>
                    <CardContent>
                        <DataTable label={translate("Employees")} rows={employees} rowKey={(e) => String(e.employee_id)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Employee"), cell: (e) => <Link className="font-medium underline" href={`/hr3/claims/employee-claims-detail?employee_id=${encodeURIComponent(e.employee_id)}`}>{e.employee_name}</Link> },
    { label: translate("Department"), cell: (e) => e.department_name ?? 'No Department' },
    { label: translate("Pending"), numeric: true, cell: (e) => e.pending_claims },
    { label: translate("Approved"), numeric: true, cell: (e) => e.approved_claims },
    { label: translate("Paid"), numeric: true, cell: (e) => e.paid_claims },
    { label: translate("Rejected"), numeric: true, cell: (e) => e.rejected_claims },
    { label: translate("Total claims"), numeric: true, cell: (e) => e.total_claims },
    { label: translate("Total amount"), numeric: true, cell: (e) => <>₱{Number(e.total_amount).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</> },
]} />
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
EmployeeClaimsList.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
