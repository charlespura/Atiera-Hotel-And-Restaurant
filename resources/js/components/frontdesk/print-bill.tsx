import { Printer } from 'lucide-react';
import { useId } from 'react';
import { t } from '@/lib/i18n';
import { base } from './types';

const csrfToken = () =>
    typeof document === 'undefined'
        ? ''
        : (document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
              ?.content ?? '');

/**
 * Opens a printed paper as a PDF in a new tab. It is a plain form, because a browser only lets the click itself open a
 * tab. Each press is one more printed copy.
 */
function PrintPaper({
    address,
    label,
    className,
}: {
    address: string;
    label: string;
    className?: string;
}) {
    const id = useId();
    return (
        <>
            <button type="submit" form={id} className={className}>
                <Printer aria-hidden="true" />
                {label}
            </button>
            <form id={id} hidden method="post" action={address} target="_blank">
                <input type="hidden" name="_token" value={csrfToken()} />
            </form>
        </>
    );
}

/** The bill of a stay. */
export function PrintBill({ stay }: { stay: string }) {
    return (
        <PrintPaper
            address={`${base}/${encodeURIComponent(stay)}/bill`}
            label={t('Print bill')}
        />
    );
}

/** The numbered slip of a deposit or payment; nothing for any other line of the bill. */
export function PrintSlip({
    item,
}: {
    item: { item_id: string; kind: string };
}) {
    if (item.kind !== 'Payment' && item.kind !== 'Deposit') {
        return null;
    }
    return (
        <PrintPaper
            address={`/core1/hotel/payment-slips/${encodeURIComponent(item.item_id)}`}
            label={t('Print slip')}
            className="ui-action"
        />
    );
}
