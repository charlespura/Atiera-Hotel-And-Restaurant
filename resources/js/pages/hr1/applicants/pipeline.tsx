import { t as translate } from '@/lib/i18n';
import { EmptyState } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head } from '@inertiajs/react';
import { type ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Posting = { posting_id: string; title: string; status: string };
type Application = {
    application_id: string; reference_no: string; stage: string; created_at: string;
    name: string; title: string; department_name: string | null; has_knockout_flags: boolean;
};
type Props = {
    byStage: Record<string, Application[]>;
    postingId: string;
    postings: Posting[];
    total: number;
    search: string;
    showClosed: boolean;
    scope: string | null;
};

const base = '/hr1/applicants/pipeline';
const openStages = ['New', 'Screening', 'Shortlisted', 'Assessment', 'Interview', 'Offer'];
const closedStages = ['Hired', 'Rejected', 'Withdrawn'];
const date = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', month: 'short', day: 'numeric', year: 'numeric' });

function dateLabel(value: string) {
    return date.format(new Date(value.replace(' ', 'T') + '+08:00'));
}

function ApplicantCard({ application }: { application: Application }) {
    const href = '/hr1/applicants/application.php?id=' + encodeURIComponent(application.application_id);
    return <a href={href} className="block rounded-lg border p-3 text-sm transition-colors hover:bg-muted/60">
        <strong className="block">{application.name}</strong>
        <span className="mt-1 block text-muted-foreground">{application.title}  {translate("·")} {application.department_name ?? '—'}</span>
        <span className="mt-1 block text-xs text-muted-foreground">{application.reference_no}  {translate("·")} {dateLabel(application.created_at)}
            {application.has_knockout_flags && <span className="text-destructive">  {translate("· ⚠ knock-out answer")}</span>}
        </span>
    </a>;
}

function StageBoard({ stages, byStage }: { stages: string[]; byStage: Props['byStage'] }) {
    return <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        {stages.map((stage) => <Card key={stage} className="min-w-0">
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center justify-between text-base">
                    <span>{stage}</span><Badge variant="secondary">{byStage[stage]?.length ?? 0}</Badge>
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-2">
                {(byStage[stage] ?? []).map((application) => <ApplicantCard key={application.application_id} application={application} />)}
                {(byStage[stage] ?? []).length === 0 && <EmptyState>{translate("Empty")}</EmptyState>}
            </CardContent>
        </Card>)}
    </div>;
}

export default function Pipeline(props: Props) {
    return <>
        <Head title={translate("Applicant pipeline")} />
        <div className="space-y-5">
            <header>
                <PageTitle title={translate("Applicant pipeline")} fallback />
                <p className="mt-1 text-sm text-muted-foreground">{props.total}  {translate("application(s) · screening, interviews, offers, and hiring")}</p>
            </header>

            <Card>
                <CardContent className="pt-6">
                    <form method="get" action={base} className="flex flex-wrap items-end gap-3">
                        <label className="grid min-w-56 flex-1 gap-1.5 text-sm font-medium">
                            <span>{translate("Job posting")}</span>
                            <select name="posting" defaultValue={props.postingId} className="hr-input h-9">
                                <option value="">{translate("All postings")}</option>
                                {props.postings.map((posting) => <option key={posting.posting_id} value={posting.posting_id}>{posting.title} ({posting.status})</option>)}
                            </select>
                        </label>
                        <label className="grid min-w-56 flex-1 gap-1.5 text-sm font-medium">
                            <span>{translate("Search")}</span>
                            <input name="q" defaultValue={props.search} placeholder={translate("Name, email or application reference")} className="hr-input h-9 font-normal" />
                        </label>
                        <label className="flex h-9 items-center gap-2 text-sm">
                            <input type="checkbox" name="closed" value="1" defaultChecked={props.showClosed} />
                            {translate("Show hired / rejected / withdrawn")}</label>
                        <Button type="submit">{translate("Filter")}</Button>
                    </form>
                    {props.scope === 'own' && <p className="mt-3 text-sm text-muted-foreground">{translate("You see applicants whose interviews you are assigned to.")}</p>}
                </CardContent>
            </Card>

            <StageBoard stages={openStages} byStage={props.byStage} />
            {props.showClosed && <StageBoard stages={closedStages} byStage={props.byStage} />}
        </div>
    </>;
}

Pipeline.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
