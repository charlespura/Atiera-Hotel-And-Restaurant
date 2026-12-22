import { t as translate } from '@/lib/i18n';
import { Head } from '@inertiajs/react';
import { memo, useEffect, useState } from 'react';
import { mountClock } from '@/lib/face-clock-python';
import '../../../../css/clockin.css';

type Props = {
    vision: { bundle: string; wasm: string; model: string; local: boolean };
};

const Screen = memo(function Screen() {
    return (
        <>
            <div className="fk-app">
                <header className="fk-top">
                    <div className="fk-brand">
                        <img src="/picture/logo2.png" alt="" />
                        <div>
                            <strong>ATIERA</strong>
                            <small>{translate("Time Clock · Face Recognition")}</small>
                        </div>
                    </div>
                    <div className="fk-top-actions">
                        <span
                            id="serviceChip"
                            className="fk-chip is-wait"
                            role="status"
                            title={translate("Python face service on this computer")}
                        >
                            <span id="serviceChipText">
                                {translate("Checking face service…")}</span>
                        </span>
                        <button
                            type="button"
                            className="fk-icon-btn"
                            data-theme-toggle
                            aria-label={translate("Switch light or dark mode")}
                            title={translate("Light / dark mode")}
                        >
                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="2"
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                aria-hidden="true"
                            >
                                <path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"></path>
                            </svg>
                        </button>
                        <button
                            type="button"
                            id="fullscreenBtn"
                            className="fk-icon-btn"
                            aria-label={translate("Full screen")}
                            title={translate("Full screen (kiosk)")}
                        >
                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="2"
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                aria-hidden="true"
                            >
                                <path d="M8 3H5a2 2 0 0 0-2 2v3M21 8V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3M16 21h3a2 2 0 0 0 2-2v-3"></path>
                            </svg>
                        </button>
                    </div>
                </header>
                <main className="fk-main">
                    <section aria-label={translate("Camera")}>
                        <div id="cameraBox" className="fk-camera">
                            <video
                                id="video"
                                autoPlay
                                muted
                                playsInline
                            ></video>
                            <canvas id="overlay" aria-hidden="true"></canvas>
                            <svg
                                className="fk-guide"
                                viewBox="0 0 100 100"
                                preserveAspectRatio="none"
                                aria-hidden="true"
                            >
                                <defs>
                                    <mask id="fkGuideMask">
                                        <rect
                                            width="100"
                                            height="100"
                                            fill="white"
                                        ></rect>
                                        <ellipse
                                            cx="50"
                                            cy="46"
                                            rx="20"
                                            ry="33"
                                            fill="black"
                                        ></ellipse>
                                    </mask>
                                </defs>
                                <rect
                                    className="fk-guide-shade"
                                    width="100"
                                    height="100"
                                    mask="url(#fkGuideMask)"
                                ></rect>
                                <ellipse
                                    className="fk-guide-ring"
                                    cx="50"
                                    cy="46"
                                    rx="20"
                                    ry="33"
                                    vectorEffect="non-scaling-stroke"
                                ></ellipse>
                            </svg>
                            <div
                                id="cameraPlaceholder"
                                className="fk-placeholder"
                            >
                                <span className="fk-spinner"></span>
                                <span id="placeholderText">
                                    {translate("Starting camera…")}</span>
                            </div>
                            <div
                                id="status"
                                className="fk-pill is-wait"
                                role="status"
                                aria-live="polite"
                            >
                                {translate("Loading face model…")}</div>
                            <div
                                id="result"
                                className="fk-result"
                                role="alert"
                                hidden
                            >
                                <div className="fk-result-card">
                                    <div
                                        id="resultFace"
                                        className="fk-result-face"
                                        hidden
                                    >
                                        <img id="resultPhoto" alt="" />
                                        <span aria-hidden="true">✓</span>
                                    </div>
                                    <div
                                        id="resultIcon"
                                        className="fk-result-icon"
                                        aria-hidden="true"
                                    >
                                        !
                                    </div>
                                    <h2 id="resultTitle"></h2>
                                    <p id="resultText"></p>
                                    <p
                                        id="resultMeta"
                                        className="fk-result-meta"
                                    ></p>
                                    <div className="fk-result-bar">
                                        <span id="resultBar"></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <p id="debug" className="fk-debug" hidden></p>
                    </section>
                    <aside className="fk-panel" aria-label={translate("Clock in or out")}>
                        <div className="fk-time-card">
                            <div id="clock" className="fk-clock">
                                --:--:--
                            </div>
                            <div id="date" className="fk-date"></div>
                            <div className="fk-weather">
                                <span id="weatherTemp">{translate("Loading weather…")}</span>
                                <span id="weatherDesc"></span>
                            </div>
                        </div>
                        <div
                            id="serviceBanner"
                            className="fk-banner"
                            role="status"
                            hidden
                        ></div>
                        <ol className="fk-steps" aria-label={translate("Live check steps")}>
                            <li id="stepFace" className="fk-step">
                                <span className="fk-step-mark">1</span>
                                <span>
                                    <strong>{translate("Look at the camera")}</strong>
                                    <small>
                                        {translate("Put your face in the oval, eyes open")}</small>
                                </span>
                            </li>
                            <li id="stepBlink" className="fk-step">
                                <span className="fk-step-mark">2</span>
                                <span>
                                    <strong>{translate("Blink once")}</strong>
                                    <small>{translate("Close your eyes for a moment")}</small>
                                </span>
                            </li>
                            <li id="stepMove" className="fk-step">
                                <span className="fk-step-mark">3</span>
                                <span>
                                    <strong>{translate("Turn your head a little")}</strong>
                                    <small>{translate("Slowly to the left or right")}</small>
                                </span>
                            </li>
                        </ol>
                        <button
                            type="button"
                            id="snap"
                            className="fk-action"
                            disabled
                        >
                            <span id="snapLabel">{translate("Clock In / Clock Out")}</span>
                            <kbd>{translate("Enter")}</kbd>
                        </button>
                        <p id="actionHint" className="fk-hint">
                            {translate("The button turns green when the three steps are done.")}</p>
                    </aside>
                </main>
                <footer className="fk-foot">
                    <span>
                        {translate("🔒 Faces are checked on this computer only; no photo goes to an outside company.")}</span>
                    <span>
                        {translate("Only staff who agreed to face recognition are recognized here. If you did not agree, ask HR to enter your attendance.")}{" "}
                        <a href="/shared/user/privacy-policy.php">{translate("Privacy Policy")}</a>
                    </span>
                </footer>
            </div>
        </>
    );
});

export default function ClockInPython({ vision }: Props) {
    const [denied, setDenied] = useState<string | null>(null);
    useEffect(() => {
        if (denied !== null) return;
        return mountClock(
            {
                endpoint: 'verify-python.php',
                geo: 'geo-location.php',
                ...vision,
            },
            setDenied,
        );
    }, [vision, denied]);
    return (
        <>
            <Head title={translate("Time Clock · ATIERA")} />
            {denied === null ? (
                <Screen />
            ) : (
                <main className="fk-denied">
                    <div className="fk-denied-card">
                        <div className="fk-result-icon" aria-hidden="true">
                            !
                        </div>
                        <h1>{translate("Location check required")}</h1>
                        <p role="alert">{denied}</p>
                        <button
                            type="button"
                            className="fk-action"
                            onClick={() => location.reload()}
                        >
                            {translate("Try again")}</button>
                    </div>
                </main>
            )}
        </>
    );
}
