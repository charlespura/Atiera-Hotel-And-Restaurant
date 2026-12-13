import { FlashMessage, FormModal, DataTable } from "@/components/erp";
import { PageTitle } from "@/components/shell/page-title";
import { Head, Link, useForm, router } from "@inertiajs/react";
import type { ReactNode } from "react";
import AppLayout from "@/layouts/app-layout";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";

type Shift = {
    shift_id: string;
    shift_code: string;
    name: string;
    start_time: string;
    end_time: string;
    break_minutes: number;
    is_overnight: number;
    is_active: number;
    used: number;
};
type Props = {
    shifts: Shift[];
    canEdit: boolean;
    editing: Partial<Shift> | null;
};
const base = "/hr3/shift/add-shift";

function ShiftForm({ shift }: { shift: Partial<Shift> }) {
    const form = useForm({
        action: "save",
        shift_id: shift.shift_id ?? "",
        shift_code: shift.shift_code ?? "",
        name: shift.name ?? "",
        start_time: (shift.start_time ?? "").slice(0, 5),
        end_time: (shift.end_time ?? "").slice(0, 5),
        break_minutes: String(shift.break_minutes ?? 0),
        is_overnight: Number(shift.is_overnight ?? 0) ? "1" : "",
    });
    return (
        <Card>
            <CardHeader>
                <CardTitle>
                    {shift.shift_id
                        ? `Edit shift: ${shift.shift_code}`
                        : "Add shift"}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(base, { preserveScroll: true });
                    }}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <label className="space-y-1 text-sm">
                            <span>Shift code</span>
                            <Input
                                required
                                maxLength={32}
                                value={form.data.shift_code}
                                onChange={(e) =>
                                    form.setData("shift_code", e.target.value)
                                }
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            <span>Shift name</span>
                            <Input
                                required
                                maxLength={64}
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData("name", e.target.value)
                                }
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            <span>Start time</span>
                            <Input
                                type="time"
                                required
                                value={form.data.start_time}
                                onChange={(e) =>
                                    form.setData("start_time", e.target.value)
                                }
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            <span>End time</span>
                            <Input
                                type="time"
                                required
                                value={form.data.end_time}
                                onChange={(e) =>
                                    form.setData("end_time", e.target.value)
                                }
                            />
                        </label>
                    </div>
                    <label className="block space-y-1 text-sm">
                        <span>Break (minutes)</span>
                        <Input
                            type="number"
                            min="0"
                            step="1"
                            required
                            value={form.data.break_minutes}
                            onChange={(e) =>
                                form.setData("break_minutes", e.target.value)
                            }
                        />
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.is_overnight === "1"}
                            onChange={(e) =>
                                form.setData(
                                    "is_overnight",
                                    e.target.checked ? "1" : "",
                                )
                            }
                        />
                        Overnight shift (ends the next day)
                    </label>
                    {Number(shift.used ?? 0) > 0 && (
                        <p className="text-sm text-muted-foreground">
                            If this shift was already worked, only its code and
                            name can change.
                        </p>
                    )}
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
                        <Button disabled={form.processing}>Save shift</Button>
                        <Link className="text-sm underline" href={base}>
                            Cancel
                        </Link>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}

function ShiftAction({
    shift,
    action,
}: {
    shift: Shift;
    action: "delete" | "toggle_active";
}) {
    const form = useForm({ action, shift_id: shift.shift_id });
    const label =
        action === "delete"
            ? "Delete"
            : Number(shift.is_active)
              ? "Switch off"
              : "Switch on";
    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                if (window.confirm(`${label} shift ${shift.shift_code}?`))
                    form.post(base, { preserveScroll: true });
            }}
        >
            <Button
                size="sm"
                variant={action === "delete" ? "destructive" : "outline"}
                disabled={form.processing}
            >
                {label}
            </Button>
        </form>
    );
}

function time(value: string): string {
    const [hour, minute] = value.split(":").map(Number);
    return `${hour % 12 || 12}:${String(minute).padStart(2, "0")} ${hour >= 12 ? "PM" : "AM"}`;
}

export default function Shifts({ shifts, canEdit, editing }: Props) {
    const active = shifts.filter((shift) => Number(shift.is_active)).length;
    return (
        <>
            <Head title="Shifts" />
            <div className="space-y-6">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <PageTitle title="Shifts" fallback />
                        <p className="text-sm text-muted-foreground">
                            Company-wide shift definitions for employee
                            schedules.
                        </p>
                    </div>
                    {canEdit && (
                        <Button asChild>
                            <Link href={`${base}?edit=new`}>Add shift</Link>
                        </Button>
                    )}
                </header>
                <FlashMessage />
                <div className="grid gap-4 sm:grid-cols-3">
                    {[
                        ["Shifts", shifts.length],
                        ["Active", active],
                        ["Switched off", shifts.length - active],
                    ].map(([label, count]) => (
                        <Card key={label}>
                            <CardHeader>
                                <CardTitle>{label}</CardTitle>
                            </CardHeader>
                            <CardContent className="text-2xl font-semibold">
                                {count}
                            </CardContent>
                        </Card>
                    ))}
                </div>
                {canEdit && editing !== null && (
                    <FormModal
                        onClose={() =>
                            router.visit(base, { preserveScroll: true })
                        }
                    >
                        <ShiftForm
                            key={editing.shift_id ?? "new"}
                            shift={editing}
                        />
                    </FormModal>
                )}
                <Card>
                    <CardHeader>
                        <CardTitle>All shifts</CardTitle>
                        {!canEdit && (
                            <p className="text-sm text-muted-foreground">
                                Only HR changes shifts.
                            </p>
                        )}
                    </CardHeader>
                    <CardContent>
                        <div className="ui-table-scroll overflow-x-auto">
                            <DataTable
                                label="All shifts"
                                rows={shifts}
                                rowKey={(shift) => String(shift.shift_id)}
                                empty="Nothing to show."
                                columns={[
                                    {
                                        label: "Code",
                                        cell: (shift) =>
                                            canEdit ? (
                                                <Link
                                                    className="underline"
                                                    href={`${base}?edit=${shift.shift_id}`}
                                                >
                                                    {shift.shift_code}
                                                </Link>
                                            ) : (
                                                shift.shift_code
                                            ),
                                    },
                                    {
                                        label: "Name",
                                        cell: (shift) => shift.name,
                                    },
                                    {
                                        label: "Time",
                                        cell: (shift) => (
                                            <>
                                                {time(shift.start_time)} –{" "}
                                                {time(shift.end_time)}
                                            </>
                                        ),
                                    },
                                    {
                                        label: "Break",
                                        cell: (shift) => (
                                            <>{shift.break_minutes} min</>
                                        ),
                                    },
                                    {
                                        label: "Overnight",
                                        cell: (shift) =>
                                            Number(shift.is_overnight)
                                                ? "Yes"
                                                : "No",
                                    },
                                    {
                                        label: "Status",
                                        cell: (shift) =>
                                            Number(shift.is_active)
                                                ? "Active"
                                                : "Inactive",
                                    },
                                    {
                                        label: "Schedules",
                                        cell: (shift) =>
                                            Number(shift.used).toLocaleString(
                                                "en-PH",
                                            ),
                                    },
                                    ...(canEdit
                                        ? [
                                              {
                                                  label: "Actions",
                                                  cell: (
                                                      shift: NonNullable<
                                                          typeof shifts
                                                      >[number],
                                                  ) => (
                                                      <>
                                                          <div className="flex gap-2">
                                                              <ShiftAction
                                                                  shift={shift}
                                                                  action="toggle_active"
                                                              />
                                                              {Number(
                                                                  shift.used,
                                                              ) === 0 && (
                                                                  <ShiftAction
                                                                      shift={
                                                                          shift
                                                                      }
                                                                      action="delete"
                                                                  />
                                                              )}
                                                          </div>
                                                      </>
                                                  ),
                                              },
                                          ]
                                        : []),
                                ]}
                            />
                            {shifts.length === 0 && (
                                <p className="py-5 text-sm text-muted-foreground">
                                    No shifts yet.
                                </p>
                            )}
                        </div>
                    </CardContent>
                </Card>
                {canEdit && (
                    <Card>
                        <CardHeader>
                            <CardTitle>How shifts work</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ol className="hr-timeline">
                                <li>
                                    Shifts are assigned to employees in{" "}
                                    <a
                                        className="underline"
                                        href="/hr3/shift/assign-shift"
                                    >
                                        Assign shift
                                    </a>
                                    .
                                </li>
                                <li>
                                    A shift&apos;s times are used for late,
                                    undertime and overtime, so they cannot
                                    change once it was worked.
                                </li>
                                <li>
                                    Switch a shift off to stop offering it; its
                                    history stays.
                                </li>
                            </ol>
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

Shifts.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
