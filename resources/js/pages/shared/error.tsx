import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageTitle } from '@/components/shell/page-title';
import AppLayout from '@/layouts/app-layout';
import { t, tk } from '@/lib/i18n';

type Props = { status: number; message: string | null; home: string };

// [heading, what happened and what to do, can trying again help]
const TEXT: Record<number, [string, string, boolean]> = {
    403: [
        tk('You cannot open this page'),
        tk(
            'Your account does not have access to it. Ask your manager or an administrator if you need it for your work.',
        ),
        false,
    ],
    404: [
        tk('Page not found'),
        tk(
            'The page or record may have been moved or deleted, or the address is mistyped.',
        ),
        false,
    ],
    419: [
        tk('This page was open too long'),
        tk('For your security, open it again and repeat your last step.'),
        true,
    ],
    429: [
        tk('Too many tries'),
        tk('Please wait a minute, then try again.'),
        true,
    ],
    500: [
        tk('Something went wrong'),
        tk(
            'It is not your fault. Try again, and tell IT if it keeps happening.',
        ),
        true,
    ],
    503: [
        tk('Not available right now'),
        tk('This part of ATIERA is off or being updated. Try again later.'),
        true,
    ],
};

/** Every error a person can meet (App\Support\ErrorPage), in the staff frame when they are signed in. */
export default function ErrorPage({ status, message, home }: Props) {
    const [title, help, retry] = TEXT[status] ?? TEXT[500];
    const homeStyle = retry ? 'ui-button-secondary' : 'ui-button-primary';

    return (
        <>
            <Head title={t(title)} />
            <PageTitle title={t(title)} />
            <section className="hr-card hr-page-state">
                <p className="hr-page-state-code">
                    {t('Error :status', { status })}
                </p>
                <h1>{t(title)}</h1>
                <p>{message ?? t(help)}</p>
                <div className="hr-actions">
                    {retry && (
                        <button
                            type="button"
                            className="ui-button ui-button-primary"
                            onClick={() => window.location.reload()}
                        >
                            {t('Try again')}
                        </button>
                    )}
                    <a className={`ui-button ${homeStyle}`} href={home}>
                        {home === '/shared/dashboard'
                            ? t('Go to the dashboard')
                            : t('Go to the home page')}
                    </a>
                </div>
            </section>
        </>
    );
}

function ErrorLayout({ children }: { children: ReactNode }) {
    const signedIn = Boolean(usePage().props.shell);

    return signedIn ? (
        <AppLayout>{children}</AppLayout>
    ) : (
        <main className="hr-page p-6">{children}</main>
    );
}

ErrorPage.layout = (page: ReactNode) => <ErrorLayout>{page}</ErrorLayout>;
