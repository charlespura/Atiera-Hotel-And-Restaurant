import { t as translate } from '@/lib/i18n';
import { router, usePage } from "@inertiajs/react";
import {
    Bell,
    CircleHelp,
    Maximize,
    Minimize,
} from "lucide-react";
import { useCallback, useEffect, useMemo, useState } from "react";
import {
    ClockPanel,
    duration,
    fmt,
    timeText,
    type ClockData,
} from "@/components/clock-panel";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";

/*
 * The header tools of the legacy header (resources/views/layouts/header.php), for the Laravel pages:
 * the notification bell (include/get-notifications.php), the clock with today's
 * details (include/clock-info.php), System Help and full screen. Links open with a full page load, since a result can
 * still be a legacy page.
 */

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

// main's header buttons (resources/views/layouts/header.php): ui-icon-button from components.css.
const iconButton = "header-icon-button ui-icon-button relative";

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
                    id="notifBell"
                    className={iconButton}
                    aria-label={
                        unread
                            ? translate("Notifications, :value1 unread", { value1: unread })
                            : translate("Notifications")
                    }
                >
                    <span className="notification-bell-glyph" aria-hidden>
                        <Bell className="h-4 w-4 sm:h-5 sm:w-5" />
                    </span>
                    {unread > 0 && (
                        <span
                            id="notifCount"
                            className="notification-bell-count absolute flex items-center justify-center rounded-full bg-gradient-to-r from-red-500 to-red-600 text-[10px] font-bold text-white shadow-lg ring-1 ring-white sm:text-xs sm:ring-2"
                        >
                            {unread > 99 ? "99+" : unread}
                        </span>
                    )}
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-[22rem] overflow-hidden rounded-2xl border-[var(--border)] bg-[var(--surface)] p-0 shadow-xl">
                <div className="flex items-center justify-between border-b border-[var(--border)] px-4 py-3">
                    <strong className="text-sm text-[var(--text)]">{translate("Notifications")}</strong>
                    {unread > 0 && (
                        <button
                            type="button"
                            className="text-xs font-medium text-[var(--accent)] hover:underline"
                            onClick={async () => {
                                await postJson(
                                    "/shared/notifications/read-all",
                                );
                                void load();
                            }}
                        >
                            {translate("Mark all as read")}</button>
                    )}
                </div>
                <ul className="max-h-96 overflow-auto">
                    {items.length === 0 && (
                        <li className="px-4 py-8 text-center text-sm text-[var(--muted)]">
                            {translate("No notifications yet")}</li>
                    )}
                    {items.map((item) => {
                        const unreadItem = Number(item.is_read) === 0;
                        return (
                            <li key={item.notification_id} className="border-b border-[var(--border)] last:border-0">
                                <button
                                    type="button"
                                    onClick={() => open(item)}
                                    className={`flex w-full gap-3 px-4 py-3 text-left transition-colors hover:bg-[var(--surface-hover)] ${unreadItem ? "bg-[var(--accent-soft)]" : "bg-[var(--surface)]"}`}
                                >
                                    <span
                                        aria-hidden
                                        className={`mt-1.5 h-2 w-2 flex-none rounded-full ${unreadItem ? "bg-[var(--accent)]" : "bg-transparent"}`}
                                    />
                                    <span className="min-w-0 flex-1">
                                        {item.module && (
                                            <span className="block text-[11px] font-medium tracking-wide text-[var(--muted)] uppercase">
                                                {item.module}
                                            </span>
                                        )}
                                        <span className={`block text-sm text-[var(--text)] ${unreadItem ? "font-semibold" : "font-medium"}`}>
                                            {item.title}
                                        </span>
                                        <span className="mt-0.5 line-clamp-2 block text-xs text-[var(--muted)]">
                                            {item.message}
                                        </span>
                                        <span className="mt-1 block text-[11px] text-[var(--muted)]">
                                            {ago(item.created_at)}
                                            {unreadItem && <span className="sr-only">  {translate("· unread")}</span>}
                                        </span>
                                    </span>
                                </button>
                            </li>
                        );
                    })}
                </ul>
                <a
                    href="/shared/settings/view-notification"
                    className="block border-t border-[var(--border)] px-4 py-3 text-center text-sm font-medium text-[var(--accent)] hover:bg-[var(--surface-hover)]"
                >
                    {translate("View all notifications")}</a>
            </DropdownMenuContent>
        </DropdownMenu>
    );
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
            open ? 5000 : 15000,
        );
        return () => window.clearInterval(timer);
    }, [open]);
    const now = useMemo(() => new Date(Date.now() + offset), [offset, tick]); // eslint-disable-line react-hooks/exhaustive-deps
    const drift =
        Math.abs(offset) >= 120000
            ? `This device's clock is ${duration(offset)} ${offset > 0 ? "behind" : "ahead"}. The time shown here is the system's, not this device's.`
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
                    id="clockButton"
                    className="account-clock"
                    title={drift || translate("Philippine time")}
                    aria-label={translate("Philippine time. Show today's shift and payroll dates")}
                >
                    <time className="account-clock-time">
                        {timeText(now)}
                    </time>
                    <span className="account-clock-date" aria-hidden>
                        {fmt(now, {
                            weekday: "short",
                            day: "numeric",
                            month: "short",
                        })}
                    </span>
                    {drift && (
                        <span className="account-clock-drift" aria-hidden />
                    )}
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                sideOffset={8}
                className="clock-panel"
            >
                <ClockPanel now={now} info={info} drift={drift} />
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
            aria-label={active ? translate("Exit fullscreen") : translate("Enter fullscreen")}
            title={active ? translate("Exit fullscreen (Esc)") : translate("Enter fullscreen")}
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
                <Minimize className="h-4 w-4 sm:h-5 sm:w-5" aria-hidden />
            ) : (
                <Maximize className="h-4 w-4 sm:h-5 sm:w-5" aria-hidden />
            )}
        </button>
    );
}

export function HelpLink() {
    return (
        <a
            href="/shared/help"
            className={iconButton}
            aria-label={translate("System Help")}
            title={translate("System Help")}
            onClick={(e) => {
                e.preventDefault();
                router.visit("/shared/help");
            }}
        >
            <CircleHelp className="h-4 w-4 sm:h-5 sm:w-5" aria-hidden />
        </a>
    );
}
