import { createContext, useContext } from 'react';
import { Shell } from '@/components/shell/shell';
import type { BreadcrumbItem } from '@/types';

const InShell = createContext(false);

/**
 * Every staff page's layout: main's page frame (components/shell). Breadcrumbs are kept for old callers; main's frame
 * shows the "Module | Tab" heading instead.
 *
 * Pages that still wrap themselves in <AppLayout> get the frame from app.tsx's default layout too, so the frame stays
 * the same React element from page to page (no sidebar rebuild or flicker); the inner one then only passes through.
 */
export default function AppLayout({
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    if (useContext(InShell)) {
        return <>{children}</>;
    }

    return (
        <InShell.Provider value={true}>
            <Shell>{children}</Shell>
        </InShell.Provider>
    );
}
