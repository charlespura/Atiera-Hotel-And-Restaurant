import { t as translate } from '@/lib/i18n';
import { FlashMessage } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Matter = {
    matter_id: string; title: string; type: string; counterparty: string | null; reference_no: string | null;
    department_id: string | null; department_name: string | null; start_date: string | null; end_date: string | null;
    amount: number | string | null; next_action: string | null; next_action_date: string | null;
    document_id: string | null; document_title?: string | null; supplier_id: string | null; owner_name: string;
    status: 'Open' | 'Closed'; status_label: string; status_tone: '' | 'warning' | 'danger'; behavior_key: string | null;
};
type Note = { note_id: string; note: string; created_by_name: string; created_at: string };
type Choice = { id: string; label: string };
type Props = {
    items: Matter[]; notes: Note[]; view: Matter | null; editing: Matter | null; type: string; showClosed: boolean;
    types: string[]; formTypes: string[]; canManage: boolean; canManageTypes: boolean;
    options: { departments: Choice[]; documents: Choice[]; suppliers: Choice[] } | null;
};

const base = '/adm/administrative/legal';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';
const link = 'font-medium underline underline-offset-4';
const money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });

function pageUrl(params: Record<string, string>) {
    return base + '?' + new URLSearchParams(params).toString();
}

function Field({ label, error, children }: { label: ReactNode; error?: string; children: ReactNode }) {
    return <label className="grid gap-1.5 text-sm font-medium">
        <span>{label}</span>
        {children}
        <InputError message={error} />
    </label>;
}

function Status({ matter }: { matter: Matter }) {
    return <Badge variant={matter.status_tone === 'danger' ? 'destructive' : 'secondary'}
        className={matter.status_tone === 'warning' ? 'border-amber-500/50 bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-100' : undefined}>
        {matter.status_label}
    </Badge>;
}

function Editor({ editing, formTypes, options, canManageTypes }: Pick<Props, 'editing' | 'formTypes' | 'options' | 'canManageTypes'>) {
    const form = useForm({
        type: editing?.type ?? (formTypes.includes('Contract') ? 'Contract' : (formTypes[0] ?? '')),
        title: editing?.title ?? '', counterparty: editing?.counterparty ?? '', reference_no: editing?.reference_no ?? '',
        department_id: editing?.department_id ?? '', start_date: editing?.start_date ?? '', end_date: editing?.end_date ?? '',
        amount: editing?.amount?.toString() ?? '', next_action: editing?.next_action ?? '',
        next_action_date: editing?.next_action_date ?? '', document_id: editing?.document_id ?? '',
        supplier_id: editing?.supplier_id ?? '', note: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base + '/matters' + (editing ? '/' + editing.matter_id : ''), { preserveScroll: true });
    }

    const textFields = [
        { field: 'counterparty', label: translate("Party or agency"), max: 200 },
        { field: 'reference_no', label: translate("Reference number"), max: 100 },
        { field: 'next_action', label: translate("Next action"), max: 255 },
    ] as const;
    const dateFields = [
        { field: 'start_date', label: translate("Start or filing date") },
        { field: 'end_date', label: translate("End date or deadline") },
        { field: 'next_action_date', label: translate("Next action date") },
    ] as const;
    const listFields = [
        { field: 'supplier_id', label: translate("LOG1 supplier"), empty: translate("No supplier"), choices: options?.suppliers },
        { field: 'department_id', label: translate("Department"), empty: translate("Company-wide"), choices: options?.departments },
        { field: 'document_id', label: translate("Linked record"), empty: translate("No linked record"), choices: options?.documents },
    ] as const;

    return <Card>
        <CardHeader><CardTitle>{editing ? translate("Edit legal item") : translate("Add a contract, permit, or case")}</CardTitle></CardHeader>
        <CardContent>
            <form onSubmit={submit} className="space-y-3">
                <Field label={<>{translate("Type")}{canManageTypes && <>  {translate("·")} <a className={link} href="/adm/administrative/legal-types">{translate("Manage types")}</a></>}</>} error={form.errors.type}>
                    <select className={control} required value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>
                        {formTypes.map((type) => <option key={type}>{type}</option>)}
                    </select>
                </Field>
                <Field label={translate("Title")} error={form.errors.title}>
                    <Input required maxLength={200} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                </Field>
                {listFields.map(({ field, label, empty, choices }) => <Field key={field} label={label} error={form.errors[field]}>
                    <select className={control} value={form.data[field]} onChange={(e) => form.setData(field, e.target.value)}>
                        <option value="">{empty}</option>
                        {choices?.map((choice) => <option key={choice.id} value={choice.id}>{choice.label}</option>)}
                    </select>
                </Field>)}
                {textFields.map(({ field, label, max }) => <Field key={field} label={label} error={form.errors[field]}>
                    <Input maxLength={max} value={form.data[field]} onChange={(e) => form.setData(field, e.target.value)} />
                </Field>)}
                {dateFields.map(({ field, label }) => <Field key={field} label={label} error={form.errors[field]}>
                    <Input type="date" value={form.data[field]} onChange={(e) => form.setData(field, e.target.value)} />
                </Field>)}
                <Field label={translate("Contract value")} error={form.errors.amount}>
                    <Input type="number" min="0" step="0.01" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
                </Field>
                {!editing && <Field label={translate("First note (optional)")} error={form.errors.note}>
                    <textarea className={control} rows={2} maxLength={5000} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                </Field>}
                <div className="flex items-center gap-3">
                    <Button disabled={form.processing}>{translate("Save legal item")}</Button>
                    {editing && <Link className={link + ' text-sm'} href={pageUrl({ id: editing.matter_id })}>{translate("Cancel edit")}</Link>}
                </div>
            </form>
        </CardContent>
    </Card>;
}

function Detail({ matter, canManage, notes }: { matter: Matter; canManage: boolean; notes: Note[] }) {
    const form = useForm({ note: '' });
    const action = base + '/matters/' + matter.matter_id;
    const isCase = matter.behavior_key === 'case';
    const facts = [
        ['Party or agency', matter.counterparty],
        ['Reference number', matter.reference_no],
        ['Department', matter.department_name ?? 'Company-wide'],
        [isCase ? 'Filed' : 'Start date', matter.start_date],
        [isCase ? 'Deadline' : 'Expiry', matter.end_date],
        ['Value', matter.amount === null ? null : money.format(Number(matter.amount))],
        ['Next action', [matter.next_action, matter.next_action_date].filter(Boolean).join(' · ')],
        ['Owner', matter.owner_name],
    ];

    function addNote(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(action + '/notes', { preserveScroll: true, onSuccess: () => form.reset() });
    }

    return <>
        <Link className={link + ' text-sm'} href={base}>{translate("All legal items")}</Link>
        <div className="grid gap-5 lg:grid-cols-2">
            <Card>
                <CardHeader><CardTitle className="flex flex-wrap items-center gap-2">{matter.title} <Badge variant="outline">{matter.type}</Badge> <Status matter={matter} /></CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                        {facts.filter(([, value]) => Boolean(value)).map(([label, value]) => <div key={label} className="contents">
                            <dt className="font-medium">{label}</dt><dd>{value}</dd>
                        </div>)}
                        {matter.document_id && matter.document_title && <>
                            <dt className="font-medium">{translate("Linked record")}</dt>
                            <dd><a className={link} href={'/adm/administrative/records.php?id=' + encodeURIComponent(matter.document_id)}>{matter.document_title}</a></dd>
                        </>}
                    </dl>
                    {canManage && <div className="flex flex-wrap items-center gap-3">
                        <Link className={link + ' text-sm'} href={pageUrl({ edit: matter.matter_id })}>{translate("Edit legal item")}</Link>
                        <Button type="button" variant="outline" onClick={() => router.post(action + '/status', {
                            status: matter.status === 'Open' ? 'Closed' : 'Open',
                        }, { preserveScroll: true })}>{matter.status === 'Open' ? translate("Mark closed") : translate("Reopen")}</Button>
                    </div>}
                </CardContent>
            </Card>
            <Card>
                <CardHeader><CardTitle>{translate("Notes and updates")}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    {canManage && <form onSubmit={addNote} className="space-y-3">
                        <Field label={translate("Add a note")} error={form.errors.note}>
                            <textarea required className={control} rows={2} maxLength={5000} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                        </Field>
                        <Button disabled={form.processing}>{translate("Add note")}</Button>
                    </form>}
                    {notes.length === 0 && <p className="text-sm text-muted-foreground">{translate("No notes yet.")}</p>}
                    <ol className="space-y-3">
                        {notes.map((note) => <li key={note.note_id} className="border-t pt-3 text-sm">
                            <p className="whitespace-pre-wrap">{note.note}</p>
                            <p className="text-muted-foreground">{note.created_by_name}  {translate("·")} {note.created_at}</p>
                        </li>)}
                    </ol>
                </CardContent>
            </Card>
        </div>
    </>;
}

export default function Legal(props: Props) {
    const { view, editing, types, items, notes, canManage, showClosed, type } = props;
    const filter = (kind: string, closed: boolean) => pageUrl({ type: kind, closed: closed ? '1' : '0' });

    return <>
        <Head title={view?.title ?? translate("Legal")} />
        <div className="space-y-5">
            <PageTitle title={translate("Legal")} fallback />
            <FlashMessage />
            {view ? <Detail key={view.matter_id} matter={view} canManage={canManage} notes={notes} /> :
                <div className={canManage ? 'grid items-start gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]' : ''}>
                    <Card>
                        <CardHeader><CardTitle>{translate("Legal items")}</CardTitle></CardHeader>
                        <CardContent className="space-y-4">
                            <nav aria-label={translate("Filter legal items")} className="hr-pills">
                                {['', ...types].map((kind) => <Link key={kind} href={filter(kind, showClosed)} preserveScroll aria-current={type === kind ? 'page' : undefined}
                                    className={type === kind ? 'hr-pill is-active' : 'hr-pill'}>{kind || translate("All")}</Link>)}
                                <Link href={filter(type, !showClosed)} preserveScroll className={showClosed ? 'hr-pill is-active' : 'hr-pill'}>{translate("Show closed")}</Link>
                            </nav>
                            {items.length === 0 && <p className="text-sm text-muted-foreground">{translate("No matching legal items.")}</p>}
                            {items.map((matter) => <article key={matter.matter_id} className="flex flex-wrap items-start justify-between gap-2 rounded-md border p-3 text-sm">
                                <div className="space-y-1">
                                    <Link href={pageUrl({ id: matter.matter_id })} className={link}>{matter.title}</Link>
                                    <p>{[matter.type, matter.department_name ?? 'Company-wide', matter.counterparty].filter(Boolean).join(' · ')}</p>
                                    {matter.end_date && <p>{translate("End or deadline:")} {matter.end_date}</p>}
                                    {matter.next_action && <p>{translate("Next:")} {matter.next_action}{matter.next_action_date && ' · ' + matter.next_action_date}</p>}
                                </div>
                                <Status matter={matter} />
                            </article>)}
                        </CardContent>
                    </Card>
                    {canManage && <Editor key={editing?.matter_id ?? 'new'} {...props} />}
                </div>}
        </div>
    </>;
}

Legal.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
