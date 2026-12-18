import { switchLocale } from '@/lib/locale-switch';
import { currentLocale, tk, t as translate } from '@/lib/i18n';
import { useEffect, useState } from 'react';
import '../../../css/accessibility.css';

const storageKey = 'atiera_accessibility_settings';

type Settings = {
    fontSize: number;
    letterSpacing: number;
    lineHeight: number;
    fontWeight: number;
    language: string;
    contrast: string;
    highlightTitles: boolean;
    highlightLinks: boolean;
    dyslexia: boolean;
    bigCursor: boolean;
    readingGuide: boolean;
    stopAnimations: boolean;
};
type Toggle =
    | 'highlightTitles'
    | 'highlightLinks'
    | 'dyslexia'
    | 'bigCursor'
    | 'readingGuide'
    | 'stopAnimations';
type Step = 'fontSize' | 'letterSpacing' | 'lineHeight' | 'fontWeight';

const defaults: Settings = {
    fontSize: 0,
    letterSpacing: 0,
    lineHeight: 0,
    fontWeight: 0,
    language: 'en',
    contrast: '',
    highlightTitles: false,
    highlightLinks: false,
    dyslexia: false,
    bigCursor: false,
    readingGuide: false,
    stopAnimations: false,
};
const limits: Record<Step, number> = {
    fontSize: 4,
    letterSpacing: 4,
    lineHeight: 4,
    fontWeight: 3,
};
const contrastClasses: Record<string, string> = {
    dark: 'a11y-contrast-dark',
    light: 'a11y-contrast-light',
    high: 'a11y-contrast-high',
    mono: 'a11y-monochrome',
    highSat: 'a11y-saturation-high',
    lowSat: 'a11y-saturation-low',
};

function load(): Settings {
    try {
        return {
            ...defaults,
            ...JSON.parse(localStorage.getItem(storageKey) || '{}'),
        };
    } catch {
        return { ...defaults };
    }
}

function apply(settings: Settings) {
    const root = document.documentElement;
    root.classList.add('a11y-ready');
    root.style.setProperty(
        '--a11y-font-scale',
        String(1 + settings.fontSize * 0.1),
    );
    root.style.setProperty(
        '--a11y-letter-spacing',
        settings.letterSpacing > 0
            ? settings.letterSpacing * 1.5 + 'px'
            : '0px',
    );
    root.style.setProperty(
        '--a11y-line-height',
        settings.lineHeight > 0
            ? String(1.45 + settings.lineHeight * 0.18)
            : 'normal',
    );
    root.style.setProperty(
        '--a11y-font-weight',
        settings.fontWeight > 0
            ? String(500 + settings.fontWeight * 100)
            : 'inherit',
    );
    root.classList.toggle('a11y-highlight-titles', settings.highlightTitles);
    root.classList.toggle('a11y-highlight-links', settings.highlightLinks);
    root.classList.toggle('a11y-dyslexia', settings.dyslexia);
    root.classList.toggle('a11y-big-cursor', settings.bigCursor);
    root.classList.toggle('a11y-reading-guide-on', settings.readingGuide);
    root.classList.toggle('a11y-stop-animations', settings.stopAnimations);
    for (const name of Object.values(contrastClasses))
        root.classList.remove(name);
    if (contrastClasses[settings.contrast])
        root.classList.add(contrastClasses[settings.contrast]);
    try {
        localStorage.setItem(storageKey, JSON.stringify(settings));
    } catch {
        /* Storage can be disabled. */
    }
}

export default function AccessibilityMenu() {
    const [settings, setSettings] = useState<Settings>(load);
    const [open, setOpen] = useState(false);
    const [guideTop, setGuideTop] = useState<number | null>(null);

    useEffect(() => apply(settings), [settings]);
    useEffect(() => {
        const away = (event: MouseEvent) => {
            if (!(event.target as Element).closest('#a11yWidget'))
                setOpen(false);
        };
        const escape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') setOpen(false);
        };
        const close = () => setOpen(false);
        document.addEventListener('click', away);
        document.addEventListener('keydown', escape);
        window.addEventListener('auth:modal-open', close);
        return () => {
            document.removeEventListener('click', away);
            document.removeEventListener('keydown', escape);
            window.removeEventListener('auth:modal-open', close);
        };
    }, []);
    useEffect(() => {
        if (!settings.readingGuide) return;
        const move = (event: MouseEvent) =>
            setGuideTop(Math.max(0, event.clientY - 6));
        document.addEventListener('mousemove', move);
        return () => document.removeEventListener('mousemove', move);
    }, [settings.readingGuide]);

    const set = (patch: Partial<Settings>) =>
        setSettings((current) => ({ ...current, ...patch }));
    const toggle = (key: Toggle) => set({ [key]: !settings[key] });
    const step = (key: Step, dir: number) =>
        set({ [key]: Math.min(limits[key], Math.max(0, settings[key] + dir)) });

    const switchButton = (key: Toggle, label: string) => (
        <button
            className="a11y-control"
            type="button"
            aria-pressed={settings[key]}
            onClick={() => toggle(key)}
        >
            {translate(label)}
        </button>
    );
    const contrastButton = (value: string, label: string) => (
        <button
            className="a11y-control"
            type="button"
            aria-pressed={settings.contrast === value}
            onClick={() =>
                set({ contrast: settings.contrast === value ? '' : value })
            }
        >
            {translate(label)}
        </button>
    );
    const stepRow = (key: Step, title: string, value: string, noun: string) => (
        <div className="a11y-group">
            <p className="a11y-group-title">{translate(title)}</p>
            <div className="a11y-step-row">
                <button
                    className="a11y-step"
                    type="button"
                    aria-label={translate('Decrease :setting', { setting: translate(noun) })}
                    onClick={() => step(key, -1)}
                >
                    -
                </button>
                <div className="a11y-step-value">{value}</div>
                <button
                    className="a11y-step"
                    type="button"
                    aria-label={translate('Increase :setting', { setting: translate(noun) })}
                    onClick={() => step(key, 1)}
                >
                    +
                </button>
            </div>
        </div>
    );
    const level = (value: number) => (value === 0 ? translate('Normal') : '+' + value);

    return (
        <>
            <div
                className="a11y-reading-guide"
                aria-hidden="true"
                style={guideTop === null ? undefined : { top: guideTop }}
            ></div>
            <div
                className={'a11y-widget' + (open ? ' is-open' : '')}
                id="a11yWidget"
            >
                <button
                    className="a11y-toggle"
                    id="a11yToggle"
                    type="button"
                    aria-label={translate("Open accessibility menu")}
                    aria-expanded={open}
                    onClick={() => setOpen(!open)}
                >
                    <svg
                        width="28"
                        height="28"
                        viewBox="0 0 24 24"
                        aria-hidden="true"
                        fill="none"
                    >
                        <circle
                            cx="12"
                            cy="5"
                            r="2.4"
                            fill="currentColor"
                        ></circle>
                        <path
                            d="M4 9.25h16v2H14.5V21h-2V16.5h-1V21h-2v-9.75H4v-2Z"
                            fill="currentColor"
                        ></path>
                    </svg>
                </button>
                <section className="a11y-panel" aria-label={translate("Accessibility Menu")}>
                    <div className="a11y-header">
                        <h2 className="a11y-title">{translate("Accessibility Menu")}</h2>
                        <button
                            className="a11y-close"
                            type="button"
                            aria-label={translate("Close accessibility menu")}
                            onClick={() => setOpen(false)}
                        >
                            X
                        </button>
                    </div>
                    <div className="a11y-content">
                        <div className="a11y-group">
                            <label
                                className="a11y-group-title"
                                htmlFor="a11yLanguage"
                            >
                                {translate("Language")}</label>
                            <select
                                className="a11y-select"
                                id="a11yLanguage"
                                value={currentLocale()}
                                onChange={(event) =>
                                    switchLocale(event.target.value === 'fil' ? 'fil' : 'en')
                                }
                            >
                                <option value="en">{translate("English")}</option>
                                <option value="fil">{translate("Filipino")}</option>
                            </select>
                        </div>
                        <div className="a11y-group">
                            <p className="a11y-group-title">
                                {translate("Content Adjustments")}</p>
                            <div className="a11y-grid">
                                {switchButton(
                                    'highlightTitles',
                                    tk('Highlight Title'),
                                )}
                                {switchButton(
                                    'highlightLinks',
                                    tk('Highlight Links'),
                                )}
                                {switchButton('dyslexia', tk('Dyslexia Font'))}
                                {switchButton('bigCursor', tk('Big Cursor'))}
                            </div>
                        </div>
                        {stepRow(
                            'fontSize',
                            tk('Adjust Font Size'),
                            Math.round((1 + settings.fontSize * 0.1) * 100) +
                                '%',
                            tk('font size'),
                        )}
                        {stepRow(
                            'letterSpacing',
                            tk('Letter Spacing'),
                            settings.letterSpacing === 0
                                ? '0'
                                : '+' + settings.letterSpacing,
                            tk('letter spacing'),
                        )}
                        {stepRow(
                            'lineHeight',
                            tk('Line Height'),
                            level(settings.lineHeight),
                            tk('line height'),
                        )}
                        {stepRow(
                            'fontWeight',
                            tk('Font Weight'),
                            level(settings.fontWeight),
                            tk('font weight'),
                        )}
                        <div className="a11y-group">
                            <p className="a11y-group-title">
                                {translate("Color Adjustments")}</p>
                            <div className="a11y-grid">
                                {contrastButton('dark', tk('Dark Contrast'))}
                                {contrastButton('light', tk('Light Contrast'))}
                                {contrastButton('high', tk('High Contrast'))}
                                {contrastButton('mono', tk('Monochrome'))}
                                {contrastButton('highSat', tk('High Saturation'))}
                                {contrastButton('lowSat', tk('Low Saturation'))}
                            </div>
                        </div>
                        <div className="a11y-group">
                            <p className="a11y-group-title">{translate("Tools")}</p>
                            <div className="a11y-grid">
                                {switchButton('readingGuide', tk('Reading Guide'))}
                                {switchButton(
                                    'stopAnimations',
                                    tk('Stop Animations'),
                                )}
                            </div>
                        </div>
                        <button
                            className="a11y-reset"
                            type="button"
                            onClick={() => setSettings({ ...defaults })}
                        >
                            {translate("Reset Accessibility")}</button>
                    </div>
                </section>
            </div>
        </>
    );
}
