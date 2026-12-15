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
        <AuthLayout title="Sign out?">
            <main>
                <h1>Sign out?</h1>
                <p>
                    You are still signed in. Choose Sign out to end this session
                    on this browser.
                </p>
                <div className="actions">
                    <form method="post" action="/logout.php">
                        <input type="hidden" name="_token" value={csrf} />
                        <button type="submit" className="primary">
                            Sign out
                        </button>
                    </form>
                    <a href={dashboard}>Stay signed in</a>
                </div>
            </main>
        </AuthLayout>
    );
}
