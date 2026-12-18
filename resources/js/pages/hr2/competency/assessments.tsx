import { t as translate } from '@/lib/i18n';
import { FlashMessage } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Rating = { level: number; assessor_type: string; assessed_at: string };
type Props = {
    employee: { employee_id: string; full_name: string; department_name: string | null; position_title: string | null };
    employees: Array<{ employee_id: string; full_name: string; department_name: string | null }>;
    assessorType: string; scope: string; showGapReport: boolean;
    rows: Array<{ competency_id: string; name: string; category: string; required_level: number | null }>;
    latest: Record<string, { self?: Rating; official?: Rating }>;
    gapReport: Array<{ employee_id: string; name: string; position_title: string | null; required: number; gaps: number }>;
};
const base = '/hr2/competency/assessments';
const control = 'rounded-md border bg-background px-3 py-2 text-sm';

function AssessmentForm({ props }: { props: Props }) {
    const form = useForm({ employee: props.employee.employee_id, notes: '',
        level: Object.fromEntries(props.rows.map((row) => [row.competency_id, ''])) });
    return <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(base, { preserveScroll: true, onSuccess: () => form.reset() }); }}>
        <div className="ui-table-scroll overflow-x-auto"><table className="ui-table w-full text-left text-sm"><thead><tr className="border-b">{['Competency', 'Required', 'Self', 'Manager / HR', 'Gap', 'Your rating (' + props.assessorType + ')'].map((heading) => <th key={heading} className="p-2">{heading}</th>)}</tr></thead><tbody>
            {props.rows.map((row) => {
                const ratings = props.latest[row.competency_id];
                const current = ratings?.official?.level ?? ratings?.self?.level;
                const gap = row.required_level && current !== undefined ? row.required_level - current : null;
                return <tr key={row.competency_id} className="border-b"><td className="p-2">{row.name}<p className="text-xs text-muted-foreground">{row.category}</p></td>
                    <td className="p-2">{row.required_level ?? '—'}</td><td className="p-2">{ratings?.self?.level ?? '—'}</td><td className="p-2">{ratings?.official?.level ?? '—'}</td>
                    <td className="p-2">{gap === null ? row.required_level ? translate("Pending") : '—' : gap > 0 ? <span className="text-destructive">{translate("Below by")} {gap}</span> : translate("Meets requirement")}</td>
                    <td className="p-2"><select aria-label={'Your rating for ' + row.name} className={control} value={form.data.level[row.competency_id]} onChange={(event) => form.setData('level', { ...form.data.level, [row.competency_id]: event.target.value })}><option value="">—</option>{[1, 2, 3, 4, 5].map((level) => <option key={level}>{level}</option>)}</select></td>
                </tr>;
            })}
        </tbody></table>{props.rows.length === 0 && <p className="py-4 text-muted-foreground">{translate("No competencies have been added to the library.")}</p>}</div>
        <label className="block space-y-1 text-sm"><span>{translate("Notes")}</span><Input maxLength={500} placeholder={translate("Evidence or examples (optional)")} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} /></label>
        {Object.values(form.errors).map((message, i) => <p role="alert" key={i} className="text-sm text-destructive">{message}</p>)}
        <Button disabled={form.processing}>{translate("Save ratings")}</Button>
        <p className="text-sm text-muted-foreground">{translate("Gaps use the latest manager/HR rating, or the self-rating if no one else has rated yet. Close gaps with")} <a className="underline" href="/hr2/learning/courses.php">{translate("courses")}</a>  {translate("and")} <a className="underline" href="/hr2/training/sessions.php">{translate("training sessions")}</a>.</p>
    </form>;
}

export default function Assessments(props: Props) {
    return <><Head title={translate("Competency assessments")} /><div className="space-y-6">
        <header className="flex flex-wrap items-center justify-between gap-3"><PageTitle title={translate("Competency assessments")} fallback /><Link className="text-sm underline" href="/hr2/competency/library">{translate("Competency library")}</Link></header>
        <FlashMessage />
        <div className={'grid items-start gap-6 ' + (props.showGapReport ? 'xl:grid-cols-[minmax(0,1fr)_320px]' : '')}>
            <Card><CardHeader><CardTitle>{props.employee.full_name}</CardTitle><p className="text-sm text-muted-foreground">{props.employee.position_title || translate("No position")}  {translate("·")} {props.employee.department_name || translate("No department")}</p>
                {props.scope !== 'own' && <select aria-label={translate("Employee")} className={control} value={props.employee.employee_id} onChange={(event) => router.get(base, { employee: event.target.value })}>{props.employees.map((employee) => <option key={employee.employee_id} value={employee.employee_id}>{employee.full_name}  {translate("·")} {employee.department_name || translate("No department")}</option>)}</select>}
            </CardHeader><CardContent><AssessmentForm key={props.employee.employee_id} props={props} /></CardContent></Card>
            {props.showGapReport && <Card><CardHeader><CardTitle>{translate("Gap report")}</CardTitle><p className="text-sm text-muted-foreground">{props.scope === 'all' ? translate("All departments") : translate("Your department")}</p></CardHeader><CardContent className="space-y-3">
                {props.gapReport.map((row) => <Link key={row.employee_id} href={base + '?employee=' + encodeURIComponent(row.employee_id)} className="block rounded border p-3 text-sm"><strong>{row.name}</strong><p className="text-muted-foreground">{row.position_title}  {translate("·")} {translate(':count of :total required competencies below level', { count: row.gaps, total: row.required })}</p></Link>)}
                {props.gapReport.length === 0 && <p className="text-sm text-muted-foreground">{translate("No gaps found. Set required levels in the library, then rate employees.")}</p>}
            </CardContent></Card>}
        </div>
    </div></>;
}
Assessments.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
