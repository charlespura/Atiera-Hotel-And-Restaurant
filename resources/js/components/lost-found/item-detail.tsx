import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    Details,
    EmptyState,
    List,
    ListRow,
    Notice,
    Panel,
    StatusBadge,
    Steps,
    linkClass,
} from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { date, dateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import {
    DisposeForm,
    MoveForm,
    ReasonForm,
    ReceiveForm,
    ReleaseForm,
} from './item-forms';
import { base, contact, inquiryUrl } from './types';
import type { LostItem, Rights, ViewItem } from './types';

type FormName =
    | 'receive'
    | 'move'
    | 'release'
    | 'unmatch'
    | 'propose-disposal'
    | 'dispose';

/** Where the item is on its way back to the owner, or to disposal. */
function Progress({ item }: { item: LostItem }) {
    const disposal = ['For disposal', 'Disposed'].includes(item.status);
    const word = (status: string) => t(status, undefined, 'status');
    const steps = [
        word('Reported'),
        word('In storage'),
        ...(disposal
            ? [word('For disposal'), word('Disposed')]
            : [word('Matched'), t('Returned to the owner')]),
    ];
    const current = {
        Reported: 0,
        'In storage': 1,
        Matched: 2,
        'For disposal': 2,
    }[item.status];
    return (
        <Steps
            label={t('Progress')}
            steps={steps}
            current={current ?? steps.length}
        />
    );
}

/** What to do now, in one sentence, with one main button; the less common actions are beside it. */
function NextStep({
    view,
    rights,
    onOpen,
}: {
    view: ViewItem;
    rights: Rights;
    onOpen: (form: FormName) => void;
}) {
    const { item } = view;
    const { canManage, canDispose, myUserId } = rights;
    const button = (form: FormName, label: string, primary = false) => (
        <button
            type="button"
            className={`ui-button ${primary ? 'ui-button-primary' : 'ui-button-secondary'}`}
            onClick={() => onOpen(form)}
        >
            {label}
        </button>
    );
    const move = button('move', t('Move storage'));
    let text: ReactNode;
    let actions: ReactNode = null;
    switch (item.status) {
        case 'Reported':
            text = canManage
                ? t('Check the item, then receive it into storage.')
                : t(
                      'Write :tag on a tag and bring the item to the Lost & Found desk.',
                      { tag: item.tag_no },
                  );
            actions =
                canManage && button('receive', t('Receive into storage'), true);
            break;
        case 'In storage':
            text = t(
                'Kept at :place until :date. Match it with a guest’s inquiry to return it.',
                {
                    place: item.storage_location ?? '—',
                    date: date(item.hold_until),
                },
            );
            actions = canManage && (
                <>
                    {move}
                    {button('propose-disposal', t('Propose disposal'))}
                </>
            );
            break;
        case 'Matched':
            text = t(
                'The owner is :name. Check their claim code, then release the item.',
                { name: item.owner_name ?? '—' },
            );
            actions = canManage && (
                <>
                    {button('release', t('Release to owner'), true)}
                    <button
                        type="button"
                        className="ui-button ui-button-secondary"
                        onClick={() =>
                            router.post(
                                `${base}/${item.item_id}/resend-code`,
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        {t('New claim code')}
                    </button>
                    {move}
                    {button('unmatch', t('Wrong match'))}
                </>
            );
            break;
        case 'For disposal': {
            const mine = item.disposal_proposed_by === myUserId;
            text =
                canDispose && !mine
                    ? t(
                          'Someone asked to dispose of this item. Approve it, or keep the item longer.',
                      )
                    : t(
                          'Waiting for another person to decide on the disposal.',
                      );
            actions =
                canDispose &&
                !mine &&
                button('dispose', t('Decide on disposal'), true);
            break;
        }
        case 'Claimed':
            text = t('Picked up by :name.', {
                name: item.claimant_name ?? '—',
            });
            break;
        case 'Shipped':
            text = t('Sent by :courier, tracking number :number.', {
                courier: item.courier ?? '—',
                number: item.tracking_no ?? '—',
            });
            break;
        default:
            text = t('Disposed of: :method. Witness: :witness.', {
                method: item.disposal_method ?? '—',
                witness: item.disposal_witness ?? '—',
            });
    }
    const done = ['Claimed', 'Shipped', 'Disposed'].includes(item.status);
    return (
        <Notice tone={done ? 'success' : 'info'}>
            <p className="font-semibold">{text}</p>
            {actions && <div className="hr-actions mt-3">{actions}</div>}
        </Notice>
    );
}

/** Guests who may own the item: those who stayed in the room, and the inquiries that look alike. */
function FindOwner({ view }: { view: ViewItem }) {
    const { item, roomGuests, suggestions } = view;
    const post = (action: string, values: Record<string, string>) =>
        router.post(`${base}/${item.item_id}/${action}`, values, {
            preserveScroll: true,
        });
    return (
        <Panel title={t('Find the owner')}>
            <h3 className="hr-label">{t('Open guest inquiries')}</h3>
            {suggestions.length === 0 ? (
                <EmptyState>{t('No matching open inquiries yet.')}</EmptyState>
            ) : (
                <List label={t('Open guest inquiries')}>
                    {suggestions.map((inquiry) => (
                        <ListRow
                            key={inquiry.inquiry_id}
                            title={
                                <Link
                                    className={linkClass}
                                    href={inquiryUrl(inquiry.inquiry_id)}
                                >
                                    {inquiry.guest_name} · {inquiry.ref_no}
                                </Link>
                            }
                            sub={inquiry.description}
                            end={
                                item.status === 'In storage' && (
                                    <button
                                        type="button"
                                        className="ui-button ui-button-secondary"
                                        onClick={() =>
                                            post('match', {
                                                inquiry_id: inquiry.inquiry_id,
                                            })
                                        }
                                    >
                                        {t('Match')}
                                    </button>
                                )
                            }
                        />
                    ))}
                </List>
            )}
            {roomGuests.length > 0 && (
                <>
                    <h3 className="hr-label">
                        {t('Recent guests in this room')}
                    </h3>
                    <List label={t('Recent guests in this room')}>
                        {roomGuests.map((guest) => (
                            <ListRow
                                key={guest.reservation_id}
                                title={guest.guest_name}
                                sub={`${guest.res_no} · ${date(guest.arrival)} – ${date(guest.departure)}`}
                                end={
                                    <button
                                        type="button"
                                        className="ui-button ui-button-secondary"
                                        onClick={() =>
                                            post('inquiry-from-stay', {
                                                reservation_id:
                                                    guest.reservation_id,
                                            })
                                        }
                                    >
                                        {t('Create inquiry')}
                                    </button>
                                }
                            />
                        ))}
                    </List>
                </>
            )}
        </Panel>
    );
}

function ItemDetails({ view, rights }: { view: ViewItem; rights: Rights }) {
    const { item } = view;
    const file = (kind: string) => `${base}/${item.item_id}/file/${kind}`;
    const rows: [ReactNode, ReactNode][] = [
        [t('Category'), item.category],
        [t('Found at'), item.place_label || item.found_area],
        [t('Found on'), dateTime(item.found_at)],
        [t('Finder'), item.finder_name ?? t('Staff')],
    ];
    if (item.storage_location) {
        rows.push([
            t('Storage'),
            [
                item.storage_location,
                item.seal_no &&
                    t('Seal :value1 (with :value2)', {
                        value1: item.seal_no,
                        value2: item.second_custodian ?? '—',
                    }),
                item.fin_receipt_no &&
                    t('FIN receipt :value1', { value1: item.fin_receipt_no }),
            ]
                .filter(Boolean)
                .join(' · '),
        ]);
    }
    if (item.hold_until) {
        rows.push([t('Hold until'), date(item.hold_until)]);
    }
    if (item.inquiry_id && item.inquiry_ref) {
        rows.push([
            t('Matched inquiry'),
            <>
                <Link className={linkClass} href={inquiryUrl(item.inquiry_id)}>
                    {item.inquiry_ref}
                </Link>{' '}
                · {contact(item.owner_name, item.owner_phone, item.owner_email)}
            </>,
        ]);
    }
    if (item.disposal_reason) {
        rows.push([t('Disposal reason'), item.disposal_reason]);
    }
    if (item.notes) {
        rows.push([t('Notes'), item.notes]);
    }
    return (
        <Panel title={t('Item details')}>
            {item.photo_path && (
                <a
                    href={file('photo')}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="lf-photo"
                >
                    <img
                        src={file('photo')}
                        alt={t('Photo of :tag', { tag: item.tag_no })}
                        loading="lazy"
                    />
                </a>
            )}
            <Details items={rows} />
            {item.authorization_path &&
                (rights.canManage || rights.canDispose) && (
                    <a
                        className={linkClass}
                        href={file('letter')}
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        {t('Authorization letter ↗')}
                    </a>
                )}
        </Panel>
    );
}

export function ItemDetail({
    view,
    rights,
}: {
    view: ViewItem;
    rights: Rights;
}) {
    const { item } = view;
    const [open, setOpen] = useState<FormName | null>(null);
    const close = () => setOpen(null);
    return (
        <>
            <PageTitle
                title={t('Lost & Found | :value1', { value1: item.tag_no })}
            />
            <p>
                <Link className={linkClass} href={base}>
                    {t('← Lost & Found')}
                </Link>
            </p>
            <Panel
                title={
                    <span className="flex flex-wrap items-center gap-2">
                        {item.description} <StatusBadge status={item.status} />
                    </span>
                }
            >
                <Progress item={item} />
                <NextStep view={view} rights={rights} onOpen={setOpen} />
            </Panel>
            {rights.canManage &&
                ['Reported', 'In storage'].includes(item.status) && (
                    <FindOwner view={view} />
                )}
            <div className="hr-grid hr-grid-2">
                <ItemDetails view={view} rights={rights} />
                <Panel title={t('Chain of custody')}>
                    <ol className="hr-timeline">
                        {view.events.map((event) => (
                            <li key={event.event_id}>
                                <strong>
                                    {t(event.action, undefined, 'status')}
                                </strong>
                                {event.note && <div>{event.note}</div>}
                                <time dateTime={event.created_at}>
                                    {dateTime(event.created_at)} ·{' '}
                                    {event.who ?? t('System')}
                                </time>
                            </li>
                        ))}
                    </ol>
                </Panel>
            </div>
            {open === 'receive' && <ReceiveForm item={item} onClose={close} />}
            {open === 'move' && <MoveForm item={item} onClose={close} />}
            {open === 'release' && <ReleaseForm view={view} onClose={close} />}
            {(open === 'unmatch' || open === 'propose-disposal') && (
                <ReasonForm item={item} action={open} onClose={close} />
            )}
            {open === 'dispose' && <DisposeForm item={item} onClose={close} />}
        </>
    );
}
