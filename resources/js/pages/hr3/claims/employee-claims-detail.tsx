import { t as translate } from '@/lib/i18n';
import { DataTable } from '@/components/erp';
import { ClaimAmounts, ClaimsVerifyCard } from '@/components/claims-verify';
import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Employee = {
    employee_id: string;
    first_name: string;
    last_name: string;
    department_name: string | null;
    position_title: string | null;
};
type Claim = {
    claim_id: string;
    reference_id: string;
    event_name: string | null;
    currency_code: string;
    submitted_date: string | null;
    status: string;
    total_amount: string | number | null;
    remarks: string | null;
};
type Props = {
    locked: boolean;
    revealed: boolean;
    employee?: Employee;
    claims?: Claim[];
    counts?: Record<string, number>;
    total_amount?: number | null;
};
const amount = (value: string | number | null | undefined) =>
    value === null || value === undefined
        ? '••••'
        : Number(value).toLocaleString('en-PH', {
              minimumFractionDigits: 2,
              maximumFractionDigits: 2,
          });
const date = (value: string | null) =>
    value
        ? new Date(`${value}T00:00:00`).toLocaleDateString('en-PH', {
              month: 'short',
              day: 'numeric',
              year: 'numeric',
          })
        : '—';


export default function EmployeeClaimsDetail(props: Props) {
    const flash = usePage<{ flash?: Record<string, string | null> }>().props
        .flash;
    const name = props.employee
        ? `${props.employee.first_name} ${props.employee.last_name}`.trim()
        : '';
    const title = name ? `Claims of ${name}` : 'Employee claims';
    const counts = props.counts ?? {};
    const stats = [
        ['Total claims', props.claims?.length ?? 0, 'All statuses'],
        [
            'Waiting for approval',
            (counts.Submitted ?? 0) + (counts.Endorsed ?? 0),
            'Submitted or endorsed',
        ],
        ['Approved', counts.Approved ?? 0, `${counts.Paid ?? 0} paid`],
        [
            'Drafts',
            counts.Initiated ?? 0,
            `${counts.Rejected ?? 0} rejected, ${counts.Cancelled ?? 0} cancelled`,
        ],
    ];
    return (
        <>
            <Head title={title} />
            <div className="space-y-6">
                <header className="space-y-3">
                    <h2 className="hr-card-title" style={{ margin: 0 }}>{title}</h2>
                    <Link
                        className="text-sm underline"
                        href="/hr3/claims/view-assign-claim"
                    >
                        {translate("Back to claims")}</Link>
                </header>
                {Object.entries(flash ?? {})
                    .filter(([, value]) => value)
                    .map(([key, value]) => (
                        <p
                            key={key}
                            role={key === 'danger' ? 'alert' : 'status'}
                            className="hr-alert hr-alert-info"
                        >
                            {value}
                        </p>
                    ))}
                {props.locked ? (
                    <ClaimsVerifyCard />
                ) : (
                    <>
                        <Card>
                            <CardHeader>
                                <CardTitle>{name}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid grid-cols-2 gap-2 text-sm">
                                    <dt className="font-medium">{translate("Department")}</dt>
                                    <dd>
                                        {props.employee?.department_name ?? '—'}
                                    </dd>
                                    <dt className="font-medium">{translate("Position")}</dt>
                                    <dd>
                                        {props.employee?.position_title ?? '—'}
                                    </dd>
                                </dl>
                            </CardContent>
                        </Card>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            {stats.map(([label, value, description]) => (
                                <Card key={label}>
                                    <CardHeader>
                                        <CardTitle>{label}</CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <p className="text-2xl font-semibold">
                                            {value}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {description}
                                        </p>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                        <Card>
                            <CardHeader>
                                <CardTitle>{translate("Claim history")}</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <ClaimAmounts
                                    key={props.revealed ? 'hide' : 'reveal'}
                                    revealed={props.revealed}
                                />
                                <div className="ui-table-scroll overflow-x-auto">
                                    <DataTable label={translate("Claim history")} rows={props.claims ?? []} rowKey={(claim) => String(claim.claim_id)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Reference"), cell: (claim) => claim.reference_id },
    { label: translate("Event"), cell: (claim) => claim.event_name ??
                                                            '—' },
    { label: translate("Currency"), cell: (claim) => claim.currency_code },
    { label: translate("Created"), cell: (claim) => date(
                                                            claim.submitted_date,
                                                        ) },
    { label: translate("Status"), cell: (claim) => claim.status },
    { label: translate("Amount"), cell: (claim) => amount(
                                                            claim.total_amount,
                                                        ) },
    { label: translate("Remarks"), cell: (claim) => claim.remarks ?? '' },
    { label: translate("Actions"), cell: (claim) => <><Link
                                                            className="underline"
                                                            href={`/hr3/claims/claims?claim_id=${encodeURIComponent(claim.claim_id)}`}
                                                        >
                                                            {translate("Open")}</Link></> },
]} />
                                    {!props.claims?.length && (
                                        <p className="py-5 text-sm text-muted-foreground">
                                            {translate("This employee has no claims.")}</p>
                                    )}
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    {translate("Total of all claims:")}{' '}
                                    {amount(props.total_amount)}
                                </p>
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
        </>
    );
}
EmployeeClaimsDetail.layout = (page: ReactNode) => (
    <AppLayout>{page}</AppLayout>
);
