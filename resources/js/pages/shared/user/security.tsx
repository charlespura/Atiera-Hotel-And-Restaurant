import { Head, router } from "@inertiajs/react";
import { useEffect, useRef, useState } from "react";
import type { FormEvent, ReactNode } from "react";
import { DataTable, Notice, Panel, StatusBadge } from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";
import { date, dateTime } from "@/lib/format";
import {
    passkeyMessage,
    passkeysSupported,
    registerPasskey,
} from "@/lib/passkeys";

type Passkey = {
    passkey_id: string;
    name: string;
    created_at: string;
    last_used_at: string | null;
};
type Session = {
    id: string;
    label: string;
    method: string;
    ip: string;
    created_at: string;
    last_seen_at: string;
    current: boolean;
};
type Device = {
    id: string;
    label: string;
    ip: string;
    created_at: string;
    last_used_at: string | null;
    trusted_until: string;
    remembered: boolean;
    current: boolean;
};
type Login = {
    login_time: string;
    ip_address: string;
    user_agent: string;
    login_status: string;
};
type Props = {
    ready: boolean;
    isDemo: boolean;
    forced: boolean;
    requiredRoles: string[];
    twoFactor: {
        on: boolean;
        settingUp: boolean;
        secret: string | null;
        otpauth: string | null;
        recoveryLeft: number;
        newCodes: string[] | null;
    };
    passkeys: Passkey[];
    sessions: Session[];
    devices: Device[];
    recent: Login[];
    managerPin: { set: boolean } | null;
};

const url = "/shared/user/security";

function act(
    action: string,
    fields: Record<string, string> = {},
    question?: string,
) {
    if (question && !window.confirm(question)) return;
    router.post(url, { action, ...fields }, { preserveScroll: true });
}

function ActionForm({
    action,
    children,
    className,
    question,
}: {
    action: string;
    children: ReactNode;
    className?: string;
    question?: string;
}) {
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const fields = Object.fromEntries(
            new FormData(event.currentTarget).entries(),
        ) as Record<string, string>;
        act(action, fields, question);
    }
    return (
        <form onSubmit={submit} className={className ?? "space-y-3"}>
            {children}
        </form>
    );
}

function Label({ text, children }: { text: string; children: ReactNode }) {
    return (
        <label className="block space-y-1 text-sm">
            <span className="font-medium">{text}</span>
            {children}
        </label>
    );
}

/** The authenticator QR, drawn in this browser with the vendored qrcode-generator (the secret never leaves the site). */
function TotpQr({ value }: { value: string }) {
    const box = useRef<HTMLDivElement>(null);
    useEffect(() => {
        const draw = () => {
            const qrcode = (
                window as unknown as {
                    qrcode?: (
                        type: number,
                        level: string,
                    ) => {
                        addData(v: string): void;
                        make(): void;
                        createSvgTag(o: object): string;
                    };
                }
            ).qrcode;
            if (!qrcode || !box.current) return;
            const qr = qrcode(0, "M");
            qr.addData(value);
            qr.make();
            box.current.innerHTML = qr.createSvgTag({
                cellSize: 5,
                margin: 0,
                scalable: true,
            });
        };
        if ((window as unknown as { qrcode?: unknown }).qrcode) return draw();
        const script = document.createElement("script");
        script.src = "/assets/vendor/qrcode/qrcode-generator.js";
        script.onload = draw;
        document.head.appendChild(script);
    }, [value]);
    return (
        <div
            ref={box}
            aria-label="QR code for your authenticator app"
            role="img"
            className="h-[220px] w-[220px] rounded-xl border bg-white p-2.5"
        />
    );
}

function PasskeyAdd({ ready }: { ready: boolean }) {
    const [name, setName] = useState(() =>
        navigator.userAgent.includes("iPhone") ? "iPhone" : "This device",
    );
    const [password, setPassword] = useState("");
    const [status, setStatus] = useState("");
    const [busy, setBusy] = useState(false);
    if (!passkeysSupported()) {
        return (
            <p className="mt-3 text-sm text-muted-foreground">
                This browser cannot create passkeys. Try Chrome, Safari or Edge
                on a phone or a computer with a fingerprint reader, face unlock
                or a security key.
            </p>
        );
    }
    async function submit(event: FormEvent) {
        event.preventDefault();
        setBusy(true);
        setStatus("Follow the prompt on your device…");
        try {
            await registerPasskey(name, password);
            setPassword("");
            setStatus("Passkey added.");
            router.reload();
        } catch (error) {
            setStatus(passkeyMessage(error));
        } finally {
            setBusy(false);
        }
    }
    return (
        <form onSubmit={submit} className="mt-3 max-w-lg space-y-3">
            <Label text="Name for this passkey">
                <Input
                    value={name}
                    maxLength={80}
                    onChange={(e) => setName(e.target.value)}
                />
            </Label>
            <Label text="Your password (to confirm it's you)">
                <Input
                    type="password"
                    autoComplete="current-password"
                    required
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                />
            </Label>
            <Button disabled={!ready || busy}>Add a passkey</Button>
            <p className="text-sm text-muted-foreground" role="status">
                {status}
            </p>
        </form>
    );
}

function RecoveryCodes({ codes }: { codes: string[] }) {
    const text = codes.join("\n");
    function download() {
        const link = document.createElement("a");
        link.href = URL.createObjectURL(
            new Blob([`ATIERA recovery codes (each works once)\n\n${text}\n`], {
                type: "text/plain",
            }),
        );
        link.download = "atiera-recovery-codes.txt";
        link.click();
        URL.revokeObjectURL(link.href);
    }
    return (
        <Panel title="Your recovery codes · shown once, each works one time if you lose your phone">
            <ul className="mb-3 list-disc pl-5 font-mono text-[15px] leading-8 [columns:2]">
                {codes.map((code) => (
                    <li key={code}>{code}</li>
                ))}
            </ul>
            <div className="flex gap-2">
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => void navigator.clipboard?.writeText(text)}
                >
                    Copy
                </Button>
                <Button type="button" variant="outline" onClick={download}>
                    Download
                </Button>
            </div>
            <p className="mt-3 text-sm text-muted-foreground">
                Keep them somewhere safe and private, away from your phone (a
                printed sheet or a password manager).
            </p>
        </Panel>
    );
}

export default function Security(props: Props) {
    const tf = props.twoFactor;
    return (
        <>
            <Head title="Sign-in & security" />
            <main className="max-w-5xl space-y-4 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">
                    Sign-in &amp; security
                </h1>
                {!props.ready && (
                    <Notice>
                        Sign-in security is not installed yet. An administrator
                        must import{" "}
                        <code>
                            database/migrations/20261207_login_security.sql
                        </code>
                        .
                    </Notice>
                )}
                {props.forced && (
                    <Notice tone="danger">
                        <strong>
                            Set up two-factor authentication to continue.
                        </strong>{" "}
                        Your role ({props.requiredRoles.join(", ")}) controls
                        accounts, pay or company money, so it must use an
                        authenticator app. The rest of the system opens once it
                        is on.
                    </Notice>
                )}
                {tf.newCodes && tf.newCodes.length > 0 && (
                    <RecoveryCodes codes={tf.newCodes} />
                )}

                {props.managerPin && (
                    <Panel
                        title={`Manager override PIN · ${props.managerPin.set ? "set" : "not set"}`}
                    >
                        <p className="mb-3 text-sm text-muted-foreground">
                            Staff ask for your username and this PIN when a
                            void, discount or rate change needs a manager.
                        </p>
                        <ActionForm
                            action="manager_pin_set"
                            className="flex max-w-md flex-wrap items-end gap-2"
                        >
                            <Label text="New six-digit PIN">
                                <Input
                                    type="password"
                                    name="manager_pin"
                                    inputMode="numeric"
                                    autoComplete="new-password"
                                    maxLength={6}
                                    pattern="[0-9]{6}"
                                    required
                                />
                            </Label>
                            <Button>Save PIN</Button>
                        </ActionForm>
                    </Panel>
                )}

                <Panel
                    title={`Two-factor authentication · ${tf.on ? "On" : "Off"}${props.requiredRoles.length ? ` · required for ${props.requiredRoles.join(", ")}` : ""}`}
                >
                    {tf.on ? (
                        <>
                            <p className="mb-3 text-sm">
                                <StatusBadge status="On" /> Signing in with your
                                password also asks for a code from your
                                authenticator app. Recovery codes left:{" "}
                                <strong>{tf.recoveryLeft}</strong> of 10.
                            </p>
                            <div className="grid gap-6 md:grid-cols-2">
                                <ActionForm action="2fa_recovery">
                                    <Label text="Current authenticator code">
                                        <Input
                                            name="code"
                                            inputMode="numeric"
                                            autoComplete="one-time-code"
                                            maxLength={6}
                                            required
                                        />
                                    </Label>
                                    <Button variant="outline">
                                        Make new recovery codes
                                    </Button>
                                </ActionForm>
                                {props.requiredRoles.length === 0 && (
                                    <ActionForm
                                        action="2fa_disable"
                                        question="Turn off two-factor authentication? Your account will be protected by your password only, and your recovery codes are deleted."
                                    >
                                        <Label text="Current code">
                                            <Input
                                                name="code"
                                                inputMode="numeric"
                                                autoComplete="one-time-code"
                                                maxLength={6}
                                                placeholder="6-digit code"
                                            />
                                        </Label>
                                        <Label text="…or a recovery code">
                                            <Input
                                                name="recovery_code"
                                                autoComplete="off"
                                                placeholder="ab12cd34-ef56"
                                            />
                                        </Label>
                                        <Button variant="destructive">
                                            Turn off 2FA
                                        </Button>
                                    </ActionForm>
                                )}
                            </div>
                        </>
                    ) : tf.settingUp && tf.otpauth ? (
                        <>
                            <ol className="mb-4 list-decimal pl-5 text-sm leading-7">
                                <li>
                                    Install an authenticator app (Google
                                    Authenticator, Microsoft Authenticator,
                                    Authy or 1Password).
                                </li>
                                <li>
                                    In the app, add an account and scan this QR
                                    code.
                                </li>
                                <li>Type the 6-digit code the app shows.</li>
                            </ol>
                            <div className="flex flex-wrap items-start gap-6">
                                <TotpQr value={tf.otpauth} />
                                <div className="min-w-60 flex-1 space-y-3">
                                    <p className="text-sm text-muted-foreground">
                                        Can't scan? Type this key in the app
                                        instead (time-based, 6 digits):
                                    </p>
                                    <p>
                                        <code className="break-all text-[15px] tracking-wider">
                                            {tf.secret
                                                ?.match(/.{1,4}/g)
                                                ?.join(" ")}
                                        </code>
                                    </p>
                                    <ActionForm action="2fa_confirm">
                                        <Label text="6-digit code from the app">
                                            <Input
                                                name="code"
                                                inputMode="numeric"
                                                autoComplete="one-time-code"
                                                maxLength={6}
                                                required
                                                autoFocus
                                            />
                                        </Label>
                                        <Button>Turn on 2FA</Button>
                                    </ActionForm>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={() => act("2fa_cancel")}
                                    >
                                        Cancel setup
                                    </Button>
                                </div>
                            </div>
                        </>
                    ) : props.isDemo ? (
                        <p className="text-sm text-muted-foreground">
                            This is a shared training account: everyone who
                            tries the system signs in with it, so two-factor
                            authentication stays off (one visitor's phone would
                            lock out everyone else). Real staff accounts can
                            turn it on here.
                        </p>
                    ) : (
                        <>
                            <p className="mb-3 text-sm">
                                Add a second step to your sign-in: after your
                                password, a 6-digit code from an authenticator
                                app on your phone. Someone who learns your
                                password still cannot get in.
                            </p>
                            <Button
                                disabled={!props.ready}
                                onClick={() => act("2fa_start")}
                            >
                                Set up 2FA
                            </Button>
                        </>
                    )}
                </Panel>

                <Panel title="Passkeys · sign in with Face ID, Touch ID, Windows Hello, your phone's screen lock or a security key">
                    <DataTable<Passkey>
                        label="Passkeys"
                        rows={props.passkeys}
                        rowKey={(p) => p.passkey_id}
                        empty="No passkeys yet."
                        columns={[
                            {
                                label: "Name",
                                cell: (p) => (
                                    <ActionForm
                                        action="passkey_rename"
                                        className="flex gap-2"
                                    >
                                        <input
                                            type="hidden"
                                            name="passkey_id"
                                            value={p.passkey_id}
                                        />
                                        <Input
                                            name="name"
                                            defaultValue={p.name}
                                            maxLength={80}
                                            aria-label="Passkey name"
                                            className="h-8"
                                        />
                                        <Button size="sm" variant="outline">
                                            Rename
                                        </Button>
                                    </ActionForm>
                                ),
                            },
                            {
                                label: "Added",
                                cell: (p) => dateTime(p.created_at),
                            },
                            {
                                label: "Last used",
                                cell: (p) =>
                                    p.last_used_at
                                        ? dateTime(p.last_used_at)
                                        : "Never",
                            },
                            {
                                label: "Actions",
                                cell: (p) => (
                                    <Button
                                        size="sm"
                                        variant="destructive"
                                        onClick={() =>
                                            act(
                                                "passkey_delete",
                                                { passkey_id: p.passkey_id },
                                                "Remove this passkey? It will no longer sign in to your account.",
                                            )
                                        }
                                    >
                                        Remove
                                    </Button>
                                ),
                            },
                        ]}
                    />
                    <PasskeyAdd ready={props.ready} />
                </Panel>

                <Panel title="Where you're signed in">
                    <DataTable<Session>
                        label="Sessions"
                        rows={props.sessions}
                        rowKey={(s) => s.id}
                        empty="No active sessions."
                        columns={[
                            {
                                label: "Browser",
                                cell: (s) => (
                                    <>
                                        <strong>{s.label}</strong>
                                        {s.current && (
                                            <>
                                                {" "}
                                                <StatusBadge status="This browser" />
                                            </>
                                        )}
                                        <br />
                                        <small className="text-muted-foreground">
                                            with {s.method}
                                        </small>
                                    </>
                                ),
                            },
                            { label: "IP address", cell: (s) => s.ip },
                            {
                                label: "Signed in",
                                cell: (s) => dateTime(s.created_at),
                            },
                            {
                                label: "Last active",
                                cell: (s) => dateTime(s.last_seen_at),
                            },
                            {
                                label: "Actions",
                                cell: (s) =>
                                    !s.current && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                act("session_end", {
                                                    session: s.id,
                                                })
                                            }
                                        >
                                            Sign out
                                        </Button>
                                    ),
                            },
                        ]}
                    />
                    {props.sessions.length > 1 && (
                        <Button
                            className="mt-3"
                            variant="outline"
                            onClick={() =>
                                act(
                                    "sessions_end_others",
                                    {},
                                    "Sign out all other sessions? Every other browser goes back to the sign-in page. This one stays signed in.",
                                )
                            }
                        >
                            Sign out all other sessions
                        </Button>
                    )}
                </Panel>

                <Panel title='Trusted browsers · they skip the email code for 30 days; "Remembered" ones also keep you signed in'>
                    <DataTable<Device>
                        label="Trusted browsers"
                        rows={props.devices}
                        rowKey={(d) => d.id}
                        empty="No trusted browsers."
                        columns={[
                            {
                                label: "Browser",
                                cell: (d) => (
                                    <>
                                        <strong>{d.label}</strong>
                                        {d.current && (
                                            <>
                                                {" "}
                                                <StatusBadge status="This browser" />
                                            </>
                                        )}
                                        {d.remembered && (
                                            <>
                                                {" "}
                                                <StatusBadge status="Remembered" />
                                            </>
                                        )}
                                    </>
                                ),
                            },
                            { label: "IP address", cell: (d) => d.ip },
                            {
                                label: "Last used",
                                cell: (d) =>
                                    dateTime(d.last_used_at ?? d.created_at),
                            },
                            {
                                label: "Trusted until",
                                cell: (d) => date(d.trusted_until),
                            },
                            {
                                label: "Actions",
                                cell: (d) => (
                                    <Button
                                        size="sm"
                                        variant="destructive"
                                        onClick={() =>
                                            act(
                                                "device_remove",
                                                { device: d.id },
                                                'Remove this browser? It is signed out, forgets "Remember me" and needs an email code next time.',
                                            )
                                        }
                                    >
                                        Remove
                                    </Button>
                                ),
                            },
                        ]}
                    />
                </Panel>

                <Panel title="Recent sign-ins · the last 10 attempts on your account">
                    <DataTable<Login>
                        label="Recent sign-ins"
                        rows={props.recent}
                        rowKey={(l) =>
                            l.login_time + l.ip_address + l.login_status
                        }
                        empty="No sign-ins yet."
                        columns={[
                            {
                                label: "When",
                                cell: (l) => dateTime(l.login_time),
                            },
                            {
                                label: "Browser",
                                cell: (l) => l.user_agent || "Unknown",
                            },
                            { label: "IP address", cell: (l) => l.ip_address },
                            {
                                label: "Result",
                                cell: (l) => (
                                    <StatusBadge
                                        status={
                                            l.login_status === "SUCCESS"
                                                ? "Signed in"
                                                : l.login_status ===
                                                    "NOT_VERIFIED"
                                                  ? "Email not verified"
                                                  : "Wrong password"
                                        }
                                    />
                                ),
                            },
                        ]}
                    />
                    <p className="mt-3 text-sm text-muted-foreground">
                        Something you don't recognize? Sign out the other
                        sessions above and{" "}
                        <a
                            className="underline"
                            href="/shared/user/change-password"
                        >
                            change your password
                        </a>
                        .
                    </p>
                </Panel>
            </main>
        </>
    );
}

Security.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
