import { FlashMessage, FormModal, DataTable } from "@/components/erp";
import { PageTitle } from "@/components/shell/page-title";
import { Head, Link, useForm, router } from "@inertiajs/react";
import type { ReactNode } from "react";
import AppLayout from "@/layouts/app-layout";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";

type HolidayType = {
    holiday_type_id: string;
    type_name: string;
    description: string | null;
    color_code: string;
    is_paid: number;
    pay_rule: string;
    used: number;
};
type Holiday = {
    holiday_id: string;
    holiday_type_id: string;
    holiday_name: string;
    holiday_date: string;
    description: string | null;
    is_recurring_yearly: number;
    status: string;
    type_name: string;
    color_code: string;
    type_is_paid: number;
    pay_rule: string;
};
type Props = {
    year: number;
    thisYear: number;
    month: number;
    tab: "holidays" | "types";
    types: HolidayType[];
    holidays: Holiday[];
    stats: { total: number; this_month: number; upcoming: number };
    next: { holiday_name: string; holiday_date: string; days: number } | null;
    canEdit: boolean;
    editing: Partial<Holiday & HolidayType> | null;
    payRules: Record<string, string>;
};
const base = "/hr3/shift/holiday";
const control = "w-full rounded-md border bg-background px-3 py-2 text-sm";
const date = (value: string) =>
    new Date(`${value}T00:00:00`).toLocaleDateString("en-PH", {
        year: "numeric",
        month: "short",
        day: "numeric",
    });

function Swatch({ color }: { color: string }) {
    return (
        <span
            aria-hidden="true"
            className="mr-2 inline-block size-2.5 rounded-full"
            style={{
                backgroundColor: /^#[0-9a-fA-F]{6}$/.test(color)
                    ? color
                    : "#94a3b8",
            }}
        />
    );
}

function Action({
    data,
    label,
    confirm,
    destructive = false,
}: {
    data: Record<string, string>;
    label: string;
    confirm: string;
    destructive?: boolean;
}) {
    const form = useForm(data);
    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                if (window.confirm(confirm))
                    form.post(base, { preserveScroll: true });
            }}
        >
            <Button
                size="sm"
                variant={destructive ? "destructive" : "outline"}
                disabled={form.processing}
            >
                {label}
            </Button>
        </form>
    );
}

function HolidayForm({
    holiday,
    types,
    year,
}: {
    holiday: Partial<Holiday>;
    types: HolidayType[];
    year: number;
}) {
    const form = useForm({
        action: "save_holiday",
        holiday_id: holiday.holiday_id ?? "",
        holiday_name: holiday.holiday_name ?? "",
        holiday_date: holiday.holiday_date ?? "",
        holiday_type_id: holiday.holiday_type_id ?? "",
        status: holiday.status ?? "Active",
        description: holiday.description ?? "",
        is_recurring_yearly: Number(holiday.is_recurring_yearly) ? "1" : "",
    });
    return (
        <Card>
            <CardHeader>
                <CardTitle>
                    {holiday.holiday_id ? "Edit holiday" : "Add holiday"}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(base);
                    }}
                >
                    <label className="block space-y-1 text-sm">
                        <span>Holiday name</span>
                        <Input
                            required
                            maxLength={200}
                            value={form.data.holiday_name}
                            onChange={(e) =>
                                form.setData("holiday_name", e.target.value)
                            }
                        />
                    </label>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <label className="space-y-1 text-sm">
                            <span>Date</span>
                            <Input
                                type="date"
                                required
                                value={form.data.holiday_date}
                                onChange={(e) =>
                                    form.setData("holiday_date", e.target.value)
                                }
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            <span>
                                Type ·{" "}
                                <Link
                                    className="underline"
                                    href={`${base}?tab=types`}
                                >
                                    Manage types
                                </Link>
                            </span>
                            <select
                                className={control}
                                required
                                value={form.data.holiday_type_id}
                                onChange={(e) =>
                                    form.setData(
                                        "holiday_type_id",
                                        e.target.value,
                                    )
                                }
                            >
                                <option value="">Select type…</option>
                                {types.map((type) => (
                                    <option
                                        key={type.holiday_type_id}
                                        value={type.holiday_type_id}
                                    >
                                        {type.type_name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>
                    <label className="block space-y-1 text-sm">
                        <span>Status</span>
                        <select
                            className={control}
                            value={form.data.status}
                            onChange={(e) =>
                                form.setData("status", e.target.value)
                            }
                        >
                            <option>Active</option>
                            <option>Inactive</option>
                        </select>
                    </label>
                    <label className="block space-y-1 text-sm">
                        <span>Description</span>
                        <textarea
                            className={control}
                            rows={2}
                            maxLength={1000}
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData("description", e.target.value)
                            }
                        />
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.is_recurring_yearly === "1"}
                            onChange={(e) =>
                                form.setData(
                                    "is_recurring_yearly",
                                    e.target.checked ? "1" : "",
                                )
                            }
                        />
                        Same date every year (copied with Copy recurring)
                    </label>
                    {Object.entries(form.errors).map(([key, message]) => (
                        <p
                            key={key}
                            role="alert"
                            className="text-sm text-destructive"
                        >
                            {message}
                        </p>
                    ))}
                    <div className="flex items-center gap-4">
                        <Button disabled={form.processing}>Save holiday</Button>
                        <Link
                            className="text-sm underline"
                            href={`${base}?year=${year}`}
                        >
                            Cancel
                        </Link>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}

function TypeForm({
    type,
    payRules,
}: {
    type: Partial<HolidayType>;
    payRules: Record<string, string>;
}) {
    const form = useForm({
        action: "save_type",
        type_id: type.holiday_type_id ?? "",
        type_name: type.type_name ?? "",
        description: type.description ?? "",
        color_code: type.color_code ?? "#3b82f6",
        is_paid: Number(type.is_paid ?? 1) ? "1" : "",
        pay_rule: type.pay_rule ?? "none",
    });
    return (
        <Card>
            <CardHeader>
                <CardTitle>
                    {type.holiday_type_id
                        ? "Edit holiday type"
                        : "Add holiday type"}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(base);
                    }}
                >
                    <label className="block space-y-1 text-sm">
                        <span>Type name</span>
                        <Input
                            required
                            maxLength={100}
                            value={form.data.type_name}
                            onChange={(e) =>
                                form.setData("type_name", e.target.value)
                            }
                        />
                    </label>
                    <label className="block space-y-1 text-sm">
                        <span>Pay rule (how payroll pays work on the day)</span>
                        <select
                            className={control}
                            value={form.data.pay_rule}
                            onChange={(e) =>
                                form.setData("pay_rule", e.target.value)
                            }
                        >
                            {Object.entries(payRules).map(([key, label]) => (
                                <option key={key} value={key}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="block space-y-1 text-sm">
                        <span>Color</span>
                        <Input
                            type="color"
                            value={form.data.color_code}
                            onChange={(e) =>
                                form.setData("color_code", e.target.value)
                            }
                        />
                    </label>
                    <label className="block space-y-1 text-sm">
                        <span>Description</span>
                        <textarea
                            className={control}
                            rows={2}
                            maxLength={1000}
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData("description", e.target.value)
                            }
                        />
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.is_paid === "1"}
                            onChange={(e) =>
                                form.setData(
                                    "is_paid",
                                    e.target.checked ? "1" : "",
                                )
                            }
                        />
                        Paid holiday
                    </label>
                    {Object.entries(form.errors).map(([key, message]) => (
                        <p
                            key={key}
                            role="alert"
                            className="text-sm text-destructive"
                        >
                            {message}
                        </p>
                    ))}
                    <div className="flex items-center gap-4">
                        <Button disabled={form.processing}>
                            Save holiday type
                        </Button>
                        <Link
                            className="text-sm underline"
                            href={`${base}?tab=types`}
                        >
                            Cancel
                        </Link>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}

function HolidayFilters({
    year,
    month,
    thisYear,
}: {
    year: number;
    month: number;
    thisYear: number;
}) {
    const filters = useForm({
        tab: "holidays",
        year: String(year),
        month: String(month >= 1 && month <= 12 ? month : ""),
    });
    const years = [
        ...new Set([
            year,
            ...Array.from({ length: 5 }, (_, i) => thisYear + 1 - i),
        ]),
    ].sort((a, b) => b - a);
    return (
        <form
            className="flex flex-wrap items-end gap-3"
            onSubmit={(e) => {
                e.preventDefault();
                filters.get(base);
            }}
        >
            <label className="space-y-1 text-sm">
                <span>Year</span>
                <select
                    className={control}
                    value={filters.data.year}
                    onChange={(e) => filters.setData("year", e.target.value)}
                >
                    {years.map((y) => (
                        <option key={y}>{y}</option>
                    ))}
                </select>
            </label>
            <label className="space-y-1 text-sm">
                <span>Month</span>
                <select
                    className={control}
                    value={filters.data.month}
                    onChange={(e) => filters.setData("month", e.target.value)}
                >
                    <option value="">All months</option>
                    {Array.from({ length: 12 }, (_, i) => (
                        <option key={i} value={i + 1}>
                            {new Date(2000, i, 1).toLocaleString("en-PH", {
                                month: "long",
                            })}
                        </option>
                    ))}
                </select>
            </label>
            <Button variant="outline" disabled={filters.processing}>
                View
            </Button>
        </form>
    );
}

export default function Holidays(props: Props) {
    const {
        year,
        month,
        tab,
        types,
        holidays,
        stats,
        next,
        canEdit,
        editing,
        payRules,
    } = props;
    return (
        <>
            <Head title="Holidays" />
            <div className="space-y-6">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <PageTitle title="Holidays" fallback />
                        <p className="text-sm text-muted-foreground">
                            Holiday dates and the types used by payroll.
                        </p>
                    </div>
                    {canEdit && (
                        <Button asChild>
                            <Link
                                href={`${base}?tab=${tab}&year=${year}&edit=new`}
                            >
                                {tab === "types"
                                    ? "Add holiday type"
                                    : "Add holiday"}
                            </Link>
                        </Button>
                    )}
                </header>
                <FlashMessage />
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {[
                        ["Holidays this year", stats.total],
                        ["This month", stats.this_month],
                        ["Upcoming", stats.upcoming],
                        ["Next holiday", next ? date(next.holiday_date) : "—"],
                    ].map(([label, value]) => (
                        <Card key={label}>
                            <CardHeader>
                                <CardTitle>{label}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <p className="text-xl font-semibold">{value}</p>
                                {label === "Next holiday" && next && (
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {next.holiday_name} · in {next.days}{" "}
                                        day(s)
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    ))}
                </div>
                <nav
                    aria-label="Holiday sections"
                    className="flex gap-4 text-sm"
                >
                    <Link
                        aria-current={tab === "holidays" ? "page" : undefined}
                        className="underline"
                        href={`${base}?year=${year}`}
                    >
                        Holidays ({holidays.length})
                    </Link>
                    <Link
                        aria-current={tab === "types" ? "page" : undefined}
                        className="underline"
                        href={`${base}?tab=types&year=${year}`}
                    >
                        Holiday types ({types.length})
                    </Link>
                </nav>
                {canEdit &&
                    editing !== null &&
                    (tab === "types" ? (
                        <FormModal
                            onClose={() =>
                                router.visit(
                                    `${base}?tab=${tab}&year=${year}`,
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <TypeForm
                                key={editing.holiday_type_id ?? "new-type"}
                                type={editing}
                                payRules={payRules}
                            />
                        </FormModal>
                    ) : (
                        <FormModal
                            onClose={() =>
                                router.visit(
                                    `${base}?tab=${tab}&year=${year}`,
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <HolidayForm
                                key={editing.holiday_id ?? "new-holiday"}
                                holiday={editing}
                                types={types}
                                year={year}
                            />
                        </FormModal>
                    ))}
                <Card>
                    <CardHeader>
                        <CardTitle>
                            {tab === "types"
                                ? "Holiday types"
                                : `Holidays of ${year}`}
                        </CardTitle>
                        {!canEdit && (
                            <p className="text-sm text-muted-foreground">
                                Only HR changes holidays.
                            </p>
                        )}
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {tab === "holidays" ? (
                            <>
                                <div className="flex flex-wrap items-end justify-between gap-4">
                                    <HolidayFilters
                                        key={`${year}-${month}`}
                                        year={year}
                                        month={month}
                                        thisYear={props.thisYear}
                                    />
                                    {canEdit && (
                                        <Action
                                            key={year}
                                            data={{
                                                action: "copy_recurring",
                                                year: String(year),
                                            }}
                                            label={`Copy recurring to ${year + 1}`}
                                            confirm={`Copy fixed-date recurring holidays of ${year} to ${year + 1}? Holidays already present are skipped.`}
                                        />
                                    )}
                                </div>
                                <div className="ui-table-scroll overflow-x-auto">
                                    <DataTable
                                        label="Records"
                                        rows={holidays}
                                        rowKey={(h) => String(h.holiday_id)}
                                        empty="Nothing to show."
                                        columns={[
                                            {
                                                label: "Holiday",
                                                cell: (h) => (
                                                    <>
                                                        {canEdit ? (
                                                            <Link
                                                                className="font-medium underline"
                                                                href={`${base}?year=${year}&edit=${h.holiday_id}`}
                                                            >
                                                                {h.holiday_name}
                                                            </Link>
                                                        ) : (
                                                            <strong>
                                                                {h.holiday_name}
                                                            </strong>
                                                        )}
                                                        {h.description && (
                                                            <p className="text-xs text-muted-foreground">
                                                                {h.description}
                                                            </p>
                                                        )}
                                                    </>
                                                ),
                                            },
                                            {
                                                label: "Date",
                                                cell: (h) => (
                                                    <>
                                                        {date(h.holiday_date)}
                                                        <p className="text-xs text-muted-foreground">
                                                            {new Date(
                                                                `${h.holiday_date}T00:00:00`,
                                                            ).toLocaleDateString(
                                                                "en-PH",
                                                                {
                                                                    weekday:
                                                                        "long",
                                                                },
                                                            )}
                                                        </p>
                                                    </>
                                                ),
                                            },
                                            {
                                                label: "Type",
                                                cell: (h) => (
                                                    <>
                                                        <Swatch
                                                            color={h.color_code}
                                                        />
                                                        {h.type_name}
                                                    </>
                                                ),
                                            },
                                            {
                                                label: "Pay",
                                                cell: (h) => (
                                                    <>
                                                        {payRules[h.pay_rule] ??
                                                            h.pay_rule}
                                                        {Number(h.type_is_paid)
                                                            ? ""
                                                            : " · unpaid"}
                                                    </>
                                                ),
                                            },
                                            {
                                                label: "Recurring",
                                                cell: (h) =>
                                                    Number(
                                                        h.is_recurring_yearly,
                                                    )
                                                        ? "Every year"
                                                        : "This year",
                                            },
                                            {
                                                label: "Status",
                                                cell: (h) => h.status,
                                            },
                                            ...(canEdit
                                                ? [
                                                      {
                                                          label: "Actions",
                                                          cell: (
                                                              h: NonNullable<
                                                                  typeof holidays
                                                              >[number],
                                                          ) => (
                                                              <>
                                                                  <Action
                                                                      destructive
                                                                      data={{
                                                                          action: "delete_holiday",
                                                                          holiday_id:
                                                                              h.holiday_id,
                                                                      }}
                                                                      label="Delete"
                                                                      confirm={`Delete ${h.holiday_name} on ${date(h.holiday_date)}? Payroll no longer pays it as a holiday.`}
                                                                  />
                                                              </>
                                                          ),
                                                      },
                                                  ]
                                                : []),
                                        ]}
                                    />
                                    {holidays.length === 0 && (
                                        <p className="py-5 text-sm text-muted-foreground">
                                            No holidays in {year}
                                            {month >= 1 && month <= 12
                                                ? " for this month"
                                                : ""}
                                            .
                                        </p>
                                    )}
                                </div>
                            </>
                        ) : (
                            <div className="ui-table-scroll overflow-x-auto">
                                <DataTable
                                    label="Records"
                                    rows={types}
                                    rowKey={(t) => String(t.holiday_type_id)}
                                    empty="Nothing to show."
                                    columns={[
                                        {
                                            label: "Type",
                                            cell: (t) => (
                                                <>
                                                    <Swatch
                                                        color={t.color_code}
                                                    />
                                                    {canEdit ? (
                                                        <Link
                                                            className="font-medium underline"
                                                            href={`${base}?tab=types&edit=${t.holiday_type_id}`}
                                                        >
                                                            {t.type_name}
                                                        </Link>
                                                    ) : (
                                                        <strong>
                                                            {t.type_name}
                                                        </strong>
                                                    )}
                                                    {t.description && (
                                                        <p className="text-xs text-muted-foreground">
                                                            {t.description}
                                                        </p>
                                                    )}
                                                </>
                                            ),
                                        },
                                        {
                                            label: "Pay rule",
                                            cell: (t) =>
                                                payRules[t.pay_rule] ??
                                                t.pay_rule,
                                        },
                                        {
                                            label: "Paid",
                                            cell: (t) =>
                                                Number(t.is_paid)
                                                    ? "Paid"
                                                    : "Unpaid",
                                        },
                                        {
                                            label: "Holidays",
                                            cell: (t) => t.used,
                                        },
                                        ...(canEdit
                                            ? [
                                                  {
                                                      label: "Actions",
                                                      cell: (
                                                          t: NonNullable<
                                                              typeof types
                                                          >[number],
                                                      ) =>
                                                          Number(t.used) ===
                                                              0 && (
                                                              <Action
                                                                  destructive
                                                                  data={{
                                                                      action: "delete_type",
                                                                      type_id:
                                                                          t.holiday_type_id,
                                                                  }}
                                                                  label="Delete"
                                                                  confirm={`Delete ${t.type_name}?`}
                                                              />
                                                          ),
                                                  },
                                              ]
                                            : []),
                                    ]}
                                />
                                {types.length === 0 && (
                                    <p className="py-5 text-sm text-muted-foreground">
                                        No holiday types yet.
                                    </p>
                                )}
                            </div>
                        )}
                    </CardContent>
                </Card>
                {canEdit && (
                    <Card>
                        <CardHeader>
                            <CardTitle>How holidays work</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ol className="hr-timeline">
                                <li>
                                    A holiday&apos;s type sets how payroll pays
                                    work on that day.
                                </li>
                                <li>
                                    Recurring holidays keep their date; copy
                                    them to next year in one step.
                                </li>
                                <li>
                                    Holidays that move each year are added from
                                    the proclamation.
                                </li>
                            </ol>
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

Holidays.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
