import { t as translate } from '@/lib/i18n';
import { RowAction, RowActionLink, FlashMessage, FormModal, DataTable, ManageTypesLink } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Competency = { competency_id: string; name: string; category: string; description: string | null; positions: number };
type Props = { competencies: Competency[]; editing: Competency | null; canManage: boolean; categories: string[];
    positions: Array<{ position_id: string; title: string }>; position: string; required: Record<string, number>; levels: Record<string, string> };
const base = '/hr2/competency/library';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';

function CompetencyForm({ props }: { props: Props }) {
    const form = useForm({ action: 'save_competency', position: props.position, competency_id: props.editing?.competency_id ?? '',
        name: props.editing?.name ?? '', category: props.editing?.category ?? (props.categories.includes('Core') ? 'Core' : props.categories[0] ?? ''),
        description: props.editing?.description ?? '' });
    return <Card><CardHeader><CardTitle>{props.editing ? translate("Edit competency") : translate("Add competency")}</CardTitle></CardHeader><CardContent>
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(base, { preserveScroll: true }); }}>
            <label className="block space-y-1 text-sm"><span>{translate("Name")}</span><Input required maxLength={128} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} /></label>
            <label className="block space-y-1 text-sm"><span>{translate("Category")}<ManageTypesLink href="/hr2/competency/categories" permission="competency.manage" /></span><select required className={control} value={form.data.category} onChange={(event) => form.setData('category', event.target.value)}><option value="">{translate("Choose category")}</option>{props.categories.map((category) => <option key={category}>{category}</option>)}</select></label>
            <label className="block space-y-1 text-sm"><span>{translate("Description")}</span><textarea className={control} rows={4} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} /></label>
            {Object.values(form.errors).map((message, i) => <p key={i} role="alert" className="text-sm text-destructive">{message}</p>)}
            <div className="flex gap-3"><Button disabled={form.processing}>{translate("Save competency")}</Button>{props.editing && <Link className="self-center text-sm underline" href={base + (props.position ? '?position=' + encodeURIComponent(props.position) : '')}>{translate("Cancel")}</Link>}</div>
        </form>
    </CardContent></Card>;
}

function DeleteCompetency({ id, position }: { id: string; position: string }) {
    const form = useForm({ action: 'delete_competency', competency_id: id, position });
    return <form onSubmit={(event) => { event.preventDefault(); if (window.confirm(translate("Delete this competency and its ratings? Its position requirements and all employee ratings are deleted too."))) form.post(base); }}>
        <RowAction kind="delete" type="submit" disabled={form.processing} />
    </form>;
}

function RequiredLevels({ props }: { props: Props }) {
    const form = useForm({ action: 'save_requirements', position: props.position,
        level: Object.fromEntries(props.competencies.map((row) => [row.competency_id, String(props.required[row.competency_id] ?? 0)])) });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(base, { preserveScroll: true }); }}>
        {props.competencies.map((row) => <label key={row.competency_id} className="grid gap-2 border-b pb-3 text-sm sm:grid-cols-2"><span>{row.name} <small className="text-muted-foreground">{row.category}</small></span>
            {props.canManage ? <select className={control} value={form.data.level[row.competency_id]} onChange={(event) => form.setData('level', { ...form.data.level, [row.competency_id]: event.target.value })}>{Object.entries(props.levels).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select> : <span>{props.levels[String(props.required[row.competency_id] ?? 0)]}</span>}
        </label>)}
        {props.canManage && <Button disabled={form.processing}>{translate("Save required levels")}</Button>}
    </form>;
}

export default function Library(props: Props) {
    return <><Head title={translate("Competency library")} /><div className="space-y-6">
        <header><PageTitle title={translate("Competency library")} fallback /><p className="text-sm text-muted-foreground">{translate("Skills and behaviors the hotel expects")}</p><Link className="text-sm underline" href="/hr2/competency/assessments">{translate("Competency assessments")}</Link></header>
        <FlashMessage />
        <div className="hr-split hr-split-form">
            <div className="space-y-6"><Card><CardHeader><CardTitle>{translate("Competencies")}</CardTitle></CardHeader><CardContent><div className="ui-table-scroll overflow-x-auto"><DataTable label={translate("Competencies")} rows={props.competencies} rowKey={(row) => String(row.competency_id)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Competency"), cell: (row) => <><strong>{row.name}</strong><p className="text-muted-foreground">{row.description}</p></> },
    { label: translate("Category"), cell: (row) => row.category },
    { label: translate("Used by"), cell: (row) => <>{row.positions}  {translate("position(s)")}</> },
    ...(props.canManage ? [{ label: translate("Actions"), cell: (row: NonNullable<typeof props.competencies>[number]) => <><div className="flex items-center gap-3"><RowActionLink kind="edit" href={base + '?edit=' + encodeURIComponent(row.competency_id) + '&position=' + encodeURIComponent(props.position)} /><DeleteCompetency id={row.competency_id} position={props.position} /></div></> }] : []),
]} />{props.competencies.length === 0 && <p className="py-4 text-sm text-muted-foreground">{translate("No competencies yet.")}</p>}</div></CardContent></Card>
            <Card><CardHeader><CardTitle>{translate("Required levels by position")}</CardTitle></CardHeader><CardContent className="space-y-4"><label className="block space-y-1 text-sm"><span>{translate("Position")}</span><select className={control} value={props.position} onChange={(event) => router.get(base, { position: event.target.value }, { preserveScroll: true })}><option value="">{translate("Choose position")}</option>{props.positions.map((position) => <option key={position.position_id} value={position.position_id}>{position.title}</option>)}</select></label>
                {props.position && <RequiredLevels key={props.position + JSON.stringify(props.required) + props.competencies.map((row) => row.competency_id).join(',')} props={props} />}
            </CardContent></Card></div>
            {props.canManage && <CompetencyForm key={'new' + props.position} props={{ ...props, editing: null }} />}
            {props.canManage && props.editing && <FormModal onClose={() => router.visit(base + (props.position ? '?position=' + encodeURIComponent(props.position) : ''), { preserveScroll: true })}><CompetencyForm key={props.editing.competency_id + props.position} props={props} /></FormModal>}
        </div>
    </div></>;
}
Library.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
