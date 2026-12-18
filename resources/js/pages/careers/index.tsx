import { t as translate } from '@/lib/i18n';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import CareersLayout from '@/layouts/careers-layout';

type Job = {
    posting_id: string; title: string; description: string; qualifications: string; screening_questions: string | null;
    location: string | null; show_salary: boolean; opens_at: string; closes_at: string | null; department_id: string;
    department_name: string | null; contract_name: string | null; salary_min: number | null; salary_max: number | null;
};
type Applicant = { first_name: string; email_verified_at: string | null; resume_path?: string | null };
type Props = {
    jobs: Job[]; selected: Job | null; filters: { query: string; department: string; type: string; sort: string };
    departments: Record<string, string>; types: string[]; appliedPostingIds: string[]; quickApplyPostingIds: string[]; applicant: Applicant | null;
    facts: { benefits: string[]; courses: number; departments: number };
};
const money = (value: number | null) => value === null ? '' : new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', maximumFractionDigits: 0 }).format(value);

function QuickApply({ job }: { job: Job }) {
    const form = useForm({ posting_id: job.posting_id, quick: true, answers: {} as Record<string, string>, remember: false });
    return <form onSubmit={(event) => { event.preventDefault(); form.post('/careers/apply', { preserveScroll: true }); }}>
        <button disabled={form.processing} className="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground">{translate("Quick apply")}</button>
    </form>;
}

export default function CareersIndex(props: Props) {
    const page = usePage<{ flash?: { success?: string; info?: string; warning?: string; danger?: string } }>();
    const [q, setQ] = useState(props.filters.query);
    const [dept, setDept] = useState(props.filters.department);
    const [type, setType] = useState(props.filters.type);
    const [sort, setSort] = useState(props.filters.sort);
    const applied = new Set(props.appliedPostingIds);
    const quickReady = Boolean(props.selected && props.quickApplyPostingIds.includes(props.selected.posting_id));
    const search = (event: React.FormEvent) => {
        event.preventDefault();
        router.get('/careers', { q, dept, type, sort }, { preserveState: true, replace: true });
    };
    return <>
        <Head title={translate("Careers")} />
        <main className="mx-auto max-w-7xl space-y-6 p-4 md:p-6">
            {page.props.flash?.success && <p role="status" className="rounded border p-3 text-sm">{page.props.flash.success}</p>}
            {page.props.flash?.info && <p role="status" className="rounded border p-3 text-sm">{page.props.flash.info}</p>}
            {page.props.flash?.warning && <p role="status" className="rounded border p-3 text-sm">{page.props.flash.warning}</p>}
            {page.props.flash?.danger && <p role="alert" className="rounded border border-destructive p-3 text-sm">{page.props.flash.danger}</p>}
            <section className="rounded-xl border bg-card p-5 md:p-8">
                <p className="text-sm font-medium text-primary">ATIERA Hotel &amp; Restaurant</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight">{translate("Find your next role at ATIERA")}</h1>
                <p className="mt-2 max-w-2xl text-muted-foreground">{translate("Hotel and restaurant careers in guest service, kitchen, housekeeping, and operations.")}</p>
                <form onSubmit={search} className="mt-6 grid gap-3 md:grid-cols-[2fr_1fr_1fr_auto]">
                    <label className="grid gap-1 text-sm"><span>{translate("Job or skill")}</span><input className="h-10 rounded-md border bg-background px-3" value={q} onChange={(e) => setQ(e.target.value)} placeholder={translate("Search open roles")} /></label>
                    <label className="grid gap-1 text-sm"><span>{translate("Department")}</span><select className="h-10 rounded-md border bg-background px-3" value={dept} onChange={(e) => setDept(e.target.value)}><option value="">{translate("All departments")}</option>{Object.entries(props.departments).map(([id, name]) => <option key={id} value={id}>{name}</option>)}</select></label>
                    <label className="grid gap-1 text-sm"><span>{translate("Job type")}</span><select className="h-10 rounded-md border bg-background px-3" value={type} onChange={(e) => setType(e.target.value)}><option value="">{translate("All job types")}</option>{props.types.map((item) => <option key={item}>{item}</option>)}</select></label>
                    <button className="self-end rounded-md bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground">{translate("Search")}</button>
                </form>
            </section>
            <section className="grid gap-6 lg:grid-cols-[minmax(280px,0.9fr)_minmax(0,1.4fr)]">
                <div className="space-y-3">
                    <div className="flex items-center justify-between gap-3"><h2 className="font-semibold">{props.jobs.length}  {translate("open role")}{props.jobs.length === 1 ? '' : 's'}</h2><label className="text-sm">{translate("Sort")} <select className="ml-1 rounded border bg-background p-1" value={sort} onChange={(e) => { setSort(e.target.value); router.get('/careers', { q, dept, type, sort: e.target.value }, { preserveState: true }); }}><option value="newest">{translate("Newest")}</option><option value="closing">{translate("Closing soon")}</option></select></label></div>
                    {props.jobs.map((job) => <Link key={job.posting_id} href={'/careers?id=' + encodeURIComponent(job.posting_id)} className={'block rounded-lg border p-4 hover:border-primary ' + (props.selected?.posting_id === job.posting_id ? 'border-primary bg-primary/5' : '')}>
                        <div className="flex items-start justify-between gap-3"><div><h3 className="font-semibold">{job.title}</h3><p className="mt-1 text-sm text-muted-foreground">{translate("ATIERA ·")} {job.department_name || 'Hotel & Restaurant'}</p></div>{applied.has(job.posting_id) && <span className="rounded-full bg-emerald-100 px-2 py-1 text-xs text-emerald-900">{translate("Applied")}</span>}</div>
                        <p className="mt-3 text-sm text-muted-foreground">{job.location || 'Manila'}  {translate("·")} {job.contract_name || translate("Full time")}</p>
                        {job.show_salary && job.salary_min && <p className="mt-1 text-sm">{money(job.salary_min)} – {money(job.salary_max)}  {translate("per month")}</p>}
                    </Link>)}
                    {props.jobs.length === 0 && <div className="rounded-lg border p-6 text-center text-sm text-muted-foreground">{translate("No open jobs match these filters.")}</div>}
                </div>
                <section className="min-h-80 rounded-lg border p-5 md:p-7">
                    {props.selected ? <>
                        <p className="text-sm text-muted-foreground">{props.selected.department_name || 'ATIERA Hotel & Restaurant'}  {translate("·")} {props.selected.location || 'Manila'}</p>
                        <h2 className="mt-1 text-2xl font-semibold">{props.selected.title}</h2>
                        <p className="mt-2 text-sm">{props.selected.contract_name || translate("Full time")}{props.selected.show_salary && props.selected.salary_min ? ' · ' + money(props.selected.salary_min) + '–' + money(props.selected.salary_max) + ' per month' : ''}</p>
                        <div className="mt-5 whitespace-pre-wrap text-sm leading-6">{props.selected.description}</div>
                        <h3 className="mt-5 font-semibold">{translate("What you bring")}</h3><div className="mt-2 whitespace-pre-wrap text-sm leading-6">{props.selected.qualifications}</div>
                        <div className="mt-6 flex flex-wrap gap-3">
                            {applied.has(props.selected.posting_id) ? <Link className="rounded-md border px-4 py-2 text-sm" href="/careers/my-applications">{translate("View my applications")}</Link>
                                : props.applicant?.email_verified_at ? quickReady ? <QuickApply job={props.selected} /> : <Link className="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground" href={'/careers/apply?posting=' + encodeURIComponent(props.selected.posting_id)}>{translate("Apply for this job")}</Link>
                                : <Link className="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground" href={'/careers/account?next=' + encodeURIComponent('/careers/apply?posting=' + props.selected.posting_id)}>{translate("Sign in to apply")}</Link>}
                            {props.applicant?.email_verified_at && <Link className="rounded-md border px-4 py-2 text-sm" href={'/careers/apply?posting=' + encodeURIComponent(props.selected.posting_id)}>{translate("Full application")}</Link>}
                        </div>
                    </> : <div className="grid h-full min-h-72 place-items-center text-center text-sm text-muted-foreground">{translate("Select a job to see the details.")}</div>}
                </section>
            </section>
            <aside className="rounded-lg border bg-muted/30 p-5"><h2 className="font-semibold">{translate("Work with us")}</h2><p className="mt-1 text-sm text-muted-foreground">{props.facts.departments}  {translate("departments ·")} {props.facts.courses}  {translate("published training courses")}</p><ul className="mt-3 flex flex-wrap gap-2">{props.facts.benefits.map((benefit) => <li key={benefit} className="rounded-full border bg-background px-3 py-1 text-xs">{benefit}</li>)}</ul></aside>
        </main>
    </>;
}
CareersIndex.layout = (page: ReactNode) => <CareersLayout>{page}</CareersLayout>;