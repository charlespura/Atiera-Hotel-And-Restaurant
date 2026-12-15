import PasswordLayout from '@/components/auth/password-layout';
import NewPassword from '@/components/auth/new-password';
type Props = {
    csrf: string;
    invite: boolean;
    linkValid: boolean;
    done: boolean;
    message: string;
    username: string | null;
};
export default function ResetPassword({
    csrf,
    invite,
    linkValid,
    done,
    message,
    username,
}: Props) {
    return (
        <PasswordLayout
            title={invite ? 'Welcome to ATIERA' : 'Set your password'}
        >
            {message && (
                <p
                    className={
                        done ? 'alert alert-success' : 'alert alert-error'
                    }
                    role="status"
                >
                    {message}
                </p>
            )}
            {done ? (
                <a
                    className="ui-button ui-button-primary w-full"
                    href="/index.php"
                >
                    Go to sign in
                </a>
            ) : linkValid ? (
                <>
                    {username && (
                        <p className="mb-4">
                            Your username is <strong>{username}</strong>. Choose
                            a password to finish setting up your account.
                        </p>
                    )}
                    <NewPassword csrf={csrf} />
                </>
            ) : (
                <>
                    <p className="alert alert-error" role="alert">
                        This link has expired, was already used, or is not
                        valid.
                    </p>
                    <p className="mb-4">
                        Request a new link with your registered email, or ask HR
                        to send you a new one.
                    </p>
                    <a
                        href="/shared/user/forgot-password.php"
                        className="ui-button ui-button-primary w-full"
                    >
                        Request a new link
                    </a>
                </>
            )}
        </PasswordLayout>
    );
}
