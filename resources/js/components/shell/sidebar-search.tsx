import { t as translate } from '@/lib/i18n';
import { useEffect, useMemo, useRef, useState } from 'react';
import { SidebarIcon } from './sidebar-icon';
import { hasTabIcon, TabIcon } from './tab-icon';
import type { ShellSection, ShellTab } from './types';

type Result = { title: string; url: string };

const searchIcon = (
    <svg
        className="h-5 w-5"
        fill="none"
        viewBox="0 0 24 24"
        stroke="currentColor"
        aria-hidden="true"
    >
        <path
            strokeLinecap="round"
            strokeLinejoin="round"
            strokeWidth="2"
            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"
        />
    </svg>
);

/** Bold the part of a title that matches what was typed. */
function mark(title: string, q: string) {
    const at =
        q.trim() === ''
            ? -1
            : title.toLowerCase().indexOf(q.trim().toLowerCase());
    if (at < 0) {
        return title;
    }
    const end = at + q.trim().length;

    return (
        <>
            {title.slice(0, at)}
            <strong className="font-extrabold text-[var(--text)]">
                {title.slice(at, end)}
            </strong>
            {title.slice(end)}
        </>
    );
}

/** A page-specific icon from the title (same icon set as the sidebar); null keeps the section's icon. */
const ICON_RULES: [RegExp, string][] = [
    [/shift.*request|request.*shift|swap/, 'repeat'],
    [/staffing|planner|manpower/, 'trending-up'],
    [/publish/, 'send'],
    [/dashboard|analytics/, 'chart'],
    [/my shift|my schedule|roster|assign shift/, 'calendar-range'],
    [/auto balance|balance|budget/, 'scale'],
    [/view shift|calendar|holiday/, 'calendar'],
    [/add shift|add employee|create employee|invite/, 'user-plus'],
    [/\bmy |self-/, 'id-card'],
    [/no shift|employee|masterlist|profile|201|applicant|guest/, 'users'],
    [/face/, 'scan-face'],
    [/qr/, 'qr-code'],
    [/kiosk|location/, 'map-pin'],
    [/exception/, 'triangle-alert'],
    [/correction/, 'pencil-line'],
    [/audit|log\b|history/, 'history'],
    [/security|sign-in|password|protection|role|permission/, 'shield'],
    [/approv|requisition/, 'clipboard-check'],
    [/cut-off|timesheet|report|document|record/, 'file-text'],
    [/overtime|official business/, 'timer'],
    [/attendance|session|timeout|clock/, 'clock'],
    [/leave/, 'calendar-plus'],
    [/claim|expense|reimburse/, 'wallet'],
    [/loan|advance/, 'hand-coins'],
    [/payroll|salary|payslip|service charge/, 'banknote'],
    [/tax|remittance/, 'percent'],
    [/benefit|diagnostic|clinic/, 'stethoscope'],
    [/payable|bill|receivable|ledger|financial|collection|payment/, 'receipt'],
    [/purchase|order|supplier|inventory|logistic/, 'package'],
    [/asset|maintenance|vehicle|fleet|trip/, 'wrench'],
    [/fuel/, 'fuel'],
    [
        /room|hotel|housekeeping|front desk|folio|reservation|booking/,
        'bed-double',
    ],
    [/restaurant|menu|kitchen|table|banquet|pos/, 'utensils'],
    [/course|learning|training|competenc/, 'graduation-cap'],
    [/appraisal|probation|performance|recognition|succession/, 'award'],
    [/job|interview|offer|pipeline|recruit|onboarding/, 'briefcase'],
    [/announce|notification|bot/, 'megaphone'],
    [/status|health/, 'activity'],
    [/separation|resign|clearance/, 'log-out'],
];

function SearchIcon({ name }: { name: string }) {
    // Tab icons (lucide) first; the sidebar's own icons for names only it has.
    return hasTabIcon(name) ? (
        <TabIcon name={name} />
    ) : (
        <SidebarIcon name={name} />
    );
}

const pathOf = (url: string) => url.split('?')[0].replace(/\.php$/, '');

function iconFor(
    title: string,
    url: string,
    tabs: ShellTab[],
    fallback: string,
): string {
    const path = pathOf(url);
    const tab = tabs.find((item) => pathOf(item.href) === path);
    if (tab?.icon) {
        return tab.icon;
    }
    const lower = title.toLowerCase();

    return ICON_RULES.find(([pattern]) => pattern.test(lower))?.[1] ?? fallback;
}

const folderOf = (url: string) =>
    url.split('?')[0].split('/').slice(0, 3).join('/');
const deptOf = (url: string) => url.split('?')[0].split('/')[1] ?? '';

type Group = {
    key: string;
    code: string;
    name: string;
    items: { result: Result; icon: string; index: number }[];
};

/** Group results like the sidebar: the section whose links live in the same folder (else the same department). */
function groupResults(results: Result[], sections: ShellSection[]): Group[] {
    const groups: Group[] = [];
    const ordered = [
        ...sections.filter((item) => item.code !== ''),
        ...sections.filter((item) => item.code === ''),
    ];
    results.forEach((result, index) => {
        const folder = folderOf(result.url);
        const dept = deptOf(result.url);
        let section: ShellSection | undefined;
        let icon = '';
        for (const candidate of ordered) {
            const link = candidate.links.find(
                (item) => folderOf(item.href) === folder,
            );
            if (link) {
                section = candidate;
                icon = link.icon;
                break;
            }
        }
        section ??= ordered.find((candidate) =>
            candidate.links.some((item) => deptOf(item.href) === dept),
        );
        icon ||=
            section?.links.find((item) => deptOf(item.href) === dept)?.icon ??
            section?.links[0]?.icon ??
            '';
        const key = section?.key ?? 'other';
        let group = groups.find((item) => item.key === key);
        if (!group) {
            group = {
                key,
                code: section?.code ?? '',
                name: section?.name ?? 'Other',
                items: [],
            };
            groups.push(group);
        }
        group.items.push({ result, icon, index });
    });

    let next = 0;
    for (const group of groups) {
        for (const item of group.items) {
            item.index = next++;
        }
    }

    return groups;
}

/**
 * main's sidebar search (resources/views/partials/global-search.php): searches pages through include/search.php.
 * "/" or Ctrl+K focuses it; in the collapsed sidebar the search button opens the sidebar first.
 */
export function SidebarSearch({
    onExpand,
    sections = [],
    tabs = [],
}: {
    onExpand: () => void;
    sections?: ShellSection[];
    tabs?: ShellTab[];
}) {
    const [q, setQ] = useState('');
    const [results, setResults] = useState<Result[]>([]);
    const [loading, setLoading] = useState(false);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(-1);
    const input = useRef<HTMLInputElement>(null);
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => {
        window.clearTimeout(timer.current);
        if (q.trim() === '') {
            setResults([]);
            setLoading(false);
            return;
        }
        setLoading(true);
        timer.current = window.setTimeout(async () => {
            try {
                const response = await fetch(
                    `/include/search.php?q=${encodeURIComponent(q.trim())}`,
                    {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' },
                    },
                );
                setResults(
                    response.ok ? ((await response.json()) as Result[]) : [],
                );
                setActive(-1);
            } catch {
                setResults([]);
            } finally {
                setLoading(false);
            }
        }, 200);
    }, [q]);

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            const target = event.target as HTMLElement | null;
            const typing =
                target &&
                (target.isContentEditable ||
                    /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName));
            if (
                (event.key === '/' && !typing) ||
                (event.key.toLowerCase() === 'k' &&
                    (event.ctrlKey || event.metaKey))
            ) {
                event.preventDefault();
                onExpand();
                input.current?.focus();
            }
        };
        document.addEventListener('keydown', onKey);

        return () => document.removeEventListener('keydown', onKey);
    }, [onExpand]);

    const go = (url: string) => {
        window.location.href = url;
    };
    const groups = useMemo(
        () => groupResults(results, sections),
        [results, sections],
    );
    const flat = groups.flatMap((group) =>
        group.items.map((item) => item.result),
    );
    // Two results can share one page (Assign Shift, My Shift): only the first is marked as the open page.
    const currentIndex = flat.findIndex(
        (result) => pathOf(result.url) === window.location.pathname,
    );
    const showResults = open && q.trim() !== '';

    return (
        <div className="sidebar-search relative mb-4 w-full px-2">
            <div className="relative flex items-center">
                <button
                    type="button"
                    className="ui-icon-button search-icon hidden"
                    aria-label={translate("Open search")}
                    onClick={() => {
                        onExpand();
                        window.setTimeout(() => input.current?.focus(), 50);
                    }}
                >
                    {searchIcon}
                </button>
                <div className="ui-field ui-field-has-action search-input relative w-full">
                    <div
                        className="ui-field-icon pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3"
                        aria-hidden="true"
                    >
                        {searchIcon}
                    </div>
                    <input
                        ref={input}
                        type="text"
                        id="inputSearch"
                        placeholder={translate("Search workspace…")}
                        autoComplete="off"
                        role="combobox"
                        aria-label={translate("Search the HR workspace")}
                        aria-controls="searchResults"
                        aria-haspopup="listbox"
                        aria-expanded={showResults}
                        className="w-full rounded-lg py-2 pr-4 pl-7 transition-all duration-200 focus:outline-none"
                        value={q}
                        onChange={(event) => {
                            setQ(event.target.value);
                            setOpen(true);
                        }}
                        onFocus={() => setOpen(true)}
                        onBlur={() =>
                            window.setTimeout(() => setOpen(false), 150)
                        }
                        onKeyDown={(event) => {
                            if (event.key === 'ArrowDown') {
                                event.preventDefault();
                                setActive((index) =>
                                    Math.min(index + 1, flat.length - 1),
                                );
                            } else if (event.key === 'ArrowUp') {
                                event.preventDefault();
                                setActive((index) => Math.max(index - 1, 0));
                            } else if (
                                event.key === 'Enter' &&
                                flat[Math.max(active, 0)]
                            ) {
                                go(flat[Math.max(active, 0)].url);
                            } else if (event.key === 'Escape') {
                                setOpen(false);
                                input.current?.blur();
                            }
                        }}
                    />
                    <kbd className="sidebar-search-shortcut" aria-hidden="true">
                        /
                    </kbd>
                </div>
                <div
                    id="searchLoading"
                    className={
                        loading
                            ? 'absolute inset-y-0 right-0 flex items-center pr-3'
                            : 'hidden'
                    }
                >
                    <div className="h-5 w-5 animate-spin rounded-full border-b-2 border-[var(--accent)]" />
                </div>
                <button
                    type="button"
                    id="clearSearch"
                    className={
                        q !== '' && !loading
                            ? 'ui-field-action'
                            : 'ui-field-action hidden'
                    }
                    aria-label={translate("Clear search")}
                    onClick={() => {
                        setQ('');
                        input.current?.focus();
                    }}
                >
                    <svg
                        className="h-5 w-5"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        aria-hidden="true"
                    >
                        <path
                            strokeLinecap="round"
                            strokeLinejoin="round"
                            strokeWidth="2"
                            d="M6 18L18 6M6 6l12 12"
                        />
                    </svg>
                </button>
            </div>
            {showResults && (
                <div className="search-results-dropdown absolute right-0 left-0 z-50 mt-2 overflow-hidden rounded-xl shadow-lg">
                    <ul
                        id="searchResults"
                        role="listbox"
                        aria-labelledby="inputSearch"
                        className="max-h-80 overflow-x-hidden overflow-y-auto py-1 text-sm"
                    >
                        {results.length === 0 ? (
                            <li className="px-3 py-2 text-[var(--muted)]">
                                {loading ? translate("Searching…") : translate("No page matches.")}
                            </li>
                        ) : (
                            groups.map((group) => (
                                <li
                                    key={group.key}
                                    role="presentation"
                                    className="sidebar-section"
                                >
                                    <div className="sidebar-section-heading gap-2">
                                        {group.code !== '' && (
                                            <span className="sidebar-section-code">
                                                {group.code}
                                            </span>
                                        )}
                                        <span className="sidebar-section-name">
                                            {group.name}
                                        </span>
                                    </div>
                                    <ul
                                        role="group"
                                        className="sidebar-section-links !pr-0"
                                    >
                                        {group.items.map(
                                            ({ result, icon, index }) => (
                                                <li
                                                    key={
                                                        result.url +
                                                        result.title
                                                    }
                                                    role="option"
                                                    aria-selected={
                                                        index === active
                                                    }
                                                >
                                                    <a
                                                        href={result.url}
                                                        className={`sidebar-link${index === currentIndex ? ' is-active' : ''}${index === active ? ' bg-[var(--surface-muted)]' : ''}`}
                                                        onMouseDown={(event) =>
                                                            event.preventDefault()
                                                        }
                                                    >
                                                        <SearchIcon
                                                            name={iconFor(
                                                                result.title,
                                                                result.url,
                                                                tabs,
                                                                icon,
                                                            )}
                                                        />
                                                        <span className="sidebar-text min-w-0 !whitespace-normal leading-tight">
                                                            {mark(
                                                                result.title,
                                                                q,
                                                            )}
                                                        </span>
                                                    </a>
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                </li>
                            ))
                        )}
                    </ul>
                    {/* main's keyboard hints under the results */}
                    <div className="search-results-footer" aria-hidden="true">
                        <span>
                            <kbd>↑↓</kbd>
                            <span>{translate("Navigate")}</span>
                        </span>
                        <span>
                            <kbd>{translate("Enter")}</kbd>
                            <span>{translate("Open")}</span>
                        </span>
                        <span>
                            <kbd>{translate("Esc")}</kbd>
                            <span>{translate("Close")}</span>
                        </span>
                    </div>
                </div>
            )}
        </div>
    );
}
