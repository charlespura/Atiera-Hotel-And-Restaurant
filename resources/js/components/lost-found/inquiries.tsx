import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import {
    DataTable,
    Details,
    EmptyState,
    Field,
    FormModal,
    List,
    ListRow,
    ModalFooter,
    Panel,
    Select,
    StatusBadge,
    StepForm,
    linkClass,
    wasRefused,
} from '@/components/erp';
import type { ServerPages } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Input } from '@/components/ui/input';
import { date } from '@/lib/format';
import { t } from '@/lib/i18n';
import { base, contact, inquiryUrl, itemUrl } from './types';
import type { InquiriesData, Inquiry, ViewInquiry } from './types';

export function InquiryTable({
    label,
    rows,
    empty,
    server,
}: {
    label: string;
    rows: Inquiry[];
    empty?: string;
    server?: ServerPages;
}) {
    return (
        <DataTable
            label={label}
            rows={rows}
            rowKey={(inquiry) => inquiry.inquiry_id}
            empty={empty ?? t('No open inquiries.')}
            server={server}
            columns={[
                {
                    label: t('Lost item'),
                    cell: (inquiry) => (
                        <>
                            <Link
                                className={linkClass}
                                href={inquiryUrl(inquiry.inquiry_id)}
                            >
                                {inquiry.description}
                            </Link>
                            <div className="hr-muted">
                                {inquiry.ref_no} · {inquiry.source}
                            </div>
                        </>
                    ),
                    sort: (inquiry) =>
                        `${inquiry.description} ${inquiry.ref_no}`,
                },
                {
                    label: t('Guest'),
                    cell: (inquiry) => (
                        <>
                            {inquiry.guest_name}
                            <div className="hr-muted">
                                {contact(inquiry.phone, inquiry.email)}
                            </div>
                        </>
                    ),
                    sort: (inquiry) => inquiry.guest_name,
                },
                {
                    label: t('Lost on'),
                    cell: (inquiry) => date(inquiry.lost_on),
                    sort: (inquiry) => inquiry.lost_on,
                },
                {
                    label: t('Status'),
                    cell: (inquiry) => <StatusBadge status={inquiry.status} />,
                },
            ]}
        />
    );
}

/** A new inquiry in two steps: who is asking, then what they lost. */
function NewInquiryForm({
    data: lists,
    onClose,
}: {
    data: InquiriesData;
    onClose: () => void;
}) {
    const form = useForm({
        source: lists.sources[0] ?? 'Front desk',
        guest_name: '',
        email: '',
        phone: '',
        res_no: '',
        category: '',
        description: '',
        lost_place: '',
        lost_on: '',
    });
    const { data, setData, errors } = form;
    return (
        <FormModal title={t('New guest inquiry')} onClose={onClose}>
            <StepForm
                label={t('New guest inquiry')}
                submitLabel={t('Save')}
                errors={errors}
                processing={form.processing}
                onCancel={onClose}
                onFinish={() => form.post(`${base}/inquiries`)}
                steps={[
                    {
                        title: t('The guest'),
                        fields: [
                            'source',
                            'guest_name',
                            'phone',
                            'email',
                            'res_no',
                        ],
                        content: (
                            <>
                                <Field
                                    label={t('Guest name')}
                                    error={errors.guest_name}
                                >
                                    <Input
                                        required
                                        maxLength={128}
                                        value={data.guest_name}
                                        onChange={(event) =>
                                            setData(
                                                'guest_name',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <div className="hr-form-row">
                                    <Field
                                        label={t('Phone')}
                                        error={errors.phone}
                                    >
                                        <Input
                                            required={data.email === ''}
                                            maxLength={40}
                                            value={data.phone}
                                            onChange={(event) =>
                                                setData(
                                                    'phone',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label={t('Email')}
                                        error={errors.email}
                                    >
                                        <Input
                                            type="email"
                                            maxLength={128}
                                            value={data.email}
                                            onChange={(event) =>
                                                setData(
                                                    'email',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                </div>
                                <p className="hr-muted">
                                    {t(
                                        'Enter a phone number, an email, or both.',
                                    )}
                                </p>
                                <div className="hr-form-row">
                                    <Field label={t('Source')}>
                                        <Select
                                            value={data.source}
                                            options={lists.sources}
                                            onChange={(event) =>
                                                setData(
                                                    'source',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label={t('Booking ref (optional)')}
                                        error={errors.res_no}
                                    >
                                        <Input
                                            maxLength={30}
                                            value={data.res_no}
                                            onChange={(event) =>
                                                setData(
                                                    'res_no',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                </div>
                            </>
                        ),
                    },
                    {
                        title: t('The lost item'),
                        fields: [
                            'description',
                            'category',
                            'lost_place',
                            'lost_on',
                        ],
                        content: (
                            <>
                                <Field
                                    label={t('What was lost')}
                                    error={errors.description}
                                >
                                    <textarea
                                        className="hr-input"
                                        rows={3}
                                        maxLength={500}
                                        required
                                        placeholder={t(
                                            'Colour, brand, what is inside…',
                                        )}
                                        value={data.description}
                                        onChange={(event) =>
                                            setData(
                                                'description',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t('Category')}
                                    error={errors.category}
                                >
                                    <Select
                                        value={data.category}
                                        blank={t('Any')}
                                        options={lists.categories}
                                        onChange={(event) =>
                                            setData(
                                                'category',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <div className="hr-form-row">
                                    <Field
                                        label={t('Where lost')}
                                        error={errors.lost_place}
                                    >
                                        <Input
                                            maxLength={160}
                                            value={data.lost_place}
                                            onChange={(event) =>
                                                setData(
                                                    'lost_place',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label={t('Date lost')}
                                        error={errors.lost_on}
                                    >
                                        <Input
                                            type="date"
                                            value={data.lost_on}
                                            onChange={(event) =>
                                                setData(
                                                    'lost_on',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                </div>
                            </>
                        ),
                    },
                ]}
            />
        </FormModal>
    );
}

export function InquiryList({ data }: { data: InquiriesData }) {
    const [adding, setAdding] = useState(false);
    return (
        <>
            <Panel
                title={t('Guest inquiries')}
                actions={
                    <button
                        type="button"
                        className="ui-button ui-button-primary"
                        onClick={() => setAdding(true)}
                    >
                        {t('New guest inquiry')}
                    </button>
                }
            >
                <InquiryTable label={t('Guest inquiries')} rows={data.rows} />
            </Panel>
            {adding && (
                <NewInquiryForm data={data} onClose={() => setAdding(false)} />
            )}
        </>
    );
}

function CloseForm({
    inquiry,
    onClose,
}: {
    inquiry: Inquiry;
    onClose: () => void;
}) {
    const form = useForm({ note: '' });
    return (
        <FormModal title={t('Close as not found')} onClose={onClose}>
            <form
                className="hr-form"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    form.post(`${base}/inquiries/${inquiry.inquiry_id}/close`, {
                        onSuccess: (page) => !wasRefused(page) && onClose(),
                    });
                }}
            >
                <Field
                    label={t('Note to guest (optional)')}
                    error={form.errors.note}
                >
                    <Input
                        maxLength={255}
                        value={form.data.note}
                        onChange={(event) =>
                            form.setData('note', event.target.value)
                        }
                    />
                </Field>
                <ModalFooter
                    onCancel={onClose}
                    label={t('Close inquiry')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

export function InquiryDetail({ view }: { view: ViewInquiry }) {
    const { inquiry, suggestions } = view;
    const [closing, setClosing] = useState(false);
    const open = inquiry.status === 'Open';
    const rows: [ReactNode, ReactNode][] = [
        [t('Guest'), inquiry.guest_name],
        [t('Contact'), contact(inquiry.phone, inquiry.email) || '—'],
        [t('Source'), inquiry.source],
        [t('Category'), inquiry.category || t('Any')],
        [t('Place'), inquiry.lost_place || '—'],
        [t('Lost on'), date(inquiry.lost_on)],
    ];
    if (inquiry.close_note) {
        rows.push([t('Notes'), inquiry.close_note]);
    }
    return (
        <>
            <PageTitle
                title={t('Lost & Found | :value1', { value1: inquiry.ref_no })}
            />
            <p>
                <Link className={linkClass} href={`${base}?tab=inquiries`}>
                    {t('← Guest inquiries')}
                </Link>
            </p>
            <Panel
                title={
                    <span className="flex flex-wrap items-center gap-2">
                        {inquiry.description}{' '}
                        <StatusBadge status={inquiry.status} />
                    </span>
                }
                actions={
                    open && (
                        <button
                            type="button"
                            className="ui-button ui-button-secondary"
                            onClick={() => setClosing(true)}
                        >
                            {t('Close as not found')}
                        </button>
                    )
                }
            >
                <Details items={rows} />
            </Panel>
            {open && (
                <Panel title={t('Possible matches in storage')}>
                    {suggestions.length === 0 ? (
                        <EmptyState>
                            {t('No matching items found yet.')}
                        </EmptyState>
                    ) : (
                        <List label={t('Possible matches in storage')}>
                            {suggestions.map((item) => (
                                <ListRow
                                    key={item.item_id}
                                    title={
                                        <Link
                                            className={linkClass}
                                            href={itemUrl(item.item_id)}
                                        >
                                            {item.description}
                                        </Link>
                                    }
                                    sub={`${item.tag_no} · ${item.category}`}
                                    end={
                                        item.status === 'In storage' ? (
                                            <button
                                                type="button"
                                                className="ui-button ui-button-secondary"
                                                onClick={() =>
                                                    router.post(
                                                        `${base}/${item.item_id}/match`,
                                                        {
                                                            inquiry_id:
                                                                inquiry.inquiry_id,
                                                        },
                                                    )
                                                }
                                            >
                                                {t('Match')}
                                            </button>
                                        ) : (
                                            <StatusBadge status={item.status} />
                                        )
                                    }
                                />
                            ))}
                        </List>
                    )}
                </Panel>
            )}
            {closing && (
                <CloseForm
                    inquiry={inquiry}
                    onClose={() => setClosing(false)}
                />
            )}
        </>
    );
}
