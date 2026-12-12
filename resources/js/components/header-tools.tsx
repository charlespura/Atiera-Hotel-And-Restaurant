import { router, usePage } from "@inertiajs/react";
import {
    Bell,
    CircleHelp,
    Clock,
    Download,
    Maximize,
    Minimize,
    Search,
} from "lucide-react";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { exportableTables, exportTable } from "@/lib/table-export";

/*
 * The header tools of the legacy header (resources/views/layouts/header.php), for the Laravel pages:
 * search (include/search.php), the notification bell (include/get-notifications.php), the server clock with today's
 * details (include/clock-info.php), System Help and full screen. Links open with a full page load, since a result can
 * still be a legacy page.
 */

const ZONE = "Asia/Manila";

function xsrf(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : "";
}

export function postJson(url: string, body: Record<string, unknown> = {}) {
    return fetch(url, {
        method: "POST",
        credentials: "same-origin",
        keepalive: true,
        headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-XSRF-TOKEN": xsrf(),
            "X-Requested-With": "XMLHttpRequest",
        },
        body: JSON.stringify(body),
    });
}

const iconButton =
    "inline-flex size-9 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground";

export function HeaderSearch() {
    const [q, setQ] = useState("");
    const [results, setResults] = useState<{ title: string; url: string }[]>(
        [],
    );
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
    const timer = useRef<number | undefined>(undefined);
    useEffect(() => {
        window.clearTimeout(timer.current);
        if (q.trim() === "") {
            setResults([]);
            return;
        }
        timer.current = window.setTimeout(async () => {
            try {
                const res = await fetch(
                    `/include/search.php?q=${encodeURIComponent(q.trim())}`,
                    {
                        credentials: "same-origin",
                        headers: { Accept: "application/json" },
                    },
                );
                setResults(
                    res.ok
                        ? ((await res.json()) as {
                              title: string;
                              url: string;
                          }[])
                        : [],
                );
                setActive(0);
            } catch {
                setResults([]);
            }
        }, 200);
    }, [q]);
    const go = (url: string) => {
        window.location.href = url;
    };
    return (
        <div className="relative hidden w-full max-w-xs md:block">
            <Search
                className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden
            />
            <input
                type="search"
                role="combobox"
                aria-expanded={open && results.length > 0}
                aria-controls="header-search-results"
                aria-label="Search pages"
                placeholder="Search pages…"
                className="h-9 w-full rounded-md border bg-background pr-3 pl-8 text-sm"
                value={q}
                onChange={(e) => {
                    setQ(e.target.value);
                    setOpen(true);
                }}
                onFocus={() => setOpen(true)}
                onBlur={() => window.setTimeout(() => setOpen(false), 150)}
                onKeyDown={(e) => {
                    if (e.key === "ArrowDown") {
                        e.preventDefault();
                        setActive((a) => Math.min(a + 1, results.length - 1));
                    } else if (e.key === "ArrowUp") {
                        e.preventDefault();
                        setActive((a) => Math.max(a - 1, 0));
                    } else if (e.key === "Enter" && results[active]) {
                        go(results[active].url);
                    } else if (e.key === "Escape") {
                        setOpen(false);
                    }
                }}
            />
            {open && q.trim() !== "" && (
                <ul
                    id="header-search-results"
                    role="listbox"
                    className="absolute top-full z-50 mt-1 max-h-80 w-full overflow-auto rounded-md border bg-popover py-1 text-sm shadow-lg"
                >
                    {results.length === 0 ? (
                        <li className="px-3 py-2 text-muted-foreground">
                            No page matches.
                        </li>
                    ) : (
                        results.map((r, i) => (
                            <li
                                key={r.url + r.title}
                                role="option"
                                aria-selected={i === active}
                            >
                                <a
                                    href={r.url}
                                    className={`block px-3 py-2 hover:bg-muted ${i === active ? "bg-muted" : ""}`}
                                    onMouseDown={(e) => e.preventDefault()}
                                >
                                    {r.title}
                                </a>
                            </li>
                        ))
                    )}
                </ul>
            )}
        </div>
    );
}

type BellItem = {
    notification_id: number;
    title: string;
    message: string;
    is_read: number;
    created_at: string;
    link: string | null;
    module: string;
};

function ago(value: string): string {
    const minutes = Math.floor(
        (Date.now() - new Date(value.replace(" ", "T")).getTime()) / 60000,
    );
    if (Number.isNaN(minutes)) return "";
    if (minutes < 1) return "Just now";
    if (minutes < 60) return `${minutes}m ago`;
    if (minutes < 1440) return `${Math.floor(minutes / 60)}h ago`;
    return `${Math.floor(minutes / 1440)}d ago`;
}

export function NotificationBell() {
    const { unreadNotifications } = usePage().props;
    const [unread, setUnread] = useState(unreadNotifications ?? 0);
    const [items, setItems] = useState<BellItem[]>([]);
    useEffect(() => setUnread(unreadNotifications ?? 0), [unreadNotifications]);
    const load = useCallback(async () => {
        try {
            const res = await fetch("/include/get-notifications.php?limit=8", {
                credentials: "same-origin",
                headers: { Accept: "application/json" },
            });
            const data = (await res.json()) as {
                items?: BellItem[];
                unread?: number;
            };
            setItems(data.items ?? []);
            setUnread(data.unread ?? 0);
        } catch {
            // the bell stays as it was
        }
    }, []);
    // The legacy bell checked every 30 seconds.
    useEffect(() => {
        const timer = window.setInterval(
            () => document.visibilityState === "visible" && void load(),
            30000,
        );
        return () => window.clearInterval(timer);
    }, [load]);
    function open(item: BellItem) {
        if (Number(item.is_read) === 0)
            void postJson("/shared/notifications/read", {
                id: item.notification_id,
            });
        if (item.link) window.location.href = item.link;
    }
    return (
        <DropdownMenu onOpenChange={(o) => o && void load()}>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    className={`${iconButton} relative`}
                    aria-label={
                        unread
                            ? `Notifications, ${unread} unread`
                            : "Notifications"
                    }
                >
                    <Bell className="size-5" aria-hidden />
                    {unread > 0 && (
                        <span className="absolute -top-0.5 -right-0.5 min-w-[18px] rounded-full bg-red-600 px-1 text-center text-[10px] leading-[18px] font-semibold text-white">
                            {unread > 99 ? "99+" : unread}
                        </span>
                    )}
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-80 p-0">
                <div className="flex items-center justify-between border-b px-3 py-2">
                    <strong className="text-sm">Notifications</strong>
                    {unread > 0 && (
                        <button
                            type="button"
                            className="text-xs font-medium text-primary hover:underline"
                            onClick={async () => {
                                await postJson(
                                    "/shared/notifications/read-all",
                                );
                                void load();
                            }}
                        >
                            Mark all as read
                        </button>
                    )}
                </div>
                <ul className="max-h-96 overflow-auto">
                    {items.length === 0 && (
                        <li className="px-3 py-6 text-center text-sm text-muted-foreground">
                            No notifications yet
                        </li>
                    )}
                    {items.map((item) => (
                        <li key={item.notification_id}>
                            <button
                                type="button"
                                onClick={() => open(item)}
                                className={`block w-full border-b px-3 py-2 text-left text-sm last:border-0 hover:bg-muted ${Number(item.is_read) === 0 ? "bg-primary/5" : ""}`}
                            >
                                {item.module && (
                                    <span className="block text-[11px] text-muted-foreground">
                                        {item.module}
                                    </span>
                                )}
                                <span
                                    className={`block ${Number(item.is_read) === 0 ? "font-semibold" : ""}`}
                                >
                                    {item.title}
                                </span>
                                <span className="line-clamp-2 block text-xs text-muted-foreground">
                                    {item.message}
                                </span>
                                <span className="block text-[11px] text-muted-foreground">
                                    {ago(item.created_at)}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
                <a
                    href="/shared/settings/view-notification"
                    className="block border-t px-3 py-2 text-center text-sm font-medium text-primary hover:bg-muted"
                >
                    View all notifications
                </a>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

type ClockData = {
    now: number;
    employee: boolean;
    shift: { name: string; start: string; end: string } | null;
    rest_day: boolean;
    attendance: { clock_in: string | null; clock_out: string | null } | null;
    holiday: { name: string; type: string; color: string | null } | null;
    cutoff: { date: string; pay_date: string | null } | null;
    error?: string;
};

const fmt = (date: Date, options: Intl.DateTimeFormatOptions) =>
    new Intl.DateTimeFormat("en-US", { timeZone: ZONE, ...options }).format(
        date,
    );
const timeText = (date: Date, seconds = false) =>
    fmt(date, {
        hour: "numeric",
        minute: "2-digit",
        ...(seconds ? { second: "2-digit" } : {}),
        hour12: true,
    });
function duration(ms: number): string {
    const minutes = Math.max(1, Math.round(Math.abs(ms) / 60000));
    if (minutes < 60) return `${minutes} min`;
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;
    return rest ? `${hours} h ${rest} min` : `${hours} h`;
}

export function HeaderClock() {
    const { serverNow } = usePage().props;
    const [offset, setOffset] = useState(() =>
        serverNow ? serverNow - Date.now() : 0,
    );
    const [tick, setTick] = useState(0);
    const [open, setOpen] = useState(false);
    const [info, setInfo] = useState<ClockData | null>(null);
    useEffect(() => {
        const timer = window.setInterval(
            () => setTick((t) => t + 1),
            open ? 1000 : 15000,
        );
        return () => window.clearInterval(timer);
    }, [open]);
    const now = useMemo(() => new Date(Date.now() + offset), [offset, tick]); // eslint-disable-line react-hooks/exhaustive-deps
    const drift =
        Math.abs(offset) >= 120000
            ? `This device's clock is ${duration(offset)} ${offset > 0 ? "behind" : "ahead"}. The time shown here is the server's.`
            : "";
    async function load() {
        try {
            const sent = Date.now();
            const res = await fetch("/include/clock-info.php", {
                credentials: "same-origin",
                headers: { Accept: "application/json" },
            });
            const data = (await res.json()) as ClockData;
            setOffset(data.now + (Date.now() - sent) / 2 - Date.now());
            setInfo(data);
        } catch {
            setInfo({
                error: "Today's details could not be loaded.",
            } as ClockData);
        }
    }
    const rows: [string, string, string?][] = [];
    if (info?.employee) {
        if (info.shift) {
            const start = new Date(info.shift.start);
            const end = new Date(info.shift.end);
            const t = now.getTime();
            rows.push([
                "Your shift",
                `${info.shift.name} · ${timeText(start)} – ${timeText(end)}`,
                t < start.getTime()
                    ? `Starts in ${duration(start.getTime() - t)}`
                    : t < end.getTime()
                      ? `Ends in ${duration(end.getTime() - t)}`
                      : `Ended ${duration(t - end.getTime())} ago`,
            ]);
            const att = info.attendance;
            rows.push(
                att?.clock_out
                    ? [
                          "Attendance",
                          `Clocked out ${timeText(new Date(att.clock_out))}`,
                          att.clock_in
                              ? `In at ${timeText(new Date(att.clock_in))}`
                              : "",
                      ]
                    : att?.clock_in
                      ? [
                            "Attendance",
                            `Clocked in ${timeText(new Date(att.clock_in))}`,
                        ]
                      : [
                            "Attendance",
                            "Not clocked in",
                            t >= start.getTime()
                                ? "Your shift has started"
                                : "",
                        ],
            );
        } else {
            rows.push([
                "Your shift",
                info.rest_day ? "Rest day" : "No shift today",
            ]);
        }
    }
    if (info?.holiday)
        rows.push(["Holiday", info.holiday.name, info.holiday.type]);
    if (info?.cutoff) {
        const day = (ymd: string) => new Date(`${ymd}T00:00:00+08:00`);
        const today = fmt(now, {
            year: "numeric",
            month: "2-digit",
            day: "2-digit",
        }).replace(/(\d+)\/(\d+)\/(\d+)/, "$3-$1-$2");
        const days = Math.round(
            (day(info.cutoff.date).getTime() - day(today).getTime()) / 86400000,
        );
        const short = (ymd: string) =>
            fmt(day(ymd), { month: "short", day: "numeric" });
        rows.push([
            "Payroll cut-off",
            `${short(info.cutoff.date)}${info.cutoff.pay_date ? ` · pay day ${short(info.cutoff.pay_date)}` : ""}`,
            days <= 0 ? "Today" : days === 1 ? "Tomorrow" : `In ${days} days`,
        ]);
    }
    if (info?.error) rows.push(["Note", info.error]);
    return (
        <DropdownMenu
            onOpenChange={(o) => {
                setOpen(o);
                if (o) void load();
            }}
        >
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    className="hidden h-9 items-center gap-2 rounded-md px-2 text-sm hover:bg-muted sm:inline-flex"
                    title={drift || "Philippine time (server clock)"}
                >
                    <Clock
                        className="size-4 text-muted-foreground"
                        aria-hidden
                    />
                    <time className="font-medium tabular-nums">
                        {timeText(now)}
                    </time>
                    <span className="hidden text-muted-foreground lg:inline">
                        {fmt(now, {
                            weekday: "short",
                            day: "numeric",
                            month: "short",
                        })}
                    </span>
                    {drift && (
                        <span
                            className="size-2 rounded-full bg-amber-500"
                            aria-hidden
                        />
                    )}
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-80 p-3">
                <p className="text-2xl font-semibold tabular-nums">
                    {timeText(now, true)}
                </p>
                <p className="text-sm">
                    {fmt(now, {
                        weekday: "long",
                        day: "numeric",
                        month: "long",
                        year: "numeric",
                    })}
                </p>
                <p className="text-xs text-muted-foreground">
                    Philippine time (UTC+8) · server clock
                </p>
                {drift && (
                    <p className="mt-2 text-xs text-amber-700 dark:text-amber-400">
                        {drift}
                    </p>
                )}
                <dl className="mt-3 space-y-2 text-sm" aria-live="polite">
                    {info === null ? (
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Today
                            </dt>
                            <dd>Loading…</dd>
                        </div>
                    ) : rows.length === 0 ? (
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Today
                            </dt>
                            <dd>Nothing scheduled</dd>
                        </div>
                    ) : (
                        rows.map(([label, value, detail]) => (
                            <div key={label}>
                                <dt className="text-xs text-muted-foreground">
                                    {label}
                                </dt>
                                <dd>
                                    {value}
                                    {detail && (
                                        <span className="block text-xs text-muted-foreground">
                                            {detail}
                                        </span>
                                    )}
                                </dd>
                            </div>
                        ))
                    )}
                </dl>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export function FullscreenButton() {
    const [active, setActive] = useState(false);
    const supported =
        typeof document !== "undefined" &&
        typeof document.documentElement.requestFullscreen === "function" &&
        document.fullscreenEnabled !== false;
    useEffect(() => {
        const sync = () => setActive(Boolean(document.fullscreenElement));
        document.addEventListener("fullscreenchange", sync);
        return () => document.removeEventListener("fullscreenchange", sync);
    }, []);
    if (!supported) return null;
    return (
        <button
            type="button"
            className={iconButton}
            aria-pressed={active}
            aria-label={active ? "Exit fullscreen" : "Enter fullscreen"}
            title={active ? "Exit fullscreen (Esc)" : "Enter fullscreen"}
            onClick={async () => {
                try {
                    if (document.fullscreenElement)
                        await document.exitFullscreen();
                    else await document.documentElement.requestFullscreen();
                    // The preference is kept for the next visit; a failure must not get in the way.
                    void postJson("/shared/header/fullscreen", {
                        fullscreen: document.fullscreenElement ? 1 : 0,
                    });
                } catch {
                    // the browser refused full screen
                }
            }}
        >
            {active ? (
                <Minimize className="size-5" aria-hidden />
            ) : (
                <Maximize className="size-5" aria-hidden />
            )}
        </button>
    );
}

export function HelpLink() {
    return (
        <a
            href="/shared/help"
            className={iconButton}
            aria-label="System Help"
            title="System Help"
            onClick={(e) => {
                e.preventDefault();
                router.visit("/shared/help");
            }}
        >
            <CircleHelp className="size-5" aria-hidden />
        </a>
    );
}

export function TableExportMenu() {
    const { tableExport } = usePage().props;
    const [tables, setTables] = useState<
        { table: HTMLTableElement; title: string }[]
    >([]);
    const [problem, setProblem] = useState("");
    if (!tableExport) return null;
    const locked = tableExport.level !== "none";
    const run = (table: HTMLTableElement, format: "pdf" | "xlsx") =>
        setProblem(
            exportTable(
                table,
                format,
                tableExport.endpoint,
                tableExport.token,
            ) ?? "",
        );
    return (
        <DropdownMenu
            onOpenChange={(o) => {
                if (o) {
                    setTables(exportableTables());
                    setProblem("");
                }
            }}
        >
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    className={`${iconButton} w-auto gap-1.5 px-2 text-sm`}
                    title={
                        locked
                            ? "Files are locked with a one-time password shown after export"
                            : "Download a table on this page"
                    }
                >
                    <Download className="size-4" aria-hidden />
                    <span className="hidden lg:inline">
                        {locked ? "🔒 Export" : "Export"}
                    </span>
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-80 p-2 text-sm">
                {tables.length === 0 && (
                    <p className="p-2 text-muted-foreground">
                        There is no table to export on this page.
                    </p>
                )}
                {tables.map(({ table, title }, i) => (
                    <div
                        key={`${title}-${i}`}
                        className="flex items-center justify-between gap-2 rounded-md p-2 hover:bg-muted"
                    >
                        <span className="min-w-0 truncate" title={title}>
                            {title}
                        </span>
                        <span className="flex gap-1">
                            <button
                                type="button"
                                className="rounded border px-2 py-0.5 text-xs"
                                onClick={() => run(table, "pdf")}
                            >
                                PDF
                            </button>
                            <button
                                type="button"
                                className="rounded border px-2 py-0.5 text-xs"
                                onClick={() => run(table, "xlsx")}
                            >
                                Excel
                            </button>
                        </span>
                    </div>
                ))}
                {problem && (
                    <p role="alert" className="p-2 text-destructive">
                        {problem}
                    </p>
                )}
                {locked && (
                    <p className="p-2 text-xs text-muted-foreground">
                        Files are locked with a one-time password shown after
                        export.
                    </p>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
