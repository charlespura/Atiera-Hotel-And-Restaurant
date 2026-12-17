import { usePage } from '@inertiajs/react';

/** The `shell` prop (app/Shared/Navigation/Shell.php): main's sidebar, heading and module tabs. */
export type ShellLink = {
    label: string;
    short: string;
    href: string;
    icon: string;
    active: boolean;
    /** Not a React page (Live Office, kiosk): open it with a full page load. */
    reload: boolean;
};

export type ShellSection = {
    key: string;
    heading: string;
    code: string;
    name: string;
    current: boolean;
    links: ShellLink[];
};

export type ShellTab = {
    href: string;
    label: string;
    icon: string;
    external: boolean;
    configure: boolean;
    active: boolean;
};

export type Configuration = {
    group: string;
    groups: Record<string, string>;
    paths: Record<string, string>;
    /** Each type's lucide icon (tab-icon.tsx), the same one its module tab shows. */
    icons?: Record<string, string>;
    dedicated: boolean;
};

export type ShellData = {
    configuration?: Configuration | null;
    dashboard: string;
    sections: ShellSection[];
    mobile: ShellLink[];
    title: string | null;
    module: string | null;
    tabs: ShellTab[];
    account: { role: string; department: string; photo: string };
};

export function useShell(): ShellData | null {
    return (usePage().props.shell as ShellData | null | undefined) ?? null;
}
