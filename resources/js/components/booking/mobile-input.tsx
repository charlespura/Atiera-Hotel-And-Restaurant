import type { ChangeEvent, InputHTMLAttributes } from 'react';

export const MOBILE_HINT =
    'Philippine mobile (09171234567 or +639171234567), or + and the country code for a number abroad.';

/** Keeps digits and one leading +, so a pasted "+63 917-123-4567" becomes "+639171234567" (legacy site.js [data-mobile]). */
export const cleanMobile = (raw: string) =>
    (raw.trim().charAt(0) === '+' ? '+' : '') +
    raw.replace(/\D/g, '').slice(0, 15);

export default function MobileInput(
    props: InputHTMLAttributes<HTMLInputElement>,
) {
    return (
        <input
            type="tel"
            maxLength={16}
            pattern="09[0-9]{9}|\+639[0-9]{9}|\+(?!63)[1-9][0-9]{7,14}"
            title={MOBILE_HINT}
            placeholder="09171234567"
            autoComplete="tel"
            inputMode="tel"
            {...props}
            onChange={(event: ChangeEvent<HTMLInputElement>) => {
                const next = cleanMobile(event.target.value);
                if (next !== event.target.value) event.target.value = next;
                props.onChange?.(event);
            }}
        />
    );
}
