import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from "@inertiajs/react";
import type { FormEvent, ReactNode } from "react";
import {
    Details,
    Field,
    FlashMessage,
    Notice,
    Panel,
    Select,
} from "@/components/erp";
import type { Option } from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";

type Ids = Partial<
    Record<"sss_no" | "philhealth_no" | "pagibig_no" | "tin", string | null>
>;
type Bank = {
    bank_name: string;
    account_name?: string;
    account_no: string;
} | null;
type Props = {
    employeeId: string;
    employee: { full_name: string };
    isOwnView: boolean;
    employees: Option[];
    canEdit: boolean;
    ids: Ids;
    bank: Bank;
    pending: {
        change_id: string;
        new_account_last4: string;
        new_bank_name: string;
        requester_name: string;
        mine: boolean;
    } | null;
};

const base = "/shared/employee/government-ids";

function EditForm({ props }: { props: Props }) {
    const form = useForm({
        employee: props.employeeId,
        sss_no: props.ids.sss_no ?? "",
        philhealth_no: props.ids.philhealth_no ?? "",
        pagibig_no: props.ids.pagibig_no ?? "",
        tin: props.ids.tin ?? "",
        bank_name: props.bank?.bank_name ?? "",
        account_name: props.bank?.account_name ?? props.employee.full_name,
        account_no: props.bank?.account_no ?? "",
    });
    const confirm = useForm({
        employee: props.employeeId,
        action: "confirm_bank_change",
        change_id: props.pending?.change_id ?? "",
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    const field = (
        key:
            | "sss_no"
            | "philhealth_no"
            | "pagibig_no"
            | "tin"
            | "bank_name"
            | "account_name"
            | "account_no",
        label: string,
        max: number,
    ) => (
        <Field label={label}>
            <Input
                maxLength={max}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
            />
        </Field>
    );
    return (
        <>
            <form onSubmit={submit} className="space-y-4">
                <div className="grid gap-3 sm:grid-cols-2">
                    {field("sss_no", "SSS number", 32)}
                    {field("philhealth_no", "PhilHealth number", 32)}
                    {field("pagibig_no", "Pag-IBIG MID", 32)}
                    {field("tin", "TIN", 32)}
                </div>
                <h3 className="text-sm font-semibold">Payroll bank account</h3>
                <div className="grid gap-3 sm:grid-cols-3">
                    {field("bank_name", "Bank", 64)}
                    {field("account_name", "Account name", 128)}
                    {field("account_no", "Account number", 64)}
                </div>
                <Button disabled={form.processing}>{translate("Save")}</Button>
            </form>
            {props.pending && (
                <div className="space-y-2">
                    <Notice>
                        New account ••••{props.pending.new_account_last4}  {translate("at")}{" "}
                        {props.pending.new_bank_name} is waiting for
                        confirmation by another HR person (requested by{" "}
                        {props.pending.requester_name}).
                    </Notice>
                    {!props.pending.mine && (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                confirm.post(base, { preserveScroll: true });
                            }}
                        >
                            <Button disabled={confirm.processing}>
                                Confirm bank account change
                            </Button>
                        </form>
                    )}
                </div>
            )}
        </>
    );
}

export default function GovernmentIds(props: Props) {
    const { ids, bank } = props;
    return (
        <>
            <Head title="Government IDs" />
            <div className="space-y-4">
                <PageTitle title="Government IDs and bank account" fallback />
                <FlashMessage />
                {!props.isOwnView && (
                    <Panel>
                        <Field label={translate("Employee")} className="max-w-md">
                            <Select
                                options={props.employees}
                                value={props.employeeId}
                                onChange={(e) =>
                                    router.get(base, {
                                        employee: e.target.value,
                                    })
                                }
                            />
                        </Field>
                    </Panel>
                )}
                <Panel
                    className="max-w-3xl"
                    title={
                        <span>
                            {props.employee.full_name}{" "}
                            <small className="font-normal text-muted-foreground">
                                Sensitive data: shown only to the employee, HR
                                admins and payroll
                            </small>
                        </span>
                    }
                >
                    {props.canEdit ? (
                        <EditForm props={props} />
                    ) : (
                        <>
                            <Details
                                items={[
                                    ["SSS", ids.sss_no],
                                    ["PhilHealth", ids.philhealth_no],
                                    ["Pag-IBIG", ids.pagibig_no],
                                    ["TIN", ids.tin],
                                    [
                                        "Bank",
                                        bank
                                            ? `${bank.bank_name} · ${bank.account_no}`
                                            : "—",
                                    ],
                                ]}
                            />
                            <p className="text-sm text-muted-foreground">
                                To correct these, contact HR or payroll.
                            </p>
                        </>
                    )}
                </Panel>
            </div>
        </>
    );
}

GovernmentIds.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
