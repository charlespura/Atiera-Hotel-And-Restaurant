import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, router } from "@inertiajs/react";
import type { ReactNode } from "react";
import { DataTable, Notice, Panel, StatusBadge } from "@/components/erp";
import { Button } from "@/components/ui/button";
import AppLayout from "@/layouts/app-layout";
import { date } from "@/lib/format";

type Shared = {
    review_id: string;
    question: string;
    status: string;
    created_at: string;
    expires_at: string;
};
type Props = {
    twoFactor: boolean;
    reviewReady: boolean;
    retentionDays: number;
    shared: Shared[];
    hasEmployee: boolean;
    discord: { username: string } | null;
};

const base = "/shared/user/setting";

export default function Setting(props: Props) {
    function post(action: string, question: string) {
        if (window.confirm(question)) {
            router.post(base, { action });
        }
    }
    return (
        <>
            <Head title={translate("Settings")} />
            <div className="space-y-4">
                <PageTitle title={translate("Settings")} fallback />

                <Panel title={translate("Sign-in & security")}>
                    <p className="mb-3 text-sm text-muted-foreground">
                        Two-factor authentication (
                        <strong
                            className={
                                props.twoFactor
                                    ? "text-emerald-700 dark:text-emerald-400"
                                    : "text-red-600 dark:text-red-400"
                            }
                        >
                            {props.twoFactor ? translate("on") : "off"}
                        </strong>
                        ), passkeys, the browsers where you are signed in and
                        your trusted browsers are on one page.
                    </p>
                    <Button asChild>
                        <a href="/shared/user/security.php">
                            Open Sign-in &amp; security
                        </a>
                    </Button>
                </Panel>

                {props.reviewReady && (
                    <Panel title="Answers you shared with ATIERAbot reviewers">
                        <p className="mb-3 text-sm text-muted-foreground">
                            When you mark an ATIERAbot answer{" "}
                            <strong>Incorrect</strong>, you can tick{" "}
                            <strong>{translate("Share")}</strong> so the system admins can fix
                            it. Only that question and answer is shared, with
                            your name, emails, phone, ID numbers and peso
                            amounts hidden. Admins do not see who sent it, and
                            each one is deleted {props.retentionDays} days after
                            you shared it. Nothing is shared unless you tick the
                            box.
                        </p>
                        {props.shared.length > 0 ? (
                            <div className="space-y-3">
                                <DataTable
                                    label="Answers you shared"
                                    rows={props.shared}
                                    rowKey={(r) => r.review_id}
                                    empty="You have not shared any answers."
                                    columns={[
                                        {
                                            label: translate("Shared"),
                                            cell: (r) => date(r.created_at),
                                        },
                                        {
                                            label: translate("Question"),
                                            cell: (r) => r.question,
                                        },
                                        {
                                            label: translate("Status"),
                                            cell: (r) => (
                                                <StatusBadge
                                                    status={r.status}
                                                />
                                            ),
                                        },
                                        {
                                            label: "Deleted on",
                                            cell: (r) => date(r.expires_at),
                                        },
                                    ]}
                                />
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        post(
                                            "delete_chatbot_shared",
                                            "Delete every answer you shared? Reviewers will no longer see them.",
                                        )
                                    }
                                >
                                    Delete all {props.shared.length} now
                                </Button>
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                You have not shared any answers.
                            </p>
                        )}
                    </Panel>
                )}

                <Panel title={translate("Discord")}>
                    <p className="mb-3 text-sm text-muted-foreground">
                        Connect your Discord account to receive your shift
                        schedules and updates directly in Discord. Choose what
                        is sent in{" "}
                        <Link
                            className="font-medium underline underline-offset-4"
                            href="/shared/settings/notification-preferences"
                        >
                            {translate("Notification preferences")}</Link>
                        .
                    </p>
                    {!props.hasEmployee ? (
                        <Notice tone="info">
                            Your account is not linked to an employee record, so
                            Discord cannot be connected.
                        </Notice>
                    ) : props.discord ? (
                        <div className="flex flex-wrap items-center gap-3">
                            <span className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300">
                                Connected as{" "}
                                {props.discord.username ||
                                    "your Discord account"}
                            </span>
                            <Button
                                variant="destructive"
                                onClick={() =>
                                    post(
                                        "disconnect_discord",
                                        "Disconnect your Discord account? You will no longer receive shift updates or notifications on Discord.",
                                    )
                                }
                            >
                                Disconnect
                            </Button>
                        </div>
                    ) : (
                        <Button
                            asChild
                            className="bg-[#5865F2] text-white hover:bg-[#4752c4]"
                        >
                            <a href={`${base}/discord-connect`}>
                                Connect with Discord
                            </a>
                        </Button>
                    )}
                </Panel>
            </div>
        </>
    );
}

Setting.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
