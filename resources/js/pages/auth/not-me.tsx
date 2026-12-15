import AuthLayout from '@/layouts/auth-layout';
import '../../../css/not-me.css';
type Props = {
    csrf: string;
    state: string;
    details: Record<string, string> | null;
    alertId?: string;
    alertKey?: string;
};
export default function NotMe({
    csrf,
    state,
    details,
    alertId,
    alertKey,
}: Props) {
    return (
        <AuthLayout title="Secure your account">
            <main className="card">
                {state === 'ask' && details ? (
                    <>
                        <h1>Was this sign-in you?</h1>
                        <dl>
                            <dt>Browser</dt>
                            <dd>{details.label}</dd>
                            <dt>IP address</dt>
                            <dd>{details.ip_address}</dd>
                            <dt>Signed in with</dt>
                            <dd>{details.method}</dd>
                            <dt>Time</dt>
                            <dd>{details.when_text}</dd>
                        </dl>
                        <p>
                            If it was not you, press the button. Every browser
                            signed in to your account is signed out, trusted
                            browsers are removed, and then you reset your
                            password.
                        </p>
                        <form method="post">
                            <input type="hidden" name="_token" value={csrf} />
                            <input type="hidden" name="alert" value={alertId} />
                            <input type="hidden" name="key" value={alertKey} />
                            <button
                                className="ui-button ui-button-danger"
                                type="submit"
                            >
                                It wasn't me: sign out everywhere
                            </button>
                        </form>
                        <p className="muted">
                            If it was you, just close this page.
                        </p>
                    </>
                ) : state === 'done' ? (
                    <>
                        <h1>Your account is signed out everywhere</h1>
                        <p>
                            Whoever signed in can no longer use your account in
                            that browser. Because they knew your password,{' '}
                            <strong>change it now</strong>.
                        </p>
                        <p>
                            <a
                                className="ui-button ui-button-primary"
                                href="/shared/user/forgot-password.php"
                            >
                                Reset my password
                            </a>
                        </p>
                        <p className="muted">
                            Then sign in again. Consider turning on two-factor
                            authentication or adding a passkey in Sign-in &amp;
                            security.
                        </p>
                    </>
                ) : state === 'used' ? (
                    <>
                        <h1>Already done</h1>
                        <p>
                            This link was already used: your account was signed
                            out everywhere. If you have not yet, reset your
                            password.
                        </p>
                        <p>
                            <a
                                className="ui-button ui-button-primary"
                                href="/shared/user/forgot-password.php"
                            >
                                Reset my password
                            </a>
                        </p>
                    </>
                ) : (
                    <>
                        <h1>This link no longer works</h1>
                        <p>
                            Links in sign-in emails work once, for 7 days. If
                            you think someone else is using your account, reset
                            your password now and then sign out other sessions
                            in Sign-in &amp; security.
                        </p>
                        <p>
                            <a
                                className="ui-button ui-button-primary"
                                href="/shared/user/forgot-password.php"
                            >
                                Reset my password
                            </a>
                        </p>
                    </>
                )}
            </main>
        </AuthLayout>
    );
}
