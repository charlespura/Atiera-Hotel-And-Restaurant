import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm } from "@inertiajs/react";
import { useState } from "react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    FlashMessage,
    Notice,
    Panel,
    Select,
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";
import { dateTime } from "@/lib/format";

type Report = {
    key: string;
    label: string;
    module: string;
    default: string;
    level: string;
    where: string;
};
type Recent = {
    export_id: string;
    report_label: string;
    format: string;
    protection: string;
    row_count: number | null;
    exported_by_name: string;
    created_at: string;
    download_count: number;
    has_password: boolean;
    available: boolean;
};
type Props = {
    ready: boolean;
    canManage: boolean;
    reports: Report[];
    levels: Record<string, string>;
    recent: Recent[];
    search: string;
    revealed: {
        id: string;
        label: string;
        by: string;
        password: string | null;
    } | null;
    hours: number;
};

const base = "/shared/user/pdf-report-password";

export default function ExportProtection(props: Props) {
    const form = useForm<{ action: string; level: Record<string, string> }>({
        action: "save",
        level: Object.fromEntries(props.reports.map((r) => [r.key, r.level])),
    });
    const [q, setQ] = useState(props.search);
    const levelOptions = Object.entries(props.levels).map(([value, label]) => ({
        value,
        label,
    }));
    function save(event: FormEvent) {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }
    function reveal(id: string) {
        if (
            window.confirm(
                translate("Show the password of :value1? Use this only when the person who received the file lost the password. The lookup is recorded in the audit trail.", { value1: id }),
            )
        ) {
            router.post(
                base,
                { action: "reveal", export_id: id },
                { preserveScroll: true },
            );
        }
    }
    return (
        <>
            <Head title={translate("Export protection")} />
            <div className="space-y-4">
                <PageTitle title={translate("Export protection")} fallback />
                <FlashMessage />
                {!props.ready && (
                    <Notice>
                        {translate("Import")}{" "}
                        <strong>
                            {translate("database/migrations/20261124_export_protection.sql")}</strong>{" "}
                        {translate("to use export protection. Until then every report uses its default level below.")}</Notice>
                )}
                {props.revealed && (
                    <Notice tone="info">
                        {translate("Password of")} <strong>{props.revealed.id}</strong> (
                        {props.revealed.label}{translate(", exported by")} {props.revealed.by}
                        ):{" "}
                        <code className="text-lg tracking-wider">
                            {props.revealed.password ??
                                translate("could not be decrypted")}
                        </code>
                        <br />
                        <small>
                            {translate("This lookup was recorded in the audit trail.")}</small>
                    </Notice>
                )}
                <Panel title={translate("How exports are protected")}>
                    <ul className="list-disc space-y-1 pl-5 text-sm">
                        <li>
                            <strong>{translate("One-time password:")}</strong>  {translate("every exported file gets its own new password, shown once to the person exporting it. Sharing it opens only that one file, never anyone's account.")}</li>
                        <li>
                            <strong>{translate("Confirm identity:")}</strong>  {translate("the person also re-enters their own login password first.")}</li>
                        <li>
                            {translate("PDF files are locked directly. Excel and CSV files come inside a ZIP locked with AES-256 (open with 7-Zip, WinRAR, The Unarchiver or Keka).")}</li>
                        <li>
                            {translate("Every file shows \"Confidential\", its export ID and who exported it. Every export is in the audit trail.")}</li>
                    </ul>
                </Panel>
                <form onSubmit={save}>
                    <Panel
                        title={translate("Protection per report · :value1", { value1: props.canManage ? "changes apply to the next export" : "only administrators can change these" })}
                    >
                        <DataTable
                            label={translate("Protection per report")}
                            rows={props.reports}
                            rowKey={(r) => r.key}
                            empty=""
                            columns={[
                                {
                                    label: translate("Report"),
                                    cell: (r) => (
                                        <>
                                            <strong>{r.label}</strong>
                                            {r.level !== r.default && (
                                                <>
                                                    <br />
                                                    <small className="text-muted-foreground">
                                                        {translate("Default:")}{" "}
                                                        {
                                                            props.levels[
                                                                r.default
                                                            ]
                                                        }
                                                    </small>
                                                </>
                                            )}
                                        </>
                                    ),
                                },
                                { label: translate("Module"), cell: (r) => r.module },
                                {
                                    label: translate("Where"),
                                    cell: (r) => (
                                        <small className="text-muted-foreground">
                                            {r.where}
                                        </small>
                                    ),
                                },
                                {
                                    label: translate("Protection"),
                                    cell: (r) =>
                                        props.canManage ? (
                                            <Select
                                                aria-label={translate("Protection for :value1", { value1: r.label })}
                                                options={levelOptions}
                                                value={form.data.level[r.key]}
                                                onChange={(e) =>
                                                    form.setData("level", {
                                                        ...form.data.level,
                                                        [r.key]: e.target.value,
                                                    })
                                                }
                                            />
                                        ) : (
                                            <StatusBadge
                                                status={props.levels[r.level]}
                                            />
                                        ),
                                },
                            ]}
                        />
                        {props.canManage && (
                            <Button className="mt-3" disabled={form.processing}>
                                {translate("Save protection")}</Button>
                        )}
                    </Panel>
                </form>
                <Panel
                    title={translate("Recent exports · last 100 · locked files can be downloaded by their creator for :value1 hours", { value1: props.hours })}
                    actions={
                        <form
                            className="flex gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.get(base, q ? { q } : {});
                            }}
                        >
                            <Input
                                value={q}
                                placeholder={translate("Export ID, report or name")}
                                onChange={(e) => setQ(e.target.value)}
                            />
                            <Button variant="outline">{translate("Search")}</Button>
                        </form>
                    }
                >
                    <DataTable
                        label={translate("Recent exports")}
                        rows={props.recent}
                        rowKey={(r) => r.export_id}
                        empty={translate("No exports yet.")}
                        columns={[
                            {
                                label: translate("Export ID"),
                                cell: (r) => <code>{r.export_id}</code>,
                            },
                            { label: translate("Report"), cell: (r) => r.report_label },
                            {
                                label: translate("Exported by"),
                                cell: (r) => r.exported_by_name,
                            },
                            {
                                label: translate("When"),
                                cell: (r) => dateTime(r.created_at),
                            },
                            {
                                label: translate("File"),
                                cell: (r) => (
                                    <>
                                        {r.format.toUpperCase()}
                                        {r.row_count !== null &&
                                            ` · ${r.row_count} rows`}
                                        <br />
                                        <small className="text-muted-foreground">
                                            {r.download_count}  {translate("download(s)")}{r.has_password &&
                                                !r.available &&
                                                " · file removed"}
                                        </small>
                                    </>
                                ),
                            },
                            {
                                label: translate("Protection"),
                                cell: (r) => (
                                    <StatusBadge
                                        status={
                                            props.levels[r.protection] ??
                                            r.protection
                                        }
                                    />
                                ),
                            },
                            {
                                label: "",
                                cell: (r) =>
                                    props.canManage && r.has_password ? (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => reveal(r.export_id)}
                                        >
                                            {translate("Show password")}</Button>
                                    ) : null,
                            },
                        ]}
                    />
                </Panel>
            </div>
        </>
    );
}

ExportProtection.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
