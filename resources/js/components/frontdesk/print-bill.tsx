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
 * Opens the bill of a stay as a PDF in a new tab. It is a plain form, because a browser only lets the click itself open
 * a tab. Each press is one more printed copy.
 */
export function PrintBill({ stay }: { stay: string }) {
    const id = useId();
    return (
        <>
            <button type="submit" form={id}>
                <Printer aria-hidden="true" />
                {t('Print bill')}
            </button>
            <form
                id={id}
                hidden
                method="post"
                action={`${base}/${encodeURIComponent(stay)}/bill`}
                target="_blank"
            >
                <input type="hidden" name="_token" value={csrfToken()} />
            </form>
        </>
    );
}
