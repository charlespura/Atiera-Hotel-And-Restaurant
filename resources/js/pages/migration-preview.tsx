import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import AppLayout from '@/layouts/app-layout';
import type { ReactNode } from 'react';
import { Head } from '@inertiajs/react';

export default function MigrationPreview() {
    return (
        <>
            <Head title={translate("Migration preview")} />
            <div className="space-y-6">
                <PageTitle title="Laravel migration preview" fallback />
                <p className="mt-3 text-muted-foreground">
                    The Laravel and React foundation is ready. Existing ATIERA pages continue through the legacy bridge
                    while departments are migrated one at a time.
                </p>
            </div>
        </>
    );
}

MigrationPreview.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
