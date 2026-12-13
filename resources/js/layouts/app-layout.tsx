import { Shell } from '@/components/shell/shell';
import type { BreadcrumbItem } from '@/types';

/** Every staff page's layout: main's page frame (components/shell). Breadcrumbs are kept for old callers; main's frame shows the "Module | Tab" heading instead. */
export default function AppLayout({
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    return <Shell>{children}</Shell>;
}
