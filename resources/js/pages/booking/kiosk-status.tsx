import { t as translate } from '@/lib/i18n';
import GuestLayout from '@/layouts/guest-layout';

type Props = {
    order: {
        order_type: string;
        outlet: string;
        ref_no: string;
        guest_name: string | null;
        sent_text: string;
        reject_reason: string | null;
    } | null;
    status: {
        step: number;
        label: string;
        lines: {
            qty: number;
            name: string;
            notes: string | null;
            void: boolean;
            total_text: string;
        }[];
    } | null;
    steps: string[];
};

export default function KioskStatus({ order, status, steps }: Props) {
    const live = !!status && status.step >= 0 && status.step < 3;
    return (
        <GuestLayout
            title={order ? translate("Order :value1", { value1: order.ref_no }) : translate("Order")}
            description={translate("Follow your kiosk order at ATIERA Hotel & Restaurant.")}
            noindex
            refresh={live ? 20 : undefined}
        >
            {!order || !status ? (
                <section className="site-wrap site-panel site-narrow">
                    <p className="site-eyebrow">{translate("Kiosk order")}</p>
                    <h1>{translate("Order not found")}</h1>
                    <p className="site-muted">
                        {translate("The link may be incomplete. Please ask our staff, and show them your order number.")}</p>
                </section>
            ) : (
                <section className="site-wrap site-panel site-narrow site-qr-status">
                    <p className="site-eyebrow">
                        {order.order_type}  {translate("·")} {order.outlet}
                    </p>
                    <h1>{status.label}</h1>
                    <div className="site-ticket">
                        <span>{translate("Your order")}</span>
                        <strong>{order.ref_no}</strong>
                        <small>
                            {order.guest_name ?? ''}  {translate("· sent")} {order.sent_text}
                        </small>
                    </div>
                    {status.step >= 0 ? (
                        <ol
                            className="site-qr-progress"
                            aria-label={translate("Order progress")}
                        >
                            {steps.map((name, i) => (
                                <li
                                    key={name}
                                    className={
                                        i < status.step
                                            ? 'is-done'
                                            : i === status.step
                                              ? 'is-now'
                                              : ''
                                    }
                                    aria-current={
                                        i === status.step ? 'step' : undefined
                                    }
                                >
                                    {name}
                                </li>
                            ))}
                        </ol>
                    ) : (
                        order.reject_reason && (
                            <p className="site-qr-reason">
                                <strong>{translate("From the restaurant:")}</strong>{' '}
                                {order.reject_reason}
                            </p>
                        )
                    )}
                    <ul className="site-qr-lines">
                        {status.lines.map((line, i) => (
                            <li key={i} className={line.void ? 'is-void' : ''}>
                                <span>
                                    <b>{line.qty}×</b> {line.name}
                                    {line.notes && (
                                        <>
                                            <br />
                                            <small className="site-muted">
                                                {line.notes}
                                            </small>
                                        </>
                                    )}
                                </span>
                                <span>{line.total_text}</span>
                            </li>
                        ))}
                    </ul>
                    <p className="site-muted site-small">
                        {translate("Please pay at the counter and show your order number. Prices include VAT.")}{' '}
                        {live ? translate("This page updates by itself.") : ''}
                    </p>
                </section>
            )}
        </GuestLayout>
    );
}
