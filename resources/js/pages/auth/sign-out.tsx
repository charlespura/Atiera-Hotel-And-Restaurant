import { t as translate } from '@/lib/i18n';
import AuthLayout from '@/layouts/auth-layout';
import '../../../css/sign-out.css';
export default function SignOut({
    csrf,
    dashboard,
}: {
    csrf: string;
    dashboard: string;
}) {
    return (
        <AuthLayout title={translate("Sign out?")}>
            <main>
                <h1>{translate("Sign out?")}</h1>
                <p>
                    {translate("You are still signed in. Choose Sign out to end this session on this browser.")}</p>
                <div className="actions">
                    <form method="post" action="/logout.php">
                        <input type="hidden" name="_token" value={csrf} />
                        <button type="submit" className="primary">
                            {translate("Sign out")}</button>
                    </form>
                    <a href={dashboard}>{translate("Stay signed in")}</a>
                </div>
            </main>
        </AuthLayout>
    );
}
