import { t as translate } from '@/lib/i18n';
import { RowAction, RowActionLink, FlashMessage, FormModal, DataTable } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Department = { department_id: string; name: string };
type Template = {
    template_id: string; title: string; owner_area: string; days_after_hire: number | string;
    department_id: string; department_name: string | null; action_url: string | null;
    sort_order: number | string; is_active: boolean | number;
};
type Props = {
    templates: Template[]; departments: Department[]; areas: string[];
    editing: Template | null; creating: boolean;
};

const base = '/hr1/onboarding/templates';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';

function TemplateForm({ props }: { props: Props }) {
    const template = props.editing;
    const form = useForm({
        template_id: template?.template_id ?? '',
        title: template?.title ?? '',
        owner_area: template?.owner_area ?? 'HR1',
        days_after_hire: String(template?.days_after_hire ?? 1),
        department_id: template?.department_id ?? '',
        action_url: template?.action_url ?? '',
        sort_order: String(template?.sort_order ?? 200),
        is_active: template ? Boolean(template.is_active) : true,
    });

    return <Card>
        <CardHeader><CardTitle>{template ? translate("Edit template") : translate("Add template")}</CardTitle></CardHeader>
        <CardContent>
            <form className="space-y-4" onSubmit={(event) => {
                event.preventDefault();
                form.post(base, { preserveScroll: true });
            }}>
                <input type="hidden" name="template_id" value={form.data.template_id} />
                <label className="block space-y-1 text-sm">
                    <span>{translate("Task")}</span>
                    <Input required maxLength={200} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                </label>
                <div className="grid gap-3 sm:grid-cols-3">
                    <label className="block space-y-1 text-sm">
                        <span>{translate("Owner")}</span>
                        <select className={control} value={form.data.owner_area} onChange={(event) => form.setData('owner_area', event.target.value)}>
                            {props.areas.map((area) => <option key={area} value={area}>{area}</option>)}
                        </select>
                    </label>
                    <label className="block space-y-1 text-sm">
                        <span>{translate("Due (days after hire)")}</span>
                        <Input type="number" min="0" max="180" value={form.data.days_after_hire} onChange={(event) => form.setData('days_after_hire', event.target.value)} />
                    </label>
                    <label className="block space-y-1 text-sm">
                        <span>{translate("Order")}</span>
                        <Input type="number" value={form.data.sort_order} onChange={(event) => form.setData('sort_order', event.target.value)} />
                    </label>
                </div>
                <label className="block space-y-1 text-sm">
                    <span>{translate("Department")}</span>
                    <select className={control} value={form.data.department_id} onChange={(event) => form.setData('department_id', event.target.value)}>
                        <option value="">{translate("Every department")}</option>
                        {props.departments.map((department) => <option key={department.department_id} value={department.department_id}>{department.name}</option>)}
                    </select>
                </label>
                <label className="block space-y-1 text-sm">
                    <span>{translate("Related page (optional)")}</span>
                    <Input placeholder={translate("/hr3/shift/assign-shift.php")} value={form.data.action_url} onChange={(event) => form.setData('action_url', event.target.value)} />
                    <span className="block text-xs text-muted-foreground">{translate("Use a legacy .php page address, such as /hr3/shift/assign-shift.php.")}</span>
                </label>
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={form.data.is_active} onChange={(event) => form.setData('is_active', event.target.checked)} />
                    {translate("Active for future hires")}</label>
                <div className="flex flex-wrap gap-2">
                    <Button disabled={form.processing}>{translate("Save template")}</Button>
                    <Link className="ui-button ui-button-secondary" href={base}>{translate("Cancel")}</Link>
                </div>
            </form>
        </CardContent>
    </Card>;
}

export default function Templates(props: Props) {

    return <>
        <Head title={translate("Onboarding templates")} />
        <div className="space-y-4">
            <header className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <PageTitle title={translate("Onboarding templates")} fallback />
                    <p className="mt-1 text-sm text-muted-foreground">{translate("Active templates are copied to new hires; edits do not change existing checklists.")}</p>
                </div>
                <div className="flex gap-3">
                    <Link className="text-sm underline underline-offset-4" href="/hr1/onboarding/tasks">{translate("Onboarding tasks")}</Link>
                    {!props.creating && !props.editing && <Link className="ui-button ui-button-primary" href={base + '?new=1'}>{translate("Add template")}</Link>}
                </div>
            </header>
            <FlashMessage />

            {(props.creating || props.editing) && <FormModal onClose={() => router.visit(base, { preserveScroll: true })}><TemplateForm props={props} /></FormModal>}

            <Card>
                <CardHeader><CardTitle>{translate("Checklist templates")}</CardTitle></CardHeader>
                <CardContent>
                    {props.templates.length === 0 ? <p className="py-4 text-sm text-muted-foreground">{translate("No templates yet.")}</p> : <DataTable label={translate("Checklist templates")} rows={props.templates} rowKey={(template) => String(template.template_id)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Order"), cell: (template) => template.sort_order },
    { label: translate("Task"), cell: (template) => <>{template.title}{template.action_url && <span className="block text-xs text-muted-foreground">{template.action_url}</span>}</> },
    { label: translate("Owner"), cell: (template) => template.owner_area },
    { label: translate("Due"), cell: (template) => <>{translate("Day")} {template.days_after_hire}</> },
    { label: translate("Department"), cell: (template) => template.department_name ?? 'Every department' },
    { label: translate("Status"), cell: (template) => template.is_active ? <Badge>{translate("Active")}</Badge> : <Badge variant="secondary">{translate("Archived")}</Badge> },
    { label: translate("Actions"), cell: (template) => <><div className="flex gap-2">
                                        <RowActionLink kind="edit" href={base + '?edit=' + encodeURIComponent(template.template_id)} />
                                        <DeleteTemplate template={template} />
                                    </div></> },
]} />}
                </CardContent>
            </Card>
        </div>
    </>;
}

function DeleteTemplate({ template }: { template: Template }) {
    const form = useForm({ template_id: template.template_id });
    return <form onSubmit={(event) => {
        event.preventDefault();
        if (window.confirm(translate("Delete this template? Existing tasks will be kept."))) {
            form.post(base + '/delete');
        }
    }}>
        <RowAction kind="delete" disabled={form.processing} />
    </form>;
}

Templates.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
