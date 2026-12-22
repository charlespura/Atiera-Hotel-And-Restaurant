import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router } from "@inertiajs/react";
import type { ReactNode } from "react";
import {
    DataTable,
    FlashMessage,
    linkClass,
    Panel,
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import AppLayout from "@/layouts/app-layout";
import { dateTime } from "@/lib/format";

type Alert = {
    alert_id: string;
    rule_key: string;
    severity: string;
    summary: string;
    details: string;
    actor_user_id: string | null;
    actor_name: string | null;
    target_name: string | null;
    checker_name: string | null;
    checked_at: string | null;
    created_at: string;
};
type Props = {
    onlyOpen: boolean;
    highOpen: number;
    canAudit: boolean;
    alerts: Alert[];
};

const base = "/shared/settings/security-alerts";

export default function SecurityAlerts(props: Props) {
    return (
        <>
            <Head title={translate("Security alerts")} />
            <div className="space-y-4">
                <PageTitle title={translate("Security alerts")} fallback />
                <FlashMessage />
                <Panel
                    title={translate("Security alerts · :value1 unchecked High", { value1: props.highOpen })}
                >
                    <div className="mb-3 flex gap-2">
                        <Button
                            asChild
                            size="sm"
                            variant={props.onlyOpen ? "default" : "outline"}
                        >
                            <Link href={`${base}?open=1`}>{translate("Open alerts")}</Link>
                        </Button>
                        <Button
                            asChild
                            size="sm"
                            variant={!props.onlyOpen ? "default" : "outline"}
                        >
                            <Link href={`${base}?open=0`}>{translate("All alerts")}</Link>
                        </Button>
                    </div>
                    <DataTable
                        label={translate("Security alerts")}
                        rows={props.alerts}
                        rowKey={(a) => a.alert_id}
                        empty={
                            props.onlyOpen
                                ? translate("No open security alerts.")
                                : translate("No security alerts have been recorded.")
                        }
                        columns={[
                            {
                                label: translate("When"),
                                cell: (a) => dateTime(a.created_at),
                            },
                            {
                                label: translate("Level"),
                                cell: (a) => (
                                    <StatusBadge status={a.severity} />
                                ),
                            },
                            {
                                label: translate("Alert"),
                                cell: (a) => (
                                    <>
                                        <strong>
                                            {a.rule_key.replaceAll("_", " ")}
                                        </strong>
                                        <br />
                                        {a.summary}
                                    </>
                                ),
                            },
                            {
                                label: translate("People"),
                                cell: (a) => (
                                    <>
                                        {a.actor_name ?? translate("System")}
                                        {a.target_name && ` → ${a.target_name}`}
                                        {props.canAudit && a.actor_user_id && (
                                            <>
                                                <br />
                                                <a
                                                    className={linkClass}
                                                    href={`/shared/rbac/audit-trail?actor=${encodeURIComponent(a.actor_user_id)}`}
                                                >
                                                    {translate("Activity")}</a>
                                            </>
                                        )}
                                    </>
                                ),
                            },
                            {
                                label: translate("Details"),
                                cell: (a) => (
                                    <details>
                                        <summary className="cursor-pointer">
                                            {translate("Show")}</summary>
                                        <pre className="max-w-md text-xs whitespace-pre-wrap">
                                            {a.details}
                                        </pre>
                                    </details>
                                ),
                            },
                            {
                                label: translate("Status"),
                                cell: (a) =>
                                    a.checked_at ? (
                                        <>
                                            {translate("Checked by")}{" "}
                                            {a.checker_name ?? translate("staff")}
                                            <br />
                                            <small>
                                                {dateTime(a.checked_at)}
                                            </small>
                                        </>
                                    ) : (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    base,
                                                    {
                                                        action: "check",
                                                        alert_id: a.alert_id,
                                                    },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {translate("Mark checked")}</Button>
                                    ),
                            },
                        ]}
                    />
                </Panel>
            </div>
        </>
    );
}

SecurityAlerts.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
