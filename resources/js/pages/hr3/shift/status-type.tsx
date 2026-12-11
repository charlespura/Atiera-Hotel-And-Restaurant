import { Head, Link } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

const base = '/hr3/shift/status-type';
const systemNames = ['pending', 'approved', 'rejected', 'cancelled'];

type Status = {
    status_id: string;
    status_name: string;
    description: string | null;
    is_active: number | boolean;
    used: number;
};
type Editing = {
    status_id: string;
    status_name: string;
    description: string | null;
    is_active: number | boolean;
};
type Props = {
    csrfToken: string;
    editing: Editing | null;
    editingSystem: boolean;
    statuses: Status[];
};

function isSystem(status: Status) {
    return systemNames.includes(status.status_name.toLowerCase());
}

function confirmDelete(event: FormEvent<HTMLFormElement>, name: string) {
    if (
        !window.confirm(
            `Delete ${name}? A status used by shift requests is kept for the record.`,
        )
    ) {
        event.preventDefault();
    }
}

export default function ShiftRequestStatuses({
    csrfToken,
    editing,
    editingSystem,
    statuses,
}: Props) {
    return (
        <>
            <Head title="Shift request statuses" />
            <main className="space-y-6 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Shift request statuses
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Built-in workflow statuses cannot be renamed or
                            deleted. Statuses already used by requests are
                            retained for the record.
                        </p>
                    </div>
                    <Button asChild>
                        <Link href={`${base}?edit=new`}>Add status</Link>
                    </Button>
                </header>

                <div className="grid gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(18rem,1fr)]">
                    <Card>
                        <CardHeader>
                            <CardTitle>All statuses</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[620px] text-left text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="p-2">Status</th>
                                            <th className="p-2">Description</th>
                                            <th className="p-2">Active</th>
                                            <th className="p-2 text-right">
                                                Requests
                                            </th>
                                            <th className="p-2">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {statuses.map((status) => (
                                            <tr
                                                key={status.status_id}
                                                className="border-b"
                                            >
                                                <td className="p-2">
                                                    <Link
                                                        className="font-medium underline underline-offset-2"
                                                        href={`${base}?edit=${encodeURIComponent(status.status_id)}`}
                                                    >
                                                        {status.status_name
                                                            .charAt(0)
                                                            .toUpperCase() +
                                                            status.status_name.slice(
                                                                1,
                                                            )}
                                                    </Link>
                                                    {isSystem(status) && (
                                                        <span className="ml-2 text-xs text-muted-foreground">
                                                            built in
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="p-2">
                                                    {status.description || '—'}
                                                </td>
                                                <td className="p-2">
                                                    {status.is_active
                                                        ? 'Active'
                                                        : 'Inactive'}
                                                </td>
                                                <td className="p-2 text-right">
                                                    {status.used}
                                                </td>
                                                <td className="p-2">
                                                    <div className="flex items-center gap-2">
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="outline"
                                                        >
                                                            <Link
                                                                href={`${base}?edit=${encodeURIComponent(status.status_id)}`}
                                                                aria-label={`Edit ${status.status_name}`}
                                                            >
                                                                Edit
                                                            </Link>
                                                        </Button>
                                                        {!isSystem(status) && (
                                                            <form
                                                                method="post"
                                                                action={base}
                                                                onSubmit={(
                                                                    event,
                                                                ) =>
                                                                    confirmDelete(
                                                                        event,
                                                                        status.status_name,
                                                                    )
                                                                }
                                                            >
                                                                <input
                                                                    type="hidden"
                                                                    name="_token"
                                                                    value={
                                                                        csrfToken
                                                                    }
                                                                />
                                                                <input
                                                                    type="hidden"
                                                                    name="action"
                                                                    value="delete"
                                                                />
                                                                <input
                                                                    type="hidden"
                                                                    name="status_id"
                                                                    value={
                                                                        status.status_id
                                                                    }
                                                                />
                                                                <Button
                                                                    type="submit"
                                                                    size="sm"
                                                                    variant="destructive"
                                                                    aria-label={`Delete ${status.status_name}`}
                                                                >
                                                                    Delete
                                                                </Button>
                                                            </form>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                        {statuses.length === 0 && (
                                            <tr>
                                                <td
                                                    colSpan={5}
                                                    className="p-4 text-muted-foreground"
                                                >
                                                    No statuses yet.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>How statuses work</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ol className="list-inside list-decimal space-y-2 text-sm">
                                <li>
                                    A shift request starts{' '}
                                    <strong>pending</strong>.
                                </li>
                                <li>
                                    A manager approves or rejects it. The
                                    employee can cancel it while pending.
                                </li>
                                <li>
                                    The four built-in statuses power this
                                    workflow. Extra statuses are for reference.
                                </li>
                            </ol>
                        </CardContent>
                    </Card>
                </div>

                {editing && (
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                {editing.status_id
                                    ? `Edit status: ${editing.status_name}`
                                    : 'Add status'}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                method="post"
                                action={base}
                                className="max-w-2xl space-y-4"
                            >
                                <input
                                    type="hidden"
                                    name="_token"
                                    value={csrfToken}
                                />
                                <input
                                    type="hidden"
                                    name="action"
                                    value="save"
                                />
                                <input
                                    type="hidden"
                                    name="status_id"
                                    value={editing.status_id}
                                />
                                <label className="block space-y-1 text-sm">
                                    <span>
                                        Status name
                                        {editingSystem && (
                                            <span className="text-muted-foreground">
                                                {' '}
                                                (built in, can't be renamed)
                                            </span>
                                        )}
                                    </span>
                                    <Input
                                        name="status_name"
                                        required
                                        maxLength={32}
                                        defaultValue={editing.status_name}
                                        readOnly={editingSystem}
                                    />
                                </label>
                                <label className="block space-y-1 text-sm">
                                    <span>Description</span>
                                    <Input
                                        name="description"
                                        maxLength={255}
                                        defaultValue={editing.description ?? ''}
                                    />
                                </label>
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        name="is_active"
                                        value="1"
                                        defaultChecked={Boolean(
                                            editing.is_active,
                                        )}
                                    />
                                    <span>Active</span>
                                </label>
                                <div className="flex gap-2">
                                    <Button type="submit">Save status</Button>
                                    <Button asChild variant="outline">
                                        <Link href={base}>Cancel</Link>
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}
            </main>
        </>
    );
}

ShiftRequestStatuses.layout = (page: ReactNode) => (
    <AppLayout>{page}</AppLayout>
);
