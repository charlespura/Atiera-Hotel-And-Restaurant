import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type TaskRow = {
    task_id: string;
    room_id: string;
    room_no: string;
    code: string;
    kind: string;
    notes: string | null;
    employee_id: string | null;
    attendant: string | null;
    status: string;
    guest: string | null;
    arrival_today: number | null;
};

type RoomRow = {
    room_id: string;
    room_no: string;
    floor: number;
    code: string;
    housekeeping_status: string;
    status_note: string | null;
    occupied: number | null;
};

type AttendantChoice = {
    value: string;
    label: string;
};

type TasksTabData = {
    tasks: TaskRow[];
    attendants: AttendantChoice[];
    rooms: { room_id: string; room_no: string }[];
};

type RoomsTabData = {
    rooms: RoomRow[];
};

type PlanTabData = {
    rooms: { room_id: string; room_no: string }[];
    taskTypes: string[];
    canManageTypes: boolean;
};

type Props = {
    tabs: Record<string, string>;
    tab: string;
    date: string;
    canManage: boolean;
    myEmployeeId: string | null;
    canReportLostFound: boolean;
    canRequestInventory: boolean;
    data: TasksTabData | RoomsTabData | PlanTabData;
};

const base = '/core1/hotel/housekeeping';
const selectClass = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const muted = 'text-sm text-muted-foreground';
const linkClass = 'font-medium underline underline-offset-4';

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return (
        <label className="grid gap-1 text-sm font-medium">
            {label}
            {children}
            <InputError message={error} />
        </label>
    );
}

function TaskActions({
    task,
    date,
    canManage,
    mine,
    canReportLostFound,
}: {
    task: TaskRow;
    date: string;
    canManage: boolean;
    mine: boolean;
    canReportLostFound: boolean;
}) {
    const [notes, setNotes] = useState('');
    const [inspectResult, setInspectResult] = useState<'ok' | 'redo'>('ok');
    const [redoNotes, setRedoNotes] = useState('');

    return (
        <div className="flex flex-wrap items-center gap-2">
            {task.status === 'Pending' && (mine || canManage) && (
                <Button size="sm" variant="outline" onClick={() => router.post(`${base}/${task.task_id}/start`, { date })}>
                    Start
                </Button>
            )}
            {(task.status === 'Pending' || task.status === 'In progress') && (mine || canManage) && (
                <div className="flex items-center gap-1">
                    <Input
                        className="h-8 w-28"
                        maxLength={255}
                        placeholder="Notes"
                        aria-label="Notes"
                        value={notes}
                        onChange={(e) => setNotes(e.target.value)}
                    />
                    <Button
                        size="sm"
                        variant="secondary"
                        onClick={() => router.post(`${base}/${task.task_id}/finish`, { date, notes })}
                    >
                        Done
                    </Button>
                </div>
            )}
            {(task.status === 'In progress' || task.status === 'Done') && (mine || canManage) && canReportLostFound && (
                <Button asChild size="sm" variant="outline">
                    <Link href={`/core1/hotel/lost-found?tab=report&room_id=${encodeURIComponent(task.room_id)}`}>
                        Found item
                    </Link>
                </Button>
            )}
            {task.status === 'Done' && canManage && (
                <div className="flex items-center gap-1">
                    <select
                        className="h-8 rounded-md border bg-background px-2 text-xs"
                        aria-label="Inspection"
                        value={inspectResult}
                        onChange={(e) => setInspectResult(e.target.value as 'ok' | 'redo')}
                    >
                        <option value="ok">Passed</option>
                        <option value="redo">Redo</option>
                    </select>
                    <Input
                        className="h-8 w-28"
                        maxLength={240}
                        placeholder="What to redo"
                        aria-label="Redo notes"
                        value={redoNotes}
                        onChange={(e) => setRedoNotes(e.target.value)}
                    />
                    <Button
                        size="sm"
                        onClick={() => router.post(`${base}/${task.task_id}/inspect`, { date, result: inspectResult, notes: redoNotes })}
                    >
                        Inspect
                    </Button>
                </div>
            )}
        </div>
    );
}

function RoomStatusRow({ room }: { room: RoomRow }) {
    const [status, setStatus] = useState(room.housekeeping_status);
    const [note, setNote] = useState('');

    return (
        <tr className="border-b last:border-0">
            <td>
                <strong>{room.room_no}</strong>{' '}
                <span className={muted}>
                    {room.code} · floor {room.floor}
                </span>
            </td>
            <td>{room.occupied ? 'Yes' : 'No'}</td>
            <td>
                <Badge variant={room.housekeeping_status === 'Out of order' ? 'destructive' : 'outline'}>
                    {room.housekeeping_status}
                </Badge>
                {room.status_note && <div className={muted}>{room.status_note}</div>}
            </td>
            <td>
                <form
                    className="flex flex-wrap items-center gap-2"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        router.post(`${base}/rooms/${room.room_id}/status`, { status, note });
                    }}
                >
                    <select
                        aria-label="Status"
                        className="h-8 rounded-md border bg-background px-2 text-sm"
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                    >
                        {['Inspected', 'Clean', 'Dirty', 'Out of order'].map((s) => (
                            <option key={s} value={s}>
                                {s}
                            </option>
                        ))}
                    </select>
                    <Input
                        className="h-8 w-44"
                        maxLength={255}
                        placeholder="Reason if out of order"
                        aria-label="Reason"
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                    />
                    <Button type="submit" size="sm" variant="outline">
                        Save
                    </Button>
                </form>
            </td>
        </tr>
    );
}

export default function Housekeeping({
    tabs,
    tab,
    date,
    canManage,
    myEmployeeId,
    canReportLostFound,
    canRequestInventory,
    data,
}: Props) {
    const planData = tab === 'plan' ? (data as PlanTabData) : null;
    const tasksData = tab === 'tasks' ? (data as TasksTabData) : null;

    const planForm = useForm({
        room_id: '',
        kind: planData?.taskTypes[0] ?? 'Deep clean',
        date,
        notes: '',
    });

    const reportForm = useForm({
        room_id: '',
        issue: '',
        priority: 'Medium',
        date,
    });

    return (
        <AppLayout>
            <Head title={`Housekeeping | ${tabs[tab] ?? 'Housekeeping'}`} />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap gap-2">
                        {Object.entries(tabs).map(([key, label]) => (
                            <Button key={key} asChild size="sm" variant={tab === key ? 'default' : 'outline'}>
                                <Link href={`${base}?tab=${encodeURIComponent(key)}&date=${encodeURIComponent(date)}`}>{label}</Link>
                            </Button>
                        ))}
                    </div>
                    <label className="flex items-center gap-2 text-sm text-muted-foreground">
                        Day
                        <Input
                            type="date"
                            className="w-auto"
                            value={date}
                            onChange={(e) => router.get(base, { tab, date: e.target.value })}
                        />
                    </label>
                </div>

                {tab === 'plan' && planData ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>Plan a task</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                className="max-w-lg space-y-4"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    planForm.post(`${base}/plan`);
                                }}
                            >
                                <Field label="Room" error={planForm.errors.room_id}>
                                    <select
                                        className={selectClass}
                                        required
                                        value={planForm.data.room_id}
                                        onChange={(e) => planForm.setData('room_id', e.target.value)}
                                    >
                                        <option value="">Select room…</option>
                                        {planData.rooms.map((r) => (
                                            <option key={r.room_id} value={r.room_id}>
                                                {r.room_no}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field label="Task" error={planForm.errors.kind}>
                                    <select
                                        className={selectClass}
                                        value={planForm.data.kind}
                                        onChange={(e) => planForm.setData('kind', e.target.value)}
                                    >
                                        {planData.taskTypes.map((kind) => (
                                            <option key={kind} value={kind}>
                                                {kind}
                                            </option>
                                        ))}
                                    </select>
                                    {planData.canManageTypes && (
                                        <Link className={linkClass} href="/shared/settings/configurable-types.php?group=housekeeping_task">
                                            Manage types
                                        </Link>
                                    )}
                                </Field>
                                <Field label="Notes" error={planForm.errors.notes}>
                                    <Input
                                        maxLength={255}
                                        value={planForm.data.notes}
                                        onChange={(e) => planForm.setData('notes', e.target.value)}
                                    />
                                </Field>
                                <Button type="submit" disabled={planForm.processing}>
                                    Add for {date}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                ) : tab === 'rooms' ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>Room status</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                    <thead className="border-b bg-muted/40">
                                        <tr>
                                            <th>Room</th>
                                            <th>Occupied</th>
                                            <th>Status</th>
                                            <th>Change</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {(data as RoomsTabData).rooms.map((room) => (
                                            <RoomStatusRow key={room.room_id} room={room} />
                                        ))}
                                        {(data as RoomsTabData).rooms.length === 0 && (
                                            <tr>
                                                <td colSpan={4} className={muted}>
                                                    No rooms yet.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                        <Card>
                            <CardHeader>
                                <CardTitle>Housekeeping</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto rounded-md border">
                                    <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                        <thead className="border-b bg-muted/40">
                                            <tr>
                                                <th>Room</th>
                                                <th>Task</th>
                                                <th>Attendant</th>
                                                <th>Status</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {(tasksData?.tasks ?? []).map((task) => {
                                                const mine = task.employee_id !== null && task.employee_id === myEmployeeId;
                                                return (
                                                    <tr key={task.task_id} className="border-b last:border-0">
                                                        <td>
                                                            <strong>{task.room_no}</strong> <span className={muted}>{task.code}</span>
                                                            {Boolean(task.arrival_today) && (
                                                                <div className="mt-1 flex items-center gap-1">
                                                                    <Badge variant="destructive">Due</Badge>
                                                                    <span className={muted}>guest arriving today</span>
                                                                </div>
                                                            )}
                                                            {task.guest && <div className={muted}>In house: {task.guest}</div>}
                                                        </td>
                                                        <td>
                                                            <div>{task.kind}</div>
                                                            {task.notes && <div className={muted}>{task.notes}</div>}
                                                        </td>
                                                        <td>
                                                            {canManage && (task.status === 'Pending' || task.status === 'In progress') ? (
                                                                <select
                                                                    aria-label="Attendant"
                                                                    className="h-8 rounded-md border bg-background px-2 text-sm"
                                                                    value={task.employee_id ?? ''}
                                                                    onChange={(e) =>
                                                                        router.post(`${base}/${task.task_id}/assign`, {
                                                                            employee_id: e.target.value,
                                                                            date,
                                                                        })
                                                                    }
                                                                >
                                                                    <option value="">Unassigned</option>
                                                                    {(tasksData?.attendants ?? []).map((opt) => (
                                                                        <option key={opt.value} value={opt.value}>
                                                                            {opt.label}
                                                                        </option>
                                                                    ))}
                                                                </select>
                                                            ) : (
                                                                task.attendant ?? '—'
                                                            )}
                                                        </td>
                                                        <td>
                                                            <Badge variant="outline">{task.status}</Badge>
                                                        </td>
                                                        <td>
                                                            <TaskActions
                                                                task={task}
                                                                date={date}
                                                                canManage={canManage}
                                                                mine={mine}
                                                                canReportLostFound={canReportLostFound}
                                                            />
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                            {(tasksData?.tasks ?? []).length === 0 && (
                                                <tr>
                                                    <td colSpan={5} className={muted}>
                                                        {canManage
                                                            ? "No tasks for this day. Check-outs create them automatically; the night audit plans stay-over cleaning."
                                                            : 'No rooms assigned to you for this day.'}
                                                    </td>
                                                </tr>
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="h-fit">
                            <CardHeader>
                                <CardTitle>Report a room problem</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <form
                                    className="space-y-3"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        reportForm.post(`${base}/report`);
                                    }}
                                >
                                    <Field label="Room" error={reportForm.errors.room_id}>
                                        <select
                                            className={selectClass}
                                            required
                                            value={reportForm.data.room_id}
                                            onChange={(e) => reportForm.setData('room_id', e.target.value)}
                                        >
                                            <option value="">Select room…</option>
                                            {(tasksData?.rooms ?? []).map((r) => (
                                                <option key={r.room_id} value={r.room_id}>
                                                    {r.room_no}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Field label="Problem" error={reportForm.errors.issue}>
                                        <textarea
                                            className="w-full rounded-md border bg-background p-2 text-sm"
                                            rows={2}
                                            maxLength={500}
                                            required
                                            placeholder="Leaking faucet, TV not working…"
                                            value={reportForm.data.issue}
                                            onChange={(e) => reportForm.setData('issue', e.target.value)}
                                        />
                                    </Field>
                                    <Field label="Priority" error={reportForm.errors.priority}>
                                        <select
                                            className={selectClass}
                                            value={reportForm.data.priority}
                                            onChange={(e) => reportForm.setData('priority', e.target.value)}
                                        >
                                            {['Low', 'Medium', 'High', 'Urgent'].map((p) => (
                                                <option key={p} value={p}>
                                                    {p}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Button type="submit" variant="secondary" disabled={reportForm.processing}>
                                        Send to maintenance (LOG1)
                                    </Button>
                                </form>

                                {canReportLostFound && (
                                    <p>
                                        <Link className={linkClass} href="/core1/hotel/lost-found?tab=report&area=Room">
                                            Found something a guest left? Log it in Lost &amp; Found
                                        </Link>
                                    </p>
                                )}
                                {canRequestInventory && (
                                    <p>
                                        <Link className={linkClass} href="/log1/logistics/inventory?tab=requests">
                                            Request amenities and linen from the storeroom (LOG1)
                                        </Link>
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
