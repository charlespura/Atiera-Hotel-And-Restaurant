import { t as translate } from '@/lib/i18n';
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

type Badge = { tone: string; label: string };

type SignInRequest = {
    request_id: string;
    request_no: string;
    name: string;
    contact: string;
    issue: string;
    message: string | null;
    ip_address: string | null;
    identity: Badge;
    account: Badge[];
    flags: string[];
    status: string;
    resolution_note: string | null;
    resolved_by_name: string | null;
    created_at: string;
    resolved_at: string | null;
};

function IdentityCheck({ row }: { row: SignInRequest }) {
    return (
        <div className="max-w-72 min-w-48 space-y-1">
            <span
                className={`hr-badge hr-badge-${row.identity.tone} rounded-lg! whitespace-normal!`}
            >
                {row.identity.label}
            </span>
            {row.account.length > 0 && (
                <div className="flex flex-wrap gap-1">
                    {row.account.map((badge) => (
                        <span
                            key={badge.label}
                            className={`hr-badge hr-badge-${badge.tone}`}
                        >
                            {badge.label}
                        </span>
                    ))}
                </div>
            )}
            {row.flags.length > 0 && (
                <div>
                    <span className="hr-badge hr-badge-danger">
                        {translate("Check carefully")}</span>
                    <ul className="mt-1 list-disc pl-4 text-muted-foreground">
                        {row.flags.map((flag) => (
                            <li key={flag}>{flag}</li>
                        ))}
                    </ul>
                </div>
            )}
        </div>
    );
}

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
        <FormModal title={translate("Resolve :value1", { value1: row.request_no })} onClose={onClose}>
            <form onSubmit={submit} className="space-y-3">
                <Field label={translate("What was done")}>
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
                    label={translate("Mark resolved")}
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
            <Head title={translate("Sign-in requests")} />
            <div className="space-y-4">
                <PageTitle title={translate("Sign-in requests")} fallback />
                <FlashMessage />
                <Notice>
                    {translate("Anyone can send this form. Confirm who the person is before you reset or unlock an account. A match only means the name and contact are on file, which a coworker could also know.")}</Notice>
                <DataTable
                    label={translate("Sign-in requests")}
                    rows={requests}
                    rowKey={(row) => row.request_id}
                    empty={translate("No sign-in requests.")}
                    columns={[
                        {
                            label: translate("Request"),
                            cell: (row) => (
                                <>
                                    {row.request_no}
                                    <br />
                                    {dateTime(row.created_at)}
                                </>
                            ),
                        },
                        {
                            label: translate("From"),
                            cell: (row) => (
                                <>
                                    {row.name}
                                    <br />
                                    {row.contact}
                                </>
                            ),
                        },
                        {
                            label: translate("Identity check"),
                            cell: (row) => <IdentityCheck row={row} />,
                        },
                        {
                            label: translate("Problem"),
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
                            label: translate("Status"),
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
                            label: translate("Actions"),
                            cell: (row) =>
                                row.status === 'Open' ? (
                                    <RowAction
                                        kind="approve"
                                        label={translate("Mark resolved")}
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
