import { LanguageToggle } from '@/components/language-toggle';
import { Head } from '@inertiajs/react';
import { useEffect, type ReactNode } from 'react';

export default function AuthLayout({
    title,
    children,
    showLanguageToggle = true,
}: {
    title: string;
    children: ReactNode;
    showLanguageToggle?: boolean;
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
            {showLanguageToggle && <div className="public-language-setting"><LanguageToggle /></div>}
            {children}
        </>
    );
}
