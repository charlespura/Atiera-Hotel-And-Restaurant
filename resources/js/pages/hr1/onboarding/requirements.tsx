import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Document = {
    document_id: string; application_id: string; reference_no: string; stage: string; applicant: string;
    title: string; doc_type: string; document_label: string; id_number: string | null; file_path: string | null;
    status: string; remarks: string | null; updated_at: string;
};
type Status = { value: string; label: string };
type Props = { counts: Record<string, number>; documents: Document[]; status: string; statuses: Status[] };

const base = '/hr1/onboarding/requirements';
const datetime = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium', timeStyle: 'short' });

function dateLabel(value: string) {
    if (!value || value.startsWith('0000')) return '-';
    return datetime.format(new Date(value.replace(' ', 'T') + (value.includes('+') || value.endsWith('Z') ? '' : '+08:00')));
}

function ReviewDocument({ document }: { document: Document }) {
    const verifyForm = useForm({ document_id: document.document_id, decision: 'verify', status: document.status, remarks: '' });
    const rejectForm = useForm({ document_id: document.document_id, decision: 'reject', status: document.status, remarks: '' });
    const waiveForm = useForm({ document_id: document.document_id, decision: 'waive', status: document.status, remarks: '' });
    const canReview = document.stage !== 'Hired' && !['Verified', 'Waived'].includes(document.status);
    const busy = verifyForm.processing || rejectForm.processing || waiveForm.processing;

    function setRemarks(value: string) {
        verifyForm.setData('remarks', value);
        rejectForm.setData('remarks', value);
        waiveForm.setData('remarks', value);
    }

    if (!canReview) return <Badge variant="secondary">{document.status}</Badge>;

    return <div className="space-y-2">
        <Input aria-label="Review remarks" maxLength={255} placeholder={document.status === 'Submitted' ? 'Remarks' : 'Reason or note'}
            value={rejectForm.data.remarks} onChange={(event) => setRemarks(event.target.value)} />
        <InputError message={rejectForm.errors.remarks ?? verifyForm.errors.remarks ?? waiveForm.errors.remarks} />
        <div className="flex flex-wrap gap-2">
            {document.file_path && <Button size="sm" disabled={busy} onClick={() => verifyForm.post(base + '/review', { preserveScroll: true })}>Verify</Button>}
            {document.file_path && <Button size="sm" variant="outline" disabled={busy} onClick={() => rejectForm.post(base + '/review', { preserveScroll: true })}>Reject</Button>}
            <Button size="sm" variant="outline" disabled={busy} onClick={() => waiveForm.post(base + '/review', { preserveScroll: true })}>Waive</Button>
        </div>
    </div>;
}
export default function Requirements(props: Props) {
    const flash = usePage<{ flash?: { success?: string; danger?: string } }>().props.flash;

    return <>
        <Head title="Pre-employment requirements" />
        <div className="space-y-4">
            <header>
                <p className="text-sm text-muted-foreground">HR1 / Onboarding</p>
                <PageTitle title="Pre-employment requirements" fallback />
                <p className="mt-1 text-sm text-muted-foreground">Applicants upload these after accepting an offer. Review, reject, or waive each requirement.</p>
            </header>
            {flash?.success && <div role="status" className="rounded-md border border-green-600/30 bg-green-600/10 p-3 text-sm">{flash.success}</div>}
            {flash?.danger && <div role="alert" className="rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm">{flash.danger}</div>}
            <Card>
                <CardHeader><CardTitle>Documents</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <nav className="flex flex-wrap gap-2" aria-label="Filter requirements">
                        {props.statuses.map((item) => <Link key={item.value}
                            className={'rounded-full border px-3 py-1.5 text-sm ' + (props.status === item.value ? 'bg-primary text-primary-foreground' : 'hover:bg-muted')}
                            href={base + '?status=' + encodeURIComponent(item.value)}>
                            {item.label}<span className="ml-2 rounded-full bg-background/50 px-1.5 py-0.5 text-xs">{props.counts[item.value] ?? 0}</span>
                        </Link>)}
                    </nav>
                    {props.documents.length === 0 ? <p className="py-5 text-sm text-muted-foreground">Nothing here.</p> : <div className="ui-table-scroll overflow-x-auto">
                        <table className="ui-table w-full min-w-[980px] text-left text-sm">
                            <thead><tr className="border-b text-muted-foreground">
                                <th className="p-2 font-medium">Applicant</th><th className="p-2 font-medium">Requirement</th>
                                <th className="p-2 font-medium">ID number</th><th className="p-2 font-medium">File</th>
                                <th className="p-2 font-medium">Updated</th><th className="p-2 font-medium">Review</th>
                            </tr></thead>
                            <tbody>{props.documents.map((document) => <tr key={document.document_id} className="border-b align-top last:border-0">
                                <td className="p-2"><Link className="font-medium underline underline-offset-4" href={'/hr1/applicants/application?id=' + encodeURIComponent(document.application_id)}>{document.applicant}</Link>
                                    <span className="block text-xs text-muted-foreground">{document.title} - {document.reference_no}</span></td>
                                <td className="p-2">{document.document_label}<span className="block text-xs text-muted-foreground">{document.status}</span></td>
                                <td className="p-2">{document.id_number || '-'}</td>
                                <td className="p-2">{document.file_path
                                    ? <a className="underline underline-offset-4" href={'/hr1/applicants/file?document=' + encodeURIComponent(document.document_id)} target="_blank" rel="noopener">Open</a>
                                    : <span className="text-muted-foreground">-</span>}</td>
                                <td className="p-2">{dateLabel(document.updated_at)}</td>
                                <td className="w-[280px] p-2"><ReviewDocument document={document} /></td>
                            </tr>)}</tbody>
                        </table>
                    </div>}
                </CardContent>
            </Card>
        </div>
    </>;
}

Requirements.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;