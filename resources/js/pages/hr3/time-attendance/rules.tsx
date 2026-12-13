import { PageTitle } from '@/components/shell/page-title';
import AppLayout from '@/layouts/app-layout';
import type { ReactNode } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Rule = [string, string, string, number, number, number];
type Props = {
    values: Record<string, number>;
    defaults: Record<string, number>;
    groups: Record<string, Record<string, Rule>>;
    publishFrom: string;
};

function display(value: number): string {
    return Number.isInteger(value)
        ? String(value)
        : value.toFixed(2).replace(/0+$/, '').replace(/\.$/, '');
}

export default function AttendanceRules({
    values,
    defaults,
    groups,
    publishFrom,
}: Props) {
    const form = useForm<Record<string, string>>({
        action: 'save',
        roster_publish_from: publishFrom === '9999-12-31' ? '' : publishFrom,
        ...Object.fromEntries(
            Object.entries(values).map(([key, value]) => [
                key,
                display(value ?? defaults[key]),
            ]),
        ),
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/hr3/time-attendance/rules');
    }

    return (
        <>
            <Head title="Attendance rules" />
            <div className="space-y-6">
                <header>
                    <PageTitle title="Attendance rules" fallback />
                    <p className="mt-1 text-sm text-muted-foreground">
                        These settings use the existing payroll keys and apply
                        to attendance, leave, schedules, and payroll. Closed
                        cut-offs and approved payrolls are not changed.
                    </p>
                </header>

                <form onSubmit={submit} className="space-y-6">
                    {Object.entries(groups).map(([group, rules]) => (
                        <section key={group} className="rounded-lg border p-5">
                            <h2 className="mb-4 text-lg font-medium">
                                {group}
                            </h2>
                            <div className="grid gap-4 md:grid-cols-2">
                                {Object.entries(rules).map(
                                    ([
                                        key,
                                        [, label, unit, min, max, step],
                                    ]) => (
                                        <label key={key} className="space-y-1">
                                            <span className="block text-sm font-medium">
                                                {label}
                                            </span>
                                            <span className="flex items-center gap-2">
                                                <input
                                                    aria-label={label}
                                                    className="w-full rounded-md border px-3 py-2"
                                                    type="number"
                                                    min={min}
                                                    max={max}
                                                    step={step}
                                                    value={
                                                        form.data[key] ??
                                                        display(defaults[key])
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            key,
                                                            event.target.value,
                                                        )
                                                    }
                                                    required
                                                />
                                                <span className="min-w-fit text-sm text-muted-foreground">
                                                    {unit}
                                                </span>
                                            </span>
                                            {form.errors[key] && (
                                                <span className="text-sm text-destructive">
                                                    {form.errors[key]}
                                                </span>
                                            )}
                                        </label>
                                    ),
                                )}
                            </div>
                        </section>
                    ))}

                    <section className="rounded-lg border p-5">
                        <h2 className="text-lg font-medium">
                            Roster publishing
                        </h2>
                        <p className="mb-3 text-sm text-muted-foreground">
                            Schedules from this Monday on are visible to staff
                            only after the manager publishes the week.
                        </p>
                        <label className="block max-w-sm space-y-1">
                            <span className="text-sm font-medium">
                                First Monday that requires publishing
                            </span>
                            <input
                                aria-label="First Monday that requires publishing"
                                className="w-full rounded-md border px-3 py-2"
                                type="date"
                                value={form.data.roster_publish_from}
                                onChange={(event) =>
                                    form.setData(
                                        'roster_publish_from',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        {form.errors.roster_publish_from && (
                            <p className="mt-1 text-sm text-destructive">
                                {form.errors.roster_publish_from}
                            </p>
                        )}
                    </section>

                    {form.errors.action && (
                        <p className="text-sm text-destructive">
                            {form.errors.action}
                        </p>
                    )}
                    <div className="flex items-center gap-3">
                        <button
                            className="rounded-md bg-primary px-4 py-2 text-primary-foreground"
                            type="submit"
                            disabled={form.processing}
                        >
                            {form.processing ? 'Saving…' : 'Save rules'}
                        </button>
                        {form.hasErrors && (
                            <span className="text-sm text-destructive">
                                Check the highlighted values.
                            </span>
                        )}
                    </div>
                </form>
            </div>
        </>
    );
}

AttendanceRules.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
