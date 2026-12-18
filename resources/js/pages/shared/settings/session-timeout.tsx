import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, useForm } from "@inertiajs/react";
import type { FormEvent, ReactNode } from "react";
import { Field, FlashMessage, Notice, Panel, Select } from "@/components/erp";
import { Button } from "@/components/ui/button";
import AppLayout from "@/layouts/app-layout";

type Props = {
    ready: boolean;
    current: number;
    choices: number[];
    defaultMinutes: number;
    strictMax: number;
    strictRoles: string[];
};

export default function SessionTimeout(props: Props) {
    const form = useForm({ minutes: String(props.current) });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post("/shared/settings/session-timeout", { preserveScroll: true });
    }
    return (
        <>
            <Head title="Session timeout" />
            <div className="space-y-4">
                <PageTitle title="Session timeout" fallback />
                <FlashMessage />
                {!props.ready && (
                    <Notice>
                        {translate("Import")}{" "}
                        <strong>
                            database/migrations/20261219_session_timeout.sql
                        </strong>{" "}
                        to change the timeout. Until then everyone is signed out
                        after {props.defaultMinutes} minutes.
                    </Notice>
                )}
                <Panel
                    title={`Sign out after inactivity · now ${props.current} minutes`}
                >
                    <form
                        onSubmit={submit}
                        className="flex flex-wrap items-end gap-3"
                    >
                        <Field
                            label="Minutes without activity before someone is signed out"
                            className="max-w-xs"
                        >
                            <Select
                                disabled={!props.ready}
                                options={props.choices.map((c) => ({
                                    value: String(c),
                                    label: `${c} minutes${c === props.defaultMinutes ? " (default)" : ""}`,
                                }))}
                                value={form.data.minutes}
                                onChange={(e) =>
                                    form.setData("minutes", e.target.value)
                                }
                            />
                        </Field>
                        <Button disabled={!props.ready || form.processing}>
                            Save timeout
                        </Button>
                    </form>
                </Panel>
                <Panel title={translate("How it works")}>
                    <ul className="list-disc space-y-1 pl-5 text-sm">
                        <li>
                            A warning appears one minute before sign-out, with a{" "}
                            <strong>{translate("Stay signed in")}</strong> button.
                        </li>
                        <li>
                            Activity in any open ATIERA tab keeps all tabs
                            signed in.
                        </li>
                        <li>
                            <strong>
                                {props.strictRoles.join(", ") ||
                                    "Roles with security.2fa.required"}
                            </strong>{" "}
                            are never given more than {props.strictMax} minutes:
                            these accounts control users, pay and company money.
                        </li>
                        <li>
                            The new time applies from each person's next page.
                            "Remember me" still signs people back in after a
                            timeout.
                        </li>
                        <li>Every change is recorded in the audit trail.</li>
                    </ul>
                </Panel>
            </div>
        </>
    );
}

SessionTimeout.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
