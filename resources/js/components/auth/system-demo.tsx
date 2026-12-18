import { t as translate } from '@/lib/i18n';
import { useEffect, useRef, useState } from 'react';

export type Demo = {
    key: string;
    label: string;
    source: string;
    poster: string;
    track: string | null;
    download: string;
    chapters: { chapter: string; start: number | string; narration: string }[];
};

/** The read-only product walkthrough, opened by any [data-demo-open] button. Videos come from HelpController::demos(). */
export default function SystemDemo({ demos }: { demos: Demo[] }) {
    const dialog = useRef<HTMLDialogElement>(null);
    const video = useRef<HTMLVideoElement>(null);
    const opener = useRef<HTMLElement | null>(null);
    const scroll = useRef<string | undefined>(undefined);
    const attempt = useRef(0);
    const [selected, setSelected] = useState(
        (demos.find((demo) => demo.key === 'story') ?? demos[0])?.key,
    );
    const [status, setStatus] = useState('');
    const [time, setTime] = useState(0);
    const current = demos.find((demo) => demo.key === selected) ?? demos[0];

    const play = () => {
        const mine = ++attempt.current;
        setStatus('');
        video.current?.play()?.catch(() => {
            if (dialog.current?.open && mine === attempt.current)
                setStatus(
                    'Press Play in the video controls to start the narration.',
                );
        });
    };
    const releaseScroll = () => {
        if (scroll.current !== undefined) {
            document.body.style.overflow = scroll.current;
            scroll.current = undefined;
        }
    };

    useEffect(() => {
        const open = (event: MouseEvent) => {
            const launch = (event.target as Element).closest<HTMLElement>(
                '[data-demo-open]',
            );
            if (!launch || !dialog.current) return;
            opener.current = launch;
            if (!dialog.current.open) {
                scroll.current = document.body.style.overflow;
                document.body.style.overflow = 'hidden';
                dialog.current.showModal();
            }
            if (video.current?.ended) video.current.currentTime = 0;
            play();
        };
        document.addEventListener('click', open);
        return () => {
            document.removeEventListener('click', open);
            releaseScroll();
        };
    }, []);

    // Switching version reloads the video and starts it.
    const first = useRef(true);
    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        ++attempt.current;
        setTime(0);
        video.current?.load();
        play();
    }, [selected]);

    if (!current) return null;
    const active = current.chapters.reduce(
        (found, chapter, index) =>
            Number(chapter.start) <= time + 0.05 ? index : found,
        0,
    );
    const unavailable = () =>
        setStatus(
            'The video could not load. You can read the transcript below or download the video.',
        );

    return (
        <>
            <dialog
                ref={dialog}
                id="system-demo"
                className="system-demo"
                aria-labelledby="system-demo-title"
                onClick={(event) => {
                    if (event.target !== dialog.current) return;
                    const bounds = dialog.current.getBoundingClientRect();
                    if (
                        event.clientX < bounds.left ||
                        event.clientX > bounds.right ||
                        event.clientY < bounds.top ||
                        event.clientY > bounds.bottom
                    )
                        dialog.current.close();
                }}
                onClose={() => {
                    ++attempt.current;
                    video.current?.pause();
                    releaseScroll();
                    if (opener.current?.isConnected) opener.current.focus();
                }}
            >
                <div className="system-demo-heading">
                    <div>
                        <p className="system-demo-eyebrow">
                            ATIERA HOTEL &amp; RESTAURANT / HR3
                        </p>
                        <h2 id="system-demo-title">
                            {translate("See your workspace in action.")}</h2>
                        <p>
                            {translate("A narrated walkthrough of the actual system · Names masked · Forms shown without submitting")}</p>
                    </div>
                    <button
                        className="ui-icon-button system-demo-close"
                        type="button"
                        aria-label={translate("Close demonstration")}
                        autoFocus
                        onClick={() => dialog.current?.close()}
                    >
                        ✕
                    </button>
                </div>
                <div
                    className="system-demo-versions"
                    role="group"
                    aria-label={translate("Choose demonstration")}
                >
                    {demos.map((demo) => (
                        <button
                            key={demo.key}
                            type="button"
                            aria-pressed={demo.key === current.key}
                            onClick={() => {
                                if (demo.key === current.key) return;
                                video.current?.pause();
                                setSelected(demo.key);
                            }}
                        >
                            {demo.label}
                        </button>
                    ))}
                </div>
                <video
                    key={current.key}
                    ref={video}
                    id="system-demo-video"
                    className="system-demo-video"
                    controls
                    playsInline
                    preload="none"
                    poster={current.poster}
                    onTimeUpdate={(event) =>
                        setTime(event.currentTarget.currentTime)
                    }
                    onPlaying={() => setStatus('')}
                    onError={unavailable}
                >
                    <source
                        src={current.source}
                        type="video/mp4"
                        onError={unavailable}
                    />
                    {current.track && (
                        <track
                            kind="captions"
                            src={current.track}
                            srcLang="en"
                            label={translate("English")}
                            default
                        />
                    )}
                    {translate("Your browser does not support this video.")}{' '}
                    <a href={current.source}>{translate("Download the demonstration")}</a>.
                </video>
                <p className="system-demo-status" role="status">
                    {status}
                </p>
                <div>
                    <nav
                        className="system-demo-chapters"
                        aria-label={translate(":value1 chapters", { value1: current.label })}
                    >
                        {current.chapters.map((chapter, index) => (
                            <button
                                key={index}
                                type="button"
                                aria-current={
                                    index === active ? 'true' : undefined
                                }
                                onClick={() => {
                                    if (video.current)
                                        video.current.currentTime = Number(
                                            chapter.start,
                                        );
                                    play();
                                }}
                            >
                                <span>
                                    {String(index + 1).padStart(2, '0')}
                                </span>
                                {chapter.chapter}
                            </button>
                        ))}
                    </nav>
                    <div className="system-demo-footer">
                        <details className="system-demo-transcript">
                            <summary>{translate("Read the transcript")}</summary>
                            {current.chapters.map((chapter, index) => (
                                <div key={index}>
                                    <h3>{chapter.chapter}</h3>
                                    <p>{chapter.narration}</p>
                                </div>
                            ))}
                        </details>
                        <a
                            href={current.source}
                            download={current.download}
                            data-native-navigation
                        >
                            {translate("Download this video ↗")}</a>
                    </div>
                </div>
            </dialog>
        </>
    );
}
