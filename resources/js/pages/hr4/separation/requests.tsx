import { Head, Link, useForm } from "@inertiajs/react";
import type { FormEvent, ReactNode } from "react";
import AppLogoIcon from "@/components/app-logo-icon";
import {
    DataTable,
    Details,
    Field,
    FlashMessage,
    linkClass,
    Notice,
    Panel,
    Select,
    StatusBadge,
} from "@/components/erp";
import type { Option } from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";
import { date, dateTime, money } from "@/lib/format";
import type { Amount } from "@/lib/format";

type Separation = {
    separation_id: string;
    type: string;
    reason: string;
    last_day: string;
    status: string;
    created_at: string;
    other_deductions: Amount;
    final_pay_amount: Amount;
    final_pay_paid_at: string | null;
};
type Employee = {
    employee_id: string;
    full_name: string;
    position_title: string | null;
    department_name: string | null;
    hire_date: string | null;
};
type ListRow = {
    separation_id: string;
    name: string;
    department_name: string | null;
    type: string;
    last_day: string;
    status: string;
    cleared: number | string;
};
type Item = {
    area: string;
    status: string;
    remarks: string | null;
    signed_at: string | null;
    username: string | null;
};
type ExitInterview = {
    main_reason: string;
    rating_job: number | string;
    rating_manager: number | string;
    rating_pay: number | string;
    would_return: number | string;
    comments: string | null;
};
type FinalPay = {
    unpaid_days: number | string;
    salary_from: string;
    final_salary: Amount;
    leave_days: Amount;
    leave_pay: Amount;
    thirteenth_month: Amount;
    other_deductions: Amount;
    loan_balance?: Amount;
    loan_deduction?: Amount;
    total: Amount;
};
type Props = {
    separation: Separation | null;
    list: ListRow[];
    areas: string[];
    mainReasons: string[];
    canApprove: boolean;
    canManageTypes: boolean;
    types?: string[];
    employees?: Option[];
    defaults?: { employee_id: string; type: string };
    employee?: Employee;
    coe?: { hired: string; last_day: string; issued: string } | null;
    items?: Item[];
    canSign?: Record<string, boolean>;
    exit?: ExitInterview | null;
    finalPay?: FinalPay | null;
    hr3Issues?: string[];
    openAssets?: { asset_tag: string; name: string }[];
    finalPayVoucher?: { voucher_no: string; status: string } | null;
};

const base = "/hr4/separation/requests";
const detailHref = (id: string, extra = "") =>
    `${base}?id=${encodeURIComponent(id)}${extra}`;

function Certificate({ props }: { props: Props }) {
    const { separation, employee, coe } = props;
    if (!separation || !employee || !coe) {
        return null;
    }
    return (
        <>
            <p className="flex items-center gap-3 print:hidden">
                <Link
                    className={linkClass}
                    href={detailHref(separation.separation_id)}
                >
                    ← Back
                </Link>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => window.print()}
                >
                    Print
                </Button>
            </p>
            <article className="mx-auto max-w-2xl space-y-4 rounded-lg border bg-white p-10 leading-7 text-black">
                <p className="flex flex-col items-center text-center">
                    <AppLogoIcon className="size-14 fill-current" />
                    <strong>ATIERA Hotel &amp; Restaurant</strong>
                </p>
                <h2 className="text-center text-xl font-semibold tracking-[.1em]">
                    CERTIFICATE OF EMPLOYMENT
                </h2>
                <p>
                    This is to certify that{" "}
                    <strong>{employee.full_name}</strong> was employed by ATIERA
                    Hotel &amp; Restaurant as{" "}
                    <strong>{employee.position_title}</strong> in the{" "}
                    {employee.department_name} department from{" "}
                    <strong>{coe.hired}</strong> to{" "}
                    <strong>{coe.last_day}</strong>.
                </p>
                <p>
                    This certification is issued upon the request of the
                    above-named person for whatever legal purpose it may serve.
                </p>
                <p>Issued on {coe.issued}.</p>
                <p className="mt-12">
                    ______________________________
                    <br />
                    Human Resources Department
                </p>
            </article>
        </>
    );
}

function Clearance({ props }: { props: Props }) {
    const {
        separation,
        items = [],
        canSign = {},
        hr3Issues = [],
        openAssets = [],
    } = props;
    const form = useForm({
        id: separation?.separation_id ?? "",
        action: "sign",
        area: "",
        remarks: "",
    });
    if (!separation || items.length === 0) {
        return null;
    }
    function sign(area: string) {
        return (event: FormEvent<HTMLFormElement>) => {
            event.preventDefault();
            const remarks = String(
                new FormData(event.currentTarget).get("remarks") ?? "",
            );
            form.transform((data) => ({ ...data, area, remarks }));
            form.post(base, { preserveScroll: true });
        };
    }
    return (
        <Panel title="Clearance">
            <DataTable
                label="Clearance"
                rows={items}
                rowKey={(item) => item.area}
                empty="No clearance items."
                columns={[
                    {
                        label: "Area",
                        cell: (item) => (
                            <>
                                <strong>{item.area}</strong>
                                {item.area === "HR3" &&
                                    hr3Issues.length > 0 &&
                                    item.status !== "Cleared" && (
                                        <>
                                            <br />
                                            <small className="text-muted-foreground">
                                                Open in HR3:{" "}
                                                {hr3Issues.join(", ")}
                                            </small>
                                        </>
                                    )}
                                {item.area === "Logistics" &&
                                    openAssets.length > 0 &&
                                    item.status !== "Cleared" && (
                                        <>
                                            <br />
                                            <small className="text-muted-foreground">
                                                Still issued:{" "}
                                                {openAssets
                                                    .map(
                                                        (a) =>
                                                            `${a.asset_tag} ${a.name}`,
                                                    )
                                                    .join(", ")}
                                            </small>
                                        </>
                                    )}
                            </>
                        ),
                    },
                    {
                        label: "Status",
                        cell: (item) => <StatusBadge status={item.status} />,
                    },
                    {
                        label: "Signed",
                        cell: (item) =>
                            item.signed_at ? (
                                <>
                                    {item.username} · {dateTime(item.signed_at)}
                                    {item.remarks && (
                                        <>
                                            <br />
                                            <small className="text-muted-foreground">
                                                {item.remarks}
                                            </small>
                                        </>
                                    )}
                                </>
                            ) : (
                                "—"
                            ),
                    },
                    {
                        label: "",
                        cell: (item) =>
                            item.status !== "Cleared" &&
                            separation.status === "Clearance" &&
                            canSign[item.area] ? (
                                <form
                                    className="flex gap-2"
                                    onSubmit={sign(item.area)}
                                >
                                    <Input
                                        name="remarks"
                                        placeholder="Remarks"
                                        maxLength={500}
                                        aria-label={`${item.area} remarks`}
                                    />
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={form.processing}
                                    >
                                        Clear
                                    </Button>
                                </form>
                            ) : null,
                    },
                ]}
            />
        </Panel>
    );
}

function ExitInterviewForm({ props }: { props: Props }) {
    const { separation, exit, mainReasons } = props;
    const form = useForm({
        id: separation?.separation_id ?? "",
        action: "exit_interview",
        main_reason: exit?.main_reason ?? mainReasons[0] ?? "",
        rating_job: String(exit?.rating_job ?? 3),
        rating_manager: String(exit?.rating_manager ?? 3),
        rating_pay: String(exit?.rating_pay ?? 3),
        would_return: Number(exit?.would_return ?? 0) === 1,
        comments: exit?.comments ?? "",
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        // An unticked box is not sent, as with the legacy form (the server reads whether would_return is present).
        form.transform(({ would_return, ...data }) =>
            would_return ? { ...data, would_return: "1" } : data,
        );
        form.post(base, { preserveScroll: true });
    }
    const rating = (
        key: "rating_job" | "rating_manager" | "rating_pay",
        label: string,
    ) => (
        <Field label={label}>
            <Input
                type="number"
                min={1}
                max={5}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
            />
        </Field>
    );
    return (
        <Panel title="Exit interview">
            <form onSubmit={submit} className="space-y-3">
                <div className="grid gap-3 sm:grid-cols-4">
                    <Field label="Main reason">
                        <Select
                            options={mainReasons}
                            value={form.data.main_reason}
                            onChange={(e) =>
                                form.setData("main_reason", e.target.value)
                            }
                        />
                    </Field>
                    {rating("rating_job", "Job (1–5)")}
                    {rating("rating_manager", "Manager (1–5)")}
                    {rating("rating_pay", "Pay (1–5)")}
                </div>
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={form.data.would_return}
                        onChange={(e) =>
                            form.setData("would_return", e.target.checked)
                        }
                    />
                    Would return / recommend ATIERA
                </label>
                <Field label="Comments">
                    <textarea
                        className="min-h-16 w-full rounded-md border bg-background px-3 py-2 text-sm"
                        rows={2}
                        value={form.data.comments}
                        onChange={(e) =>
                            form.setData("comments", e.target.value)
                        }
                    />
                </Field>
                <Button
                    type="submit"
                    variant="secondary"
                    disabled={form.processing}
                >
                    {exit ? "Update" : "Save"} exit interview
                </Button>
            </form>
        </Panel>
    );
}

function FinalPayPanel({ props }: { props: Props }) {
    const { separation, finalPay, canApprove, finalPayVoucher } = props;
    const form = useForm({
        id: separation?.separation_id ?? "",
        action: "deductions",
        other_deductions: String(separation?.other_deductions ?? "0"),
    });
    if (!separation || !finalPay) {
        return null;
    }
    const completed = separation.status === "Completed";
    const loanBalance = Number(finalPay.loan_balance ?? 0);
    const loanDeduction = Number(finalPay.loan_deduction ?? 0);
    const items: [ReactNode, ReactNode][] = [
        [
            "Unpaid salary",
            <>
                {money(finalPay.final_salary)}{" "}
                <small className="text-muted-foreground">
                    {Number(finalPay.unpaid_days)} day(s) from{" "}
                    {date(finalPay.salary_from)}
                </small>
            </>,
        ],
        [
            "Unused leave",
            <>
                {money(finalPay.leave_pay)}{" "}
                <small className="text-muted-foreground">
                    {String(finalPay.leave_days)} convertible day(s)
                </small>
            </>,
        ],
        ["13th month (pro-rated)", money(finalPay.thirteenth_month)],
        ["Less deductions", `−${money(finalPay.other_deductions)}`],
    ];
    if (loanBalance > 0) {
        items.push([
            "Less loans and cash advances",
            <>
                −{money(loanDeduction)}
                {loanDeduction < loanBalance && (
                    <small className="text-muted-foreground">
                        {" "}
                        {money(loanBalance - loanDeduction)} more is owed than
                        final pay covers
                    </small>
                )}
            </>,
        ]);
    }
    items.push([
        <strong key="t">Total</strong>,
        <strong key="v">{money(finalPay.total)}</strong>,
    ]);
    return (
        <Panel
            title={
                <span>
                    Final pay{" "}
                    <small className="font-normal text-muted-foreground">
                        {completed ? "final" : "estimate"}
                    </small>
                </span>
            }
        >
            <Details items={items} />
            {canApprove && separation.status === "Clearance" && (
                <form
                    className="flex gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(base, { preserveScroll: true });
                    }}
                >
                    <Input
                        type="number"
                        step="0.01"
                        min={0}
                        aria-label="Other deductions"
                        title="Unreturned items and other deductions (loans in HR4 Loans are deducted automatically)"
                        value={form.data.other_deductions}
                        onChange={(e) =>
                            form.setData("other_deductions", e.target.value)
                        }
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={form.processing}
                    >
                        Update deductions
                    </Button>
                </form>
            )}
            {completed && Number(separation.final_pay_amount) > 0 && (
                <p className="text-sm">
                    {separation.final_pay_paid_at ? (
                        <>
                            <StatusBadge status="Paid" /> by FIN on{" "}
                            {dateTime(separation.final_pay_paid_at)}
                        </>
                    ) : (
                        <>
                            <StatusBadge status="Pending" /> waiting for release
                            in FIN → Payments
                            {finalPayVoucher
                                ? ` (${finalPayVoucher.voucher_no})`
                                : ""}
                        </>
                    )}
                </p>
            )}
            <p className="text-xs text-muted-foreground">
                DOLE requires final pay within 30 days of separation. Taxes on
                final pay are not computed here.
            </p>
        </Panel>
    );
}

function Complete({ props }: { props: Props }) {
    const { separation, items = [] } = props;
    const form = useForm({ id: separation?.separation_id ?? "" });
    if (!separation) {
        return null;
    }
    const unsigned = items.some((item) => item.status !== "Cleared");
    function submit(event: FormEvent) {
        event.preventDefault();
        if (
            confirm(
                "Complete this separation? This deactivates the account.\n\nThe employee is set to Terminated, their login and HR3 clock-in are disabled and future shifts are removed.",
            )
        ) {
            form.post(`${base}/complete`, { preserveScroll: true });
        }
    }
    return (
        <Panel title="Complete separation">
            <p className="text-sm text-muted-foreground">
                Sets the employee to Terminated, deactivates their login (blocks
                HR3 sign-in and clock-in), removes shifts after the last day and
                records the final pay.
            </p>
            <form onSubmit={submit}>
                <Button
                    type="submit"
                    variant="destructive"
                    disabled={form.processing || unsigned}
                    title={
                        unsigned
                            ? "Every clearance item must be signed first."
                            : undefined
                    }
                >
                    Complete separation
                </Button>
            </form>
        </Panel>
    );
}

function Detail({ props }: { props: Props }) {
    const { separation, employee, canApprove } = props;
    const decide = useForm({ id: separation?.separation_id ?? "", action: "" });
    if (!separation || !employee) {
        return null;
    }
    const post = (action: string) => (event: FormEvent) => {
        event.preventDefault();
        decide.transform((data) => ({ ...data, action }));
        decide.post(base, { preserveScroll: true });
    };
    return (
        <>
            <p>
                <Link className={linkClass} href={base}>
                    ← All separations
                </Link>
            </p>
            <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_360px]">
                <div className="space-y-4">
                    <Panel
                        title={
                            <span className="flex flex-wrap items-center gap-2">
                                {employee.full_name} · {separation.type}{" "}
                                <StatusBadge status={separation.status} />
                            </span>
                        }
                        actions={
                            separation.status === "Completed" ? (
                                <Button asChild size="sm" variant="outline">
                                    <Link
                                        href={detailHref(
                                            separation.separation_id,
                                            "&coe=1",
                                        )}
                                    >
                                        Certificate of Employment
                                    </Link>
                                </Button>
                            ) : undefined
                        }
                    >
                        <Details
                            items={[
                                [
                                    "Position",
                                    `${employee.position_title ?? ""} · ${employee.department_name ?? ""}`,
                                ],
                                ["Hired", date(employee.hire_date)],
                                ["Last day", date(separation.last_day)],
                                ["Reason", separation.reason],
                                ["Filed", dateTime(separation.created_at)],
                            ]}
                        />
                        {separation.status === "Pending" && canApprove && (
                            <div className="flex flex-wrap gap-2">
                                <form onSubmit={post("approve")}>
                                    <Button
                                        type="submit"
                                        disabled={decide.processing}
                                    >
                                        Approve and start clearance
                                    </Button>
                                </form>
                                <form onSubmit={post("reject")}>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={decide.processing}
                                    >
                                        Reject
                                    </Button>
                                </form>
                            </div>
                        )}
                    </Panel>
                    <Clearance props={props} />
                    {canApprove && separation.status !== "Rejected" && (
                        <ExitInterviewForm props={props} />
                    )}
                </div>
                <aside className="space-y-4">
                    <FinalPayPanel props={props} />
                    {canApprove && separation.status === "Clearance" && (
                        <Complete props={props} />
                    )}
                </aside>
            </div>
        </>
    );
}

function NewSeparation({ props }: { props: Props }) {
    const form = useForm({
        action: "create",
        employee_id: props.defaults?.employee_id ?? "",
        type: props.defaults?.type ?? "",
        last_day: "",
        reason: "",
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(base);
    }
    return (
        <Panel title="Record a separation">
            <form onSubmit={submit} className="space-y-3">
                <Field label="Employee">
                    <Select
                        required
                        blank="Select employee…"
                        options={props.employees ?? []}
                        value={form.data.employee_id}
                        onChange={(e) =>
                            form.setData("employee_id", e.target.value)
                        }
                    />
                </Field>
                <Field
                    label={
                        <>
                            Type
                            {props.canManageTypes && (
                                <>
                                    {" · "}
                                    <Link
                                        className={linkClass}
                                        href="/hr4/separation/types"
                                    >
                                        Manage types
                                    </Link>
                                </>
                            )}
                        </>
                    }
                >
                    <Select
                        required
                        options={props.types ?? []}
                        value={form.data.type}
                        onChange={(e) => form.setData("type", e.target.value)}
                    />
                </Field>
                <Field label="Last working day">
                    <Input
                        type="date"
                        required
                        value={form.data.last_day}
                        onChange={(e) =>
                            form.setData("last_day", e.target.value)
                        }
                    />
                </Field>
                <Field label="Reason">
                    <textarea
                        className="min-h-20 w-full rounded-md border bg-background px-3 py-2 text-sm"
                        rows={3}
                        required
                        value={form.data.reason}
                        onChange={(e) => form.setData("reason", e.target.value)}
                    />
                </Field>
                <Button type="submit" disabled={form.processing}>
                    Save
                </Button>
            </form>
            <p className="text-sm text-muted-foreground">
                Employees file their own resignation in Self-Service.
            </p>
        </Panel>
    );
}

function List({ props }: { props: Props }) {
    const count = props.areas.length;
    return (
        <div
            className={
                props.canApprove
                    ? "grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_340px]"
                    : ""
            }
        >
            <Panel title="Separations">
                <p className="text-sm text-muted-foreground">
                    Resignation → approval → clearance → final pay → account
                    closed
                </p>
                <DataTable
                    label="Separations"
                    rows={props.list}
                    rowKey={(s) => s.separation_id}
                    empty="No separations."
                    columns={[
                        {
                            label: "Employee",
                            cell: (s) => (
                                <>
                                    {s.name}
                                    <br />
                                    <small className="text-muted-foreground">
                                        {s.department_name}
                                    </small>
                                </>
                            ),
                        },
                        { label: "Type", cell: (s) => s.type },
                        { label: "Last day", cell: (s) => date(s.last_day) },
                        {
                            label: "Clearance",
                            cell: (s) =>
                                ["Clearance", "Completed"].includes(s.status)
                                    ? `${Number(s.cleared)}/${count}`
                                    : "—",
                        },
                        {
                            label: "Status",
                            cell: (s) => <StatusBadge status={s.status} />,
                        },
                        {
                            label: "",
                            cell: (s) => (
                                <Link
                                    className={linkClass}
                                    href={detailHref(s.separation_id)}
                                >
                                    Open
                                </Link>
                            ),
                        },
                    ]}
                />
            </Panel>
            {props.canApprove && <NewSeparation props={props} />}
        </div>
    );
}

export default function SeparationRequests(props: Props) {
    const title = props.coe ? "Certificate of Employment" : "Separation";
    return (
        <>
            <Head title={title} />
            <div className="space-y-4 p-4 md:p-6">
                <h1 className="text-2xl font-semibold print:hidden">{title}</h1>
                <div className="print:hidden">
                    <FlashMessage />
                </div>
                {props.coe ? (
                    <Certificate props={props} />
                ) : props.separation ? (
                    <Detail props={props} />
                ) : (
                    <List props={props} />
                )}
            </div>
        </>
    );
}

SeparationRequests.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
