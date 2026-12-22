import { useForm, usePage } from '@inertiajs/react';
import { useEffect, useId, useRef, useSyncExternalStore } from 'react';
import type { FormEvent } from 'react';
import { createPortal } from 'react-dom';
import InputError from '@/components/input-error';
import {
    FaceNotice,
    HrDataNotice,
    PolicyLink,
} from '@/components/privacy/notice-text';
import { t } from '@/lib/i18n';

export type PrivacyPending = { notice: boolean; face: boolean };

/*
 * The privacy step after sign-in: the HR data notice to read and a free yes or no to face recognition. It stays until
 * both are answered (App\Shared\User\PrivacyConsents::pending); nothing is ticked in advance.
 */
export function PrivacyStep() {
    const pending = usePage<{ privacy?: PrivacyPending | null }>().props
        .privacy;

    // The window is drawn into <body>, which the server render does not have.
    const inBrowser = useSyncExternalStore(
        () => () => {},
        () => true,
        () => false,
    );

    return pending && inBrowser ? <PrivacyWindow pending={pending} /> : null;
}

function PrivacyWindow({ pending }: { pending: PrivacyPending }) {
    useEffect(() => {
        document.documentElement.classList.add('ui-modal-open');

        return () => document.documentElement.classList.remove('ui-modal-open');
    }, []);

    return createPortal(<PrivacyForm pending={pending} />, document.body);
}

export function PrivacyForm({ pending }: { pending: PrivacyPending }) {
    const title = useId();
    const heading = useRef<HTMLHeadingElement>(null);
    const form = useForm<{ acknowledge: boolean; face: '' | 'yes' | 'no' }>({
        acknowledge: false,
        face: '',
    });
    useEffect(() => heading.current?.focus(), []);

    function submit(event: FormEvent) {
        event.preventDefault();
        // Only what was asked is sent, so an answer given before is not changed.
        form.transform((data) => ({
            ...(pending.notice ? { acknowledge: data.acknowledge } : {}),
            ...(pending.face ? { face: data.face } : {}),
        }));
        form.post('/shared/user/privacy', { preserveScroll: true });
    }

    return (
        <div
            className="ui-modal ui-modal-form"
            role="dialog"
            aria-modal="true"
            aria-labelledby={title}
        >
            <form className="ui-modal-panel" onSubmit={submit}>
                <h2
                    className="ui-modal-header !outline-none"
                    id={title}
                    ref={heading}
                    tabIndex={-1}
                >
                    {t('Your privacy at ATIERA')}
                </h2>
                <div className="space-y-5">
                    {pending.notice && (
                        <section className="space-y-2">
                            <h3 className="!text-base font-semibold">
                                {t('Your employee records')}
                            </h3>
                            <HrDataNotice />
                            <label className="flex items-start gap-2 text-sm font-medium">
                                <input
                                    type="checkbox"
                                    name="acknowledge"
                                    className="mt-1"
                                    required
                                    checked={form.data.acknowledge}
                                    onChange={(event) =>
                                        form.setData(
                                            'acknowledge',
                                            event.target.checked,
                                        )
                                    }
                                />
                                <span>
                                    {t('I have read this privacy notice.')}
                                </span>
                            </label>
                            <InputError message={form.errors.acknowledge} />
                        </section>
                    )}
                    {pending.face && (
                        <fieldset className="space-y-2">
                            <legend className="text-base font-semibold">
                                {t('Face recognition at the time clock')}
                            </legend>
                            <FaceNotice />
                            {(
                                [
                                    [
                                        'yes',
                                        t(
                                            'Yes, I agree to face recognition for my attendance.',
                                        ),
                                    ],
                                    [
                                        'no',
                                        t(
                                            'No, do not use face recognition for me.',
                                        ),
                                    ],
                                ] as const
                            ).map(([value, label]) => (
                                <label
                                    key={value}
                                    className="flex items-start gap-2 text-sm font-medium"
                                >
                                    <input
                                        type="radio"
                                        name="face"
                                        className="mt-1"
                                        required
                                        value={value}
                                        checked={form.data.face === value}
                                        onChange={() =>
                                            form.setData('face', value)
                                        }
                                    />
                                    <span>{label}</span>
                                </label>
                            ))}
                            <InputError message={form.errors.face} />
                        </fieldset>
                    )}
                    <p className="text-sm">
                        <PolicyLink />
                    </p>
                </div>
                <div className="ui-modal-footer">
                    <button
                        type="submit"
                        className="ui-button ui-button-primary"
                        disabled={form.processing}
                    >
                        {t('Save')}
                    </button>
                </div>
            </form>
        </div>
    );
}
