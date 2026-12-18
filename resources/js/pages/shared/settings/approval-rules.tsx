import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, useForm } from "@inertiajs/react";
import type { FormEvent, ReactNode } from "react";
import { Field, FlashMessage, Panel } from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";

type Rule = {
    key: string;
    label: string;
    short: string;
    unit: string;
    unitNote: string;
    help: string;
    group: string;
    min: number;
    max: number;
};
type Props = {
    rules: Rule[];
    groups: { key: string; title: string; text: string }[];
    values: Record<string, string>;
};

export default function ApprovalRules({ rules, groups, values }: Props) {
    const form = useForm<Record<string, string>>(values);
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post("/shared/settings/approval-rules", { preserveScroll: true });
    }
    return (
        <>
            <Head title={translate("Approval limits")} />
            <div className="space-y-4">
                <PageTitle title={translate("Approval limits")} fallback />
                <FlashMessage />
                <div className="grid max-w-6xl items-start gap-4 xl:grid-cols-[minmax(0,1fr)_320px]">
                    <Panel title="Payment and manager approval limits">
                        <form onSubmit={submit} className="space-y-5">
                            {groups.map((group) => (
                                <section
                                    key={group.key}
                                    className="space-y-3 border-t pt-4 first:border-t-0 first:pt-0"
                                >
                                    <div>
                                        <h3 className="font-semibold">
                                            {group.title}
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            {group.text}
                                        </p>
                                    </div>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        {rules
                                            .filter(
                                                (r) => r.group === group.key,
                                            )
                                            .map((rule) => (
                                                <Field
                                                    key={rule.key}
                                                    label={`${rule.short} (${rule.unit === "₱" ? "₱" : `% ${rule.unitNote}`})`}
                                                >
                                                    <Input
                                                        type="number"
                                                        aria-label={rule.label}
                                                        inputMode="decimal"
                                                        min={rule.min}
                                                        max={rule.max}
                                                        step="0.01"
                                                        required
                                                        value={
                                                            form.data[rule.key]
                                                        }
                                                        onChange={(e) =>
                                                            form.setData(
                                                                rule.key,
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                    <small className="text-muted-foreground">
                                                        {rule.help}
                                                    </small>
                                                </Field>
                                            ))}
                                    </div>
                                </section>
                            ))}
                            <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                                <p className="text-xs text-muted-foreground">
                                    Saving asks you to confirm it’s you, and is
                                    recorded in the audit trail.
                                </p>
                                <Button disabled={form.processing}>
                                    Save limits
                                </Button>
                            </div>
                        </form>
                    </Panel>
                    <Panel title="How the limits work">
                        <ol className="hr-timeline">
                            <li>
                                <strong>Payments:</strong> a payment equal to or
                                above the FIN amount waits for a second approver
                                who is not the first.
                            </li>
                            <li>
                                <strong>Restaurant:</strong> a discount above
                                the percentage of the order subtotal needs a
                                different manager’s PIN.
                            </li>
                            <li>
                                <strong>Hotel:</strong> a discount above either
                                the peso amount or the percentage of the balance
                                needs a manager’s PIN.
                            </li>
                            <li>
                                Set a percentage to <strong>0</strong> to ask
                                for a manager on every discount in that area.
                            </li>
                            <li>
                                Only people with the system settings permission
                                can change these values.
                            </li>
                        </ol>
                    </Panel>
                </div>
            </div>
        </>
    );
}

ApprovalRules.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
