import { Minus, Plus } from 'lucide-react';
import { useId } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { t } from '@/lib/i18n';

export type Choice<V extends string = string> = {
    value: V;
    label: ReactNode;
    sub?: ReactNode;
    disabled?: boolean;
};

/** A few choices shown as large buttons, for one tap instead of opening a menu. A long list is a Select. */
export function Choices<V extends string>({
    label,
    items,
    value,
    onChange,
    error,
    required = false,
}: {
    label: string;
    items: Choice<V>[];
    value: V | '';
    onChange: (value: V) => void;
    error?: string;
    required?: boolean;
}) {
    const name = useId();
    return (
        <fieldset className="hr-choices">
            <legend className="hr-label">{label}</legend>
            <div>
                {items.map((item) => (
                    <label key={item.value} className="hr-choice">
                        <input
                            type="radio"
                            name={name}
                            value={item.value}
                            required={required}
                            disabled={item.disabled}
                            checked={value === item.value}
                            onChange={() => onChange(item.value)}
                        />
                        <span>{item.label}</span>
                        {item.sub && <small>{item.sub}</small>}
                    </label>
                ))}
            </div>
            <InputError message={error} />
        </fieldset>
    );
}

/** A number changed with − and +, such as how many guests or how many of a dish. */
export function Counter({
    label,
    value,
    onChange,
    min = 0,
    max = 99,
    small = false,
}: {
    label: string;
    value: number;
    onChange: (value: number) => void;
    min?: number;
    max?: number;
    small?: boolean;
}) {
    return (
        <div
            className={small ? 'hr-counter hr-counter-small' : 'hr-counter'}
            role="group"
            aria-label={label}
        >
            <button
                type="button"
                aria-label={t('One less: :what', { what: label })}
                disabled={value <= min}
                onClick={() => onChange(value - 1)}
            >
                <Minus aria-hidden="true" />
            </button>
            <output aria-live="polite">{value}</output>
            <button
                type="button"
                aria-label={t('One more: :what', { what: label })}
                disabled={value >= max}
                onClick={() => onChange(value + 1)}
            >
                <Plus aria-hidden="true" />
            </button>
        </div>
    );
}

/** A Counter with its label above it, in a form. */
export function CounterField(props: Parameters<typeof Counter>[0]) {
    return (
        <div className="hr-field">
            <span>{props.label}</span>
            <Counter {...props} />
        </div>
    );
}
