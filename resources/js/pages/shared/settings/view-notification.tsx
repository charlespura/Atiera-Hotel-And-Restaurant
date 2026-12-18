import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from "@inertiajs/react";
import { BellOff, CheckCheck, SlidersHorizontal } from "lucide-react";
import { DynamicIcon } from "lucide-react/dynamic";
import type { IconName } from "lucide-react/dynamic";
import { useCallback, useEffect, useState } from "react";
import type { ReactNode } from "react";
import { Notice } from "@/components/erp";
import { Button } from "@/components/ui/button";
import AppLayout from "@/layouts/app-layout";

type Item = {
    notification_id: number;
    title: string;
    message: string;
    is_read: number;
    created_at: string;
    link: string | null;
    module: string;
    icon: string;
    tone: string;
};
type Feed = {
    items: Item[];
    unread: number;
    has_more: boolean;
    departments?: Record<
        string,
        { label: string; total: number; unread: number }
    >;
    error?: string;
};

const PAGE_SIZE = 50;
const toneClass: Record<string, string> = {
    info: "bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300",
    success:
        "bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300",
    warning:
        "bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300",
    danger: "bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300",
    purple: "bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-300",
    accent: "bg-primary/10 text-primary",
    neutral: "bg-muted text-muted-foreground",
};

const parse = (value: string) =>
    new Date(String(value || "").replace(" ", "T"));

function timeAgo(value: string): string {
    const date = parse(value);
    const minutes = Math.floor((Date.now() - date.getTime()) / 60000);
    if (Number.isNaN(minutes)) return "";
    if (minutes < 1) return "Just now";
    if (minutes < 60) return `${minutes}m ago`;
    if (minutes < 1440) return `${Math.floor(minutes / 60)}h ago`;
    if (minutes < 10080) return `${Math.floor(minutes / 1440)}d ago`;
    return date.toLocaleTimeString([], { hour: "numeric", minute: "2-digit" });
}

/** "Today", "Yesterday", or "Mon, Nov 24" (with the year when it is not this year). */
function dayHeading(value: string): string {
    const date = parse(value);
    if (Number.isNaN(date.getTime())) return "Earlier";
    const today = new Date();
    const start = (d: Date) =>
        new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
    const days = Math.round((start(today) - start(date)) / 86400000);
    if (days === 0) return "Today";
    if (days === 1) return "Yesterday";
    return date.toLocaleDateString([], {
        weekday: "short",
        month: "short",
        day: "numeric",
        ...(date.getFullYear() !== today.getFullYear()
            ? { year: "numeric" }
            : {}),
    });
}

function xsrf(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : "";
}

async function post(url: string, body: Record<string, string> = {}) {
    await fetch(url, {
        method: "POST",
        credentials: "same-origin",
        keepalive: true,
        headers: {
            "Content-Type": "application/x-www-form-urlencoded",
            Accept: "application/json",
            "X-XSRF-TOKEN": xsrf(),
            "X-Requested-With": "XMLHttpRequest",
        },
        body: new URLSearchParams(body).toString(),
    });
}

export default function ViewNotification() {
    const [items, setItems] = useState<Item[]>([]);
    const [departments, setDepartments] = useState<Feed["departments"]>({});
    const [unread, setUnread] = useState(0);
    const [hasMore, setHasMore] = useState(false);
    const [department, setDepartment] = useState("all");
    const [unreadOnly, setUnreadOnly] = useState(false);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState("");

    const load = useCallback(
        async (reset: boolean, before?: number) => {
            setLoading(true);
            const params = new URLSearchParams({ limit: String(PAGE_SIZE) });
            if (reset) params.set("summary", "1");
            if (department !== "all") params.set("department", department);
            if (unreadOnly) params.set("unread", "1");
            if (!reset && before) params.set("before", String(before));
            try {
                const res = await fetch(
                    `/include/get-notifications.php?${params}`,
                    {
                        credentials: "same-origin",
                        headers: { Accept: "application/json" },
                    },
                );
                const data: Feed = await res.json();
                if (data.error) {
                    setError(data.error);
                    return;
                }
                setError("");
                setItems((current) =>
                    reset ? data.items : [...current, ...data.items],
                );
                setUnread(data.unread);
                setHasMore(data.has_more);
                if (data.departments) {
                    setDepartments(data.departments);
                    if (department !== "all" && !data.departments[department]) {
                        setDepartment("all");
                    }
                }
            } catch {
                setError("Notifications are unavailable right now.");
            } finally {
                setLoading(false);
            }
        },
        [department, unreadOnly],
    );

    useEffect(() => {
        void load(true);
    }, [load]);

    function open(item: Item) {
        if (Number(item.is_read) === 0) {
            void post("/shared/notifications/read", {
                id: String(item.notification_id),
            });
            setItems((list) =>
                list.map((n) =>
                    n.notification_id === item.notification_id
                        ? { ...n, is_read: 1 }
                        : n,
                ),
            );
            setUnread((n) => Math.max(0, n - 1));
        }
        // A full page load: the link may still be a legacy page, which an Inertia visit cannot show.
        if (item.link) {
            window.location.href = item.link;
        }
    }
    async function markAll() {
        await post("/shared/notifications/read-all");
        void load(true);
    }

    const codes = Object.keys(departments ?? {});
    let lastHeading: string | null = null;
    return (
        <>
            <Head title={translate("Notifications")} />
            <div className="space-y-3.5">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <PageTitle title={translate("Notifications")} fallback />
                        <p className="text-sm text-muted-foreground">
                            <strong className="text-foreground">
                                {unread}
                            </strong>{" "}
                            {translate("unread")}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            aria-pressed={unreadOnly}
                            onClick={() => setUnreadOnly(!unreadOnly)}
                            className="inline-flex h-9 items-center gap-2 rounded-md border px-3 text-sm font-medium"
                        >
                            <span
                                aria-hidden
                                className={`relative h-[18px] w-[30px] rounded-full transition-colors ${unreadOnly ? "bg-primary" : "bg-border"}`}
                            >
                                <span
                                    className={`absolute top-[3px] left-[3px] size-3 rounded-full bg-background transition-transform ${unreadOnly ? "translate-x-3" : ""}`}
                                />
                            </span>
                            {translate("Unread only")}</button>
                        <Button
                            variant="outline"
                            disabled={unread === 0}
                            onClick={() => void markAll()}
                        >
                            <CheckCheck aria-hidden />
                            {translate("Mark all as read")}</Button>
                        <Button asChild variant="outline" size="icon">
                            <Link
                                href="/shared/settings/notification-preferences"
                                aria-label={translate("Notification preferences")}
                                title={translate("Notification preferences")}
                            >
                                <SlidersHorizontal aria-hidden />
                            </Link>
                        </Button>
                    </div>
                </header>

                <div
                    role="toolbar"
                    aria-label={translate("Filter by department")}
                    className="flex gap-1.5 overflow-x-auto pb-0.5"
                >
                    {["all", ...codes].map((code) => {
                        const count =
                            code === "all"
                                ? 0
                                : (departments?.[code]?.unread ?? 0);
                        return (
                            <button
                                key={code}
                                type="button"
                                aria-pressed={department === code}
                                title={
                                    code === "all"
                                        ? translate("All departments")
                                        : departments?.[code]?.label
                                }
                                onClick={() => setDepartment(code)}
                                className={`inline-flex h-8 flex-none items-center gap-1.5 rounded-full border px-3 text-xs font-medium ${department === code ? "border-primary bg-primary/10 text-primary" : "text-muted-foreground hover:text-foreground"}`}
                            >
                                {code === "all" ? translate("All") : code}
                                {count > 0 && (
                                    <span
                                        aria-label={translate(":value1 unread", { value1: count })}
                                        className="min-w-[18px] rounded-full bg-red-100 px-1 text-[11px] leading-[18px] text-red-700 dark:bg-red-950 dark:text-red-300"
                                    >
                                        {count > 99 ? "99+" : count}
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>

                {error && <Notice tone="danger">{error}</Notice>}

                <div className="overflow-hidden rounded-xl border bg-card">
                    {items.length === 0 && !loading ? (
                        <div className="grid justify-items-center gap-2.5 px-4 py-12 text-center text-sm text-muted-foreground">
                            <span className="grid size-12 place-items-center rounded-full bg-muted">
                                <BellOff className="size-5" aria-hidden />
                            </span>
                            {codes.length > 0
                                ? translate("No notifications match this filter")
                                : translate("No notifications yet")}
                        </div>
                    ) : (
                        items.map((item) => {
                            const heading = dayHeading(item.created_at);
                            const showHeading = heading !== lastHeading;
                            lastHeading = heading;
                            const isUnread = Number(item.is_read) === 0;
                            return (
                                <div key={item.notification_id}>
                                    {showHeading && (
                                        <div className="border-t bg-muted/50 px-4 py-2 text-[11px] font-bold tracking-wider text-muted-foreground uppercase first:border-t-0">
                                            {heading}
                                        </div>
                                    )}
                                    <div
                                        role="link"
                                        tabIndex={0}
                                        onClick={() => open(item)}
                                        onKeyDown={(e) =>
                                            e.key === "Enter" && open(item)
                                        }
                                        className={`grid cursor-pointer grid-cols-[40px_minmax(0,1fr)_auto] items-start gap-3.5 border-t px-4 py-3.5 hover:bg-muted/50 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-primary ${isUnread ? "bg-primary/5" : ""}`}
                                    >
                                        <span
                                            className={`grid size-10 place-items-center rounded-xl ${toneClass[item.tone] ?? toneClass.neutral}`}
                                        >
                                            <DynamicIcon
                                                name={
                                                    (/^[a-z0-9-]+$/.test(
                                                        item.icon,
                                                    )
                                                        ? item.icon
                                                        : "bell") as IconName
                                                }
                                                className="size-[18px]"
                                                aria-hidden
                                            />
                                        </span>
                                        <div className="min-w-0">
                                            {item.module && (
                                                <p className="text-[11px] font-semibold text-muted-foreground">
                                                    {item.module}
                                                </p>
                                            )}
                                            <div
                                                className={`text-sm break-words ${isUnread ? "font-semibold" : "font-medium"}`}
                                            >
                                                {item.title}
                                            </div>
                                            {item.message && (
                                                <p className="mt-0.5 line-clamp-2 text-[13px] break-words text-muted-foreground">
                                                    {item.message}
                                                </p>
                                            )}
                                        </div>
                                        <div className="grid justify-items-end gap-2 pt-0.5">
                                            <span className="text-xs whitespace-nowrap text-muted-foreground">
                                                {timeAgo(item.created_at)}
                                            </span>
                                            {isUnread && (
                                                <span
                                                    role="img"
                                                    aria-label={translate("Unread")}
                                                    className="size-[9px] rounded-full bg-primary"
                                                />
                                            )}
                                        </div>
                                    </div>
                                </div>
                            );
                        })
                    )}
                </div>
                {hasMore && (
                    <div className="flex justify-center">
                        <Button
                            variant="outline"
                            disabled={loading}
                            onClick={() =>
                                void load(
                                    false,
                                    items[items.length - 1]?.notification_id,
                                )
                            }
                        >
                            {translate("Load more")}</Button>
                    </div>
                )}
            </div>
        </>
    );
}

ViewNotification.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
