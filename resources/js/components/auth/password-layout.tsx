import { t as translate } from '@/lib/i18n';
import type { ReactNode } from 'react';
import AuthLayout from '@/layouts/auth-layout';
import '../../../css/reset-password.css';
export default function PasswordLayout({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <AuthLayout title={title}>
            <div className="grid min-h-screen place-items-center gap-0 p-6 md:grid-cols-2 md:p-10">
                <div className="bg-watermark" aria-hidden="true">
                    <img src="/picture/logo.png" alt="" />
                </div>

                <section className="hidden h-full w-full items-center justify-center md:flex">
                    <div className="max-w-lg px-6 text-white">
                        <img
                            src="/picture/logo.png"
                            alt="ATIERA"
                            className="mb-6 w-56 drop-shadow-xl select-none"
                            draggable={false}
                        />
                        <h1 className="text-4xl leading-tight font-extrabold tracking-tight">
                            ATIERA{' '}
                            <span style={{ color: 'var(--gold)' }}>
                                HOTEL &amp; RESTAURANT
                            </span>
                        </h1>
                        <p className="mt-4 text-lg text-white/90">
                            {translate("Secure • Fast • Intuitive")}</p>
                    </div>
                </section>

                <main className="mx-auto w-full max-w-md">
                    <div className="card p-6 sm:p-8">
                        <div className="mb-2 flex items-center justify-between">
                            <h1 className="text-xl font-bold text-slate-700 dark:text-slate-200">
                                {title}
                            </h1>
                            <button
                                type="button"
                                data-theme-toggle
                                className="ui-button ui-button-secondary"
                                aria-pressed="false"
                                title={translate("Toggle dark mode")}
                            >
                                <span data-theme-label>{translate("Dark mode")}</span>
                            </button>
                        </div>
                        {children}
                        <div className="mt-6 border-t border-gray-200 pt-6 dark:border-gray-700">
                            <a
                                href="/index.php"
                                className="block w-full py-2 text-center font-medium text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300"
                            >
                                {translate("← Back to sign in")}</a>
                        </div>
                        <p className="mt-4 text-center text-xs text-slate-500 dark:text-slate-400">
                            © {new Date().getFullYear()} ATIERA Hotel &amp;
                            Restaurant
                        </p>
                    </div>
                </main>
            </div>
        </AuthLayout>
    );
}
