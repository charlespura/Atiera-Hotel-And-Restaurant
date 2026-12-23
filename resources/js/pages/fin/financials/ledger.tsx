import { t as translate } from '@/lib/i18n';
import InputError from '@/components/input-error';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { DataTable, Field, FlashMessage, Page, Panel, Select, StatusBadge, linkClass, query, RowActionLink, FormModal, RowAction } from '@/components/erp';
import type { Option } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { date, dateTime, money } from '@/lib/format';
import { formText } from '@/lib/form-post';

type Amount = number | string;
type Entry = {
    entry_id: string;
    entry_no: string;
    entry_date: string;
    source: string;
    description: string;
    status: string;
    created_by: string | null;
    preparer: string | null;
    poster: string | null;
    posted_at: string | null;
};
type View = {
    entry: Entry;
    lines: { line_id: string; account_code: string; account_name: string; department_name: string | null; memo: string | null; debit: Amount; credit: Amount }[];
    sourceUrl: string | null;
    reversedBy: { entry_id: string; entry_no: string } | null;
    yearStart: string;
    canPost: boolean;
    canDelete: boolean;
    canReverse: boolean;
};
type Account = { account_code: string; name: string; type: string; is_cash: number | string; is_active: number | string; description: string | null; balance: number };
type Journal = { source: string; q: string; sources: string[]; entries: (Pick<Entry, 'entry_id' | 'entry_no' | 'entry_date' | 'source' | 'description' | 'status'> & { amount: Amount | null })[]; page: number; pages: number; total: number };
type Chart = { accounts: Account[]; types: string[]; editing: Partial<Account> | null };
type Ledger = { account: string; accounts: { value: string; label: string }[]; opening: number; rows: { line_id: string; entry_id: string; entry_no: string; entry_date: string; description: string; source: string; debit: Amount; credit: Amount; memo: string | null; department_name: string | null; balance: number }[] };
type NewEntry = { accounts: { value: string; label: string }[]; departments: { department_id: string; name: string }[] };
type Props = {
    tabs: Record<string, string>;
    tab: 'journal' | 'new' | 'accounts' | 'gl';
    from: string;
    to: string;
    today: string;
    view: View | null;
    canApprove: boolean;
    data: Journal | Chart | Ledger | NewEntry | Record<string, never>;
};

const base = '/fin/financials/ledger';
const amount = (value: Amount) => Number(value) ? money(value) : '';

function Filters({ children, onSubmit }: { children: ReactNode; onSubmit: (data: FormData) => void }) {
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        onSubmit(new FormData(event.currentTarget));
    }
    return <form onSubmit={submit} className="flex flex-wrap items-end gap-3">{children}<Button type="submit" variant="outline">{translate("Show")}</Button></form>;
}

function EntryView({ view, today }: { view: View; today: string }) {
    const { entry, lines } = view;
    const reverse = useForm({ reason: '' });
    const act = (action: string) => router.post(base + '/' + entry.entry_id + '/' + action, {}, { preserveScroll: true });

    return <>
        <p><Link className={linkClass} href={base + '?tab=journal'}>{translate("← Journal")}</Link></p>
        <Panel title={<>{entry.entry_no} <StatusBadge status={entry.status} /> <small className="font-normal text-muted-foreground">
            {date(entry.entry_date)}  {translate("·")} {entry.source}{view.sourceUrl && <>  {translate("·")} <a className={linkClass} href={view.sourceUrl}>{translate("open source")}</a></>}
        </small></>}>
            <p>{entry.description}</p>
            <p className="text-sm text-muted-foreground">
                {entry.created_by ? 'Prepared by ' + (entry.preparer ?? '') : translate("Written by the system")}
                {entry.poster && ' · posted by ' + entry.poster}
                {entry.posted_at && ' · ' + dateTime(entry.posted_at)}
                {view.reversedBy && <>  {translate("· reversed by")} <Link className={linkClass} href={base + '?id=' + view.reversedBy.entry_id}>{view.reversedBy.entry_no}</Link></>}
            </p>
            <DataTable label={translate("Journal lines")} rows={lines} rowKey={(l) => l.line_id} empty={translate("No lines.")} columns={[
                { label: translate("Account"), cell: (l) => <Link className={linkClass} href={base + query({ tab: 'gl', account: l.account_code, from: view.yearStart, to: today })}>{l.account_code} {l.account_name}</Link> },
                { label: translate("Department"), cell: (l) => l.department_name ?? '' },
                { label: translate("Memo"), cell: (l) => l.memo ?? '' },
                { label: translate("Debit"), numeric: true, cell: (l) => amount(l.debit) },
                { label: translate("Credit"), numeric: true, cell: (l) => amount(l.credit) },
            ]} footer={<tr><th colSpan={3} className="text-left">{translate("Total")}</th>
                <td data-label={translate("Debit")} className="text-right tabular-nums">{money(lines.reduce((sum, l) => sum + Number(l.debit), 0))}</td>
                <td data-label={translate("Credit")} className="text-right tabular-nums">{money(lines.reduce((sum, l) => sum + Number(l.credit), 0))}</td></tr>} />
            <div className="flex flex-wrap items-center gap-2">
                {view.canPost && <Button onClick={() => act('post')}>{translate("Post entry")}</Button>}
                {view.canDelete && <RowAction kind="delete" label={translate("Delete draft")} onClick={() => confirm(translate("Delete this draft?")) && act('delete')} />}
                {view.canReverse && <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); if (confirm(translate("Post a reversing entry?"))) { reverse.post(base + '/' + entry.entry_id + '/reverse', { preserveScroll: true }); } }}>
                    <Input maxLength={200} placeholder={translate("Why reverse it?")} aria-label={translate("Reason")} value={reverse.data.reason} onChange={(e) => reverse.setData('reason', e.target.value)} />
                    <InputError message={reverse.errors.reason} />
                    <Button variant="secondary" disabled={reverse.processing}>{translate("Reverse")}</Button>
                </form>}
            </div>
        </Panel>
    </>;
}

type Line = { account: string; department_id: string; debit: string; credit: string; memo: string };

function NewEntryForm({ data, today }: { data: NewEntry; today: string }) {
    const blank: Line = { account: '', department_id: '', debit: '', credit: '', memo: '' };
    const form = useForm({ entry_date: today, description: '', lines: Array.from({ length: 6 }, () => ({ ...blank })) });
    const departments: Option[] = data.departments.map((d) => ({ value: d.department_id, label: d.name }));
    const setLine = (index: number, key: keyof Line, value: string) => form.setData('lines', form.data.lines.map((line, i) => i === index ? { ...line, [key]: value } : line));
    const debits = form.data.lines.reduce((sum, l) => sum + (Number(l.debit) || 0), 0);
    const credits = form.data.lines.reduce((sum, l) => sum + (Number(l.credit) || 0), 0);

    return <Panel title={translate("Financials")}>
        <form onSubmit={(e) => { e.preventDefault(); form.post(base, { preserveScroll: true, preserveState: true }); }} className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-[180px_1fr]">
                <Field label={translate("Date")} error={form.errors.entry_date}><Input type="date" required value={form.data.entry_date} onChange={(e) => form.setData('entry_date', e.target.value)} /></Field>
                <Field label={translate("Description")} error={form.errors.description}><Input required maxLength={255} placeholder={translate("For example: Accrue December electricity")} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></Field>
            </div>
            <div className="ui-table-scroll overflow-x-auto rounded-lg border">
                <table className="ui-table w-full text-left text-sm [&_td]:p-2 [&_th]:px-2 [&_th]:py-2">
                    <thead className="border-b bg-muted/40"><tr><th>{translate("Account")}</th><th>{translate("Department")}</th><th>{translate("Debit")}</th><th>{translate("Credit")}</th><th>{translate("Memo")}</th></tr></thead>
                    <tbody>
                        {form.data.lines.map((line, i) => <tr key={i} className="border-b last:border-0">
                            <td><Select aria-label={'Account, line ' + (i + 1)} blank="—" options={data.accounts} value={line.account} onChange={(e) => setLine(i, 'account', e.target.value)} /><InputError message={form.errors[`lines.${i}.account`]} /></td>
                            <td><Select aria-label={'Department, line ' + (i + 1)} blank={translate("Select department…")} options={departments} value={line.department_id} onChange={(e) => setLine(i, 'department_id', e.target.value)} /><InputError message={form.errors[`lines.${i}.department_id`]} /></td>
                            <td><Input className="w-32" aria-label={'Debit, line ' + (i + 1)} type="number" min="0" step="0.01" value={line.debit} onChange={(e) => setLine(i, 'debit', e.target.value)} /><InputError message={form.errors[`lines.${i}.debit`]} /></td>
                            <td><Input className="w-32" aria-label={'Credit, line ' + (i + 1)} type="number" min="0" step="0.01" value={line.credit} onChange={(e) => setLine(i, 'credit', e.target.value)} /><InputError message={form.errors[`lines.${i}.credit`]} /></td>
                            <td><Input aria-label={'Memo, line ' + (i + 1)} maxLength={255} value={line.memo} onChange={(e) => setLine(i, 'memo', e.target.value)} /><InputError message={form.errors[`lines.${i}.memo`]} /></td>
                        </tr>)}
                    </tbody>
                    <tfoot className="border-t"><tr><th colSpan={2}>{translate("Total")}</th><td className="tabular-nums">{money(debits)}</td><td className="tabular-nums">{money(credits)}</td><td /></tr></tfoot>
                </table>
            </div>
            <div className="flex flex-wrap gap-2">
                {form.data.lines.length < 20 && <Button type="button" variant="outline" onClick={() => form.setData('lines', [...form.data.lines, { ...blank }])}>{translate("Add a line")}</Button>}
            </div>
            <InputError message={form.errors.lines} />
            <p className="text-sm text-muted-foreground">{translate("Debits must equal credits. The entry is saved as a Draft; another person with posting rights posts it.")}</p>
            <Button disabled={form.processing}>{translate("Save draft")}</Button>
        </form>
    </Panel>;
}

function AccountForm({ editing, types }: { editing: Partial<Account>; types: string[] }) {
    const existing = !!editing.account_code;
    const form = useForm({
        account_code: editing.account_code ?? '',
        name: editing.name ?? '',
        type: editing.type ?? 'Expense',
        is_cash: String(Number(editing.is_cash ?? 0)),
        is_active: String(Number(editing.is_active ?? 1)),
        description: editing.description ?? '',
    });
    return <Panel title={existing ? 'Edit account: ' + editing.account_code + ' · ' + editing.name : translate("Add account")} actions={<Link className={linkClass + ' text-sm'} href={base + '?tab=accounts'}>{translate("Close")}</Link>}>
        <form onSubmit={(e) => { e.preventDefault(); form.post(base + '/accounts', { preserveScroll: true }); }} className="space-y-3">
            <Field label={translate("Code")} error={form.errors.account_code}><Input required pattern="\d{4,10}" maxLength={10} readOnly={existing} value={form.data.account_code} onChange={(e) => form.setData('account_code', e.target.value)} /></Field>
            <Field label={translate("Name")} error={form.errors.name}><Input required maxLength={128} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
            <Field label={translate("Type")} error={form.errors.type}><Select options={types} value={form.data.type} onChange={(e) => form.setData('type', e.target.value)} /></Field>
            <Field label={translate("Cash or bank account?")} error={form.errors.is_cash}><Select options={[{ value: '0', label: translate("No") }, { value: '1', label: translate("Yes (payments can be made from it)") }]} value={form.data.is_cash} onChange={(e) => form.setData('is_cash', e.target.value)} /></Field>
            <Field label={translate("Status")} error={form.errors.is_active}><Select options={[{ value: '1', label: translate("Active") }, { value: '0', label: translate("Inactive") }]} value={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.value)} /></Field>
            <Field label={translate("Description")} error={form.errors.description}><Input maxLength={255} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></Field>
            <Button disabled={form.processing}>{translate("Save")}</Button>
        </form>
    </Panel>;
}

function ChartOfAccounts({ data, canApprove }: { data: Chart; canApprove: boolean }) {
    let type = '';
    const rows: ReactNode[] = [];
    for (const a of data.accounts) {
        if (a.type !== type) {
            type = a.type;
            rows.push(<tr key={'type-' + type}><td colSpan={5} className="pt-4 font-semibold">{type}</td></tr>);
        }
        rows.push(<tr key={a.account_code} className="border-b align-top">
            <td>{a.account_code}</td>
            <td>
                <Link className={linkClass} href={base + query({ tab: 'gl', account: a.account_code })}>{a.name}</Link>{' '}
                {Number(a.is_cash) ? <StatusBadge status="Cash" /> : null} {Number(a.is_active) ? null : <StatusBadge status="Inactive" />}
                {a.description && <><br /><small className="text-muted-foreground">{a.description}</small></>}
            </td>
            <td>{a.type}</td>
            <td className="text-right tabular-nums">{money(a.balance)}</td>
            <td>{canApprove && <RowActionLink kind="edit" label={'Edit ' + a.account_code + ' ' + a.name} href={base + query({ tab: 'accounts', edit: a.account_code })} />}</td>
        </tr>);
    }

    return <div className="hr-split hr-split-form">
        <Panel title={translate("Financials")} actions={canApprove && <Button asChild size="sm"><Link href={base + '?tab=accounts&edit=new'}>{translate("Add account")}</Link></Button>}>
            <div className="ui-table-scroll overflow-x-auto rounded-lg border">
                <table aria-label={translate("Chart of accounts")} className="ui-table w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                    <thead className="border-b bg-muted/40"><tr><th>{translate("Code")}</th><th>{translate("Account")}</th><th>{translate("Type")}</th><th className="text-right">{translate("Balance")}</th><th /></tr></thead>
                    <tbody>{rows}</tbody>
                </table>
            </div>
        </Panel>
        <div className="space-y-4">
            {data.editing && <FormModal onClose={() => router.visit(base + '?tab=accounts', { preserveScroll: true })}><AccountForm key={data.editing.account_code ?? 'new'} editing={data.editing} types={data.types} /></FormModal>}
            <Panel title={translate("Code ranges")}><p className="text-sm text-muted-foreground">{translate("1 assets · 2 liabilities · 3 equity · 4 revenue · 5 expenses.")}</p></Panel>
        </div>
    </div>;
}

function AccountLedger({ data, from, to }: { data: Ledger; from: string; to: string }) {
    return <Panel title={translate("Financials")}>
        <Filters onSubmit={(f) => router.get(base, { tab: 'gl', account: formText(f, 'account'), from: formText(f, 'from'), to: formText(f, 'to') })}>
            <Select name="account" aria-label={translate("Account")} options={data.accounts} defaultValue={data.account} />
            <label className="grid gap-1 text-sm">{translate("From")}<Input type="date" name="from" defaultValue={from} /></label>
            <label className="grid gap-1 text-sm">{translate("To")}<Input type="date" name="to" defaultValue={to} /></label>
        </Filters>
        <div className="ui-table-scroll overflow-x-auto rounded-lg border">
            <table aria-label={translate("Account ledger")} className="ui-table w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                <thead className="border-b bg-muted/40"><tr><th>{translate("Date")}</th><th>{translate("Entry")}</th><th>{translate("Description")}</th><th className="text-right">{translate("Debit")}</th><th className="text-right">{translate("Credit")}</th><th className="text-right">{translate("Balance")}</th></tr></thead>
                <tbody>
                    <tr className="border-b"><td colSpan={5}><strong>{translate("Opening balance")}</strong></td><td className="text-right tabular-nums"><strong>{money(data.opening)}</strong></td></tr>
                    {data.rows.map((r) => <tr key={r.line_id} className="border-b align-top last:border-0">
                        <td>{date(r.entry_date)}</td>
                        <td><Link className={linkClass} href={base + '?id=' + r.entry_id}>{r.entry_no}</Link><br /><small className="text-muted-foreground">{r.source}</small></td>
                        <td>{r.description}{(r.department_name || r.memo) && <><br /><small className="text-muted-foreground">{[r.department_name, r.memo].filter(Boolean).join(' ')}</small></>}</td>
                        <td className="text-right tabular-nums">{amount(r.debit)}</td>
                        <td className="text-right tabular-nums">{amount(r.credit)}</td>
                        <td className="text-right tabular-nums">{money(r.balance)}</td>
                    </tr>)}
                    {data.rows.length === 0 && <tr><td colSpan={6} className="text-muted-foreground">{translate("No entries in this period.")}</td></tr>}
                </tbody>
            </table>
        </div>
        <p className="text-sm text-muted-foreground">{translate("Balance is debit minus credit. For liabilities, equity and revenue a negative balance is normal.")}</p>
    </Panel>;
}

function JournalList({ data, from, to }: { data: Journal; from: string; to: string }) {
    const filters = { tab: 'journal', from, to, source: data.source, q: data.q };
    return <Panel title={translate("Financials")}>
        <Filters onSubmit={(f) => router.get(base + query({ tab: 'journal', from: formText(f, 'from'), to: formText(f, 'to'), source: formText(f, 'source'), q: formText(f, 'q') }))}>
            <label className="grid gap-1 text-sm">{translate("From")}<Input type="date" name="from" defaultValue={from} /></label>
            <label className="grid gap-1 text-sm">{translate("To")}<Input type="date" name="to" defaultValue={to} /></label>
            <div className="w-48"><Select name="source" aria-label={translate("Source")} blank={translate("All sources")} options={data.sources} defaultValue={data.source} /></div>
            <Input className="w-56" type="search" name="q" defaultValue={data.q} placeholder={translate("Entry no. or description")} aria-label={translate("Search entries")} />
        </Filters>
        <DataTable server={{ page: data.page, pages: data.pages, total: data.total, href: (page) => base + query({ ...filters, page }) }} label={translate("Journal entries")} rows={data.entries} rowKey={(e) => e.entry_id} empty={translate("No journal entries in this period.")} columns={[
            { label: translate("Entry"), cell: (e) => <Link className={linkClass} href={base + '?id=' + e.entry_id}><strong>{e.entry_no}</strong></Link> },
            { label: translate("Date"), cell: (e) => date(e.entry_date) },
            { label: translate("Source"), cell: (e) => e.source },
            { label: translate("Description"), cell: (e) => e.description },
            { label: translate("Amount"), numeric: true, cell: (e) => money(e.amount ?? 0) },
            { label: translate("Status"), cell: (e) => <StatusBadge status={e.status} /> },
        ]} />
    </Panel>;
}

export default function LedgerPage(props: Props) {
    const { tabs, tab, view, data, from, to, today, canApprove } = props;

    return <AppLayout breadcrumbs={[{ title: translate("General ledger"), href: base }]}>
        <Head title={'General Ledger | ' + (view ? view.entry.entry_no : tabs[tab])} />
        <Page title={translate("General ledger")}>
            {/* The module tabs are in main's tab row above the page (components/shell). */}
            <FlashMessage />
            {view ? <EntryView view={view} today={today} />
                : tab === 'new' ? <NewEntryForm data={data as NewEntry} today={today} />
                    : tab === 'accounts' ? <ChartOfAccounts data={data as Chart} canApprove={canApprove} />
                        : tab === 'gl' ? <AccountLedger data={data as Ledger} from={from} to={to} />
                            : <JournalList data={data as Journal} from={from} to={to} />}
        </Page>
    </AppLayout>;
}
