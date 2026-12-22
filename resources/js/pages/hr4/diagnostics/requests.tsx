import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    BadgeCheck,
    CalendarClock,
    Check,
    CheckCheck,
    CircleCheckBig,
    ClipboardCheck,
    FileCheck2,
    FileText,
    History,
    MailCheck,
    MapPin,
    Pencil,
    Plus,
    Receipt,
    Save,
    Send,
    Undo2,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    DataTable,
    Field,
    FlashMessage,
    Notice,
    Panel,
    Select,
    StatusBadge,
    query,
    selectClass,
    EmptyState,
} from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { postForm } from '@/lib/form-post';
import { dateTime, money } from '@/lib/format';

type View = {
    request_id: string;
    ref_no: string;
    status: string;
    latest_note: string | null;
    patient_name: string;
    age: number;
    gender: string;
    position_title: string;
    cost_center: string;
    branch_name: string;
    branch_code: string;
    branch_email: string;
    schedule_date: string;
    weekday: string;
    mobile: string;
    email: string;
    package_name: string | null;
    created_at: string;
    referral_file: string | null;
    referral_sent_to: string | null;
    signatory_name: string | null;
    proposed_date: string | null;
    actual_checkup_date: string | null;
    routing_slip_file: string | null;
    routing_slip_name: string | null;
    soa_ref: string | null;
    soa_date: string | null;
    soa_amount: number | null;
    soa_due_date: string | null;
};
type Event = {
    event_id: string;
    action: string;
    note: string | null;
    actor: string | null;
    created_at: string;
};
type ReceiptInfo = {
    id: string;
    title: string;
    line: string;
    to: string[];
    cc: string[];
    sent: boolean;
};
type Row = {
    request_id: string;
    ref_no: string;
    patient_name: string;
    gender: string;
    position_title: string;
    branch_name: string;
    schedule_date: string;
    cost_center: string;
    status: string;
};
type DetailProps = {
    view: View;
    mine: boolean;
    canApprove: boolean;
    canBill: boolean;
    canRequest: boolean;
    steps: string[];
    step: number;
    events: Event[];
    receipt: ReceiptInfo | null;
    notices: { text: string; url: string }[];
    tier: string | null;
    autoPackage: { package_id: string; name: string } | null;
    packages: { package_id: string; name: string }[];
    branches: { branch_id: string; code: string; name: string }[];
    files: { referral: string | null; routing: string | null };
    today: string;
};
type ListProps = {
    view: null;
    canRequest: boolean;
    search: string;
    status: string;
    statuses: string[];
    statusHelp: string;
    counts: Record<string, number>;
    rows: Row[];
};
type Props = DetailProps | ListProps;

const BASE = '/hr4/diagnostics/requests';
const textareaClass =
    'w-full rounded-md border bg-background px-3 py-2 text-sm';

function Fact({
    label,
    children,
    wide = false,
}: {
    label: string;
    children: ReactNode;
    wide?: boolean;
}) {
    return (
        <div className={wide ? 'sm:col-span-2 lg:col-span-4' : ''}>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-sm font-medium">{children}</dd>
        </div>
    );
}

function Steps({
    steps,
    step,
    status,
}: {
    steps: string[];
    step: number;
    status: string;
}) {
    return (
        <ol className="grid gap-2 sm:grid-cols-5" aria-label={translate("Request progress")}>
            {steps.map((label, index) => {
                const number = index + 1;
                let state =
                    number < step
                        ? 'done'
                        : number === step
                          ? status === 'Returned'
                              ? 'returned'
                              : status === 'Cancelled'
                                ? 'cancelled'
                                : 'current'
                          : '';
                if (number === 5 && status === 'Billed / Closed') {
                    state = 'done';
                }
                const tone = {
                    done: 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
                    current:
                        'border-sky-300 bg-sky-50 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
                    returned:
                        'border-amber-300 bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
                    cancelled:
                        'border-red-300 bg-red-50 text-red-800 dark:bg-red-950 dark:text-red-200',
                    '': 'text-muted-foreground',
                }[state];
                return (
                    <li
                        key={label}
                        className={`flex items-center gap-2 rounded-md border px-3 py-2 text-sm ${tone}`}
                        aria-current={number === step ? 'step' : undefined}
                    >
                        <span className="flex size-6 shrink-0 items-center justify-center rounded-full border text-xs">
                            {state === 'done' ? '✓' : number}
                        </span>
                        <span>
                            {number}. {label}
                        </span>
                    </li>
                );
            })}
        </ol>
    );
}

function ReceiptCard({
    receipt,
    refNo,
}: {
    receipt: ReceiptInfo;
    refNo: string;
}) {
    const [open, setOpen] = useState(true);
    const [copied, setCopied] = useState(false);
    if (!open) {
        return null;
    }
    return (
        <section
            role="status"
            className="hr-card flex flex-wrap items-start gap-4 border-emerald-300 bg-emerald-50 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-100"
        >
            <CircleCheckBig className="size-8 shrink-0" />
            <div className="min-w-0 flex-1 space-y-1 text-sm">
                <strong className="text-base">{receipt.title}</strong>
                <div className="flex items-center gap-2">
                    {translate("Request ID:")} <code>{refNo}</code>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => {
                            void navigator.clipboard?.writeText(refNo);
                            setCopied(true);
                        }}
                    >
                        {copied ? translate("Copied") : translate("Copy")}
                    </Button>
                </div>
                <ul className="list-disc pl-5">
                    <li>{receipt.line}</li>
                    <li>
                        {receipt.sent
                            ? translate("Confirmation email sent to")
                            : translate("Email not sent (see the message above); it was meant for")}
                        : {receipt.to.join(', ') || '—'}
                    </li>
                    {receipt.cc.length > 0 && (
                        <li>{translate("CC:")} {receipt.cc.join(', ')}</li>
                    )}
                </ul>
            </div>
            <Button
                type="button"
                variant="outline"
                onClick={() => setOpen(false)}
            >
                {translate("Close")}</Button>
        </section>
    );
}

function Detail(props: DetailProps) {
    const { view, mine, canApprove, canBill } = props;
    const url = BASE + '?id=' + encodeURIComponent(view.request_id);
    const hidden = (
        <input type="hidden" name="request_id" value={view.request_id} />
    );
    const referralShown = !['For Approval', 'Returned', 'Cancelled'].includes(
        view.status,
    );
    const pending = <span className="text-muted-foreground">{translate("Pending HR")}</span>;

    return (
        <>
            <Head title={translate("Request :value1", { value1: view.ref_no })} />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-3">
                    <h2 className="hr-card-title" style={{ margin: 0 }}>
                        {translate("Request details:")} {view.ref_no}
                    </h2>
                    <StatusBadge status={view.status} />
                </div>
                <Button asChild variant="outline">
                    <Link href={BASE}>
                        <ArrowLeft className="size-4" />  {translate("Back to list")}</Link>
                </Button>
            </div>
            <FlashMessage />
            {props.notices.map((notice) => (
                <Notice key={notice.url + notice.text} tone="warning">
                    {notice.text}{' '}
                    <a
                        className="underline"
                        href={notice.url}
                        target="_blank"
                        rel="noopener"
                    >
                        {translate("referral slip")}</a>
                </Notice>
            ))}
            {props.receipt && (
                <ReceiptCard receipt={props.receipt} refNo={view.ref_no} />
            )}

            <Steps steps={props.steps} step={props.step} status={view.status} />
            {view.latest_note && (
                <Notice tone="warning">
                    <strong>{translate("Latest remarks / audit note:")}</strong>{' '}
                    {view.latest_note}
                </Notice>
            )}

            <Panel title={translate("Request")}>
                <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Fact label={translate("Patient name, age & gender")}>
                        {view.patient_name} ({view.age}  {translate("yrs old /")} {view.gender})
                    </Fact>
                    <Fact label={translate("Position")}>{view.position_title}</Fact>
                    <Fact label={translate("Cost center")}>{view.cost_center}</Fact>
                    <Fact label={translate("Diagnostic center branch")}>
                        {view.branch_name}{' '}
                        <small className="text-muted-foreground">
                            ({view.branch_code})
                        </small>
                    </Fact>
                    <Fact label={translate("Requested schedule date")}>
                        {view.schedule_date}{' '}
                        <small className="text-muted-foreground">
                            {view.weekday}
                        </small>
                    </Fact>
                    <Fact label={translate("Contact details")}>
                        {view.mobile} | {view.email}
                    </Fact>
                    <Fact label={translate("Package")}>
                        {view.package_name ??
                            (props.autoPackage ? (
                                <>
                                    {translate("Assigned on approval:")}{' '}
                                    <strong>{props.autoPackage.name}</strong>{' '}
                                    <small className="text-muted-foreground">
                                        ({props.tier}  {translate("level)")}</small>
                                </>
                            ) : (
                                'Assigned on approval'
                            ))}
                    </Fact>
                    <Fact label={translate("Filed")}>{dateTime(view.created_at)}</Fact>
                    <Fact label={translate("Referral slip & auto-email target")} wide>
                        {referralShown ? (
                            <>
                                {props.files.referral ? (
                                    <a
                                        className="inline-flex items-center gap-1 underline"
                                        href={props.files.referral}
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        <FileText className="size-4" />  {translate("REF-")}{view.ref_no}{translate(".pdf")}</a>
                                ) : (
                                    <>
                                        {translate("REF-")}{view.ref_no}{translate(".pdf")}{' '}
                                        <small className="text-muted-foreground">
                                            {translate("(sample record: no file kept)")}</small>
                                    </>
                                )}
                                {' → '}{translate("Sent to")}{' '}
                                {view.referral_sent_to || view.branch_email}{' '}
                                <small className="text-muted-foreground">
                                    {translate("· signed by")} {view.signatory_name}
                                </small>
                            </>
                        ) : (
                            <>
                                {translate("Pending approval")}{' '}
                                <span className="text-muted-foreground">
                                    {translate("(Target:")} {view.branch_email})
                                </span>
                            </>
                        )}
                    </Fact>
                </dl>
            </Panel>

            {view.status === 'For Approval' && canApprove && (
                <Panel
                    title={
                        <span className="flex items-center gap-2">
                            <BadgeCheck className="size-4" />  {translate("Approver review")}</span>
                    }
                >
                    <form
                        className="space-y-3"
                        onSubmit={(event) => postForm(event, url)}
                    >
                        {hidden}
                        <Field label={translate("Package on the referral slip")}>
                            <select
                                className={selectClass}
                                name="package_id"
                                defaultValue={
                                    props.autoPackage?.package_id ?? ''
                                }
                            >
                                {props.packages.map((p) => (
                                    <option
                                        key={p.package_id}
                                        value={p.package_id}
                                    >
                                        {p.name}
                                        {props.autoPackage?.package_id ===
                                        p.package_id
                                            ? translate(" (automatic for this position)")
                                            : ''}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label={translate("Remarks (required if returning to the requestor)")}>
                            <textarea
                                className={textareaClass}
                                name="remarks"
                                rows={2}
                                maxLength={500}
                                placeholder={translate("Approval notes or reason for return…")}
                            />
                        </Field>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                name="action"
                                value="approve"
                                data-confirm={translate("Approve this request? The referral slip will be generated and emailed to :value1.", { value1: view.branch_name })}
                            >
                                <Check className="size-4" />  {translate("Approve & auto-generate referral slip")}</Button>
                            <Button
                                variant="destructive"
                                name="action"
                                value="return"
                                data-confirm="Return this request to the employee with your remarks?"
                            >
                                <Undo2 className="size-4" />  {translate("Return to requestor")}</Button>
                        </div>
                    </form>
                </Panel>
            )}
            {view.status === 'For Approval' && !canApprove && mine && (
                <Notice tone="info">
                    {translate("Your request is waiting for HR approval. You will get a notification when it is approved or returned.")}</Notice>
            )}

            {view.status === 'Returned' && mine && (
                <Panel
                    title={
                        <span className="flex items-center gap-2">
                            <Undo2 className="size-4" />  {translate("Returned to you")}</span>
                    }
                >
                    <p className="text-sm">
                        {view.proposed_date ? (
                            <>
                                {translate("The clinic proposed a new date:")}{' '}
                                <strong>{view.proposed_date}</strong>{translate(". Open the form to confirm it (or choose another date) and resubmit.")}</>
                        ) : (
                            'HR sent this request back. Read the remarks above, fix the form and resubmit, or cancel the request.'
                        )}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild>
                            <Link
                                href={
                                    '/hr4/diagnostics/new?id=' +
                                    encodeURIComponent(view.request_id)
                                }
                            >
                                <Pencil className="size-4" />  {translate("Edit scheduling form")}</Link>
                        </Button>
                        <form
                            onSubmit={(event) =>
                                postForm(
                                    event,
                                    url,
                                    'Cancel this request? You can file a new one later.',
                                )
                            }
                        >
                            {hidden}
                            <Button
                                variant="destructive"
                                name="action"
                                value="cancel"
                            >
                                {translate("Cancel request")}</Button>
                        </form>
                    </div>
                </Panel>
            )}

            {view.status === 'Approved - Pending Confirmation' &&
                canApprove && (
                    <Panel
                        title={
                            <span className="flex items-center gap-2">
                                <MailCheck className="size-4" />  {translate("Diagnostic center confirmation")}</span>
                        }
                    >
                        <p className="text-sm">
                            {translate("Referral slip has been auto-emailed to")}{' '}
                            <strong>
                                {view.referral_sent_to || view.branch_email}
                            </strong>{' '}
                            {translate("(patient & HR CC'd). Select the diagnostic center's confirmation, reschedule, or branch transfer action:")}</p>
                        <form
                            onSubmit={(event) =>
                                postForm(
                                    event,
                                    url,
                                    `Confirm that ${view.branch_name} accepted the schedule on ${view.schedule_date}?`,
                                )
                            }
                        >
                            {hidden}
                            <Button name="action" value="confirm">
                                <CheckCheck className="size-4" />  {translate("Confirm endorsement")}</Button>
                        </form>
                        <details className="rounded-md border p-3">
                            <summary className="flex cursor-pointer items-center gap-2 text-sm font-medium">
                                <CalendarClock className="size-4" />  {translate("Reschedule date")}</summary>
                            <form
                                className="mt-3 space-y-3"
                                onSubmit={(event) =>
                                    postForm(
                                        event,
                                        url,
                                        'Apply the new schedule date?',
                                    )
                                }
                            >
                                {hidden}
                                <input
                                    type="hidden"
                                    name="action"
                                    value="reschedule"
                                />
                                <div className="grid gap-3 md:grid-cols-2">
                                    <Field label={translate("New proposed / confirmed date *")}>
                                        <Input
                                            type="date"
                                            name="new_date"
                                            required
                                            min={props.today}
                                        />
                                    </Field>
                                    <Field label={translate("Update mode")}>
                                        <Select
                                            name="mode"
                                            options={[
                                                {
                                                    value: 'direct',
                                                    label: translate("Direct update & confirm endorsement"),
                                                },
                                                {
                                                    value: 'return',
                                                    label: translate("Return to patient for confirmation"),
                                                },
                                            ]}
                                        />
                                    </Field>
                                </div>
                                <Field label={translate("Reason / diagnostic center notes *")}>
                                    <Input
                                        name="reason"
                                        required
                                        maxLength={300}
                                        placeholder={translate("e.g. Slot full on the requested date; moved to the next available schedule")}
                                    />
                                </Field>
                                <Button type="submit">
                                    {translate("Apply new schedule date")}</Button>
                            </form>
                        </details>
                        <details className="rounded-md border p-3">
                            <summary className="flex cursor-pointer items-center gap-2 text-sm font-medium">
                                <MapPin className="size-4" />  {translate("Change diagnostic center")}</summary>
                            <form
                                className="mt-3 space-y-3"
                                onSubmit={(event) =>
                                    postForm(
                                        event,
                                        url,
                                        'Move this check-up to the selected clinic and re-send the referral slip?',
                                    )
                                }
                            >
                                {hidden}
                                <input
                                    type="hidden"
                                    name="action"
                                    value="change_branch"
                                />
                                <div className="grid gap-3 md:grid-cols-2">
                                    <Field label={translate("New diagnostic center branch *")}>
                                        <select
                                            className={selectClass}
                                            name="branch_id"
                                            required
                                            defaultValue=""
                                        >
                                            <option value="">
                                                {translate("Select a clinic…")}</option>
                                            {props.branches.map((b) => (
                                                <option
                                                    key={b.branch_id}
                                                    value={b.branch_id}
                                                >
                                                    {b.name} ({b.code})
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Field label={translate("Optional new schedule date")}>
                                        <Input
                                            type="date"
                                            name="new_date"
                                            min={props.today}
                                        />
                                        <small className="font-normal text-muted-foreground">
                                            {translate("Leave blank to keep")}{' '}
                                            {view.schedule_date}.
                                        </small>
                                    </Field>
                                </div>
                                <Field label={translate("Reason *")}>
                                    <Input
                                        name="reason"
                                        required
                                        maxLength={300}
                                        placeholder={translate("e.g. Branch closed for renovation; employee relocated")}
                                    />
                                </Field>
                                <Button type="submit">
                                    {translate("Update branch & re-send referral slip")}</Button>
                            </form>
                        </details>
                    </Panel>
                )}
            {view.status === 'Approved - Pending Confirmation' &&
                !canApprove &&
                mine && (
                    <Notice tone="info">
                        {translate("HR approved your request and sent the referral slip to")}{' '}
                        {view.branch_name}{translate(". You will be notified once the clinic confirms your schedule.")}</Notice>
                )}

            {view.status === 'Confirmed / Endorsed' && mine && (
                <Panel
                    title={
                        <span className="flex items-center gap-2">
                            <ClipboardCheck className="size-4" />  {translate("Post check-up completion")}</span>
                    }
                >
                    <p className="text-sm text-muted-foreground">
                        {translate("After attending your scheduled check-up, enter the actual check-up date and upload the signed routing slip (PDF, JPG, PNG or Word, up to 10 MB).")}</p>
                    <form
                        encType="multipart/form-data"
                        className="space-y-3"
                        onSubmit={(event) =>
                            postForm(
                                event,
                                url,
                                'Submit the routing slip and mark your check-up as completed?',
                            )
                        }
                    >
                        {hidden}
                        <input type="hidden" name="action" value="complete" />
                        <div className="grid gap-3 md:grid-cols-2">
                            <Field label={translate("Actual check-up date *")}>
                                <Input
                                    type="date"
                                    name="actual_date"
                                    required
                                    max={props.today}
                                    defaultValue={
                                        view.schedule_date <= props.today
                                            ? view.schedule_date
                                            : ''
                                    }
                                />
                            </Field>
                            <Field label={translate("Upload routing slip *")}>
                                <Input
                                    type="file"
                                    name="routing_slip"
                                    required
                                    accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                                />
                            </Field>
                        </div>
                        <Button type="submit">
                            <Send className="size-4" />  {translate("Submit routing slip & complete")}</Button>
                    </form>
                </Panel>
            )}
            {view.status === 'Confirmed / Endorsed' && !mine && (
                <Notice tone="info">
                    {translate("Endorsed. Waiting for")} {view.patient_name}  {translate("to attend the check-up and upload the routing slip.")}</Notice>
            )}

            {view.status === 'Completed' && canBill && (
                <Panel
                    title={
                        <span className="flex items-center gap-2">
                            <Receipt className="size-4" />  {translate("HR billing & SOA encoding (for reporting)")}</span>
                    }
                >
                    <p className="text-sm text-muted-foreground">
                        {translate("The patient's check-up is marked as")}{' '}
                        <strong>{translate("Completed")}</strong>{translate(". Encode the diagnostic center's billing details below.")}</p>
                    <form
                        className="space-y-3"
                        onSubmit={(event) =>
                            postForm(
                                event,
                                url,
                                'Save the SOA details and close this request?',
                            )
                        }
                    >
                        {hidden}
                        <input type="hidden" name="action" value="bill" />
                        <div className="grid gap-3 md:grid-cols-2">
                            <Field label={translate("SOA number *")}>
                                <Input
                                    name="soa_ref"
                                    required
                                    maxLength={40}
                                    placeholder={translate("e.g. SOA-2026-1104")}
                                />
                            </Field>
                            <Field label={translate("SOA date *")}>
                                <Input
                                    type="date"
                                    name="soa_date"
                                    required
                                    min={view.actual_checkup_date ?? undefined}
                                />
                            </Field>
                            <Field label={translate("Billing amount (PHP) *")}>
                                <Input
                                    type="number"
                                    name="soa_amount"
                                    required
                                    min="0.01"
                                    max="999999"
                                    step="0.01"
                                    placeholder="0.00"
                                />
                            </Field>
                            <Field label={translate("Payment due date *")}>
                                <Input
                                    type="date"
                                    name="soa_due_date"
                                    required
                                    min={view.actual_checkup_date ?? undefined}
                                />
                            </Field>
                        </div>
                        <Button type="submit">
                            <Save className="size-4" />  {translate("Save SOA details & close request")}</Button>
                    </form>
                </Panel>
            )}

            {view.actual_checkup_date && (
                <Panel
                    title={
                        <span className="flex items-center gap-2">
                            <FileCheck2 className="size-4" />  {translate("Check-up & billing record")}</span>
                    }
                >
                    <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        <Fact label={translate("Actual check-up date")}>
                            {view.actual_checkup_date}
                        </Fact>
                        <Fact label={translate("Routing slip")}>
                            {props.files.routing ? (
                                <a
                                    className="underline"
                                    href={props.files.routing}
                                    target="_blank"
                                    rel="noopener"
                                >
                                    {view.routing_slip_name || translate("Routing slip")}
                                </a>
                            ) : (
                                <span className="text-muted-foreground">
                                    {translate("Sample record: no file kept")}</span>
                            )}
                        </Fact>
                        <Fact label={translate("SOA # / date")}>
                            {view.soa_ref
                                ? `${view.soa_ref} · ${view.soa_date}`
                                : pending}
                        </Fact>
                        <Fact label={translate("Amount")}>
                            {view.soa_amount !== null
                                ? money(view.soa_amount)
                                : pending}
                        </Fact>
                        <Fact label={translate("Payment due date")}>
                            {view.soa_due_date ?? pending}
                        </Fact>
                    </dl>
                </Panel>
            )}

            <Panel
                title={
                    <span className="flex items-center gap-2">
                        <History className="size-4" />  {translate("History")}</span>
                }
            >
                {props.events.length === 0 && (
                    <EmptyState>{translate("No history yet.")}</EmptyState>
                )}
                <ol className="space-y-3 border-l pl-4">
                    {props.events.map((event) => (
                        <li key={event.event_id} className="text-sm">
                            <strong>{event.action}</strong>
                            {event.actor ? ` · ${event.actor}` : ''}
                            {event.note && (
                                <>
                                    <br />
                                    {event.note}
                                </>
                            )}
                            <time className="block text-xs text-muted-foreground">
                                {dateTime(event.created_at)}
                            </time>
                        </li>
                    ))}
                </ol>
            </Panel>
        </>
    );
}

function List(props: ListProps) {
    const total = Object.values(props.counts).reduce((sum, n) => sum + n, 0);
    const filtered = props.search !== '' || props.status !== '';
    return (
        <>
            <Head title={translate("Diagnostic scheduling")} />
            <PageTitle title={translate("Digital Diagnostic Scheduling")} fallback />
            <FlashMessage />
            <Panel title={translate("Schedule requests")}>
                <form
                    method="get"
                    className="flex flex-wrap items-end gap-3"
                    role="search"
                >
                    <Field label={translate("Search")}>
                        <Input
                            type="search"
                            name="q"
                            defaultValue={props.search}
                            placeholder={translate("Ref #, name, position, branch or status…")}
                        />
                    </Field>
                    <Field label={translate("Status")}>
                        <select
                            className={selectClass}
                            name="status"
                            defaultValue={props.status}
                            onChange={(event) =>
                                event.currentTarget.form?.requestSubmit()
                            }
                        >
                            <option value="">{translate("All statuses (")}{total})</option>
                            {props.statuses.map((option) => (
                                <option key={option} value={option}>
                                    {option} ({props.counts[option] ?? 0})
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Button type="submit" variant="outline">
                        {translate("Search")}</Button>
                    {props.canRequest && (
                        <Button asChild>
                            <Link href="/hr4/diagnostics/new">
                                <Plus className="size-4" />  {translate("Create schedule request")}</Link>
                        </Button>
                    )}
                </form>
                {props.statusHelp !== '' && (
                    <p className="text-sm text-muted-foreground">
                        {props.statusHelp}
                    </p>
                )}
                <DataTable<Row>
                    label={translate("Schedule requests")}
                    rows={props.rows}
                    rowKey={(row) => row.request_id}
                    empty={
                        filtered
                            ? translate("No requests match your search.")
                            : props.canRequest
                              ? translate("No schedule requests yet. Use \"Create schedule request\" to book your check-up.")
                              : translate("No schedule requests yet.")
                    }
                    columns={[
                        {
                            label: translate("Ref #"),
                            cell: (row) => (
                                <Link
                                    className="underline"
                                    href={BASE + query({ id: row.request_id })}
                                >
                                    {row.ref_no}
                                </Link>
                            ),
                        },
                        {
                            label: translate("Patient name"),
                            cell: (row) => (
                                <>
                                    {row.patient_name}
                                    <br />
                                    <small className="text-muted-foreground">
                                        {row.gender}
                                    </small>
                                </>
                            ),
                        },
                        {
                            label: translate("Position"),
                            cell: (row) => row.position_title,
                        },
                        {
                            label: translate("Diagnostic center branch"),
                            cell: (row) => row.branch_name,
                        },
                        {
                            label: translate("Schedule date"),
                            cell: (row) => row.schedule_date,
                        },
                        {
                            label: translate("Cost center"),
                            cell: (row) => row.cost_center,
                        },
                        {
                            label: translate("Status"),
                            cell: (row) => <StatusBadge status={row.status} />,
                        },
                        {
                            label: translate("Actions"),
                            cell: (row) => (
                                <Button asChild size="sm" variant="outline">
                                    <Link
                                        href={
                                            BASE + query({ id: row.request_id })
                                        }
                                    >
                                        {translate("View")}</Link>
                                </Button>
                            ),
                        },
                    ]}
                />
            </Panel>
        </>
    );
}

export default function DiagnosticRequests(props: Props) {
    return (
        <div className="space-y-4">
            {props.view ? <Detail {...props} /> : <List {...props} />}
        </div>
    );
}

DiagnosticRequests.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
