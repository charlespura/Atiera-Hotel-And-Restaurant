import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { FlashMessage, Panel, StatusBadge } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Amount = number | string;
type Plan = {
    plan_id: string;
    name: string;
    type: string;
    provider: string | null;
    coverage: string | null;
    employee_share: Amount;
    employer_share: Amount;
    my_status: string | null;
};

const base = '/hr4/benefits/my-benefits';
const peso = new Intl.NumberFormat('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});
const money = (amount: Amount) => '₱' + peso.format(Number(amount));

function PlanCard({ plan }: { plan: Plan }) {
    const [dependents, setDependents] = useState('0');
    const enrolled =
        plan.my_status === 'Pending' || plan.my_status === 'Active';
    function send(action: 'request' | 'cancel') {
        if (
            action === 'cancel' &&
            !window.confirm(
                translate("Cancel this enrollment? The payroll deduction stops from the next payroll."),
            )
        ) {
            return;
        }
        router.post(
            base,
            { action, plan_id: plan.plan_id, dependents },
            { preserveScroll: true },
        );
    }
    return (
        <Panel
            title={
                <>
                    {plan.name}{' '}
                    {plan.my_status && <StatusBadge status={plan.my_status} />}
                </>
            }
        >
            <p className="text-sm text-muted-foreground">
                {plan.type}  {translate("·")} {plan.provider}
            </p>
            <p className="text-sm">{plan.coverage}</p>
            <p className="text-sm">
                {translate("Your share:")} <strong>{money(plan.employee_share)}{translate("/month")}</strong>{' '}
                {translate("(deducted from payroll) · company pays")}{' '}
                {money(plan.employer_share)}
            </p>
            {enrolled ? (
                <Button variant="outline" onClick={() => send('cancel')}>
                    {translate("Cancel enrollment")}</Button>
            ) : (
                <div className="flex flex-wrap items-center gap-3">
                    <label className="flex items-center gap-2 text-sm">
                        {translate("Dependents")}<Input
                            className="w-20"
                            type="number"
                            min="0"
                            max="10"
                            value={dependents}
                            onChange={(e) => setDependents(e.target.value)}
                        />
                    </label>
                    <Button onClick={() => send('request')}>
                        {translate("Request enrollment")}</Button>
                </div>
            )}
        </Panel>
    );
}

export default function MyBenefits({ plans }: { plans: Plan[] }) {
    return (
        <>
            <Head title={translate("My benefits")} />
            <div className="space-y-4">
                <PageTitle title={translate("My benefits")} fallback />
                <FlashMessage />
                <div className="grid gap-4 md:grid-cols-2">
                    {plans.map((plan) => (
                        <PlanCard key={plan.plan_id} plan={plan} />
                    ))}
                </div>
                {plans.length === 0 && (
                    <p className="rounded-md border p-4 text-sm text-muted-foreground">
                        {translate("No benefit plans are open right now.")}</p>
                )}
            </div>
        </>
    );
}

MyBenefits.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
