import { t as translate } from '@/lib/i18n';
import PasswordLayout from '@/components/auth/password-layout';
import NewPassword from '@/components/auth/new-password';
type Props = {
    csrf: string;
    message: string;
    messageType: string;
    showResetForm: boolean;
    showRequestForm: boolean;
    resetToken: string;
};
export default function ForgotPassword({
    csrf,
    message,
    messageType,
    showResetForm,
    showRequestForm,
    resetToken,
}: Props) {
    return (
        <PasswordLayout title={translate("Password Recovery")}>
            {message && (
                <div
                    className={
                        messageType === 'success'
                            ? 'alert alert-success'
                            : 'alert alert-error'
                    }
                    role="status"
                >
                    {message}
                </div>
            )}
            {showResetForm && (
                <>
                    <NewPassword csrf={csrf} resetToken={resetToken} />
                    <a
                        href="/shared/user/forgot-password.php"
                        className="mt-4 block text-center"
                    >
                        {translate("Request new link")}</a>
                </>
            )}
            {showRequestForm && (
                <form method="POST" className="space-y-6">
                    <input type="hidden" name="_token" value={csrf} />
                    <div className="mb-4">
                        <p className="mb-4 text-gray-600 dark:text-gray-400">
                            {translate("Enter your email address and we'll send you a password reset link.")}</p>

                        <label
                            htmlFor="email"
                            className="mb-2 block font-semibold text-gray-900 dark:text-gray-300"
                        >
                            {translate("Email address")}</label>
                        <div className="ui-field ui-field-has-icon relative">
                            <div className="ui-field-icon" aria-hidden="true">
                                <svg
                                    aria-hidden="true"
                                    className="h-5 w-5"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="2"
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                >
                                    <rect
                                        x="2"
                                        y="4"
                                        width="20"
                                        height="16"
                                        rx="2"
                                    ></rect>
                                    <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"></path>
                                </svg>
                            </div>
                            <input
                                id="email"
                                name="email"
                                type="email"
                                autoComplete="email"
                                aria-describedby="recovery-email-help"
                                className="ui-input w-full rounded-xl border border-gray-300 bg-white py-3 pr-4 pl-10 text-black placeholder-gray-500 transition-all duration-200 focus:border-transparent focus:ring-2 focus:ring-blue-500 focus:outline-none dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder-gray-400"
                                placeholder={translate("Enter your registered email")}
                                required
                            />
                        </div>

                        <p
                            id="recovery-email-help"
                            className="mt-2 text-xs text-gray-500 dark:text-gray-400"
                        >
                            {translate("Check your spam folder if you don't see the email")}</p>
                    </div>

                    <button
                        type="submit"
                        name="send_reset"
                        className="ui-button ui-button-primary w-full"
                    >
                        {translate("Send Reset Link")}</button>
                </form>
            )}
        </PasswordLayout>
    );
}
