import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            unreadNotifications: number;
            serverNow: number;
            tableExport: { endpoint: string; token: string; level: string } | null;
            [key: string]: unknown;
        };
    }
}
