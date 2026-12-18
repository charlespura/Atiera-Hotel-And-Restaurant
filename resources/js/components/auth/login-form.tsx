import { t as translate } from '@/lib/i18n';
import type { Support } from '@/components/auth/sign-in-help';
import type { Demo } from '@/components/auth/system-demo';
import { useEffect, useState } from 'react';
import {
    passkeysSupported,
    passkeyMessage,
    signInWithPasskey,
} from '@/lib/passkeys';
import type { ApprovalKind } from './approval';

export type LoginProps = {
    csrf: string;
    postedUsername: string;
    captchaKey: string | null;
    loginErrors: string[];
    notice: string;
    loginStep: 'email' | '2fa' | null;
    stepErrors: string[];
    stepNotice: string;
    codeSecondsLeft: number;
    totpSeconds: number;
    deviceDays: number;
    support: Support;
    issues: Record<string, string>;
    demos: Demo[];
};
export default function LoginForm({
    csrf,
    postedUsername,
    captchaKey,
    loginErrors,
    notice,
    open,
}: LoginProps & { open: (kind: ApprovalKind) => void }) {
    const [visible, setVisible] = useState(false);
    const [caps, setCaps] = useState(false);
    const [busy, setBusy] = useState<'password' | 'passkey' | null>(null);
    const [error, setError] = useState('');
    useEffect(() => {
        if (!captchaKey) return;
        const script = document.createElement('script');
        script.src = 'https://www.google.com/recaptcha/api.js';
        document.head.append(script);
        return () => script.remove();
    }, [captchaKey]);
    async function passkey() {
        setBusy('passkey');
        setError('');
        try {
            window.location.assign(await signInWithPasskey(csrf));
        } catch (e) {
            setError(passkeyMessage(e));
            setBusy(null);
        }
    }
    return (
        <form
            id="loginForm"
            className="auth-form"
            action="/index.php"
            method="post"
            onSubmit={() => setBusy('password')}
        >
            <input type="hidden" name="_token" value={csrf} />
            <input type="hidden" name="action" value="login" />
            {error || loginErrors.length ? (
                <div className="alert alert-error" role="alert">
                    {error || loginErrors.join(' ')}
                </div>
            ) : (
                notice && (
                    <div className="alert alert-info" role="status">
                        {notice}
                    </div>
                )
            )}

            <div className="field">
                <input
                    id="username"
                    name="username"
                    type="text"
                    autoComplete="username webauthn"
                    defaultValue={postedUsername}
                    className="input peer"
                    placeholder=" "
                    required
                    aria-describedby="userHelp"
                />
                <label htmlFor="username" className="float-label">
                    {translate("Email or username")}</label>
                <span className="icon-right" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                        <path
                            d="M12 12a5 5 0 1 0-5-5 5 5 0 0 0 5 5Zm0 2c-5.33 0-8 2.67-8 5v1h16v-1c0-2.33-2.67-5-8-5Z"
                            fill="currentColor"
                        />
                    </svg>
                </span>
            </div>
            <p
                id="userHelp"
                className="mt-1 text-xs text-slate-500 dark:text-slate-400"
            >
                {translate("Use your assigned email address or username.")}</p>

            <div>
                <div className="auth-caps-row">
                    <span
                        id="capsNote"
                        className={
                            (caps ? '' : 'hidden ') +
                            'rounded border border-amber-300 bg-amber-50 px-2 py-0.5 text-xs text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200'
                        }
                    >
                        {translate("Caps Lock is ON")}</span>
                </div>
                <div className="field">
                    <input
                        id="password"
                        name="password"
                        type={visible ? 'text' : 'password'}
                        onKeyDown={(e) =>
                            setCaps(e.getModifierState('CapsLock'))
                        }
                        onKeyUp={(e) => setCaps(e.getModifierState('CapsLock'))}
                        onBlur={() => setCaps(false)}
                        autoComplete="current-password"
                        className="input peer pr-12"
                        placeholder=" "
                        required
                    />
                    <label htmlFor="password" className="float-label">
                        {translate("Password")}</label>
                    <div className="icon-right">
                        <button
                            type="button"
                            id="togglePw"
                            className="ui-icon-button"
                            aria-label={
                                visible ? translate("Hide password") : translate("Show password")
                            }
                            aria-pressed={visible}
                            onClick={() => setVisible(!visible)}
                            title={translate("Show/Hide password")}
                        >
                            <svg
                                id="eyeOn"
                                className={visible ? 'hidden' : ''}
                                width="18"
                                height="18"
                                viewBox="0 0 24 24"
                                fill="none"
                            >
                                <path
                                    d="M12 5C7 5 2.73 8.11 1 12c1.73 3.89 6 7 11 7s9.27-3.11 11-7c-1.73-3.89-6-7-11-7Zm0 11a4 4 0 1 1 4-4 4 4 0 0 1-4 4Z"
                                    fill="currentColor"
                                />
                            </svg>
                            <svg
                                id="eyeOff"
                                className={visible ? '' : 'hidden'}
                                width="18"
                                height="18"
                                viewBox="0 0 24 24"
                                fill="none"
                            >
                                <path
                                    d="M3 4.27 4.28 3 21 19.72 19.73 21l-2.2-2.2A11.73 11.73 0 0 1 12 19c-5 0-9.27-3.11-11-7a12.71 12.71 0 0 1 4.1-4.73L3 4.27ZM12 7a5 5 0 0 1 5 5 5 5 0 0 1-.46 2.11L14.6 12.17A2.5 2.5 0 0 0 11.83 9.4L9.9 7.46A4.84 4.84 0 0 1 12 7Z"
                                    fill="currentColor"
                                />
                            </svg>
                        </button>
                    </div>
                </div>
                <div className="flex flex-wrap justify-between gap-x-3">
                    <button
                        type="button"
                        className="auth-text-link"
                        data-sign-in-help
                        aria-haspopup="dialog"
                        aria-controls="sign-in-help"
                    >
                        {translate("Need help signing in?")}</button>
                    <a
                        href="/shared/user/forgot-password.php"
                        className="auth-text-link"
                    >
                        {translate("Forgot password?")}</a>
                </div>
            </div>

            {captchaKey && (
                <div
                    className="g-recaptcha auth-captcha"
                    data-sitekey={captchaKey}
                />
            )}
            <div className="auth-checkbox-row auth-terms">
                <input
                    type="checkbox"
                    id="terms"
                    name="terms"
                    required
                    defaultChecked
                />
                <label
                    htmlFor="terms"
                    className="text-sm text-slate-600 dark:text-slate-400"
                >
                    {translate("By signing in, you agree to the")}{' '}
                    <a
                        href="/shared/user/privacy-policy.php"
                        target="_blank"
                        className="text-blue-600 underline"
                    >
                        {translate("Privacy Policy")}</a>
                    {translate(" and ")}
                    <a
                        href="/shared/user/terms.php"
                        target="_blank"
                        className="text-blue-600 underline"
                    >
                        {translate("Terms & Conditions")}</a>
                    .
                </label>
            </div>

            <div className="auth-checkbox-row">
                <input type="checkbox" id="remember" name="remember" />
                <label
                    htmlFor="remember"
                    className="text-sm text-slate-600 dark:text-slate-400"
                >
                    {translate("Remember me")}</label>
            </div>

            <button
                id="submitBtn"
                disabled={!!busy}
                type="submit"
                className="btn ui-button ui-button-primary"
                aria-live="polite"
            >
                <span id="btnText">
                    {busy === 'password' ? translate("Signing in…") : translate("Sign In")}
                </span>
                <svg
                    width="18"
                    height="18"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.8"
                    aria-hidden="true"
                >
                    <path d="M5 12h14M13 6l6 6-6 6" />
                </svg>
            </button>

            <div className="auth-divider">
                <span>{translate("or sign in with")}</span>
            </div>
            <div className="auth-alternatives">
                <button
                    id="passkeySignInBtn"
                    type="button"
                    className="btn btn-outline ui-button ui-button-secondary auth-passkey"
                    hidden={!passkeysSupported()}
                    disabled={!!busy}
                    onClick={passkey}
                >
                    <svg
                        width="18"
                        height="18"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="1.6"
                        aria-hidden="true"
                    >
                        <circle cx="9" cy="8" r="4" />
                        <path d="M2 21v-1a6 6 0 0 1 9.5-4.9" />
                        <circle cx="17.5" cy="14.5" r="2.5" />
                        <path d="m19.3 16.3 2.7 2.7-1.5 1.5M20.5 18.5l-1 1" />
                    </svg>
                    <span data-passkey-label>
                        {busy === 'passkey'
                            ? translate("Waiting for your passkey…")
                            : translate("Sign in with a passkey")}
                    </span>
                </button>

                <button
                    id="quickSignInBtn"
                    disabled={!!busy}
                    onClick={() => open('quick')}
                    type="button"
                    className="btn btn-outline ui-button ui-button-secondary"
                >
                    <svg
                        width="18"
                        height="18"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="1.6"
                        aria-hidden="true"
                    >
                        <path d="m13 2-9 12h7l-1 8 10-13h-7l1-7Z" />
                    </svg>
                    {translate("Quick sign in")}</button>

                <button
                    id="qrSignInBtn"
                    disabled={!!busy}
                    onClick={() => open('qr')}
                    type="button"
                    className="btn btn-outline ui-button ui-button-secondary"
                >
                    <svg
                        width="18"
                        height="18"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="1.6"
                        aria-hidden="true"
                    >
                        <path d="M3 3h6v6H3zM15 3h6v6h-6zM3 15h6v6H3zM15 15h2v2h-2zM20 15h1v3M15 20v1h3M21 20v1" />
                    </svg>
                    {translate("QR sign in")}</button>
            </div>

            <p className="auth-footer">
                © 2026 ATIERA BSIT 4101 CLUSTER 1
                <span className="auth-footer-links">
                    <a href="/hr3/time-check/clockin-python.php">
                        {translate("Face recognition")}</a>
                </span>
            </p>
        </form>
    );
}
