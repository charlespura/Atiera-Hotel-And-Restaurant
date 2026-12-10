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
            <Head title="Employees with claims" />
            <main className="space-y-6 p-4 md:p-6">
                <header className="space-y-3">
                    <h1 className="text-2xl font-semibold">
                        Employees with claims
                    </h1>
                    <nav className="flex flex-wrap gap-4 text-sm">
                        <Link
                            className="underline"
                            href="/hr3/claims/view-assign-claim"
                        >
                            Claims to review / My claims
                        </Link>
                        <Link
                            className="underline"
                            href="/hr3/claims/claims?reset=1"
                        >
                            File a claim
                        </Link>
                    </nav>
                </header>
                <Card>
                    <CardHeader>
                        <CardTitle>Employees with claims</CardTitle>
                        <p className="text-sm text-muted-foreground">
                            Click a name to see their claims.
                        </p>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b">
                                        {[
                                            'Employee',
                                            'Department',
                                            'Pending',
                                            'Approved',
                                            'Paid',
                                            'Rejected',
                                            'Total claims',
                                            'Total amount',
                                        ].map((label) => (
                                            <th key={label} className="p-2">
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {employees.map((employee) => (
                                        <tr
                                            key={employee.employee_id}
                                            className="border-b"
                                        >
                                            <td className="p-2 font-medium">
                                                <Link
                                                    className="underline"
                                                    href={`/hr3/claims/employee-claims-detail?employee_id=${encodeURIComponent(employee.employee_id)}`}
                                                >
                                                    {employee.employee_name}
                                                </Link>
                                            </td>
                                            <td className="p-2">
                                                {employee.department_name ??
                                                    'No Department'}
                                            </td>
                                            {(
                                                [
                                                    'pending_claims',
                                                    'approved_claims',
                                                    'paid_claims',
                                                    'rejected_claims',
                                                    'total_claims',
                                                ] as const
                                            ).map((key) => (
                                                <td key={key} className="p-2">
                                                    {employee[key]}
                                                </td>
                                            ))}
                                            <td className="p-2">
                                                ₱
                                                {Number(
                                                    employee.total_amount,
                                                ).toLocaleString('en-PH', {
                                                    minimumFractionDigits: 2,
                                                    maximumFractionDigits: 2,
                                                })}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            {employees.length === 0 && (
                                <p className="py-5 text-sm text-muted-foreground">
                                    No employees with claims.
                                </p>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </main>
        </>
    );
}
EmployeeClaimsList.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
