import { LanguageToggle } from '@/components/language-toggle';
import { Head } from '@inertiajs/react';
import { useEffect, type ReactNode } from 'react';

export default function AuthLayout({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    useEffect(() => {
        // The shared theme script loads before React mounts its controls.
        (
            window as Window & { HRTheme?: { refresh: () => void } }
        ).HRTheme?.refresh();
    }, []);
    return (
        <>
            <Head title={title} />
            <div className="public-language-setting"><LanguageToggle /></div>
            {children}
        </>
    );
}
