import { t as translate } from '@/lib/i18n';
import { FlashMessage, DataTable, Pills } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm } from '@inertiajs/react';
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
        <Input aria-label={translate("Review remarks")} maxLength={255} placeholder={document.status === 'Submitted' ? translate("Remarks") : translate("Reason or note")}
            value={rejectForm.data.remarks} onChange={(event) => setRemarks(event.target.value)} />
        <InputError message={rejectForm.errors.remarks ?? verifyForm.errors.remarks ?? waiveForm.errors.remarks} />
        <div className="flex flex-wrap gap-2">
            {document.file_path && <Button size="sm" disabled={busy} onClick={() => verifyForm.post(base + '/review', { preserveScroll: true })}>{translate("Verify")}</Button>}
            {document.file_path && <Button size="sm" variant="outline" disabled={busy} onClick={() => rejectForm.post(base + '/review', { preserveScroll: true })}>{translate("Reject")}</Button>}
            <Button size="sm" variant="outline" disabled={busy} onClick={() => waiveForm.post(base + '/review', { preserveScroll: true })}>{translate("Waive")}</Button>
        </div>
    </div>;
}
export default function Requirements(props: Props) {

    return <>
        <Head title={translate("Pre-employment requirements")} />
        <div className="space-y-4">
            <header><PageTitle title={translate("Pre-employment requirements")} fallback /></header>
            <FlashMessage />
            <Card>
                <CardHeader><CardTitle>{translate("Pre-employment requirements")}</CardTitle><p>{translate("Applicants upload these after accepting an offer")}</p></CardHeader>
                <CardContent className="space-y-4">
                    <Pills label={translate("Filter requirements")} current={props.status} items={props.statuses.map((item) => ({ value: item.value, label: item.label, count: props.counts[item.value] ?? 0, href: base + '?status=' + encodeURIComponent(item.value) }))} />
                    <DataTable label={translate("Pre-employment requirements")} rows={props.documents} rowKey={(document) => document.document_id} empty={translate("Nothing here.")} columns={[
                        { label: translate("Applicant"), cell: (document) => <><Link className="hr-link font-medium" href={'/hr1/applicants/application?id=' + encodeURIComponent(document.application_id)}>{document.applicant}</Link><span className="block text-xs text-muted-foreground">{document.title} - {document.reference_no}</span></> },
                        { label: translate("Requirement"), cell: (document) => <>{document.document_label}<span className="block text-xs text-muted-foreground">{document.status}</span></> },
                        { label: translate("ID number"), cell: (document) => document.id_number || '-' },
                        { label: translate("File"), cell: (document) => document.file_path ? <a className="hr-link" href={'/hr1/applicants/file?document=' + encodeURIComponent(document.document_id)} target="_blank" rel="noopener">{translate("Open")}</a> : <span className="text-muted-foreground">-</span> },
                        { label: translate("Updated"), cell: (document) => dateLabel(document.updated_at), sort: (document) => document.updated_at },
                        { label: translate("Review"), cell: (document) => <div className="w-[280px]"><ReviewDocument document={document} /></div> },
                    ]} />
                </CardContent>
            </Card>
        </div>
    </>;
}

Requirements.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;