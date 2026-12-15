import { useEffect, useRef, useState, type FormEvent } from 'react';

export type Support = { email: string | null; phone: string; hours: string };
type View = 'help' | 'request';

const texts: Record<View, [string, string]> = {
    help: ['Need help signing in?', "Pick what's going on."],
    request: [
        'Send a request to IT',
        'IT will contact you to sort out your account.',
    ],
};

const Icon = ({
    children,
    width = 1.8,
}: {
    children: React.ReactNode;
    width?: number;
}) => (
    <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        strokeWidth={width}
        strokeLinecap="round"
        strokeLinejoin="round"
        aria-hidden="true"
    >
        {children}
    </svg>
);

/** Drawer opened by any [data-sign-in-help] button: help cards, then a request to IT. */
export default function SignInHelp({
    csrf,
    support,
    issues,
}: {
    csrf: string;
    support: Support;
    issues: Record<string, string>;
}) {
    const drawer = useRef<HTMLDialogElement>(null);
    const form = useRef<HTMLFormElement>(null);
    const opener = useRef<HTMLElement | null>(null);
    const [view, setView] = useState<View>('help');
    const [error, setError] = useState('');
    const [sending, setSending] = useState(false);
    const [sent, setSent] = useState<string | null>(null);
    const [length, setLength] = useState(0);
    const successTitle = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        const open = (event: MouseEvent) => {
            const trigger = (event.target as Element).closest<HTMLElement>(
                '[data-sign-in-help]',
            );
            if (!trigger) return;
            opener.current = trigger;
            setView('help');
            drawer.current?.showModal();
        };
        document.addEventListener('click', open);
        return () => document.removeEventListener('click', open);
    }, []);
    useEffect(() => {
        if (sent !== null) successTitle.current?.focus();
    }, [sent]);

    const close = () => drawer.current?.close();
    const onClose = () => {
        if (sent !== null) {
            form.current?.reset();
            setSent(null);
            setError('');
            setLength(0);
        }
        setView('help');
        if (opener.current?.isConnected) opener.current.focus();
    };

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const target = event.currentTarget;
        setError('');
        const missing = [
            ...target.querySelectorAll<HTMLInputElement>('[required]'),
        ].find((field) => field.value.trim() === '');
        if (missing) {
            setError(
                `Fill in "${target.querySelector(`label[for="${missing.id}"]`)?.textContent}".`,
            );
            missing.focus();
            return;
        }
        setSending(true);
        try {
            const response = await fetch(target.action, {
                method: 'POST',
                body: new FormData(target),
                headers: { Accept: 'application/json' },
            });
            const result = await response.json().catch(() => ({}));
            if (response.ok && result.success) {
                target.reset();
                setLength(0);
                setSent(String(result.message ?? ''));
            } else {
                setError(
                    response.status === 419
                        ? 'This page has expired. Reload it and try again.'
                        : result.message ||
                              'The request could not be sent. Try again.',
                );
            }
        } catch {
            setError(
                'The request could not be sent. Check your connection and try again.',
            );
        } finally {
            setSending(false);
        }
    };

    const dial = support.phone.replace(/[^\d+]/g, '');
    return (
        <dialog
            ref={drawer}
            id="sign-in-help"
            className="sign-in-help-drawer"
            aria-labelledby="sign-in-help-title"
            aria-describedby="sign-in-help-subtitle"
            onClose={onClose}
            onClick={(event) => {
                // A click on the dimmed area lands on the <dialog> itself; the panel fills it, so clicks inside never do.
                if (event.target === drawer.current) close();
            }}
        >
            <div className="sih-panel">
                <header className="sih-header">
                    <button
                        type="button"
                        className="ui-icon-button sih-back"
                        aria-label="Back to sign-in help"
                        hidden={view === 'help'}
                        onClick={() => setView('help')}
                    >
                        <Icon width={2}>
                            <path d="M15 18 9 12l6-6" />
                        </Icon>
                    </button>
                    <div className="sih-heading">
                        <h2 id="sign-in-help-title">{texts[view][0]}</h2>
                        <p id="sign-in-help-subtitle">{texts[view][1]}</p>
                    </div>
                    <button
                        type="button"
                        className="ui-icon-button sih-close"
                        aria-label="Close sign-in help"
                        autoFocus
                        onClick={close}
                    >
                        <Icon width={2}>
                            <path d="m6 6 12 12M18 6 6 18" />
                        </Icon>
                    </button>
                </header>

                <div className="sih-body">
                    <div className="sih-view" hidden={view !== 'help'}>
                        <section
                            className="sih-card"
                            aria-labelledby="sih-password-title"
                        >
                            <span className="sih-card-icon" aria-hidden="true">
                                <Icon>
                                    <circle cx="7.5" cy="15.5" r="3.5" />
                                    <path d="m10 13 9.5-9.5M17 6l2.5 2.5M14.5 8.5 16.5 10.5" />
                                </Icon>
                            </span>
                            <div className="sih-card-body">
                                <h3 id="sih-password-title">
                                    Forgot your password?
                                </h3>
                                <a
                                    className="ui-button ui-button-primary sih-wide"
                                    href="/shared/user/forgot-password.php"
                                >
                                    Reset your password
                                </a>
                                <p className="sih-hint">
                                    We'll email a reset link to your work email.
                                </p>
                            </div>
                        </section>

                        <section
                            className="sih-card"
                            aria-labelledby="sih-verify-title"
                        >
                            <span className="sih-card-icon" aria-hidden="true">
                                <Icon>
                                    <path d="M12 3 4 6v6c0 4.5 8 9 8 9s8-4.5 8-9V6l-8-3Z" />
                                    <path d="m8.5 11.5 2.5 2.5 4.5-4.5" />
                                </Icon>
                            </span>
                            <div className="sih-card-body">
                                <h3 id="sih-verify-title">
                                    Can't verify your sign-in?
                                </h3>
                                <ul className="sih-tips">
                                    <li>
                                        No email code? Check your spam folder,
                                        then choose{' '}
                                        <strong>Send a new code</strong> on the
                                        verification screen.
                                    </li>
                                    <li>
                                        Lost your authenticator app? Choose{' '}
                                        <strong>
                                            Use a recovery code instead
                                        </strong>{' '}
                                        and enter one of your saved codes.
                                    </li>
                                </ul>
                            </div>
                        </section>

                        <section
                            className="sih-card"
                            aria-labelledby="sih-contact-title"
                        >
                            <span className="sih-card-icon" aria-hidden="true">
                                <Icon>
                                    <path d="M4 14v-2a8 8 0 0 1 16 0v2" />
                                    <path d="M4 14a2 2 0 0 1 2-2h1v6H6a2 2 0 0 1-2-2v-2ZM20 14a2 2 0 0 0-2-2h-1v6h1a2 2 0 0 0 2-2v-2Z" />
                                    <path d="M17 18v.5a2.5 2.5 0 0 1-2.5 2.5H12" />
                                </Icon>
                            </span>
                            <div className="sih-card-body">
                                <h3 id="sih-contact-title">
                                    Still locked out?
                                </h3>
                                {support.email || dial ? (
                                    <>
                                        <p>
                                            Contact the IT helpdesk for help
                                            with your account.
                                        </p>
                                        <div className="sih-contact">
                                            {support.email && (
                                                <a
                                                    className="sih-contact-row"
                                                    href={`mailto:${support.email}`}
                                                >
                                                    <Icon>
                                                        <rect
                                                            x="3"
                                                            y="5"
                                                            width="18"
                                                            height="14"
                                                            rx="2"
                                                        />
                                                        <path d="m3.5 6.5 8.5 6 8.5-6" />
                                                    </Icon>
                                                    <span>{support.email}</span>
                                                </a>
                                            )}
                                            {dial && (
                                                <a
                                                    className="sih-contact-row"
                                                    href={`tel:${dial}`}
                                                >
                                                    <Icon>
                                                        <path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z" />
                                                    </Icon>
                                                    <span>{support.phone}</span>
                                                </a>
                                            )}
                                            {support.hours !== '' && (
                                                <div className="sih-contact-row sih-contact-hours">
                                                    <Icon>
                                                        <circle
                                                            cx="12"
                                                            cy="12"
                                                            r="9"
                                                        />
                                                        <path d="M12 7v5l3 2" />
                                                    </Icon>
                                                    <span>{support.hours}</span>
                                                </div>
                                            )}
                                        </div>
                                    </>
                                ) : (
                                    <p>
                                        Ask your supervisor for the IT helpdesk
                                        contact, or send IT a request here.
                                    </p>
                                )}
                                <button
                                    type="button"
                                    className="ui-button ui-button-secondary sih-wide"
                                    onClick={() => {
                                        setView('request');
                                        window.setTimeout(() =>
                                            form.current
                                                ?.querySelector<HTMLInputElement>(
                                                    'input[name="name"]',
                                                )
                                                ?.focus(),
                                        );
                                    }}
                                >
                                    Send a request to IT
                                </button>
                            </div>
                        </section>
                    </div>

                    <div className="sih-view" hidden={view !== 'request'}>
                        <form
                            ref={form}
                            className="sih-form"
                            action="/sign-in-help"
                            method="post"
                            noValidate
                            hidden={sent !== null}
                            onSubmit={submit}
                        >
                            <input type="hidden" name="_token" value={csrf} />
                            <div
                                className="sih-alert"
                                role="alert"
                                hidden={error === ''}
                            >
                                {error}
                            </div>
                            <div className="sih-field">
                                <label htmlFor="sih-name">Your name</label>
                                <input
                                    id="sih-name"
                                    type="text"
                                    name="name"
                                    maxLength={120}
                                    autoComplete="name"
                                    required
                                />
                            </div>
                            <div className="sih-field">
                                <label htmlFor="sih-contact">
                                    Work email or phone number
                                </label>
                                <input
                                    id="sih-contact"
                                    type="text"
                                    name="contact"
                                    maxLength={190}
                                    autoComplete="email"
                                    required
                                />
                            </div>
                            <div className="sih-field">
                                <label htmlFor="sih-issue">
                                    What is the problem?
                                </label>
                                <select
                                    id="sih-issue"
                                    name="issue"
                                    required
                                    defaultValue=""
                                >
                                    <option value="">Choose one</option>
                                    {Object.entries(issues).map(
                                        ([key, text]) => (
                                            <option key={key} value={key}>
                                                {text}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </div>
                            <div className="sih-field">
                                <div className="sih-label-row">
                                    <label htmlFor="sih-message">
                                        Details (optional)
                                    </label>
                                    <span
                                        className="sih-counter"
                                        aria-hidden="true"
                                    >
                                        {length}/1000
                                    </span>
                                </div>
                                <textarea
                                    id="sih-message"
                                    name="message"
                                    rows={4}
                                    maxLength={1000}
                                    aria-describedby="sih-message-limit"
                                    onChange={(event) =>
                                        setLength(event.target.value.length)
                                    }
                                ></textarea>
                                <span
                                    id="sih-message-limit"
                                    className="sih-sr-only"
                                >
                                    Up to 1,000 characters.
                                </span>
                            </div>
                            <div className="sih-notice">
                                <Icon>
                                    <path d="M12 3 2 20h20L12 3Z" />
                                    <path d="M12 10v4M12 17h.01" />
                                </Icon>
                                <p>
                                    Never put a password or verification code in
                                    this form.
                                </p>
                            </div>
                            <div
                                className="sign-in-help-trap"
                                aria-hidden="true"
                            >
                                <label>
                                    Website
                                    <input
                                        type="text"
                                        name="website"
                                        tabIndex={-1}
                                        autoComplete="off"
                                    />
                                </label>
                            </div>
                            <button
                                type="submit"
                                className={
                                    'ui-button ui-button-primary sih-wide sih-submit' +
                                    (sending ? ' is-sending' : '')
                                }
                                disabled={sending}
                            >
                                <span
                                    className="sih-spinner"
                                    aria-hidden="true"
                                ></span>
                                <span>
                                    {sending ? 'Sending…' : 'Send request'}
                                </span>
                            </button>
                        </form>

                        <div className="sih-success" hidden={sent === null}>
                            <span
                                className="sih-success-icon"
                                aria-hidden="true"
                            >
                                <Icon width={2.2}>
                                    <path d="m5 12.5 4.5 4.5L19 7.5" />
                                </Icon>
                            </span>
                            <h3 tabIndex={-1} ref={successTitle}>
                                Request sent
                            </h3>
                            <p>{sent}</p>
                            <button
                                type="button"
                                className="ui-button ui-button-primary sih-wide"
                                onClick={close}
                            >
                                Back to sign in
                            </button>
                        </div>
                    </div>
                </div>

                <footer className="sih-footer">
                    <Icon>
                        <path d="M12 3 4 6v6c0 4.5 8 9 8 9s8-4.5 8-9V6l-8-3Z" />
                    </Icon>
                    <span>
                        Keep your password and verification codes private.
                    </span>
                </footer>
            </div>
        </dialog>
    );
}
