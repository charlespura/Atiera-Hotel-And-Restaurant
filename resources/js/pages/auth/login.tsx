import { LanguageToggle } from '@/components/language-toggle';
import { t as translate } from '@/lib/i18n';
import { useEffect, useState } from 'react';
import AuthLayout from '@/layouts/auth-layout';
import LoginForm, { type LoginProps } from '@/components/auth/login-form';
import Verification from '@/components/auth/verification';
import AccessibilityMenu from '@/components/auth/accessibility-menu';
import CookieNotice from '@/components/auth/cookie-notice';
import SignInHelp from '@/components/auth/sign-in-help';
import SystemDemo from '@/components/auth/system-demo';
import Approval, { type ApprovalKind } from '@/components/auth/approval';

export default function Login(props: LoginProps) {
    const [kind, setKind] = useState<ApprovalKind | null>(null);
    useEffect(() => {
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
            if (open) window.dispatchEvent(new Event('auth:modal-open'));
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
        };
    }, [kind]);
    return (
        <AuthLayout title={translate("Secure Login")} showLanguageToggle={false}>
            <div className="auth-shell" inert={!!props.loginStep || !!kind}>
                <section className="auth-brand" aria-labelledby="brandHeading">
                    <a
                        className="auth-brand-logo"
                        href="index.php"
                        aria-label={translate("ATIERA home")}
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
                            {translate("ATIERA TEAM WORKSPACE")}</span>
                        <h1 id="brandHeading">
                            {translate("Great hospitality.")}<br />
                            <span>{translate("Exceptional people.")}</span>
                        </h1>
                        <p>
                            {translate("Your people, your workplace, and your day.")}<br />
                            {translate("All connected in one secure space.")}</p>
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
                            <span>{translate("Watch the HR3 walkthrough")}</span>
                            <span className="demo-launch-note">
                                {translate("With narration")}</span>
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
                            <span>{translate("Protected access. A trusted workspace.")}</span>
                        </div>
                    </div>
                    <div className="auth-brand-footer">
                        ATIERA HOTEL &amp; RESTAURANT{' '}
                        <span>{translate("People first. Always.")}</span>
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
                            aria-label={translate("ATIERA home")}
                        >
                            <img src="/picture/logo.png" alt="ATIERA" />
                        </a>
                        <span className="auth-portal-label">
                            {translate("ATIERA WORKSPACE")}</span>
                        <div className="auth-toolbar-actions">
                            <button
                                id="modeBtn"
                                type="button"
                                className="auth-theme-toggle ui-button ui-button-secondary"
                                data-theme-toggle
                                aria-pressed="false"
                                aria-label={translate("Switch color theme")}
                                title={translate("Switch color theme")}
                            >
                                <span data-theme-icon aria-hidden="true">
                                    ☾
                                </span>
                                <span data-theme-label>{translate("Dark mode")}</span>
                            </button>
                            <LanguageToggle />
                            <AccessibilityMenu />
                        </div>
                    </div>
                    <div className="auth-card-wrap">
                        <div id="card" className="card auth-card reveal">
                            <span className="auth-eyebrow auth-card-eyebrow">
                                {translate("WELCOME TO ATIERA")}</span>
                            <h2>{translate("Sign in to your workspace")}</h2>
                            <p className="auth-subtitle">
                                {translate("Enter your assigned account credentials to continue.")}</p>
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
                                <span>{translate("Watch the HR3 walkthrough")}</span>
                                <span className="demo-launch-note">
                                    {translate("With narration")}</span>
                            </button>
                            <LoginForm {...props} open={setKind} />
                        </div>
                    </div>
                </main>
            </div>
            {props.loginStep && <Verification {...props} />}
            <CookieNotice />
            <SystemDemo demos={props.demos} />
            <SignInHelp
                csrf={props.csrf}
                support={props.support}
                issues={props.issues}
            />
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
