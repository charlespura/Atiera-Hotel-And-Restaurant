import { useEffect, useRef, useState } from 'react';

const isDark = () =>
    document.documentElement.classList.contains('dark') ||
    document.documentElement.dataset.theme === 'dark';

/** The cookie shortcut at the bottom-left of the sign-in page and its modal. */
export default function CookieNotice() {
    const [label, setLabel] = useState(false);
    const [open, setOpen] = useState(false);
    const [shown, setShown] = useState(false);
    const [dark, setDark] = useState(false);
    const trigger = useRef<HTMLButtonElement>(null);
    const accept = useRef<HTMLButtonElement>(null);

    useEffect(() => {
        const sync = () => setDark(isDark());
        sync();
        const observer = new MutationObserver(sync);
        observer.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['class', 'data-theme'],
        });
        return () => observer.disconnect();
    }, []);
    // While the modal is open, Escape closes it, Tab stays inside it, and focus returns to the cookie button afterwards.
    useEffect(() => {
        if (!open) return;
        accept.current?.focus();
        const keys = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                setOpen(false);
            } else if (event.key === 'Tab') {
                event.preventDefault();
                accept.current?.focus();
            }
        };
        document.addEventListener('keydown', keys);
        return () => {
            document.removeEventListener('keydown', keys);
            trigger.current?.focus();
        };
    }, [open]);
    useEffect(() => {
        if (!open) {
            setShown(false);
            return;
        }
        const timer = window.setTimeout(() => setShown(true), 50);
        return () => window.clearTimeout(timer);
    }, [open]);

    return (
        <>
            <div
                id="cookieToggle"
                className="fixed bottom-6 left-6 z-[9999] flex items-center"
            >
                <button
                    ref={trigger}
                    id="cookieBtn"
                    className="ui-icon-button cookie-btn"
                    aria-label="Cookie notice"
                    onMouseEnter={() => setLabel(true)}
                    onMouseLeave={() => setLabel(false)}
                    onClick={() => {
                        setLabel(!label);
                        setOpen(true);
                    }}
                >
                    🍪
                </button>
                <style>{`
.auth-page .cookie-btn { font-size: 20px; background: #101f39 !important; border-color: #30445e !important; color: #fff !important; }
.auth-page .cookie-btn:hover:not(:disabled):not([aria-disabled="true"]) { background: #1b3152 !important; border-color: #536a89 !important; color: #fff !important; }
.cookie-label { position: absolute; left: 0; bottom: calc(100% + 12px); margin: 0 !important; }
`}</style>
                <span
                    id="cookieLabel"
                    className={
                        'cookie-label overflow-hidden rounded-full bg-[#0A2A66] py-2 text-sm whitespace-nowrap text-white shadow-lg transition-all duration-700 ease-in-out dark:bg-gray-800 ' +
                        (label
                            ? 'max-w-[220px] px-5 opacity-100'
                            : 'max-w-0 px-0 opacity-0')
                    }
                >
                    Cookies notice
                </span>
            </div>

            <div
                id="cookieModal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="cookieModalTitle"
                onClick={(event) => {
                    if (event.target === event.currentTarget) setOpen(false);
                }}
                className={
                    'fixed inset-0 z-[10000] items-center justify-center p-4 transition-colors duration-300 ' +
                    (open ? 'flex' : 'hidden')
                }
                style={{
                    backgroundColor: dark
                        ? 'rgba(0,0,0,0.6)'
                        : 'rgba(0,0,0,0.5)',
                }}
            >
                <div
                    id="cookieModalBox"
                    className={
                        'mx-auto w-full max-w-md transform rounded-2xl p-6 shadow-2xl transition-all duration-300 ease-out sm:mx-4 ' +
                        (shown ? 'scale-100 opacity-100' : 'scale-95 opacity-0')
                    }
                    style={{ backgroundColor: dark ? '#111827' : '#ffffff' }}
                >
                    <h2
                        id="cookieModalTitle"
                        className="mb-3 text-center text-lg font-semibold sm:text-left"
                        style={{ color: dark ? '#60A5FA' : '#0A2A66' }}
                    >
                        Cookies must be enabled
                    </h2>
                    <p
                        id="cookieModalText"
                        className="text-sm leading-relaxed"
                        style={{ color: dark ? '#D1D5DB' : '#4B5563' }}
                    >
                        Cookies must be enabled in your browser.
                        <br />
                        <br />
                        This system uses essential cookies to support secure
                        authentication and maintain your login session. Optional
                        cookies may be used to remember your username for
                        convenience.
                        <br />
                        <br />
                        By logging in, you agree to the use of essential
                        cookies.
                    </p>
                    <div className="mt-6 flex justify-center sm:justify-end">
                        <button
                            ref={accept}
                            id="cookieModalBtn"
                            className="ui-button ui-button-primary"
                            onClick={() => setOpen(false)}
                        >
                            Got it
                        </button>
                    </div>
                </div>
            </div>
        </>
    );
}
