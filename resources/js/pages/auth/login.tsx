import { useEffect, useRef, useState } from 'react';
import AuthLayout from '@/layouts/auth-layout';
import LoginForm, { type LoginProps } from '@/components/auth/login-form';
import Verification from '@/components/auth/verification';
import Approval, { type ApprovalKind } from '@/components/auth/approval';

export default function Login(props: LoginProps) {
    const [kind, setKind] = useState<ApprovalKind | null>(null);
    const toolbar = useRef<HTMLDivElement>(null);
    useEffect(() => {
        const widget = document.getElementById('a11yWidget');
        if (widget && toolbar.current) toolbar.current.append(widget);
        try {
            localStorage.removeItem('chatHistory');
        } catch {
            /* Storage can be disabled. */
        }
        const sync = () => {
            const open = !!document.querySelector(
                'dialog[open], #cookieModal:not(.hidden), .auth-page .modal.active',
            );
            document.body.classList.toggle('auth-modal-open', open);
            if (open) {
                widget?.classList.remove('is-open');
                document
                    .getElementById('a11yToggle')
                    ?.setAttribute('aria-expanded', 'false');
            }
        };
        const observer = new MutationObserver(sync);
        document.querySelectorAll('dialog,#cookieModal').forEach((el) =>
            observer.observe(el, {
                attributes: true,
                attributeFilter: ['open', 'class'],
            }),
        );
        sync();
        return () => {
            observer.disconnect();
            document.body.classList.remove('auth-modal-open');
            if (widget) document.body.append(widget);
        };
    }, [kind]);
    return (
        <AuthLayout title="Secure Login">
            <div className="auth-shell" inert={!!props.loginStep || !!kind}>
                <section className="auth-brand" aria-labelledby="brandHeading">
                    <a
                        className="auth-brand-logo"
                        href="index.php"
                        aria-label="ATIERA home"
                    >
                        <img
                            src="/picture/logo.png"
                            alt="ATIERA"
                            draggable={false}
                        />
                        <span>HOTEL &amp; RESTAURANT</span>
                    </a>
                    <div className="auth-brand-copy reveal">
                        <span className="auth-eyebrow">
                            ATIERA TEAM WORKSPACE
                        </span>
                        <h1 id="brandHeading">
                            Great hospitality.
                            <br />
                            <span>Exceptional people.</span>
                        </h1>
                        <p>
                            Your people, your workplace, and your day.
                            <br />
                            All connected in one secure space.
                        </p>
                        <button
                            type="button"
                            className="ui-button ui-button-hero demo-launch"
                            data-demo-open
                            aria-haspopup="dialog"
                            aria-controls="system-demo"
                        >
                            <span
                                className="demo-launch-icon shrink-0"
                                aria-hidden="true"
                            >
                                &#9654;
                            </span>
                            <span>Watch the HR3 walkthrough</span>
                            <span className="demo-launch-note">
                                With narration
                            </span>
                        </button>
                        <div
                            className="auth-brand-rule"
                            aria-hidden="true"
                        ></div>
                        <div className="auth-brand-note">
                            <svg
                                width="20"
                                height="20"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="1.5"
                                aria-hidden="true"
                            >
                                <path d="M12 3 4 6v6c0 4.5 8 9 8 9s8-4.5 8-9V6l-8-3Z" />
                                <path d="m8.5 11.5 2.5 2.5 4.5-4.5" />
                            </svg>
                            <span>Protected access. A trusted workspace.</span>
                        </div>
                    </div>
                    <div className="auth-brand-footer">
                        ATIERA HOTEL &amp; RESTAURANT{' '}
                        <span>People first. Always.</span>
                    </div>
                    <div className="auth-brand-art" aria-hidden="true">
                        <span></span>
                        <span></span>
                        <span></span>
                    </div>
                </section>

                <main className="auth-main">
                    <div className="auth-toolbar">
                        <a
                            className="auth-mobile-brand"
                            href="index.php"
                            aria-label="ATIERA home"
                        >
                            <img src="/picture/logo.png" alt="ATIERA" />
                        </a>
                        <span className="auth-portal-label">
                            ATIERA WORKSPACE
                        </span>
                        <div className="auth-toolbar-actions">
                            <button
                                id="modeBtn"
                                type="button"
                                className="auth-theme-toggle ui-button ui-button-secondary"
                                data-theme-toggle
                                aria-pressed="false"
                                aria-label="Switch color theme"
                                title="Switch color theme"
                            >
                                <span data-theme-icon aria-hidden="true">
                                    ☾
                                </span>
                                <span data-theme-label>Dark mode</span>
                            </button>
                            <div ref={toolbar} />
                        </div>
                    </div>
                    <div className="auth-card-wrap">
                        <div id="card" className="card auth-card reveal">
                            <span className="auth-eyebrow auth-card-eyebrow">
                                WELCOME TO ATIERA
                            </span>
                            <h2>Sign in to your workspace</h2>
                            <p className="auth-subtitle">
                                Enter your assigned account credentials to
                                continue.
                            </p>
                            <button
                                type="button"
                                className="ui-button ui-button-secondary demo-launch demo-launch-mobile"
                                data-demo-open
                                aria-haspopup="dialog"
                                aria-controls="system-demo"
                            >
                                <span
                                    className="demo-launch-icon shrink-0"
                                    aria-hidden="true"
                                >
                                    &#9654;
                                </span>
                                <span>Watch the HR3 walkthrough</span>
                                <span className="demo-launch-note">
                                    With narration
                                </span>
                            </button>
                            <LoginForm {...props} open={setKind} />
                        </div>
                    </div>
                </main>
            </div>
            {props.loginStep && <Verification {...props} />}
            {kind && (
                <Approval
                    kind={kind}
                    csrf={props.csrf}
                    close={() => setKind(null)}
                />
            )}
        </AuthLayout>
    );
}
