import { t as translate } from '@/lib/i18n';
import { useEffect, useState, useRef } from 'react';
import type { LoginProps } from './login-form';

function Digits({ name }: { name: string }) {
    const [digits, setDigits] = useState<string[]>(Array(6).fill(''));
    const row = useRef<HTMLDivElement>(null);
    function focus(i: number) {
        row.current?.querySelectorAll('input')[i]?.focus();
    }
    function enter(i: number, text: string) {
        const values = text.replace(/\D/g, '').slice(0, 6);
        if (values.length === 6) i = 0;
        const next = [...digits];
        next.splice(
            i,
            values.length || 1,
            ...(values ? values.split('') : ['']),
        );
        setDigits(next.slice(0, 6));
        if (values) focus(Math.min(5, i + values.length));
    }
    return (
        <>
            <div className="code-inputs" ref={row}>
                {digits.map((digit, i) => (
                    <input
                        key={i}
                        className="code-input"
                        type="text"
                        inputMode="numeric"
                        required
                        pattern="[0-9]"
                        autoComplete={i === 0 ? 'one-time-code' : 'off'}
                        aria-label={
                            translate('Digit :digit of verification code', { digit: i + 1 })
                        }
                        value={digit}
                        onFocus={(e) => e.target.select()}
                        onChange={(e) => enter(i, e.target.value)}
                        onPaste={(e) => {
                            e.preventDefault();
                            enter(i, e.clipboardData.getData('text'));
                        }}
                        onKeyDown={(e) => {
                            if (e.key === 'Backspace' && !digit && i > 0) {
                                e.preventDefault();
                                enter(i - 1, '');
                                focus(i - 1);
                            }
                        }}
                    />
                ))}
            </div>
            <input type="hidden" name={name} value={digits.join('')} />
        </>
    );
}

export default function Verification({
    csrf,
    loginStep,
    stepErrors,
    stepNotice,
    codeSecondsLeft,
    totpSeconds,
    deviceDays,
}: LoginProps) {
    const email = loginStep === 'email';
    const [recovery, setRecovery] = useState(false);
    const initial = email ? codeSecondsLeft : totpSeconds;
    const [seconds, setSeconds] = useState(initial);
    const panel = useRef<HTMLDivElement>(null);
    useEffect(() => {
        const start = Date.now();
        const timer = setInterval(() => {
            const left = initial - Math.floor((Date.now() - start) / 1000);
            setSeconds(
                email ? Math.max(0, left) : ((((left - 1) % 30) + 30) % 30) + 1,
            );
        }, 1000);
        return () => clearInterval(timer);
    }, [email, initial]);
    useEffect(() => {
        panel.current
            ?.querySelector<HTMLInputElement>('input:not([type=hidden])')
            ?.focus();
    }, [recovery]);
    const token = <input type="hidden" name="_token" value={csrf} />;
    return (
        <div
            id={email ? 'deviceVerificationModal' : 'twoFAModal'}
            className="modal active"
            role="dialog"
            aria-modal="true"
            aria-labelledby="verifyTitle"
            ref={panel}
        >
            <div className="modal-content">
                <div className="modal-header">
                    <h3 id="verifyTitle">
                        {email
                            ? translate("Verify this browser")
                            : translate("Two-Factor Authentication")}
                    </h3>
                    <button
                        className="ui-icon-button modal-close"
                        form="cancelLoginForm"
                        aria-label={translate("Cancel sign-in")}
                    >
                        ×
                    </button>
                </div>
                <div className="modal-body">
                    {stepNotice && (
                        <p className="alert alert-success" role="status">
                            {stepNotice}
                        </p>
                    )}
                    {stepErrors.length > 0 && (
                        <p className="alert alert-error" role="alert">
                            {stepErrors.join(' ')}
                        </p>
                    )}
                    <p className="modal-description">
                        {email ? (
                            <>
                                {translate("We emailed you a 6-digit code. Enter it below to trust this browser for")}{' '}
                                <strong>{deviceDays}  {translate("days")}</strong>.
                            </>
                        ) : recovery ? (
                            'Enter one of your unused recovery codes.'
                        ) : (
                            'Enter the 6-digit code from your authenticator app.'
                        )}
                    </p>
                    <form
                        method="post"
                        action="/index.php"
                        id={email ? 'deviceVerificationForm' : 'twoFAForm'}
                    >
                        {token}
                        <input
                            type="hidden"
                            name="action"
                            value={email ? 'verify_device' : 'verify_2fa'}
                        />
                        {recovery ? (
                            <input
                                className="ui-input mb-4 w-full"
                                name="recovery_code"
                                required
                                aria-label={translate("Recovery code")}
                                placeholder={translate("Enter your recovery code")}
                            />
                        ) : (
                            <Digits
                                name={email ? 'verification_code' : '2fa_code'}
                            />
                        )}
                        <button
                            type="submit"
                            className="btn ui-button ui-button-primary btn-full"
                            disabled={email && seconds === 0}
                        >
                            {email ? translate("Verify and sign in") : translate("Verify")}
                        </button>
                    </form>
                    <div className="modal-footer">
                        {!recovery && (
                            <p className="countdown-timer">
                                {email && !seconds ? (
                                    'Code expired'
                                ) : (
                                    <>
                                        {translate("Code expires in")}{' '}
                                        <span className="countdown-time">
                                            {Math.floor(seconds / 60)}:
                                            {String(seconds % 60).padStart(
                                                2,
                                                '0',
                                            )}
                                        </span>
                                    </>
                                )}
                            </p>
                        )}
                        <div className="auth-step-actions">
                            {email ? (
                                <form method="post" action="/index.php">
                                    {token}
                                    <button
                                        name="action"
                                        value="resend_code"
                                        className="auth-link-button"
                                    >
                                        {translate("Send a new code")}</button>
                                </form>
                            ) : (
                                <button
                                    className="auth-link-button"
                                    onClick={() => setRecovery(!recovery)}
                                >
                                    {recovery
                                        ? translate("Use the 6-digit code instead")
                                        : translate("Use a recovery code instead")}
                                </button>
                            )}
                            <form
                                method="post"
                                action="/index.php"
                                id="cancelLoginForm"
                            >
                                {token}
                                <input
                                    type="hidden"
                                    name="action"
                                    value="cancel"
                                />
                                <button className="auth-link-button">
                                    {email
                                        ? translate("Use a different account")
                                        : translate("Cancel")}
                                </button>
                            </form>
                            <button
                                type="button"
                                className="auth-link-button"
                                data-sign-in-help
                                aria-haspopup="dialog"
                                aria-controls="sign-in-help"
                            >
                                {translate("Need help signing in?")}</button>
                            <button
                                type="button"
                                className="auth-link-button"
                                data-demo-open
                                aria-haspopup="dialog"
                                aria-controls="system-demo"
                            >
                                {translate("Watch the HR3 walkthrough")}</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
