import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { EmptyState, StatusBadge, query } from '@/components/erp';
import { Counter } from '@/components/erp/choices';
import { dateTime, money, whole } from '@/lib/format';
import { t, tc } from '@/lib/i18n';
import type { ShownLine } from './order-lines';
import { base, placeOf } from './types';
import type { Bill } from './types';

function LineRow({
    line,
    canChange,
    open,
    onChange,
    onOpen,
    onVoid,
}: {
    line: ShownLine;
    canChange: boolean;
    open: boolean;
    onChange: (qty: number) => void;
    onOpen: () => void;
    onVoid: () => void;
}) {
    const saved = !line.line_id.startsWith('new-');
    const editable =
        canChange && !line.sent_at && line.kitchen_status === 'New';
    const name = (
        <>
            <span className="pos-line-name">
                {!editable && `${line.qty} × `}
                {line.name}
                {line.qr_order_id && (
                    <span className="hr-badge hr-badge-info">{t('QR')}</span>
                )}
            </span>
            {line.notes && <small>{line.notes}</small>}
        </>
    );
    return (
        <li
            className={
                line.kitchen_status === 'Void' ? 'pos-line is-void' : 'pos-line'
            }
        >
            {editable && saved ? (
                <button
                    type="button"
                    className="pos-line-main"
                    title={t('Change the note or the quantity')}
                    onClick={onOpen}
                >
                    {name}
                </button>
            ) : (
                <div className="pos-line-main">{name}</div>
            )}
            {editable ? (
                <Counter
                    small
                    label={line.name}
                    value={Number(line.qty)}
                    min={saved ? 0 : Number(line.qty)}
                    max={saved ? 50 : Number(line.qty)}
                    onChange={onChange}
                />
            ) : (
                (open || line.kitchen_status === 'Void') && (
                    <span className="pos-line-status">
                        <StatusBadge
                            status={
                                line.kitchen_status === 'New'
                                    ? 'Sent'
                                    : line.kitchen_status
                            }
                        />
                        {canChange && line.kitchen_status !== 'Void' && (
                            <button
                                type="button"
                                className="hr-link"
                                onClick={onVoid}
                            >
                                {t('Void')}
                            </button>
                        )}
                    </span>
                )
            )}
            <span className="pos-line-amount">
                {money(Number(line.qty) * Number(line.unit_price))}
            </span>
        </li>
    );
}

function Total({
    label,
    amount,
    minus = false,
}: {
    label: ReactNode;
    amount: number;
    minus?: boolean;
}) {
    return (
        <div>
            <dt>{label}</dt>
            <dd>
                {minus && '−'}
                {money(amount)}
            </dd>
        </div>
    );
}

/** The bill: its dishes, what comes off, the total, and what to do next. */
export function BillPanel({
    bill,
    lines,
    busy,
    canChange,
    onChange,
    onOpen,
    onVoid,
    children,
}: {
    bill: Bill;
    lines: ShownLine[];
    busy: boolean;
    canChange: boolean;
    onChange: (line: ShownLine, qty: number) => void;
    onOpen: (line: ShownLine) => void;
    onVoid: (line: ShownLine) => void;
    children?: ReactNode;
}) {
    const { order, loyalty, people } = bill;
    const open = order.status === 'Open';
    const benefit = Number(order.benefit_vat) + Number(order.benefit_discount);
    return (
        <section className="hr-card pos-bill" aria-label={t('Bill')}>
            <header>
                <Link
                    className="ui-icon-button"
                    href={`${base}${query({ outlet: order.outlet_id })}`}
                    aria-label={t('Tables and orders')}
                    title={t('Tables and orders')}
                >
                    <ArrowLeft aria-hidden="true" />
                </Link>
                <div>
                    <h2>{placeOf(order)}</h2>
                    <p className="hr-muted">
                        {[
                            order.order_no,
                            tc(':count guest|:count guests', order.covers),
                            order.table_name || order.room_no
                                ? order.guest_name
                                : null,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </div>
                {!open && <StatusBadge status={order.status} />}
                {order.source !== 'Staff' && (
                    <span className="hr-badge hr-badge-info">
                        {t('Guest order')}
                    </span>
                )}
            </header>
            {lines.length === 0 ? (
                <EmptyState>{t('Tap a dish to add it.')}</EmptyState>
            ) : (
                <ul className="pos-lines">
                    {lines.map((line) => (
                        <LineRow
                            key={line.line_id}
                            line={line}
                            canChange={canChange}
                            open={open}
                            onChange={(qty) => onChange(line, qty)}
                            onOpen={() => onOpen(line)}
                            onVoid={() => onVoid(line)}
                        />
                    ))}
                </ul>
            )}
            <div className="pos-foot">
                <dl className="pos-totals" data-busy={busy || undefined}>
                    <Total
                        label={t('Subtotal')}
                        amount={Number(order.subtotal)}
                    />
                    {Number(order.discount) > 0 && (
                        <Total
                            minus
                            label={t('Discount: :reason', {
                                reason: order.discount_reason ?? '',
                            })}
                            amount={Number(order.discount)}
                        />
                    )}
                    {benefit > 0 && (
                        <>
                            <Total
                                minus
                                label={t('Senior/PWD: no VAT')}
                                amount={Number(order.benefit_vat)}
                            />
                            <Total
                                minus
                                label={t('Senior/PWD: 20% off (:names)', {
                                    names: people
                                        .map((person) => person.full_name)
                                        .join(', '),
                                })}
                                amount={Number(order.benefit_discount)}
                            />
                        </>
                    )}
                    {Number(order.points_used) > 0 && (
                        <Total
                            minus
                            label={t('Loyalty points (:points)', {
                                points: whole(order.points_used),
                            })}
                            amount={Number(order.points_discount)}
                        />
                    )}
                    {Number(order.service_charge) > 0 && (
                        <Total
                            label={t('Service charge')}
                            amount={Number(order.service_charge)}
                        />
                    )}
                    <div className="pos-total">
                        <dt>{t('Total (VAT incl.)')}</dt>
                        <dd>{money(order.total)}</dd>
                    </div>
                </dl>
                {!open && order.closed_at && (
                    <p className="hr-muted">
                        {[
                            order.payment_method &&
                                t(order.payment_method, undefined, 'status'),
                            dateTime(order.closed_at),
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                )}
                {!open && loyalty.member && loyalty.earned > 0 && (
                    <p className="hr-muted">
                        {t(':name earned :points loyalty points.', {
                            name: loyalty.member.guest_name,
                            points: whole(loyalty.earned),
                        })}
                    </p>
                )}
                {children}
            </div>
        </section>
    );
}
