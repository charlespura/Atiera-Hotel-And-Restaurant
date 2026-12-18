import { t as translate } from '@/lib/i18n';
import { FlashMessage } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Document = {
    document_id: string; title: string; category: string; description: string | null; department_name: string | null;
    access: string; retention_years: number | null; dispose_after: string | null; status: string;
    current_version: number; updated_at: string;
};
type Version = {
    version_id: string; version_no: number; original_name: string; file_size: number;
    note: string | null; uploaded_by_name: string; created_at: string; available: boolean;
};
type Props = {
    canManage: boolean; canManageCategories: boolean; categories: string[]; uploadCategories: string[];
    accessLevels: string[]; departments: { id: string; name: string }[]; status: string; states: string[];
    category: string; search: string; items: Document[]; due: Pick<Document, 'document_id' | 'title' | 'dispose_after'>[];
    view: Document | null; disposalDue: boolean; versions: Version[];
    linked: { matter_id: string; type: string; title: string }[];
};

const base = '/adm/administrative/records';
const select = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const link = 'font-medium underline underline-offset-4';
const allowedFiles = '.pdf,.docx,.jpg,.jpeg,.png';

function recordUrl(id: string) {
    return base + '?id=' + encodeURIComponent(id);
}

function Panel({ title, children }: { title: string; children: ReactNode }) {
    return <Card><CardHeader><CardTitle>{title}</CardTitle></CardHeader><CardContent className="space-y-3">{children}</CardContent></Card>;
}

function Field({ label, error, children }: { label: ReactNode; error?: string; children: ReactNode }) {
    return <label className="grid gap-1.5 text-sm font-medium"><span>{label}</span>{children}<InputError message={error} /></label>;
}

function Select({ options, ...props }: { options: string[] } & React.SelectHTMLAttributes<HTMLSelectElement>) {
    return <select className={select} {...props}>{options.map((option) => <option key={option}>{option}</option>)}</select>;
}

function Upload({ uploadCategories, accessLevels, departments, canManageCategories }: Props) {
    const form = useForm({
        title: '', category: uploadCategories.includes('Other') ? 'Other' : (uploadCategories[0] ?? ''),
        access: 'Department', department_id: '', retention_years: '', description: '', file: null as File | null,
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(base, { forceFormData: true });
    }

    return <Panel title={translate("Add a document")}>
        <form className="space-y-3" onSubmit={submit}>
            <Field label={translate("Title")} error={form.errors.title}>
                <Input required maxLength={200} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
            </Field>
            <Field label={<>{translate("Category")}{canManageCategories && <>  {translate("·")} <a className={link} href="/adm/administrative/record-categories">{translate("Manage categories")}</a></>}</>} error={form.errors.category}>
                <Select required options={uploadCategories} value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} />
            </Field>
            <Field label={translate("Who can see it")} error={form.errors.access}>
                <Select options={accessLevels} value={form.data.access} onChange={(e) => form.setData('access', e.target.value)} />
            </Field>
            <Field label={translate("Department")} error={form.errors.department_id}>
                <select className={select} required={form.data.access === 'Department'} value={form.data.department_id} onChange={(e) => form.setData('department_id', e.target.value)}>
                    <option value="">{form.data.access === 'Department' ? translate("Select department") : translate("Company-wide")}</option>
                    {departments.map((department) => <option key={department.id} value={department.id}>{department.name}</option>)}
                </select>
            </Field>
            <Field label={translate("Keep for (years)")} error={form.errors.retention_years}>
                <Input type="number" min="1" max="100" placeholder={translate("Leave blank to keep permanently")}
                    value={form.data.retention_years} onChange={(e) => form.setData('retention_years', e.target.value)} />
            </Field>
            <Field label={translate("Description")} error={form.errors.description}>
                <Input maxLength={500} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
            </Field>
            <Field label={translate("File (PDF, DOCX or image, up to 10 MB)")} error={form.errors.file}>
                <Input type="file" required accept={allowedFiles} onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
            </Field>
            <Button disabled={form.processing}>{translate("Save to records")}</Button>
        </form>
    </Panel>;
}

function VersionUpload({ target }: { target: string }) {
    const form = useForm({ file: null as File | null, note: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const element = event.currentTarget;
        form.post(target + '/versions', {
            forceFormData: true, preserveScroll: true,
            onSuccess: (page) => {
                if ((page.props.flash as { success?: string } | undefined)?.success) {
                    form.reset();
                    element.reset();
                }
            },
        });
    }

    return <form className="space-y-3" onSubmit={submit}>
        <Field label={translate("New file (PDF, DOCX or image, up to 10 MB)")} error={form.errors.file}>
            <Input type="file" required accept={allowedFiles} onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
        </Field>
        <Field label={translate("What changed")} error={form.errors.note}>
            <Input maxLength={500} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
        </Field>
        <Button disabled={form.processing}>{translate("Save version")}</Button>
    </form>;
}

function Detail({ document, canManage, versions, linked, disposalDue }: Pick<Props, 'canManage' | 'versions' | 'linked' | 'disposalDue'> & { document: Document }) {
    const target = base + '/' + encodeURIComponent(document.document_id);

    return <>
        <Link className={link + ' text-sm'} href={base}>{translate("All documents")}</Link>
        <div className="hr-split hr-split-form">
            <Panel title={document.title}>
                <p className="text-sm"><Badge variant="secondary">{document.status}</Badge>  {translate("· Version")} {document.current_version}</p>
                <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                    <dt className="font-medium">{translate("Category")}</dt><dd>{document.category}</dd>
                    <dt className="font-medium">{translate("Access")}</dt><dd>{document.access}{document.department_name && ' · ' + document.department_name}</dd>
                    <dt className="font-medium">{translate("Retention")}</dt><dd>{document.dispose_after ? 'Dispose after ' + document.dispose_after : translate("Keep permanently")}</dd>
                    {document.description && <><dt className="font-medium">{translate("Description")}</dt><dd>{document.description}</dd></>}
                    {linked.length > 0 && <><dt className="font-medium">{translate("Legal items")}</dt><dd className="grid gap-1">
                        {linked.map((matter) => <Link key={matter.matter_id} className={link}
                            href={'/adm/administrative/legal?id=' + encodeURIComponent(matter.matter_id)}>{matter.type}  {translate("·")} {matter.title}</Link>)}
                    </dd></>}
                </dl>
                <div className="space-y-2">
                    <h2 className="font-semibold">{translate("Versions")}</h2>
                    {versions.length === 0 && <p className="text-sm text-muted-foreground">{translate("No versions recorded.")}</p>}
                    {versions.map((version) => <article key={version.version_id} className="flex flex-wrap items-start justify-between gap-3 rounded-md border p-3 text-sm">
                        <div>
                            <p><strong>v{version.version_no}</strong>  {translate("·")} {version.original_name}  {translate("·")} {Math.round(version.file_size / 1024)} KB</p>
                            <p className="text-muted-foreground">{version.uploaded_by_name}  {translate("·")} {version.created_at}</p>
                            {version.note && <p>{version.note}</p>}
                        </div>
                        {version.available ? <a className={link} target="_blank" rel="noopener" href={base + '/downloads/' + encodeURIComponent(version.version_id)}>{translate("Open file")}</a> :
                            <span className="text-muted-foreground">{translate("Deleted")}</span>}
                    </article>)}
                </div>
            </Panel>
            {canManage && document.status !== 'Disposed' && <Panel title={translate("Manage document")}>
                {document.status === 'Active' && <VersionUpload target={target} />}
                <div className="flex flex-wrap gap-2">
                    <Button type="button" variant="outline" onClick={() => router.post(target + '/archive', { archive: document.status === 'Active' }, { preserveScroll: true })}>
                        {document.status === 'Active' ? translate("Archive") : translate("Restore")}
                    </Button>
                    {disposalDue && <Button type="button" variant="destructive" onClick={() => {
                        if (window.confirm(translate("Dispose of this document and permanently delete its files?"))) {
                            router.post(target + '/dispose', {}, { preserveScroll: true });
                        }
                    }}>{translate("Dispose")}</Button>}
                </div>
            </Panel>}
        </div>
    </>;
}

function Register(props: Props) {
    const { categories, category, search, status, states, items, due, canManage } = props;
    const [filters, setFilters] = useState({ category, q: search, status });

    function filter(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(base, filters, { preserveScroll: true, preserveState: true });
    }

    return <div className={canManage ? 'grid items-start gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]' : ''}>
        <div className="space-y-5">
            {due.length > 0 && <Panel title={translate("Due for disposal")}>
                {due.map((document) => <div key={document.document_id} className="rounded-md border p-3 text-sm">
                    <Link className={link} href={recordUrl(document.document_id)}>{document.title}</Link>
                    <p>{translate("Dispose after")} {document.dispose_after}</p>
                </div>)}
            </Panel>}
            <Panel title={translate("Document register")}>
                <form className="grid items-end gap-3 sm:grid-cols-[1fr_1fr_1fr_auto]" onSubmit={filter}>
                    <Field label={translate("Search")}>
                        <Input maxLength={200} value={filters.q} onChange={(e) => setFilters({ ...filters, q: e.target.value })} />
                    </Field>
                    <Field label={translate("Category")}>
                        <select className={select} value={filters.category} onChange={(e) => setFilters({ ...filters, category: e.target.value })}>
                            <option value="">{translate("All categories")}</option>
                            {categories.map((value) => <option key={value}>{value}</option>)}
                        </select>
                    </Field>
                    <Field label={translate("Status")}>
                        <Select options={states} value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })} />
                    </Field>
                    <Button variant="outline">{translate("Filter")}</Button>
                </form>
                {items.length === 0 && <p className="text-sm text-muted-foreground">{translate("No documents found.")}</p>}
                {items.map((document) => <article key={document.document_id} className="rounded-md border p-3 text-sm">
                    <Link className={link} href={recordUrl(document.document_id)}>{document.title}</Link>
                    <p>{[document.category, document.access, document.department_name, 'v' + document.current_version, document.updated_at?.slice(0, 10)].filter(Boolean).join(' · ')}</p>
                    {document.description && <p className="text-muted-foreground">{document.description}</p>}
                </article>)}
            </Panel>
        </div>
        {canManage && <Upload {...props} />}
    </div>;
}

export default function Records(props: Props) {

    return <>
        <Head title={props.view?.title ?? translate("Documents & records")} />
        <div className="space-y-5">
            <PageTitle title={translate("Documents & records")} fallback />
            <FlashMessage />
            {props.view ? <Detail key={props.view.document_id} document={props.view} {...props} /> : <Register {...props} />}
        </div>
    </>;
}

Records.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
