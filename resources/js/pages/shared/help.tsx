import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head } from "@inertiajs/react";
import { useRef, useState } from "react";
import type { ReactNode } from "react";
import { Panel } from "@/components/erp";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import AppLayout from "@/layouts/app-layout";

type Guide = { title: string; who: string; steps: string[]; notes: string[] };
type Demo = {
    key: string;
    label: string;
    source: string;
    poster: string;
    track: string | null;
    chapters: { start: number; chapter: string; narration: string }[];
};
type Props = {
    guides: { group: string; guides: Guide[] }[];
    staffCommands: boolean;
    demos: Demo[];
};

const MODULES: [string, string][] = [
    ["Employee", "Manage employee profiles, departments, and positions."],
    ["Time & Attendance", "Clock in/out, attendance logs, and anomalies."],
    ["Shift & Schedule", "Assign shifts, review schedules, and requests."],
    ["Timesheet", "Review timesheets, approvals, and reports."],
    [
        "Leave Management",
        "Leave balances, requests, approvals, and assignments.",
    ],
    ["Claims & Reimbursement", "Submit, approve, and track claims."],
    ["User Management", "Manage user accounts, roles, and access."],
    ["Dashboard", "View summaries and KPIs across modules."],
];
const COMMANDS: [string, string[], boolean?][] = [
    [
        "General",
        [
            "shift / schedule",
            "shift tomorrow",
            "shift YYYY-MM-DD",
            "leave / leave balance",
            "leave request pending",
            "timesheet",
            "claims",
            "attendance",
            "anomalies / anomaly",
            "holiday / holidays",
            "profile / my info",
            "who am i",
            "help",
        ],
    ],
    [
        "Shift Requests",
        [
            "shift request",
            "pending shift request",
            "approved shift request",
            "rejected shift request",
        ],
    ],
    ["No-Shift / Absence", ["no shift <date/range>", "absence <date/range>"]],
    [
        "Admin / Manager",
        [
            "employees",
            "departments",
            "positions",
            "total employees",
            "total employees clock in",
            "how many users",
            "how many verified email",
            "how many employee connected to discord",
            "employee discord",
            "recent login",
            "most login",
        ],
        true,
    ],
    [
        "Links",
        [
            "open claims",
            "open timesheet",
            "open leave",
            "open assign leave",
            "open shift schedule",
        ],
    ],
    [
        "Date Formats",
        [
            "YYYY-MM-DD",
            "jan 1",
            "jan 1 2026",
            "feb 1 - feb 28",
            "feb 1 - feb 28 2026",
        ],
    ],
];

function DemoDialog({ demos, close }: { demos: Demo[]; close: () => void }) {
    const [key, setKey] = useState(demos[0]?.key);
    const video = useRef<HTMLVideoElement>(null);
    const demo = demos.find((d) => d.key === key) ?? demos[0];
    if (!demo) return null;
    return (
        <Dialog open onOpenChange={(open) => !open && close()}>
            <DialogContent className="max-h-[92vh] max-w-4xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>See your workspace in action</DialogTitle>
                </DialogHeader>
                <p className="text-sm text-muted-foreground">
                    {translate("A narrated walkthrough of the actual system · Names masked · Forms shown without submitting")}</p>
                <div
                    role="group"
                    aria-label={translate("Choose demonstration")}
                    className="flex flex-wrap gap-2"
                >
                    {demos.map((d) => (
                        <Button
                            key={d.key}
                            size="sm"
                            variant={d.key === demo.key ? "default" : "outline"}
                            aria-pressed={d.key === demo.key}
                            onClick={() => setKey(d.key)}
                        >
                            {d.label}
                        </Button>
                    ))}
                </div>
                <video
                    key={demo.key}
                    ref={video}
                    className="w-full rounded-lg bg-black"
                    controls
                    playsInline
                    preload="none"
                    poster={demo.poster}
                >
                    <source src={demo.source} type="video/mp4" />
                    {demo.track && (
                        <track
                            kind="captions"
                            src={demo.track}
                            srcLang="en"
                            label={translate("English")}
                            default
                        />
                    )}
                    {translate("Your browser does not support this video.")}{" "}
                    <a href={demo.source}>{translate("Download the demonstration")}</a>.
                </video>
                <nav
                    aria-label={`${demo.label} chapters`}
                    className="flex flex-wrap gap-2"
                >
                    {demo.chapters.map((c, i) => (
                        <button
                            key={c.start}
                            type="button"
                            className="rounded-full border px-3 py-1 text-xs hover:bg-muted"
                            onClick={() => {
                                if (video.current) {
                                    video.current.currentTime = c.start;
                                    void video.current
                                        .play()
                                        .catch(() => undefined);
                                }
                            }}
                        >
                            <span className="mr-1 text-muted-foreground">
                                {String(i + 1).padStart(2, "0")}
                            </span>
                            {c.chapter}
                        </button>
                    ))}
                </nav>
                <details className="text-sm">
                    <summary className="cursor-pointer font-medium">
                        {translate("Read the transcript")}</summary>
                    {demo.chapters.map((c) => (
                        <div key={c.start} className="mt-2">
                            <h3 className="font-semibold">{c.chapter}</h3>
                            <p className="text-muted-foreground">
                                {c.narration}
                            </p>
                        </div>
                    ))}
                </details>
            </DialogContent>
        </Dialog>
    );
}

export default function Help(props: Props) {
    const [demoOpen, setDemoOpen] = useState(false);
    return (
        <>
            <Head title={translate("System Help")} />
            <div className="space-y-4">
                <PageTitle title={translate("System Help")} fallback />
                <Panel title="How to do your work: step by step">
                    <p className="mb-4 text-sm text-muted-foreground">
                        Click a task to see the steps. You only see the tasks
                        your account can do.
                    </p>
                    {props.guides.map((group) => (
                        <div key={group.group} className="mb-5">
                            <h2 className="mb-2 text-xs font-bold tracking-wider text-muted-foreground uppercase">
                                {group.group}
                            </h2>
                            {group.guides.map((g) => (
                                <details
                                    key={g.title}
                                    className="mb-2 rounded-xl border bg-card [&[open]>summary]:border-b"
                                >
                                    <summary className="flex cursor-pointer justify-between gap-3 px-4 py-3 font-semibold">
                                        <span>{g.title}</span>
                                        <small className="font-normal text-muted-foreground">
                                            {g.who}
                                        </small>
                                    </summary>
                                    <div className="px-4 py-3 text-sm">
                                        {/* The steps are fixed text written in resources/data/help-guides.php, not user input. */}
                                        <ol className="ml-5 list-decimal space-y-1.5">
                                            {g.steps.map((step) => (
                                                <li
                                                    key={step}
                                                    dangerouslySetInnerHTML={{
                                                        __html: step,
                                                    }}
                                                />
                                            ))}
                                        </ol>
                                        {g.notes.length > 0 && (
                                            <>
                                                <p className="mt-3 mb-1.5 text-[13px] font-semibold">
                                                    Good to know
                                                </p>
                                                <ul className="ml-5 list-disc space-y-1 text-muted-foreground">
                                                    {g.notes.map((note) => (
                                                        <li
                                                            key={note}
                                                            dangerouslySetInnerHTML={{
                                                                __html: note,
                                                            }}
                                                        />
                                                    ))}
                                                </ul>
                                            </>
                                        )}
                                    </div>
                                </details>
                            ))}
                        </div>
                    ))}
                    <p className="text-sm text-muted-foreground">
                        Stuck? Ask ATIERAbot, or ask your supervisor.
                    </p>
                </Panel>
                {props.demos.length > 0 && (
                    <Panel title="See HR3 in action">
                        <p className="mb-3 text-sm text-muted-foreground">
                            A narrated introduction to your workspace, from
                            attendance and schedules to leave, claims, and
                            ATIERAbot.
                        </p>
                        <Button
                            variant="outline"
                            aria-haspopup="dialog"
                            onClick={() => setDemoOpen(true)}
                        >
                            ▶ Watch the HR3 walkthrough{" "}
                            <span className="text-xs text-muted-foreground">
                                {translate("With narration")}</span>
                        </Button>
                    </Panel>
                )}
                <Panel title="User Manual · quick guide to the main HR3 modules">
                    <div className="grid gap-3 md:grid-cols-2">
                        {MODULES.map(([name, text]) => (
                            <div key={name} className="rounded-xl border p-4">
                                <p className="font-semibold">{name}</p>
                                <p className="text-sm text-muted-foreground">
                                    {text}
                                </p>
                            </div>
                        ))}
                    </div>
                </Panel>
                <Panel title="Chatbot Help · use these commands in ATIERAbot">
                    <div className="grid gap-3 text-sm md:grid-cols-2">
                        {COMMANDS.filter(
                            ([, , staff]) => !staff || props.staffCommands,
                        ).map(([title, items]) => (
                            <div key={title} className="rounded-xl border p-4">
                                <p className="mb-2 font-semibold">{title}</p>
                                <ul className="ml-5 list-disc space-y-1">
                                    {items.map((item) => (
                                        <li key={item}>{item}</li>
                                    ))}
                                </ul>
                            </div>
                        ))}
                    </div>
                </Panel>
            </div>
            {demoOpen && (
                <DemoDialog
                    demos={props.demos}
                    close={() => setDemoOpen(false)}
                />
            )}
        </>
    );
}

Help.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
