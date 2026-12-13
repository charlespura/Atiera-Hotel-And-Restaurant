import { RowAction } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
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
        <CardHeader><CardTitle>{template ? 'Edit template' : 'Add template'}</CardTitle></CardHeader>
        <CardContent>
            <form className="space-y-4" onSubmit={(event) => {
                event.preventDefault();
                form.post(base, { preserveScroll: true });
            }}>
                <input type="hidden" name="template_id" value={form.data.template_id} />
                <label className="block space-y-1 text-sm">
                    <span>Task</span>
                    <Input required maxLength={200} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                </label>
                <div className="grid gap-3 sm:grid-cols-3">
                    <label className="block space-y-1 text-sm">
                        <span>Owner</span>
                        <select className={control} value={form.data.owner_area} onChange={(event) => form.setData('owner_area', event.target.value)}>
                            {props.areas.map((area) => <option key={area} value={area}>{area}</option>)}
                        </select>
                    </label>
                    <label className="block space-y-1 text-sm">
                        <span>Due (days after hire)</span>
                        <Input type="number" min="0" max="180" value={form.data.days_after_hire} onChange={(event) => form.setData('days_after_hire', event.target.value)} />
                    </label>
                    <label className="block space-y-1 text-sm">
                        <span>Order</span>
                        <Input type="number" value={form.data.sort_order} onChange={(event) => form.setData('sort_order', event.target.value)} />
                    </label>
                </div>
                <label className="block space-y-1 text-sm">
                    <span>Department</span>
                    <select className={control} value={form.data.department_id} onChange={(event) => form.setData('department_id', event.target.value)}>
                        <option value="">Every department</option>
                        {props.departments.map((department) => <option key={department.department_id} value={department.department_id}>{department.name}</option>)}
                    </select>
                </label>
                <label className="block space-y-1 text-sm">
                    <span>Related page (optional)</span>
                    <Input placeholder="/hr3/shift/assign-shift.php" value={form.data.action_url} onChange={(event) => form.setData('action_url', event.target.value)} />
                    <span className="block text-xs text-muted-foreground">Use a legacy .php page address, such as /hr3/shift/assign-shift.php.</span>
                </label>
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={form.data.is_active} onChange={(event) => form.setData('is_active', event.target.checked)} />
                    Active for future hires
                </label>
                <div className="flex flex-wrap gap-2">
                    <Button disabled={form.processing}>Save template</Button>
                    <Link className="rounded-md border px-3 py-2 text-sm" href={base}>Cancel</Link>
                </div>
            </form>
        </CardContent>
    </Card>;
}

export default function Templates(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string; warning?: string; info?: string } }>().props.flash;

    return <>
        <Head title="Onboarding templates" />
        <div className="space-y-4">
            <header className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p className="text-sm text-muted-foreground">HR1 / Onboarding</p>
                    <PageTitle title="Onboarding templates" fallback />
                    <p className="mt-1 text-sm text-muted-foreground">Active templates are copied to new hires; edits do not change existing checklists.</p>
                </div>
                <div className="flex gap-3">
                    <Link className="text-sm underline underline-offset-4" href="/hr1/onboarding/tasks">Onboarding tasks</Link>
                    {!props.creating && !props.editing && <Link className="rounded-md bg-primary px-3 py-2 text-sm text-primary-foreground" href={base + '?new=1'}>Add template</Link>}
                </div>
            </header>
            {(flash?.success || flash?.info) && <div role="status" className="rounded-md border p-3 text-sm">{flash.success ?? flash.info}</div>}
            {(flash?.danger || flash?.warning) && <div role="alert" className="rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm">{flash.danger ?? flash.warning}</div>}

            {(props.creating || props.editing) && <TemplateForm props={props} />}

            <Card>
                <CardHeader><CardTitle>Checklist templates</CardTitle></CardHeader>
                <CardContent>
                    {props.templates.length === 0 ? <p className="py-4 text-sm text-muted-foreground">No templates yet.</p> : <div className="ui-table-scroll overflow-x-auto">
                        <table className="ui-table w-full min-w-[780px] text-left text-sm">
                            <thead><tr className="border-b text-muted-foreground">
                                <th className="p-2 font-medium">Order</th><th className="p-2 font-medium">Task</th>
                                <th className="p-2 font-medium">Owner</th><th className="p-2 font-medium">Due</th>
                                <th className="p-2 font-medium">Department</th><th className="p-2 font-medium">Status</th><th className="p-2 font-medium" />
                            </tr></thead>
                            <tbody>{props.templates.map((template) => <tr key={template.template_id} className="border-b align-top last:border-0">
                                <td className="p-2">{template.sort_order}</td>
                                <td className="p-2">{template.title}{template.action_url && <span className="block text-xs text-muted-foreground">{template.action_url}</span>}</td>
                                <td className="p-2">{template.owner_area}</td>
                                <td className="p-2">Day {template.days_after_hire}</td>
                                <td className="p-2">{template.department_name ?? 'Every department'}</td>
                                <td className="p-2">{Boolean(template.is_active) ? <Badge>Active</Badge> : <Badge variant="secondary">Archived</Badge>}</td>
                                <td className="p-2">
                                    <div className="flex gap-2">
                                        <Link className="rounded-md border px-2 py-1 text-xs underline-offset-4 hover:underline" href={base + '?edit=' + encodeURIComponent(template.template_id)}>Edit</Link>
                                        <DeleteTemplate template={template} />
                                    </div>
                                </td>
                            </tr>)}</tbody>
                        </table>
                    </div>}
                </CardContent>
            </Card>
        </div>
    </>;
}

function DeleteTemplate({ template }: { template: Template }) {
    const form = useForm({ template_id: template.template_id });
    return <form onSubmit={(event) => {
        event.preventDefault();
        if (window.confirm('Delete this template? Existing tasks will be kept.')) {
            form.post(base + '/delete');
        }
    }}>
        <RowAction kind="delete" disabled={form.processing} />
    </form>;
}

Templates.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
