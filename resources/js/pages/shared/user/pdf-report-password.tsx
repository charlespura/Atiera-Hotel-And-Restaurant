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
                `Show the password of ${id}? Use this only when the person who received the file lost the password. The lookup is recorded in the audit trail.`,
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
            <Head title="Export protection" />
            <div className="space-y-4">
                <PageTitle title="Export protection" fallback />
                <FlashMessage />
                {!props.ready && (
                    <Notice>
                        {translate("Import")}{" "}
                        <strong>
                            database/migrations/20261124_export_protection.sql
                        </strong>{" "}
                        to use export protection. Until then every report uses
                        its default level below.
                    </Notice>
                )}
                {props.revealed && (
                    <Notice tone="info">
                        Password of <strong>{props.revealed.id}</strong> (
                        {props.revealed.label}, exported by {props.revealed.by}
                        ):{" "}
                        <code className="text-lg tracking-wider">
                            {props.revealed.password ??
                                "could not be decrypted"}
                        </code>
                        <br />
                        <small>
                            This lookup was recorded in the audit trail.
                        </small>
                    </Notice>
                )}
                <Panel title="How exports are protected">
                    <ul className="list-disc space-y-1 pl-5 text-sm">
                        <li>
                            <strong>One-time password:</strong> every exported
                            file gets its own new password, shown once to the
                            person exporting it. Sharing it opens only that one
                            file, never anyone's account.
                        </li>
                        <li>
                            <strong>Confirm identity:</strong> the person also
                            re-enters their own login password first.
                        </li>
                        <li>
                            PDF files are locked directly. Excel and CSV files
                            come inside a ZIP locked with AES-256 (open with
                            7-Zip, WinRAR, The Unarchiver or Keka).
                        </li>
                        <li>
                            Every file shows "Confidential", its export ID and
                            who exported it. Every export is in the audit trail.
                        </li>
                    </ul>
                </Panel>
                <form onSubmit={save}>
                    <Panel
                        title={`Protection per report · ${props.canManage ? "changes apply to the next export" : "only administrators can change these"}`}
                    >
                        <DataTable
                            label="Protection per report"
                            rows={props.reports}
                            rowKey={(r) => r.key}
                            empty=""
                            columns={[
                                {
                                    label: "Report",
                                    cell: (r) => (
                                        <>
                                            <strong>{r.label}</strong>
                                            {r.level !== r.default && (
                                                <>
                                                    <br />
                                                    <small className="text-muted-foreground">
                                                        Default:{" "}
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
                                    label: "Protection",
                                    cell: (r) =>
                                        props.canManage ? (
                                            <Select
                                                aria-label={`Protection for ${r.label}`}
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
                                Save protection
                            </Button>
                        )}
                    </Panel>
                </form>
                <Panel
                    title={`Recent exports · last 100 · locked files can be downloaded by their creator for ${props.hours} hours`}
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
                                placeholder="Export ID, report or name"
                                onChange={(e) => setQ(e.target.value)}
                            />
                            <Button variant="outline">{translate("Search")}</Button>
                        </form>
                    }
                >
                    <DataTable
                        label="Recent exports"
                        rows={props.recent}
                        rowKey={(r) => r.export_id}
                        empty="No exports yet."
                        columns={[
                            {
                                label: "Export ID",
                                cell: (r) => <code>{r.export_id}</code>,
                            },
                            { label: "Report", cell: (r) => r.report_label },
                            {
                                label: "Exported by",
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
                                            {r.download_count} download(s)
                                            {r.has_password &&
                                                !r.available &&
                                                " · file removed"}
                                        </small>
                                    </>
                                ),
                            },
                            {
                                label: "Protection",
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
