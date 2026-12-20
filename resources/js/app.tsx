import { createInertiaApp } from '@inertiajs/react';
import { initializeTheme } from '@/hooks/use-appearance';
import { loadTranslations } from '@/lib/i18n';
import AppLayout from '@/layouts/app-layout';

const appName = import.meta.env.VITE_APP_NAME || 'ATIERA Hotel & Restaurant';

// Pages in these folders draw <AppLayout> inside themselves. Giving them the frame as their Inertia layout keeps the
// sidebar and header mounted between pages (the inner <AppLayout> passes through).
const FRAMED = /^(core1|core2|log1|log2|fin)\//;

// Keep createInertiaApp at module scope so Inertia can generate its SSR entry.
initializeTheme();
await loadTranslations();

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    progress: { color: '#4B5563' },
    layout: (name) => (FRAMED.test(name) ? AppLayout : undefined),
});
