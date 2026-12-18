import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router } from "@inertiajs/react";
import { useEffect, useState } from "react";
import type { ReactNode } from "react";
import { linkClass, Notice, Panel, Stat, Stats, StatusBadge, DataTable } from "@/components/erp";
import { Button } from "@/components/ui/button";
import AppLayout from "@/layouts/app-layout";

type Job = {
    key: string;
    label: string;
    when: string;
    does: string;
    command: string;
    run_now: boolean;
    state: "never" | "running" | "ok" | "late" | "failed";
    text: string;
    last: string | null;
    last_ago: string | null;
    by: string | null;
    seconds: number | null;
    message: string | null;
};
type Props = {
    disk: { percent: number; total: string };
    memory: { percent: number; limit: string };
    database: { ok: boolean; text: string; name: string };
    backups: {
        state: "ok" | "warning" | "off";
        newest: string | null;
        daily: number;
        weekly: number;
        test: string | null;
        keySource: string | null;
    };
    alerts: string[];
    jobs: Job[];
    face: { state: string; text: string; enabled: boolean; helper: boolean };
    canManage: boolean;
    departments: { code: string; name: string; state: string; ago: string }[];
    checkedAt: string;
    csrfToken: string;
};

const base = "/shared/settings/system-health";
const JOB_BADGE: Record<Job["state"], string> = {
    never: "Not run yet",
    running: "Running",
    ok: "Working",
    late: "Late",
    failed: "Failed",
};
const meter = (percent: number, warn: number, bad: number) =>
    percent > bad
        ? "bg-red-500"
        : percent > warn
          ? "bg-amber-500"
          : "bg-emerald-500";

function post(data: Record<string, string>, question?: string) {
    if (question && !window.confirm(question)) {
        return;
    }
    router.post(base, data, { preserveScroll: true });
}

function Meter({
    label,
    percent,
    detail,
    warn,
    bad,
}: {
    label: string;
    percent: number;
    detail: string;
    warn: number;
    bad: number;
}) {
    return (
        <Stat
            label={label}
            value={`${percent}%`}
            detail={
                <>
                    <span
                        className="mt-1 block h-2 overflow-hidden rounded bg-muted"
                        aria-hidden
                    >
                        <span
                            className={`block h-full ${meter(percent, warn, bad)}`}
                            style={{ width: `${Math.min(100, percent)}%` }}
                        />
                    </span>
                    {detail}
                </>
            }
        />
    );
}

export default function SystemHealth(props: Props) {
    const [countdown, setCountdown] = useState(10);
    useEffect(() => {
        const timer = window.setInterval(() => {
            setCountdown((n) => {
                if (n <= 1) {
                    router.reload({
                        only: [
                            "disk",
                            "memory",
                            "database",
                            "jobs",
                            "face",
                            "alerts",
                            "checkedAt",
                        ],
                    });
                    return 10;
                }
                return n - 1;
            });
        }, 1000);
        return () => window.clearInterval(timer);
    }, []);
    const { backups, face } = props;
    return (
        <>
            <Head title={translate("Monitoring & Maintenance")} />
            <div className="space-y-4">
                <div>
                    <PageTitle title={translate("Monitoring & Maintenance")} fallback />
                    <p className="text-sm text-muted-foreground">
                        {translate("Real-time system health · refreshes in")} {countdown}  {translate("s · checked")} {props.checkedAt}
                    </p>
                </div>
                {props.alerts.map((alert) => (
                    <Notice key={alert}>{alert}</Notice>
                ))}
                <Stats>
                    <Meter
                        label={translate("Disk usage")}
                        percent={props.disk.percent}
                        detail={translate("Total: :value1", { value1: props.disk.total })}
                        warn={70}
                        bad={90}
                    />
                    <Meter
                        label={translate("PHP memory")}
                        percent={props.memory.percent}
                        detail={translate("Limit: :value1", { value1: props.memory.limit })}
                        warn={60}
                        bad={85}
                    />
                    <Stat
                        label={translate("Database")}
                        value={
                            <StatusBadge
                                status={
                                    props.database.ok ? "Connected" : "Failed"
                                }
                            />
                        }
                        detail={translate(":value1 · every department · :value2", { value1: props.database.name, value2: props.database.text })}
                    />
                    <Stat
                        label={translate("Backups")}
                        value={
                            <StatusBadge
                                status={
                                    {
                                        ok: "Protected",
                                        warning: "Needs attention",
                                        off: "Not set up",
                                    }[backups.state]
                                }
                            />
                        }
                        detail={translate("Newest copy: :value1 · :value2 daily, :value3 weekly · Restore test: :value4", { value1: backups.newest ?? "none", value2: backups.daily, value3: backups.weekly, value4: backups.test ?? "none" })}
                    />
                </Stats>

                <Panel title={translate("Backups")}>
                    <div className="flex flex-wrap gap-2">
                        <Button onClick={() => post({ action: "backup" })}>
                            {translate("Back up now")}</Button>
                        <Button
                            variant="outline"
                            disabled={!backups.newest}
                            onClick={() => post({ action: "test" })}
                        >
                            {translate("Test restore")}</Button>
                        <form data-identity="download a backup" method="post" action={base}>
                            <input
                                type="hidden"
                                name="_token"
                                value={props.csrfToken}
                            />
                            <input
                                type="hidden"
                                name="action"
                                value="download"
                            />
                            <Button
                                variant="outline"
                                type="submit"
                                disabled={!backups.newest}
                            >
                                {translate("Download newest")}</Button>
                        </form>
                    </div>
                    <p className="mt-3 text-sm text-muted-foreground">
                        {translate("Daily job:")} <code>{translate("php artisan backup:run")}</code>{translate(". Copies are encrypted with")} {backups.keySource ?? translate("BACKUP_KEY")}{translate("; keep that key and a downloaded copy somewhere off this server.")}</p>
                </Panel>

                <Panel title={translate("Face recognition")}>
                    <div
                        id="face-service"
                        className="flex flex-wrap items-center gap-3"
                    >
                        <StatusBadge
                            status={
                                face.state === "running"
                                    ? "Running"
                                    : face.state === "off"
                                      ? "Off"
                                      : face.state === "starting"
                                        ? "Starting"
                                        : "Needs attention"
                            }
                        />
                        <span className="text-sm">{face.text}</span>
                        {props.canManage && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    post({
                                        action: face.enabled
                                            ? "face_off"
                                            : "face_on",
                                    })
                                }
                            >
                                {face.enabled ? translate("Turn off") : translate("Turn on")}
                            </Button>
                        )}
                    </div>
                    {!face.helper ? (
                        <p className="mt-3 text-sm text-muted-foreground">
                            <strong>
                                {translate("One-time setup: the background helper is not running.")}</strong>{" "}
                            {translate("The switch works through a small helper that this Mac starts by itself when you sign in. Install it once in Terminal:")}{" "}
                            <code>
                                {translate("python/face_service/install-autostart.sh")}</code>
                            .
                        </p>
                    ) : (
                        !props.canManage && (
                            <p className="mt-3 text-sm text-muted-foreground">
                                {translate("Only the Super Admin can turn it on or off.")}</p>
                        )
                    )}
                    <p className="mt-2 text-xs text-muted-foreground">
                        {translate("Runs on this computer only. Log:")}{" "}
                        <code>{translate("storage/logs/face_service.log")}</code>.
                    </p>
                </Panel>

                <Panel title={translate("Scheduled jobs · the server's cron runs php artisan schedule:run every minute; “Late” means a job has not run on time")}>
                    <DataTable label={translate("Scheduled jobs · the server's cron runs php artisan schedule:run every minute; “Late” means a job has not run on time")} rows={props.jobs} rowKey={(job) => String(job.key)} empty={translate("Nothing to show.")} columns={[
    { label: translate("Job"), cell: (job) => <><strong>{job.label}</strong>
                                            <div className="text-xs text-muted-foreground">
                                                {job.does}
                                            </div></> },
    { label: translate("Schedule"), cell: (job) => <>{job.when}
                                            <div className="text-xs text-muted-foreground">
                                                <code>{job.command}</code>
                                            </div></> },
    { label: translate("Status"), cell: (job) => <><StatusBadge
                                                status={JOB_BADGE[job.state]}
                                            />
                                            <div className="text-xs text-muted-foreground">
                                                {job.text}
                                            </div></> },
    { label: translate("Last run"), cell: (job) => job.last ? (
                                                <>
                                                    {job.last}
                                                    <div className="text-xs text-muted-foreground">
                                                        {job.last_ago}  {translate("·")}{" "}
                                                        {job.by ?? translate("cron")}
                                                        {job.seconds !== null
                                                            ? translate(" · :value1 s", { value1: job.seconds })
                                                            : ""}
                                                    </div>
                                                </>
                                            ) : (
                                                "Never"
                                            ) },
    { label: translate("Result"), cell: (job) => job.message ?? "" },
    ...(props.canManage ? [{ label: translate("Run"), cell: (job: NonNullable<typeof props.jobs>[number]) => job.run_now ? (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            job.state ===
                                                            "running"
                                                        }
                                                        title={translate(":value1. It does its real work, the same as the scheduled run.", { value1: job.does })}
                                                        onClick={() =>
                                                            post(
                                                                {
                                                                    action: "cron",
                                                                    job: job.key,
                                                                },
                                                                `Run "${job.label}" now?`,
                                                            )
                                                        }
                                                    >
                                                        {translate("Run now")}</Button>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">
                                                        {translate("No Run now: sends real DMs")}</span>
                                                ) }] : []),
]} />
                </Panel>

                <Panel
                    title={translate("Departments")}
                    actions={
                        <Link
                            className={linkClass}
                            href="/shared/settings/system-status"
                        >
                            {translate("Details on System status")}</Link>
                    }
                >
                    <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        {props.departments.map((d) => (
                            <div
                                key={d.code}
                                className="flex items-center justify-between gap-2 rounded-lg border px-3 py-2 text-sm"
                            >
                                <span>
                                    <strong>{d.code}</strong> {d.name}
                                    <span className="block text-xs text-muted-foreground">
                                        {translate("Last change")} {d.ago.toLowerCase()}
                                    </span>
                                </span>
                                <StatusBadge
                                    status={
                                        d.state === "ready"
                                            ? "Ready"
                                            : d.state === "setup"
                                              ? "Needs setup"
                                              : "Unavailable"
                                    }
                                />
                            </div>
                        ))}
                    </div>
                </Panel>
            </div>
        </>
    );
}

SystemHealth.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
