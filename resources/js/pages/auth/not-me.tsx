import { t as translate } from '@/lib/i18n';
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
        <AuthLayout title={translate("Secure your account")}>
            <main className="card">
                {state === 'ask' && details ? (
                    <>
                        <h1>{translate("Was this sign-in you?")}</h1>
                        <dl>
                            <dt>{translate("Browser")}</dt>
                            <dd>{details.label}</dd>
                            <dt>{translate("IP address")}</dt>
                            <dd>{details.ip_address}</dd>
                            <dt>{translate("Signed in with")}</dt>
                            <dd>{details.method}</dd>
                            <dt>{translate("Time")}</dt>
                            <dd>{details.when_text}</dd>
                        </dl>
                        <p>
                            {translate("If it was not you, press the button. Every browser signed in to your account is signed out, trusted browsers are removed, and then you reset your password.")}</p>
                        <form method="post">
                            <input type="hidden" name="_token" value={csrf} />
                            <input type="hidden" name="alert" value={alertId} />
                            <input type="hidden" name="key" value={alertKey} />
                            <button
                                className="ui-button ui-button-danger"
                                type="submit"
                            >
                                {translate("It wasn't me: sign out everywhere")}</button>
                        </form>
                        <p className="muted">
                            {translate("If it was you, just close this page.")}</p>
                    </>
                ) : state === 'done' ? (
                    <>
                        <h1>{translate("Your account is signed out everywhere")}</h1>
                        <p>
                            {translate("Whoever signed in can no longer use your account in that browser. Because they knew your password,")}{' '}
                            <strong>{translate("change it now")}</strong>.
                        </p>
                        <p>
                            <a
                                className="ui-button ui-button-primary"
                                href="/shared/user/forgot-password.php"
                            >
                                {translate("Reset my password")}</a>
                        </p>
                        <p className="muted">
                            {translate("Then sign in again. Consider turning on two-factor authentication or adding a passkey in Sign-in & security.")}</p>
                    </>
                ) : state === 'used' ? (
                    <>
                        <h1>{translate("Already done")}</h1>
                        <p>
                            {translate("This link was already used: your account was signed out everywhere. If you have not yet, reset your password.")}</p>
                        <p>
                            <a
                                className="ui-button ui-button-primary"
                                href="/shared/user/forgot-password.php"
                            >
                                {translate("Reset my password")}</a>
                        </p>
                    </>
                ) : (
                    <>
                        <h1>{translate("This link no longer works")}</h1>
                        <p>
                            {translate("Links in sign-in emails work once, for 7 days. If you think someone else is using your account, reset your password now and then sign out other sessions in Sign-in & security.")}</p>
                        <p>
                            <a
                                className="ui-button ui-button-primary"
                                href="/shared/user/forgot-password.php"
                            >
                                {translate("Reset my password")}</a>
                        </p>
                    </>
                )}
            </main>
        </AuthLayout>
    );
}
