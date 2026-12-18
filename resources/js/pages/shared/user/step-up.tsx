import { Head } from '@inertiajs/react';
import { PasswordDialog } from '@/components/shell/step-up-dialog';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';

// A direct visit or expired session can reach this route without a calling page.
export default function StepUp({
    purpose,
    intended,
}: {
    purpose: string;
    intended: string;
}) {
    return (
        <>
            <Head title={t('Confirm your identity')} />
            <PasswordDialog
                purpose={purpose}
                onCancel={() => {
                    if (
                        document.referrer &&
                        new URL(document.referrer).origin === location.origin
                    )
                        history.back();
                    else location.assign('/');
                }}
                onConfirmed={() => {
                    const url = new URL(intended, location.origin);
                    location.assign(
                        url.origin === location.origin ? url.href : '/',
                    );
                }}
            />
        </>
    );
}

StepUp.layout = (page: React.ReactNode) => <AppLayout>{page}</AppLayout>;
