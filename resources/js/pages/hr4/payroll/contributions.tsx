import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { DataTable, FlashMessage, Panel } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { money } from '@/lib/format';
import type { Amount } from '@/lib/format';

type Setting = { setting_key: string; label: string; shown: string };
type Bracket = {
    bracket_id: string;
    lower_bound: string;
    base_tax: string;
    rate_percent: string;
};
type BracketInput = { lower: string; base: string; rate: string };

type Props = {
    canEdit: boolean;
    settings: Setting[];
    brackets: Bracket[];
    annual: Bracket[];
    example: number;
    statutory: { sss: Amount; philhealth: Amount; pagibig: Amount };
    employer: {
        sss_er: Amount;
        sss_ec: Amount;
        philhealth_er: Amount;
        pagibig_er: Amount;
    };
    tax: Amount;
};

const base = '/hr4/payroll/contributions';

const inputs = (rows: Bracket[]) =>
    Object.fromEntries(
        rows.map((b) => [
            b.bracket_id,
            { lower: b.lower_bound, base: b.base_tax, rate: b.rate_percent },
        ]),
    ) as Record<string, BracketInput>;

function BracketTable({
    label,
    name,
    rows,
    canEdit,
    values,
    onChange,
}: {
    label: string;
    name: string;
    rows: Bracket[];
    canEdit: boolean;
    values: Record<string, BracketInput>;
    onChange: (id: string, field: keyof BracketInput, value: string) => void;
}) {
    const cell = (b: Bracket, field: keyof BracketInput, aria: string) => (
        <Input
            type="number"
            step="0.01"
            className="w-32"
            aria-label={aria}
            name={`${name}[${b.bracket_id}][${field}]`}
            value={values[b.bracket_id]?.[field] ?? ''}
            onChange={(e) => onChange(b.bracket_id, field, e.target.value)}
        />
    );
    return (
        <DataTable
            label={label}
            rows={rows}
            rowKey={(b) => b.bracket_id}
            empty={translate("No brackets yet.")}
            columns={[
                {
                    label: translate("Taxable from"),
                    numeric: !canEdit,
                    cell: (b) =>
                        canEdit
                            ? cell(b, 'lower', `${label}: taxable from`)
                            : money(b.lower_bound),
                },
                {
                    label: translate("Base tax"),
                    numeric: !canEdit,
                    cell: (b) =>
                        canEdit
                            ? cell(b, 'base', `${label}: base tax`)
                            : money(b.base_tax),
                },
                {
                    label: translate("Rate on excess %"),
                    numeric: !canEdit,
                    cell: (b) =>
                        canEdit
                            ? cell(b, 'rate', `${label}: rate on excess`)
                            : `${b.rate_percent}%`,
                },
            ]}
        />
    );
}

export default function PayrollRates({
    canEdit,
    settings,
    brackets,
    annual,
    example,
    statutory,
    employer,
    tax,
}: Props) {
    const form = useForm({
        setting: Object.fromEntries(
            settings.map((s) => [s.setting_key, s.shown]),
        ) as Record<string, string>,
        bracket: inputs(brackets),
        annual: inputs(annual),
    });
    const setBracket =
        (key: 'bracket' | 'annual') =>
        (id: string, field: keyof BracketInput, value: string) =>
            form.setData(key, {
                ...form.data[key],
                [id]: { ...form.data[key][id], [field]: value },
            });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    return (
        <>
            <Head title={translate("Payroll rates")} />
            <div className="space-y-4">
                <PageTitle title={translate("Payroll rates")} fallback />
                <FlashMessage />
                <p
                    role="note"
                    className="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-200"
                >
                    {translate("These are 2025 Philippine values for testing. Verify them against the latest SSS, PhilHealth, Pag-IBIG and BIR circulars before paying real employees.")}</p>
                <form
                    onSubmit={submit}
                    className="hr-split"
                >
                    <Panel title={translate("Pay rules and contribution rates")}>
                        <DataTable
                            label={translate("Pay rules and contribution rates")}
                            rows={settings}
                            rowKey={(s) => s.setting_key}
                            empty={translate("No payroll settings yet.")}
                            columns={[
                                {
                                    label: translate("Rule"),
                                    cell: (s) => (
                                        <>
                                            {s.label}
                                            <br />
                                            <small className="text-muted-foreground">
                                                {s.setting_key}
                                            </small>
                                        </>
                                    ),
                                },
                                {
                                    label: translate("Value"),
                                    cell: (s) =>
                                        canEdit ? (
                                            <Input
                                                type="number"
                                                step="0.0001"
                                                className="w-36"
                                                aria-label={s.label}
                                                name={`setting[${s.setting_key}]`}
                                                value={
                                                    form.data.setting[
                                                        s.setting_key
                                                    ] ?? ''
                                                }
                                                onChange={(e) =>
                                                    form.setData('setting', {
                                                        ...form.data.setting,
                                                        [s.setting_key]:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        ) : (
                                            s.shown
                                        ),
                                },
                            ]}
                        />
                    </Panel>
                    <aside className="space-y-4">
                        <Panel title={translate("Withholding tax (semi-monthly)")}>
                            <BracketTable
                                label={translate("Withholding tax")}
                                name="bracket"
                                rows={brackets}
                                canEdit={canEdit}
                                values={form.data.bracket}
                                onChange={setBracket('bracket')}
                            />
                        </Panel>
                        <Panel
                            title={
                                <>
                                    {translate("Income tax for the year")}{' '}
                                    <small className="font-normal text-muted-foreground">
                                        {translate("Year-end adjustment and alphalist")}</small>
                                </>
                            }
                        >
                            <BracketTable
                                label={translate("Annual income tax")}
                                name="annual"
                                rows={annual}
                                canEdit={canEdit}
                                values={form.data.annual}
                                onChange={setBracket('annual')}
                            />
                        </Panel>
                        <Panel title={translate("Example: :value1/month", { value1: money(example) })}>
                            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                                <dt className="text-muted-foreground">SSS</dt>
                                <dd>{money(statutory.sss)}  {translate("per payslip")}</dd>
                                <dt className="text-muted-foreground">
                                    {translate("PhilHealth")}</dt>
                                <dd>{money(statutory.philhealth)}</dd>
                                <dt className="text-muted-foreground">
                                    {translate("Pag-IBIG")}</dt>
                                <dd>{money(statutory.pagibig)}</dd>
                                <dt className="text-muted-foreground">{translate("Tax")}</dt>
                                <dd>{money(tax)}</dd>
                            </dl>
                            <p className="text-sm text-muted-foreground">
                                {translate("Employer share on top, per payslip: SSS")}{' '}
                                {money(employer.sss_er)}  {translate("+ EC")}{' '}
                                {money(employer.sss_ec)}{translate(", PhilHealth")}{' '}
                                {money(employer.philhealth_er)}{translate(", Pag-IBIG")}{' '}
                                {money(employer.pagibig_er)}.
                            </p>
                        </Panel>
                        {canEdit && (
                            <Button type="submit" disabled={form.processing}>
                                {translate("Save rates")}</Button>
                        )}
                    </aside>
                </form>
            </div>
        </>
    );
}

PayrollRates.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
