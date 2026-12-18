import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router } from "@inertiajs/react";
import { useEffect, useRef, useState } from "react";
import type { FormEvent, ReactNode } from "react";
import { Details, Panel, StatusBadge } from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";

type Pending = {
    type: "code" | "qr";
    browser: string;
    ip: string;
    sameNetwork: boolean;
    age: number;
    left: number;
};
type Props = { pending: Pending | null; me: string };

const url = "/shared/user/quick-signin";
type Detector = {
    detect(source: HTMLVideoElement): Promise<{ rawValue?: string }[]>;
};
type Win = Window & {
    BarcodeDetector?: {
        new (o: { formats: string[] }): Detector;
        getSupportedFormats(): Promise<string[]>;
    };
    jsQR?: (
        data: Uint8ClampedArray,
        w: number,
        h: number,
        o: object,
    ) => { data: string } | null;
};

/** Phone camera QR scanner: BarcodeDetector where the browser has it (Chrome, Android), otherwise jsQR (iPhone Safari). */
function QrScanner() {
    const video = useRef<HTMLVideoElement>(null);
    const canvas = useRef<HTMLCanvasElement>(null);
    const stream = useRef<MediaStream | null>(null);
    const timer = useRef<number | null>(null);
    const [open, setOpen] = useState(false);
    const [status, setStatus] = useState("Starting the camera…");

    function stop() {
        if (timer.current) window.clearInterval(timer.current);
        timer.current = null;
        stream.current?.getTracks().forEach((track) => track.stop());
        stream.current = null;
        setOpen(false);
    }
    useEffect(() => () => stop(), []);

    function found(value: string) {
        if (!value.startsWith("HR3QRLOGIN:")) {
            setStatus(
                "That is not an ATIERA sign-in code. Keep pointing at the code on the other screen.",
            );
            return;
        }
        stop();
        router.post(url, { action: "lookup_qr", payload: value });
    }

    async function start() {
        const w = window as Win;
        if (!navigator.mediaDevices?.getUserMedia) {
            window.alert(
                "This browser cannot open the camera here. Use the 6-character code instead.",
            );
            return;
        }
        setOpen(true);
        setStatus("Starting the camera…");
        try {
            let detector: Detector | null = null;
            if (
                w.BarcodeDetector &&
                (await w.BarcodeDetector.getSupportedFormats()).includes(
                    "qr_code",
                )
            ) {
                detector = new w.BarcodeDetector({ formats: ["qr_code"] });
            } else if (!w.jsQR) {
                await new Promise<void>((resolve, reject) => {
                    const script = document.createElement("script");
                    script.src = "/assets/vendor/jsqr/jsQR.js";
                    script.onload = () => resolve();
                    script.onerror = () =>
                        reject(new Error("The QR reader could not load."));
                    document.head.appendChild(script);
                });
            }
            stream.current = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: "environment" },
                audio: false,
            });
            const v = video.current!;
            v.srcObject = stream.current;
            await v.play();
            setStatus("Point the camera at the QR code on the other screen.");
            timer.current = window.setInterval(async () => {
                if (v.readyState < 2) return;
                if (detector) {
                    try {
                        const codes = await detector.detect(v);
                        if (codes.length) found(codes[0].rawValue || "");
                    } catch {
                        /* a frame that could not be read */
                    }
                    return;
                }
                const c = canvas.current!;
                if (!v.videoWidth) return;
                c.width = v.videoWidth;
                c.height = v.videoHeight;
                const context = c.getContext("2d", {
                    willReadFrequently: true,
                })!;
                context.drawImage(v, 0, 0, c.width, c.height);
                const result = w.jsQR?.(
                    context.getImageData(0, 0, c.width, c.height).data,
                    c.width,
                    c.height,
                    { inversionAttempts: "dontInvert" },
                );
                if (result) found(result.data);
            }, 250);
        } catch (error) {
            stop();
            const e = error as { name?: string; message?: string };
            window.alert(
                e?.name === "NotAllowedError"
                    ? "Camera permission was refused. Allow the camera for this site, or use the 6-character code."
                    : `The camera could not start (${e?.message ?? "unknown error"}). Use the 6-character code instead.`,
            );
        }
    }

    return (
        <>
            <p className="mb-3 text-sm text-muted-foreground">
                Point this phone's camera at the code. You will see the other
                browser's details before anything happens.
            </p>
            {!open && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => void start()}
                >
                    Open camera
                </Button>
            )}
            <div hidden={!open} className="mt-3 space-y-2">
                <video
                    ref={video}
                    playsInline
                    muted
                    className="w-full max-w-md rounded-xl bg-black"
                />
                <canvas ref={canvas} hidden />
                <p className="text-sm text-muted-foreground" role="status">
                    {status}
                </p>
                <Button type="button" variant="outline" onClick={stop}>
                    Stop camera
                </Button>
            </div>
        </>
    );
}

export default function QuickSignin({ pending, me }: Props) {
    const [code, setCode] = useState("");
    function lookup(event: FormEvent) {
        event.preventDefault();
        router.post(url, { action: "lookup_code", code });
    }
    return (
        <>
            <Head title={translate("Approve a sign-in")} />
            <div className="space-y-4">
                <PageTitle title={translate("Approve a sign-in")} fallback />
                {pending ? (
                    <Panel
                        title="Is this you? Only approve if you are in front of that screen right now"
                        className="max-w-2xl"
                    >
                        <p className="mb-3">
                            Approving signs in{" "}
                            <strong>your account ({me})</strong> on:
                        </p>
                        <Details
                            items={[
                                ["Browser", pending.browser],
                                [
                                    "IP address",
                                    <>
                                        {pending.ip}
                                        {pending.sameNetwork && (
                                            <>
                                                {" "}
                                                <StatusBadge status="same network as this device" />
                                            </>
                                        )}
                                    </>,
                                ],
                                [
                                    "Asked",
                                    `${pending.age} seconds ago · ${pending.type === "qr" ? "QR code" : "Quick sign-in code"}`,
                                ],
                            ]}
                        />
                        <p className="my-3 text-sm text-muted-foreground">
                            If someone sent you this code or QR and asked you to
                            approve it, press Deny: they are trying to get into
                            your account.
                        </p>
                        <div className="flex gap-2">
                            <Button
                                onClick={() =>
                                    router.post(url, { action: "approve" })
                                }
                            >
                                {translate("Approve")}</Button>
                            <Button
                                variant="destructive"
                                onClick={() =>
                                    router.post(url, { action: "deny" })
                                }
                            >
                                Deny
                            </Button>
                        </div>
                        <p className="mt-3 text-sm text-muted-foreground">
                            This question expires in {pending.left} seconds.
                        </p>
                    </Panel>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        <Panel title='Enter a code · the other screen shows it after "Quick sign in"'>
                            <form onSubmit={lookup} className="space-y-3">
                                <label className="block space-y-1 text-sm">
                                    <span className="font-medium">
                                        6-character code
                                    </span>
                                    <Input
                                        value={code}
                                        onChange={(e) =>
                                            setCode(
                                                e.target.value.toUpperCase(),
                                            )
                                        }
                                        maxLength={6}
                                        required
                                        autoComplete="one-time-code"
                                        autoCapitalize="characters"
                                        spellCheck={false}
                                        className="font-mono text-2xl tracking-[.4em] uppercase"
                                        placeholder="ABC234"
                                    />
                                </label>
                                <Button>{translate("Continue")}</Button>
                            </form>
                        </Panel>
                        <Panel title='Scan QR code · the other screen shows it after "QR sign in"'>
                            <QrScanner />
                        </Panel>
                    </div>
                )}
            </div>
        </>
    );
}

QuickSignin.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
