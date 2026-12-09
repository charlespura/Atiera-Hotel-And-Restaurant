import { Head } from '@inertiajs/react';

export default function MigrationPreview() {
    return (
        <>
            <Head title="Migration preview" />
            <main className="mx-auto max-w-3xl p-8">
                <h1 className="text-2xl font-semibold">Laravel migration preview</h1>
                <p className="mt-3 text-muted-foreground">
                    The Laravel and React foundation is ready. Existing ATIERA pages continue through the legacy bridge
                    while departments are migrated one at a time.
                </p>
            </main>
        </>
    );
}