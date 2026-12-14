import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import {
    DataTable,
    Field,
    FlashMessage,
    FormModal,
    ModalFooter,
    Notice,
    RowAction,
    StatusBadge,
} from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { dateTime } from '@/lib/format';

type SignInRequest = {
    request_id: string;
    request_no: string;
    name: string;
    contact: string;
    issue: string;
    message: string | null;
    status: string;
    resolution_note: string | null;
    resolved_by_name: string | null;
    created_at: string;
    resolved_at: string | null;
};

function ResolveForm({
    row,
    onClose,
}: {
    row: SignInRequest;
    onClose: () => void;
}) {
    const form = useForm({ request_id: row.request_id, note: '' });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post('/shared/helpdesk/sign-in-requests', {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <FormModal title={`Resolve ${row.request_no}`} onClose={onClose}>
            <form onSubmit={submit} className="space-y-3">
                <Field label="What was done">
                    <Input
                        required
                        maxLength={500}
                        value={form.data.note}
                        onChange={(event) =>
                            form.setData('note', event.target.value)
                        }
                    />
                </Field>
                <ModalFooter
                    onCancel={onClose}
                    processing={form.processing}
                    label="Mark resolved"
                />
            </form>
        </FormModal>
    );
}

export default function SignInRequests({
    requests,
    issues,
}: {
    requests: SignInRequest[];
    issues: Record<string, string>;
}) {
    const [resolving, setResolving] = useState<SignInRequest | null>(null);

    return (
        <>
            <Head title="Sign-in requests" />
            <div className="space-y-4">
                <PageTitle title="Sign-in requests" fallback />
                <FlashMessage />
                <Notice>
                    Anyone can send this form. Confirm who the person is before
                    you reset or unlock an account.
                </Notice>
                <DataTable
                    label="Sign-in requests"
                    rows={requests}
                    rowKey={(row) => row.request_id}
                    empty="No sign-in requests."
                    columns={[
                        {
                            label: 'Request',
                            cell: (row) => (
                                <>
                                    {row.request_no}
                                    <br />
                                    {dateTime(row.created_at)}
                                </>
                            ),
                        },
                        {
                            label: 'From',
                            cell: (row) => (
                                <>
                                    {row.name}
                                    <br />
                                    {row.contact}
                                </>
                            ),
                        },
                        {
                            label: 'Problem',
                            cell: (row) => (
                                <>
                                    {issues[row.issue] ?? row.issue}
                                    {row.message && (
                                        <p className="whitespace-pre-line text-muted-foreground">
                                            {row.message}
                                        </p>
                                    )}
                                </>
                            ),
                        },
                        {
                            label: 'Status',
                            cell: (row) => (
                                <>
                                    <StatusBadge status={row.status} />
                                    {row.resolution_note && (
                                        <p className="text-muted-foreground">
                                            {row.resolution_note}
                                            {row.resolved_by_name &&
                                                ` (${row.resolved_by_name})`}
                                        </p>
                                    )}
                                </>
                            ),
                        },
                        {
                            label: 'Actions',
                            cell: (row) =>
                                row.status === 'Open' ? (
                                    <RowAction
                                        kind="approve"
                                        label="Mark resolved"
                                        onClick={() => setResolving(row)}
                                    />
                                ) : null,
                        },
                    ]}
                />
                {resolving && (
                    <ResolveForm
                        key={resolving.request_id}
                        row={resolving}
                        onClose={() => setResolving(null)}
                    />
                )}
            </div>
        </>
    );
}

SignInRequests.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
