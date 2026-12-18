import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm } from "@inertiajs/react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
    linkClass,
    Notice,
    Panel,
    query,
    Select,
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";
import { date, dateTime } from "@/lib/format";

type Row = {
    review_id: string;
    asker_role: string | null;
    reason: string;
    question: string;
    status: string;
    created_at: string;
};
type Item = {
    review_id: string;
    reason: string;
    asker_role: string | null;
    provider: string | null;
    intent: string | null;
    question: string;
    answer: string;
    user_note: string | null;
    sources: string[];
    status: string;
    review_note: string;
    created_at: string;
    expires_at: string;
    case: {
        question: string;
        category: string;
        role: string;
        tool: string;
        must_include: string;
        must_not_include: string;
    };
};
type Props = {
    ready: boolean;
    status: string;
    page: number;
    more: boolean;
    rows: Row[];
    item: Item | null;
    counts: { status: Record<string, number>; reason: Record<string, number> };
    reasons: Record<string, string>;
    statuses: string[];
    categories: string[];
    roles: string[];
};

const base = "/shared/settings/chatbot-review";
const notes: Record<string, string> = {
    New: "Waiting for review",
    Fixed: "Knowledge, prompt or tool fixed",
    "Test case": "Added to the evaluation",
    Dismissed: "Not a real problem",
};
const textArea =
    "min-h-[70px] w-full rounded-md border bg-background px-3 py-2 text-sm";
const excerpt = (text: string, length = 140) =>
    text.length > length ? `${text.slice(0, length - 1)}…` : text;

function Decision({ item, props }: { item: Item; props: Props }) {
    const form = useForm({
        review_id: item.review_id,
        back_status: props.status,
        status: item.status,
        review_note: item.review_note,
        case_question: item.case.question,
        case_category: item.case.category,
        case_role: item.case.role,
        case_tool: item.case.tool,
        case_must_include: item.case.must_include,
        case_must_not_include: item.case.must_not_include,
    });
    const error = (form.errors as Record<string, string | undefined>).review;
    const set =
        (key: keyof typeof form.data) => (e: { target: { value: string } }) =>
            form.setData(key, e.target.value);
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base);
    }
    return (
        <form
            onSubmit={submit}
            className="space-y-3 rounded-xl border bg-card p-4"
        >
            <h2 className="font-semibold">
                {translate("Decision")}{" "}
                <small className="font-normal text-muted-foreground">
                    Now {item.status}
                </small>
            </h2>
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
            <Field label={translate("Status")}>
                <Select
                    options={props.statuses}
                    value={form.data.status}
                    onChange={set("status")}
                />
            </Field>
            <Field label="What was wrong and what you changed">
                <textarea
                    className={textArea}
                    maxLength={1000}
                    placeholder="e.g. Added the overtime rule to the leave guide"
                    value={form.data.review_note}
                    onChange={set("review_note")}
                />
            </Field>
            <fieldset
                disabled={form.data.status !== "Test case"}
                className="space-y-2 rounded-lg border p-3 disabled:opacity-60"
            >
                <legend className="px-1 text-sm text-muted-foreground">
                    Test case (only for the Test case status)
                </legend>
                <p className="text-xs text-muted-foreground">
                    The evaluation asks the real AI this question with the
                    sample records in tests/fixtures/chatbot-eval.json (Juan
                    Dela Cruz, Front Office…), not live data, so write the
                    checks for those records.
                </p>
                <Field label={translate("Question")}>
                    <textarea
                        className={textArea}
                        maxLength={2000}
                        value={form.data.case_question}
                        onChange={set("case_question")}
                    />
                </Field>
                <div className="grid gap-2 sm:grid-cols-2">
                    <Field label={translate("Category")}>
                        <Select
                            options={props.categories}
                            value={form.data.case_category}
                            onChange={set("case_category")}
                        />
                    </Field>
                    <Field label="Ask as">
                        <Select
                            options={props.roles}
                            value={form.data.case_role}
                            onChange={set("case_role")}
                        />
                    </Field>
                </div>
                <Field label="Tool it must use (optional)">
                    <Input
                        maxLength={60}
                        placeholder="e.g. get_leave_balances"
                        value={form.data.case_tool}
                        onChange={set("case_tool")}
                    />
                </Field>
                <Field label="The answer must include (one per line; spellings that are all fine on one line, split by |)">
                    <textarea
                        className={textArea}
                        placeholder={"4.5\nPending | pending"}
                        value={form.data.case_must_include}
                        onChange={set("case_must_include")}
                    />
                </Field>
                <Field label="The answer must not include (one per line)">
                    <textarea
                        className={textArea}
                        placeholder="₱"
                        value={form.data.case_must_not_include}
                        onChange={set("case_must_not_include")}
                    />
                </Field>
            </fieldset>
            <Button type="submit" disabled={!props.ready || form.processing}>
                {translate("Save decision")}</Button>
        </form>
    );
}

function Answer({ item }: { item: Item }) {
    const block =
        "rounded-lg bg-muted/60 px-3 py-2.5 text-sm leading-relaxed whitespace-pre-wrap break-words";
    return (
        <Panel
            title={
                <>
                    Shared answer{" "}
                    <small className="font-normal text-muted-foreground">
                        {dateTime(item.created_at)} · deleted{" "}
                        {date(item.expires_at)}
                    </small>
                </>
            }
        >
            <div className="mb-3 space-y-1 text-sm">
                <div>
                    <span className="text-muted-foreground">
                        What went wrong:
                    </span>{" "}
                    <strong>{item.reason}</strong>
                </div>
                <div>
                    <span className="text-muted-foreground">Asked as:</span>{" "}
                    {item.asker_role || "—"} ·{" "}
                    <span className="text-muted-foreground">Answer from:</span>{" "}
                    {item.provider === "system" ? "System data (no AI)" : "AI"}
                    {item.intent && (
                        <>
                            {" "}
                            ·{" "}
                            <span className="text-muted-foreground">
                                Kind:
                            </span>{" "}
                            {item.intent}
                        </>
                    )}
                </div>
            </div>
            <h3 className="mb-1 text-sm font-semibold">{translate("Question")}</h3>
            <p className={block}>{item.question}</p>
            <h3 className="mt-3 mb-1 text-sm font-semibold">
                ATIERAbot's answer
            </h3>
            <p className={block}>{item.answer}</p>
            {item.sources.length > 0 && (
                <p className="mt-2 text-sm text-muted-foreground">
                    Cited: {item.sources.join(", ")}
                </p>
            )}
            {item.user_note && (
                <>
                    <h3 className="mt-3 mb-1 text-sm font-semibold">
                        What they say it should have said
                    </h3>
                    <p className={block}>{item.user_note}</p>
                </>
            )}
            <p className="mt-3 text-xs text-muted-foreground">
                [name], [email], [phone], [number], [id] and [amount] were
                hidden before it was saved. Names of other people in an answer
                may still show: do not copy them anywhere else.
            </p>
        </Panel>
    );
}

export default function ChatbotReview(props: Props) {
    const reasonTotals = Object.entries(props.counts.reason).filter(
        ([, n]) => n > 0,
    );
    return (
        <>
            <Head title="ATIERAbot review" />
            <div className="space-y-4">
                <PageTitle title="ATIERAbot review" fallback />
                {!props.ready && (
                    <Notice>
                        {translate("Import")}{" "}
                        <strong>
                            database/migrations/20261223_chatbot_review.sql
                        </strong>{" "}
                        first. Until then people can still mark answers
                        Incorrect and say why, but they cannot share them for
                        review.
                    </Notice>
                )}
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {props.statuses.map((status) => (
                        <Link
                            key={status}
                            href={base + query({ status })}
                            aria-current={
                                !props.item && props.status === status
                                    ? "page"
                                    : undefined
                            }
                            className={`rounded-xl border bg-card p-4 hover:bg-muted/40 ${!props.item && props.status === status ? "ring-2 ring-primary" : ""}`}
                        >
                            <div className="text-sm text-muted-foreground">
                                {status}
                            </div>
                            <div className="text-2xl font-semibold">
                                {props.counts.status[status] ?? 0}
                            </div>
                            <div className="text-xs text-muted-foreground">
                                {notes[status]}
                            </div>
                        </Link>
                    ))}
                </div>
                {props.item ? (
                    <>
                        <p>
                            <Link
                                className={linkClass}
                                href={base + query({ status: props.status })}
                            >
                                ← Back to the list
                            </Link>
                        </p>
                        <div className="grid items-start gap-4 lg:grid-cols-2">
                            <Answer item={props.item} />
                            <Decision
                                key={props.item.review_id}
                                item={props.item}
                                props={props}
                            />
                        </div>
                    </>
                ) : (
                    <>
                        <Panel
                            title={
                                props.status === "all"
                                    ? "All shared answers"
                                    : props.status
                            }
                            actions={
                                <span className="flex gap-3 text-sm">
                                    <Link
                                        className={linkClass}
                                        href={base + query({ status: "all" })}
                                    >
                                        Show all
                                    </Link>
                                    <a
                                        className={linkClass}
                                        href={
                                            base + query({ download: "cases" })
                                        }
                                    >
                                        Download test cases (
                                        {props.counts.status["Test case"] ?? 0})
                                    </a>
                                </span>
                            }
                        >
                            <DataTable
                                label="Shared answers"
                                rows={props.rows}
                                rowKey={(r) => r.review_id}
                                empty={
                                    props.status === "New"
                                        ? 'Nothing waiting. Shared answers appear here when someone marks an answer Incorrect and ticks "Share".'
                                        : "Nothing here."
                                }
                                columns={[
                                    {
                                        label: translate("Shared"),
                                        cell: (r) => date(r.created_at),
                                    },
                                    {
                                        label: "What went wrong",
                                        cell: (r) =>
                                            props.reasons[r.reason] ?? r.reason,
                                    },
                                    {
                                        label: translate("Question"),
                                        cell: (r) => excerpt(r.question),
                                    },
                                    {
                                        label: "Asked as",
                                        cell: (r) => r.asker_role || "—",
                                    },
                                    {
                                        label: translate("Status"),
                                        cell: (r) => (
                                            <StatusBadge status={r.status} />
                                        ),
                                    },
                                    {
                                        label: translate("Review"),
                                        cell: (r) => (
                                            <Link
                                                className={linkClass}
                                                href={
                                                    base +
                                                    query({
                                                        id: r.review_id,
                                                        status: props.status,
                                                    })
                                                }
                                            >
                                                Review →
                                            </Link>
                                        ),
                                    },
                                ]}
                            />
                            {(props.page > 1 || props.more) && (
                                <p className="mt-3 flex gap-4 text-sm">
                                    {props.page > 1 && (
                                        <Link
                                            className={linkClass}
                                            href={
                                                base +
                                                query({
                                                    status: props.status,
                                                    page: props.page - 1,
                                                })
                                            }
                                        >
                                            ← Newer
                                        </Link>
                                    )}
                                    {props.more && (
                                        <Link
                                            className={linkClass}
                                            href={
                                                base +
                                                query({
                                                    status: props.status,
                                                    page: props.page + 1,
                                                })
                                            }
                                        >
                                            Older →
                                        </Link>
                                    )}
                                </p>
                            )}
                        </Panel>
                        <Panel title="How to use this page">
                            <ul className="list-disc space-y-1 pl-5 text-sm leading-relaxed">
                                <li>
                                    Answers appear here only when the person
                                    ticked <strong>{translate("Share")}</strong> after marking
                                    an answer Incorrect. You never see who sent
                                    it.
                                </li>
                                <li>
                                    Fix the cause: a missing policy goes into{" "}
                                    <code>resources/chatbot/knowledge</code>;
                                    wrong data or a wrong action is usually a
                                    tool or permission to fix.
                                </li>
                                <li>
                                    Mark it <strong>Test case</strong> to add
                                    the question to the evaluation, so the
                                    mistake is caught if it comes back. Download
                                    the test cases, save the file as{" "}
                                    <code>
                                        tests/fixtures/chatbot-eval-reviewed.json
                                    </code>{" "}
                                    (or run{" "}
                                    <code>
                                        php tools/chatbot-review-cases.php
                                        --write
                                    </code>
                                    ), then run{" "}
                                    <code>php tools/chatbot-eval.php</code>.
                                </li>
                                <li>
                                    Everything here is deleted 90 days after it
                                    was shared. People can delete what they
                                    shared at any time in Settings (profile
                                    menu).
                                </li>
                            </ul>
                            {reasonTotals.length > 0 && (
                                <p className="mt-3 text-sm text-muted-foreground">
                                    By reason:{" "}
                                    {reasonTotals
                                        .map(
                                            ([reason, n]) =>
                                                `${props.reasons[reason] ?? reason} ${n}`,
                                        )
                                        .join(" · ")}
                                </p>
                            )}
                        </Panel>
                    </>
                )}
            </div>
        </>
    );
}

ChatbotReview.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
