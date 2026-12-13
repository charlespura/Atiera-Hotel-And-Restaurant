import { PageTitle } from '@/components/shell/page-title';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Visit = {
    visit_id: string; visitor_name: string; company: string | null; purpose: string; host_name: string;
    expected_at: string; checked_in_at: string | null; checked_out_at: string | null; badge_no: string | null;
    id_type: string | null; status: 'Expected' | 'Inside' | 'Left' | 'Cancelled'; source: string;
};
type Props = {
    canManage: boolean; canRegister: boolean; canManageTypes: boolean; day: string; defaultExpected: string;
    search: string; board: Visit[]; mine: Visit[]; log: Visit[]; hosts: { id: string; label: string }[]; idTypes: string[];
};

const base = '/adm/administrative/visitors';
const select = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const dateTime = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', month: 'short', day: 'numeric', hour: 'numeric', minute: 'numeric' });

function formatDate(value: string) {
    return dateTime.format(new Date(value.replace(' ', 'T') + '+08:00'));
}

function Panel({ title, children }: { title: string; children: ReactNode }) {
    return <Card><CardHeader><CardTitle>{title}</CardTitle></CardHeader><CardContent className="space-y-3">{children}</CardContent></Card>;
}

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return <label className="grid gap-1.5 text-sm font-medium"><span>{label}</span>{children}<InputError message={error} /></label>;
}

function IdSelect({ idTypes, value, onChange }: { idTypes: string[]; value: string; onChange: (value: string) => void }) {
    return <select className={select} value={value} onChange={(event) => onChange(event.target.value)}>
        <option value="">Select ID type</option>
        {idTypes.map((type) => <option key={type}>{type}</option>)}
    </select>;
}

function Registration({ canManage, canManageTypes, defaultExpected, hosts, idTypes }: Props) {
    const form = useForm({
        visitor_name: '', company: '', phone: '', purpose: '', expected_at: defaultExpected,
        host_employee_id: '', walk_in: false, badge_no: '', id_type: '',
    });
    const fields = [
        { key: 'visitor_name', label: 'Visitor name', max: 128, required: true },
        { key: 'company', label: 'Company', max: 128, required: false },
        { key: 'phone', label: 'Mobile', max: 32, required: false, type: 'tel' },
        { key: 'purpose', label: 'Purpose', max: 255, required: true },
    ] as const;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base, {
            preserveScroll: true,
            onSuccess: (page) => {
                if ((page.props.flash as { success?: string } | undefined)?.success) form.reset();
            },
        });
    }

    return <Panel title={canManage ? 'Register a visitor' : 'Pre-register my visitor'}>
        <form className="space-y-3" onSubmit={submit}>
            {fields.map((field) => <Field key={field.key} label={field.label} error={form.errors[field.key]}>
                <Input required={field.required} type={'type' in field ? field.type : 'text'} maxLength={field.max}
                    value={form.data[field.key]} onChange={(e) => form.setData(field.key, e.target.value)} />
            </Field>)}
            {canManage && <Field label="Host" error={form.errors.host_employee_id}>
                <select className={select} value={form.data.host_employee_id} onChange={(e) => form.setData('host_employee_id', e.target.value)}>
                    <option value="">Me</option>
                    {hosts.map((host) => <option key={host.id} value={host.id}>{host.label}</option>)}
                </select>
            </Field>}
            {!form.data.walk_in && <Field label="Expected arrival" error={form.errors.expected_at}>
                <Input type="datetime-local" required value={form.data.expected_at} onChange={(e) => form.setData('expected_at', e.target.value)} />
            </Field>}
            {canManage && <label className="flex items-center gap-2 text-sm">
                <input type="checkbox" checked={form.data.walk_in} onChange={(e) => form.setData('walk_in', e.target.checked)} /> Walk-in, check in now
            </label>}
            {canManage && form.data.walk_in && <>
                <Field label="Badge number" error={form.errors.badge_no}>
                    <Input maxLength={20} value={form.data.badge_no} onChange={(e) => form.setData('badge_no', e.target.value)} />
                </Field>
                <Field label="Type of ID shown" error={form.errors.id_type}>
                    <IdSelect idTypes={idTypes} value={form.data.id_type} onChange={(value) => form.setData('id_type', value)} />
                </Field>
                {canManageTypes && <a className="text-sm underline underline-offset-4" href="/shared/settings/configurable-types?group=visitor_id_type">Manage visitor ID types</a>}
            </>}
            <Button disabled={form.processing}>{canManage ? 'Register visitor' : 'Pre-register visitor'}</Button>
        </form>
    </Panel>;
}

function cancelVisit(visit: Visit) {
    if (window.confirm('Cancel this visit?')) {
        router.post(base + '/' + visit.visit_id + '/cancel', {}, { preserveScroll: true });
    }
}

function DeskActions({ visit, idTypes }: { visit: Visit; idTypes: string[] }) {
    const form = useForm({ badge_no: '', id_type: '' });
    const path = base + '/' + visit.visit_id;
    if (visit.status === 'Inside') {
        return <Button type="button" size="sm" variant="outline" onClick={() => router.post(path + '/check-out', {}, { preserveScroll: true })}>Check out</Button>;
    }
    if (visit.status !== 'Expected') return null;

    return <form className="space-y-2" onSubmit={(event) => {
        event.preventDefault();
        form.post(path + '/check-in', { preserveScroll: true });
    }}>
        <Field label="Badge number" error={form.errors.badge_no}>
            <Input maxLength={20} value={form.data.badge_no} onChange={(e) => form.setData('badge_no', e.target.value)} />
        </Field>
        <Field label="Type of ID shown" error={form.errors.id_type}>
            <IdSelect idTypes={idTypes} value={form.data.id_type} onChange={(value) => form.setData('id_type', value)} />
        </Field>
        <div className="flex flex-wrap gap-2">
            <Button size="sm" disabled={form.processing}>Check in</Button>
            <Button type="button" size="sm" variant="outline" onClick={() => cancelVisit(visit)}>Cancel</Button>
        </div>
    </form>;
}

function VisitCard({ visit, children }: { visit: Visit; children?: ReactNode }) {
    return <article className="grid gap-3 rounded-md border p-3 text-sm sm:grid-cols-2">
        <div className="space-y-1">
            <p><strong>{visit.visitor_name}</strong> <Badge variant="secondary">{visit.status}</Badge></p>
            {(visit.company || visit.source === 'Interview') && <p>{[visit.company, visit.source === 'Interview' ? 'Interview' : null].filter(Boolean).join(' · ')}</p>}
            <p>{visit.host_name} · {visit.purpose}</p>
            <p>Expected {formatDate(visit.expected_at)}</p>
            {visit.checked_in_at && <p>In {formatDate(visit.checked_in_at)}{visit.checked_out_at && ' · Out ' + formatDate(visit.checked_out_at)}</p>}
            {(visit.badge_no || visit.id_type) && <p>{[visit.badge_no ? 'Badge ' + visit.badge_no : null, visit.id_type].filter(Boolean).join(' · ')}</p>}
        </div>
        {children && <div>{children}</div>}
    </article>;
}

export default function Visitors(props: Props) {
    const { canManage, canRegister, day, search, board, mine, log, idTypes } = props;
    const [query, setQuery] = useState(search);
    const flash = usePage<{ flash?: { danger?: string; success?: string; info?: string } }>().props.flash;
    const message = flash?.danger ?? flash?.success ?? flash?.info;

    return <>
        <Head title="Visitors" />
        <div className="space-y-5">
            <PageTitle title="Visitors" fallback />
            {message && <p role={flash?.danger ? 'alert' : 'status'} className="rounded-md border bg-muted p-3 text-sm">{message}</p>}
            <div className={canRegister ? 'grid items-start gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]' : ''}>
                <div className="space-y-5">
                    {canManage && <Panel title="Front desk">
                        <div className="max-w-48">
                            <Field label="Day">
                                <Input type="date" value={day} onChange={(e) => {
                                    if (e.target.value) router.get(base, { date: e.target.value, q: search }, { preserveScroll: true });
                                }} />
                            </Field>
                        </div>
                        <p className="text-sm text-muted-foreground">{board.filter((visit) => visit.status === 'Inside').length} inside now</p>
                        {board.length === 0 && <p className="text-sm text-muted-foreground">No visitors expected this day.</p>}
                        {board.map((visit) => <VisitCard key={visit.visit_id} visit={visit} children={<DeskActions visit={visit} idTypes={idTypes} />} />)}
                    </Panel>}
                    <Panel title="My visitors">
                        {mine.length === 0 && <p className="text-sm text-muted-foreground">No visitors in the last 30 days or upcoming.</p>}
                        {mine.map((visit) => <VisitCard key={visit.visit_id} visit={visit}>
                            {visit.status === 'Expected' && <Button type="button" size="sm" variant="outline" onClick={() => cancelVisit(visit)}>Cancel visit</Button>}
                        </VisitCard>)}
                    </Panel>
                    {canManage && <Panel title="Visitor log">
                        <form className="flex gap-2" onSubmit={(event) => {
                            event.preventDefault();
                            router.get(base, { date: day, q: query }, { preserveScroll: true, preserveState: true });
                        }}>
                            <Input aria-label="Search visitor, company, or host" placeholder="Search visitor, company, or host" maxLength={128} value={query} onChange={(e) => setQuery(e.target.value)} />
                            <Button variant="outline">Search</Button>
                        </form>
                        {search && log.length === 0 && <p className="text-sm text-muted-foreground">No visits found.</p>}
                        {log.map((visit) => <VisitCard key={visit.visit_id} visit={visit} />)}
                    </Panel>}
                </div>
                {canRegister && <Registration {...props} />}
            </div>
        </div>
    </>;
}

Visitors.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
