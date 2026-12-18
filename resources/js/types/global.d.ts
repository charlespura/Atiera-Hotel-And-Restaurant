/// <reference types="dom-speech-recognition" />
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
            unreadNotifications: number;
            serverNow: number;
            tableExport: { endpoint: string; token: string; level: string } | null;
            stepUp?: { purpose: string; id: string; visit: string | null } | null;
            [key: string]: unknown;
        };
    }
}
