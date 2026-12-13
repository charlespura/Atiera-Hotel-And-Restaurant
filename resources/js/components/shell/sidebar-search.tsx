import { useEffect, useRef, useState } from 'react';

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

/**
 * main's sidebar search (resources/views/partials/global-search.php): searches pages through include/search.php.
 * "/" or Ctrl+K focuses it; in the collapsed sidebar the search button opens the sidebar first.
 */
export function SidebarSearch({ onExpand }: { onExpand: () => void }) {
    const [q, setQ] = useState('');
    const [results, setResults] = useState<Result[]>([]);
    const [loading, setLoading] = useState(false);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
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
                setActive(0);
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
    const showResults = open && q.trim() !== '';

    return (
        <div className="sidebar-search relative mb-4 w-full px-2">
            <div className="relative flex items-center">
                <button
                    type="button"
                    className="ui-icon-button search-icon hidden"
                    aria-label="Open search"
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
                        placeholder="Search workspace…"
                        autoComplete="off"
                        role="combobox"
                        aria-label="Search the HR workspace"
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
                                    Math.min(index + 1, results.length - 1),
                                );
                            } else if (event.key === 'ArrowUp') {
                                event.preventDefault();
                                setActive((index) => Math.max(index - 1, 0));
                            } else if (
                                event.key === 'Enter' &&
                                results[active]
                            ) {
                                go(results[active].url);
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
                    aria-label="Clear search"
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
                    className="max-h-80 overflow-auto py-1 text-sm"
                >
                    {results.length === 0 ? (
                        <li className="px-3 py-2 text-[var(--muted)]">
                            {loading ? 'Searching…' : 'No page matches.'}
                        </li>
                    ) : (
                        results.map((result, index) => (
                            <li
                                key={result.url + result.title}
                                role="option"
                                aria-selected={index === active}
                            >
                                <a
                                    href={result.url}
                                    className={`block px-3 py-2 hover:bg-[var(--surface-muted)] ${index === active ? 'bg-[var(--surface-muted)]' : ''}`}
                                    onMouseDown={(event) =>
                                        event.preventDefault()
                                    }
                                >
                                    {result.title}
                                </a>
                            </li>
                        ))
                    )}
                </ul>
                {/* main's keyboard hints under the results */}
                <div className="search-results-footer" aria-hidden="true">
                    <span><kbd>↑↓</kbd><span>Navigate</span></span>
                    <span><kbd>Enter</kbd><span>Open</span></span>
                    <span><kbd>Esc</kbd><span>Close</span></span>
                </div>
                </div>
            )}
        </div>
    );
}
