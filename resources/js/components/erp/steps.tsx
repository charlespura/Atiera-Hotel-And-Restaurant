import { Check } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** Where something is on its way: numbered steps, the finished ones ticked. `current` is counted from 0. */
export function Steps({
    steps,
    current,
    label,
}: {
    steps: string[];
    current: number;
    label: string;
}) {
    return (
        <ol className="ui-steps" aria-label={label}>
            {steps.map((step, index) => (
                <li
                    key={step}
                    className={cn(
                        index < current && 'is-done',
                        index === current && 'is-current',
                    )}
                    aria-current={index === current ? 'step' : undefined}
                >
                    <span className="ui-steps-dot" aria-hidden="true">
                        {index < current ? <Check /> : index + 1}
                    </span>
                    <span>{step}</span>
                </li>
            ))}
        </ol>
    );
}

export type FormStep = {
    title: string;
    content: ReactNode;
    /** The fields asked here: an error on one of them from the server opens this step again. */
    fields?: string[];
};

/**
 * A long form in short steps. The browser checks the fields of a step before the next one opens, and what was typed
 * stays when going back. `onCancel` adds a Cancel button on the first step (in a FormModal).
 */
export function StepForm({
    steps,
    label,
    submitLabel,
    before = [],
    errors = {},
    processing = false,
    onFinish,
    onCancel,
}: {
    steps: FormStep[];
    label: string;
    submitLabel: string;
    /** Steps already done before this form, such as choosing the guest. */
    before?: string[];
    errors?: Partial<Record<string, string>>;
    processing?: boolean;
    onFinish: () => void;
    onCancel?: () => void;
}) {
    const [current, setCurrent] = useState(0);
    const [seen, setSeen] = useState(errors);
    const form = useRef<HTMLFormElement>(null);
    const moved = useRef(false);

    // A new answer from the server: open the first step that has something to correct.
    if (seen !== errors) {
        setSeen(errors);
        const wrong = steps.findIndex((step) =>
            step.fields?.some((field) => errors[field]),
        );
        if (wrong >= 0 && wrong !== current) {
            setCurrent(wrong);
        }
    }

    useEffect(() => {
        if (moved.current) {
            form.current
                ?.querySelector<HTMLElement>(
                    'fieldset:not([hidden]) :is(input, select, textarea)',
                )
                ?.focus();
        }
    }, [current]);

    const go = (step: number) => {
        moved.current = true;
        setCurrent(step);
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (current < steps.length - 1) {
            go(current + 1);
        } else {
            onFinish();
        }
    };

    return (
        <form ref={form} onSubmit={submit}>
            <Steps
                steps={[...before, ...steps.map((step) => step.title)]}
                current={before.length + current}
                label={label}
            />
            {steps.map((step, index) => (
                // Disabled while hidden, so the browser checks only the step on screen.
                <fieldset
                    key={step.title}
                    hidden={index !== current}
                    disabled={index !== current}
                    className="hr-form"
                >
                    <legend className="sr-only">{step.title}</legend>
                    {step.content}
                </fieldset>
            ))}
            <div className="ui-modal-footer">
                {current > 0 ? (
                    <button
                        type="button"
                        className="ui-button ui-button-secondary"
                        onClick={() => go(current - 1)}
                    >
                        {t('Back')}
                    </button>
                ) : (
                    onCancel && (
                        <button
                            type="button"
                            className="ui-button ui-button-secondary"
                            onClick={onCancel}
                        >
                            {t('Cancel')}
                        </button>
                    )
                )}
                <button
                    type="submit"
                    className="ui-button ui-button-primary"
                    disabled={processing}
                >
                    {current < steps.length - 1 ? t('Next') : submitLabel}
                </button>
            </div>
        </form>
    );
}
