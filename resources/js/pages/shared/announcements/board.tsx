import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from "@inertiajs/react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
    FlashMessage,
    linkClass,
    Panel,
    Select,
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";
import { date, dateTime } from "@/lib/format";

type Announcement = {
    announcement_id: string;
    title: string;
    body: string;
    category: string;
    department_name: string | null;
    requires_ack: number;
    has_attachment: boolean;
    expires_on: string | null;
    status: string;
    posted_by_name: string;
    published_at: string;
};
type FeedItem = Announcement & { acknowledged_at: string | null };
type Managed = Announcement & { acks: number; audience: number };
type Report = {
    title: string;
    forEveryone: boolean;
    people: {
        employee_id: string;
        name: string;
        department_name: string | null;
        acknowledged_at: string | null;
    }[];
};
type Props = {
    report: Report | null;
    feed: FeedItem[];
    manageScope: "all" | "department" | null;
    managed: Managed[];
    departments: { department_id: string; name: string }[];
    categories: string[];
    today: string;
};

const base = "/shared/announcements/board";

function act(action: string, id: string) {
    router.post(
        base,
        { action, announcement_id: id },
        { preserveScroll: true },
    );
}

function ReportView({ report }: { report: Report }) {
    const acked = report.people.filter((p) => p.acknowledged_at).length;
    return (
        <>
            <p>
                <Link className={linkClass} href={base}>
                    ← Announcements
                </Link>
            </p>
            <Panel
                title={`${report.title} · ${acked} of ${report.people.length} acknowledged · ${report.forEveryone ? "everyone" : "department"}`}
            >
                <DataTable
                    label="Acknowledgments"
                    rows={report.people}
                    rowKey={(p) => p.employee_id}
                    empty="No active employees in this audience."
                    columns={[
                        { label: translate("Employee"), cell: (p) => p.name },
                        {
                            label: translate("Department"),
                            cell: (p) => p.department_name ?? "—",
                        },
                        {
                            label: "Read and acknowledged",
                            cell: (p) =>
                                p.acknowledged_at ? (
                                    <>
                                        <StatusBadge status="Acknowledged" />{" "}
                                        {dateTime(p.acknowledged_at)}
                                    </>
                                ) : (
                                    <StatusBadge status="Pending" />
                                ),
                        },
                    ]}
                />
            </Panel>
        </>
    );
}

function PostForm({
    manageScope,
    departments,
    categories,
    today,
}: Pick<Props, "departments" | "categories" | "today"> & {
    manageScope: "all" | "department";
}) {
    const form = useForm<{
        action: string;
        title: string;
        category: string;
        department_id: string;
        expires_on: string;
        body: string;
        attachment: File | null;
        requires_ack: string;
    }>({
        action: "post",
        title: "",
        category: categories.includes("Announcement")
            ? "Announcement"
            : (categories[0] ?? ""),
        department_id: "",
        expires_on: "",
        body: "",
        attachment: null,
        requires_ack: "",
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }
    return (
        <form onSubmit={submit} className="space-y-3">
            <Field label={translate("Title")}>
                <Input
                    required
                    maxLength={200}
                    value={form.data.title}
                    onChange={(e) => form.setData("title", e.target.value)}
                />
            </Field>
            <Field
                label={
                    <>
                        {translate("Type")}{manageScope === "all" && (
                            <>
                                {" · "}
                                <a
                                    className={linkClass}
                                    href="/shared/announcements/types"
                                >
                                    {translate("Manage types")}</a>
                            </>
                        )}
                    </>
                }
            >
                <Select
                    options={categories}
                    value={form.data.category}
                    onChange={(e) => form.setData("category", e.target.value)}
                />
            </Field>
            <Field label={translate("For")}>
                {manageScope === "all" ? (
                    <Select
                        options={[
                            { value: "", label: translate("Everyone") },
                            ...departments.map((d) => ({
                                value: d.department_id,
                                label: d.name,
                            })),
                        ]}
                        value={form.data.department_id}
                        onChange={(e) =>
                            form.setData("department_id", e.target.value)
                        }
                    />
                ) : (
                    <Input value="My department only" disabled />
                )}
            </Field>
            <Field label="Show until (optional)">
                <Input
                    type="date"
                    min={today}
                    value={form.data.expires_on}
                    onChange={(e) => form.setData("expires_on", e.target.value)}
                />
            </Field>
            <Field label={translate("Message")}>
                <textarea
                    className="hr-input w-full"
                    rows={5}
                    required
                    maxLength={20000}
                    value={form.data.body}
                    onChange={(e) => form.setData("body", e.target.value)}
                />
            </Field>
            <Field label="Attachment (optional)">
                <Input
                    type="file"
                    accept=".pdf"
                    onChange={(e) =>
                        form.setData("attachment", e.target.files?.[0] ?? null)
                    }
                />
                <small className="text-muted-foreground">
                    PDF, up to 5 MB. For example the full policy.
                </small>
            </Field>
            <label className="flex items-start gap-2 text-sm">
                <input
                    type="checkbox"
                    checked={form.data.requires_ack === "1"}
                    onChange={(e) =>
                        form.setData(
                            "requires_ack",
                            e.target.checked ? "1" : "",
                        )
                    }
                />
                <span>
                    Employees must click "I have read this" (use for policies)
                </span>
            </label>
            <Button disabled={form.processing}>Post and notify</Button>
        </form>
    );
}

export default function Board(props: Props) {
    const pending = props.feed.filter(
        (a) => a.requires_ack && !a.acknowledged_at,
    ).length;
    return (
        <>
            <Head title={props.report ? "Acknowledgments" : translate("Announcements")} />
            <div className="space-y-4">
                <PageTitle title={translate("Announcements")} fallback />
                <FlashMessage />
                {props.report ? (
                    <ReportView report={props.report} />
                ) : (
                    <div
                        className={
                            props.manageScope
                                ? "grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_360px]"
                                : "space-y-4"
                        }
                    >
                        <div className="space-y-4">
                            <Panel
                                title={`For you · ${pending} to acknowledge`}
                            >
                                <div className="space-y-3">
                                    {props.feed.map((a) => {
                                        const mustAck =
                                            a.requires_ack &&
                                            !a.acknowledged_at;
                                        return (
                                            <article
                                                key={a.announcement_id}
                                                className={`rounded-lg border p-4 ${mustAck ? "border-primary" : ""}`}
                                            >
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <h2 className="text-lg font-bold">
                                                        {a.title}
                                                    </h2>
                                                    <span className="flex gap-1">
                                                        <StatusBadge
                                                            status={a.category}
                                                        />
                                                        {mustAck && (
                                                            <StatusBadge status="Pending" />
                                                        )}
                                                    </span>
                                                </div>
                                                <p className="mt-1 mb-2 text-sm text-muted-foreground">
                                                    {a.posted_by_name} ·{" "}
                                                    {dateTime(a.published_at)} ·{" "}
                                                    {a.department_name ??
                                                        translate("Everyone")}
                                                    {a.expires_on &&
                                                        ` · until ${date(a.expires_on)}`}
                                                </p>
                                                <div className="text-sm whitespace-pre-line">
                                                    {a.body}
                                                </div>
                                                <div className="mt-3 flex flex-wrap items-center gap-2">
                                                    {a.has_attachment && (
                                                        <a
                                                            className={
                                                                linkClass
                                                            }
                                                            href={`${base}?file=${encodeURIComponent(a.announcement_id)}`}
                                                            target="_blank"
                                                            rel="noopener"
                                                        >
                                                            Open attachment
                                                            (PDF)
                                                        </a>
                                                    )}
                                                    {mustAck ? (
                                                        <Button
                                                            size="sm"
                                                            onClick={() =>
                                                                act(
                                                                    "ack",
                                                                    a.announcement_id,
                                                                )
                                                            }
                                                        >
                                                            I have read and
                                                            understood this
                                                        </Button>
                                                    ) : (
                                                        a.acknowledged_at && (
                                                            <span className="text-sm text-muted-foreground">
                                                                You acknowledged
                                                                this on{" "}
                                                                {dateTime(
                                                                    a.acknowledged_at,
                                                                )}
                                                                .
                                                            </span>
                                                        )
                                                    )}
                                                </div>
                                            </article>
                                        );
                                    })}
                                    {props.feed.length === 0 && (
                                        <p className="text-sm text-muted-foreground">
                                            No announcements right now.
                                        </p>
                                    )}
                                </div>
                            </Panel>
                            {props.manageScope && (
                                <Panel
                                    title={`Posted · ${props.manageScope === "all" ? "all announcements" : "your department"}`}
                                >
                                    <DataTable
                                        label="Posted announcements"
                                        rows={props.managed}
                                        rowKey={(a) => a.announcement_id}
                                        empty="Nothing posted yet."
                                        columns={[
                                            {
                                                label: translate("Title"),
                                                cell: (a) => (
                                                    <>
                                                        {a.title}
                                                        <br />
                                                        <small className="text-muted-foreground">
                                                            {a.category} ·{" "}
                                                            {a.posted_by_name}
                                                        </small>
                                                    </>
                                                ),
                                            },
                                            {
                                                label: translate("For"),
                                                cell: (a) =>
                                                    a.department_name ??
                                                    "Everyone",
                                            },
                                            {
                                                label: "Posted",
                                                cell: (a) =>
                                                    date(a.published_at),
                                            },
                                            {
                                                label: "Acknowledged",
                                                cell: (a) =>
                                                    a.requires_ack ? (
                                                        `${a.acks} of ${a.audience}`
                                                    ) : (
                                                        <span className="text-muted-foreground">
                                                            Not required
                                                        </span>
                                                    ),
                                            },
                                            {
                                                label: translate("Status"),
                                                cell: (a) => (
                                                    <StatusBadge
                                                        status={a.status}
                                                    />
                                                ),
                                            },
                                            {
                                                label: "",
                                                cell: (a) => (
                                                    <span className="flex flex-wrap gap-2">
                                                        {a.requires_ack ? (
                                                            <Link
                                                                className={
                                                                    linkClass
                                                                }
                                                                href={`${base}?report=${encodeURIComponent(a.announcement_id)}`}
                                                            >
                                                                Who read it
                                                            </Link>
                                                        ) : null}
                                                        {a.status ===
                                                            "Published" && (
                                                            <Button
                                                                size="sm"
                                                                variant="destructive"
                                                                onClick={() =>
                                                                    window.confirm(
                                                                        "Archive this announcement? Employees will no longer see it. Acknowledgments are kept.",
                                                                    ) &&
                                                                    act(
                                                                        "archive",
                                                                        a.announcement_id,
                                                                    )
                                                                }
                                                            >
                                                                Archive
                                                            </Button>
                                                        )}
                                                    </span>
                                                ),
                                            },
                                        ]}
                                    />
                                </Panel>
                            )}
                        </div>
                        {props.manageScope && (
                            <Panel title="Post an announcement or policy">
                                <PostForm
                                    manageScope={props.manageScope}
                                    departments={props.departments}
                                    categories={props.categories}
                                    today={props.today}
                                />
                            </Panel>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

Board.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
