import { t as translate } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { SidebarIcon } from './sidebar-icon';
import { SidebarSearch } from './sidebar-search';
import type { ShellData, ShellLink } from './types';

const SECTIONS_KEY = 'atiera:sidebar-collapsed-sections';

function read(key: string): string | null {
    try {
        return window.localStorage.getItem(key);
    } catch {
        return null;
    }
}

function write(key: string, value: string): void {
    try {
        window.localStorage.setItem(key, value);
    } catch {
        // Storage can be unavailable in private browsing.
    }
}

/** Collapsed sidebar, saved like main's sidebar.js: `sidebar-collapsed` on <html>, localStorage.sidebar_state. */
export function useCollapsed(): [boolean, (collapsed: boolean) => void] {
    const [collapsed, setState] = useState(
        () =>
            typeof document !== 'undefined' &&
            document.documentElement.classList.contains('sidebar-collapsed'),
    );
    const set = useCallback((value: boolean) => {
        setState(value);
        document.documentElement.classList.toggle('sidebar-collapsed', value);
        write('sidebar_state', value ? 'collapsed' : 'expanded');
    }, []);

    return [collapsed, set];
}

export function useIsPhone(): boolean {
    const [phone, setPhone] = useState(
        () =>
            typeof window !== 'undefined' &&
            window.matchMedia('(max-width: 767px)').matches,
    );
    useEffect(() => {
        const query = window.matchMedia('(max-width: 767px)');
        const change = () => setPhone(query.matches);
        query.addEventListener('change', change);

        return () => query.removeEventListener('change', change);
    }, []);

    return phone;
}

/** main's resources/views/layouts/navigation.php: brand, collapse button, search and the department sections. */
export function Sidebar({
    shell,
    open,
    onClose,
}: {
    shell: ShellData;
    open: boolean;
    onClose: () => void;
}) {
    const [collapsed, setCollapsed] = useCollapsed();
    const phone = useIsPhone();
    const closeButton = useRef<HTMLButtonElement>(null);
    const aside = useRef<HTMLElement>(null);
    const [folded, setFolded] = useState<string[]>(() => {
        try {
            const stored = read(SECTIONS_KEY);
            if (stored === null) {
                return shell.sections
                    .filter((section) => section.code && !section.current)
                    .map((section) => section.key);
            }
            const saved = JSON.parse(stored) as unknown;

            return Array.isArray(saved)
                ? saved.filter((key): key is string => typeof key === 'string')
                : [];
        } catch {
            return [];
        }
    });
    const fold = (key: string, value: boolean) => {
        setFolded((current) => {
            const next = value
                ? [...new Set([...current, key])]
                : current.filter((item) => item !== key);
            write(SECTIONS_KEY, JSON.stringify(next));

            return next;
        });
    };

    // Opening a page in a folded section unfolds it (main: hr:navigation:complete).
    const current = shell.sections.find((section) => section.current)?.key;
    useEffect(() => {
        if (current && folded.includes(current)) {
            fold(current, false);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [current]);

    // Keep the open page's link in view: after a full load (or a long jump in the list) the sidebar would otherwise
    // start at the top, far from the department the reader is working in.
    const activeHref = shell.sections
        .flatMap((section) => section.links)
        .find((link) => link.active)?.href;
    useEffect(() => {
        const link = aside.current?.querySelector<HTMLElement>('.sidebar-link.is-active');
        const box = aside.current?.querySelector<HTMLElement>('.sidebar-navigation');
        if (!link || !box) {
            return;
        }
        const linkBox = link.getBoundingClientRect();
        const view = box.getBoundingClientRect();
        if (linkBox.top < view.top || linkBox.bottom > view.bottom) {
            box.scrollTop += linkBox.top - view.top - view.height / 3;
        }
    }, [activeHref]);

    // Phone: focus the close button, keep Tab inside, Escape closes.
    useEffect(() => {
        if (!phone || !open) {
            return;
        }
        closeButton.current?.focus();
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                onClose();
                return;
            }
            if (event.key !== 'Tab' || !aside.current) {
                return;
            }
            const controls = [
                ...aside.current.querySelectorAll<HTMLElement>(
                    'a[href], button:not([disabled]), input:not([disabled])',
                ),
            ].filter((element) => element.getClientRects().length);
            const first = controls[0];
            const last = controls[controls.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last?.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first?.focus();
            }
        };
        document.addEventListener('keydown', onKey);

        return () => document.removeEventListener('keydown', onKey);
    }, [phone, open, onClose]);

    const expand = useCallback(() => setCollapsed(false), [setCollapsed]);

    return (
        <aside
            id="sidebar"
            ref={aside}
            className={`app-sidebar${collapsed ? ' collapsed' : ''}${open ? ' sidebar-open' : ''}`}
            aria-label={translate("Main navigation")}
            inert={phone && !open ? true : undefined}
        >
            <div className="sidebar-brand">
                <Link
                    href={shell.dashboard}
                    className="sidebar-brand-link"
                    aria-label={translate("ATIERA Hotel & Restaurant dashboard")}
                >
                    <span className="sidebar-brand-mark">
                        <img
                            src="/picture/logo2.png"
                            alt=""
                            width="36"
                            height="36"
                        />
                    </span>
                    <span className="sidebar-brand-copy">
                        <strong>ATIERA</strong>
                        <span>Hotel &amp; Restaurant</span>
                    </span>
                </Link>
                <button
                    ref={closeButton}
                    type="button"
                    className="sidebar-mobile-close"
                    aria-label={translate("Close navigation")}
                    onClick={onClose}
                >
                    <SidebarIcon name="close" />
                </button>
                <button
                    type="button"
                    id="sidebar-toggle"
                    className="sidebar-toggle"
                    aria-controls="sidebar"
                    aria-expanded={!collapsed}
                    aria-label={
                        collapsed ? translate("Expand navigation") : translate("Collapse navigation")
                    }
                    onClick={() => setCollapsed(!collapsed)}
                >
                    <SidebarIcon name="chevron" />
                </button>
            </div>
            <nav className="sidebar-navigation" aria-label={translate("Workspace")}>
                <SidebarSearch onExpand={expand} sections={shell.sections} tabs={shell.tabs} />
                {shell.sections.map((section) => {
                    const isFolded = folded.includes(section.key);
                    const linksId = `sidebar-section-links-${section.key}`;

                    return (
                        <section
                            key={section.key}
                            className={`sidebar-section${section.current ? ' is-current' : ''}${isFolded ? ' is-collapsed' : ''}`}
                            aria-label={section.heading}
                        >
                            <h2 className="sidebar-section-heading">
                                <button
                                    type="button"
                                    className="sidebar-section-toggle"
                                    aria-expanded={!isFolded}
                                    aria-controls={linksId}
                                    onClick={() => fold(section.key, !isFolded)}
                                >
                                    {section.code !== '' && (
                                        <span className="sidebar-section-code">
                                            {section.code}
                                        </span>
                                    )}
                                    <span className="sidebar-section-name">
                                        {section.name}
                                    </span>
                                    <svg
                                        className="sidebar-section-chevron"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        strokeWidth="2"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        aria-hidden="true"
                                    >
                                        <path d="m6 9 6 6 6-6" />
                                    </svg>
                                </button>
                            </h2>
                            <div className="sidebar-section-links" id={linksId}>
                                {section.links.map((link) => (
                                    <SidebarLink
                                        key={link.label}
                                        link={link}
                                        onNavigate={onClose}
                                    />
                                ))}
                            </div>
                        </section>
                    );
                })}
            </nav>
        </aside>
    );
}

function SidebarLink({
    link,
    onNavigate,
}: {
    link: ShellLink;
    onNavigate: () => void;
}) {
    const props = {
        className: `sidebar-link${link.active ? ' is-active' : ''}`,
        title: link.label,
        'aria-current': link.active ? ('page' as const) : undefined,
    };
    const content = (
        <>
            <SidebarIcon name={link.icon} />
            <span className="sidebar-text">{link.label}</span>
        </>
    );

    return link.reload ? (
        <a href={link.href} data-reload="" {...props}>
            {content}
        </a>
    ) : (
        <Link href={link.href} onClick={onNavigate} {...props}>
            {content}
        </Link>
    );
}
