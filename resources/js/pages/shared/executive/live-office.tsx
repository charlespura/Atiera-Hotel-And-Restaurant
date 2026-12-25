import { t as translate } from '@/lib/i18n';
import { Head } from '@inertiajs/react';
import { memo, useEffect } from 'react';
import { mountOffice } from '@/lib/live-office';
import '../../../../css/live-office.css';

type Props = {
    config: { feed: string; zones: Record<string, [string, string, string]> };
};

const Floor = memo(function Floor() {
    return (
        <>
            <header className="lo-top">
                <h1>{translate("Live Office")}</h1>
                <a className="hr-link" href="/shared/executive/dashboard">
                    {translate("← GM dashboard")}</a>
            </header>
            <main className="lo-page">
                <div className="lo" id="lo-root">
                    <section className="lo-main" aria-label={translate("Office floor")}>
                        <div className="lo-toolbar">
                            <button
                                type="button"
                                className="lo-switch"
                                role="switch"
                                aria-checked="true"
                                data-lo-demo
                                title={translate("Sample workflows of every department, marked DEMO")}
                            >
                                <span
                                    className="lo-switch-track"
                                    aria-hidden="true"
                                ></span>
                                {translate("Demo workflows")}{' '}
                            </button>
                            <div className="lo-field">
                                <span id="lo-speed-label">{translate("Speed")}</span>
                                <div
                                    className="lo-seg"
                                    role="group"
                                    aria-labelledby="lo-speed-label"
                                >
                                    <button
                                        type="button"
                                        data-lo-speed="1"
                                        aria-pressed="true"
                                    >
                                        1×
                                    </button>
                                    <button
                                        type="button"
                                        data-lo-speed="2"
                                        aria-pressed="false"
                                    >
                                        2×
                                    </button>
                                    <button
                                        type="button"
                                        data-lo-speed="3"
                                        aria-pressed="false"
                                    >
                                        3×
                                    </button>
                                </div>
                            </div>
                            <div className="lo-story-wrap" data-lo-story-wrap>
                                <button
                                    type="button"
                                    className="ui-button ui-button-secondary lo-btn"
                                    data-lo-story
                                    aria-haspopup="menu"
                                    aria-expanded="false"
                                    aria-pressed="false"
                                    title={translate("Follow one process across departments")}
                                >
                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        strokeWidth="2"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        aria-hidden="true"
                                        focusable="false"
                                    >
                                        <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path>
                                        <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>
                                    </svg>{' '}
                                    <span className="lo-btn-text">{translate("Story")}</span>
                                </button>
                                <div
                                    className="lo-story-menu"
                                    role="menu"
                                    aria-label={translate("Stories")}
                                    data-lo-story-menu
                                    hidden
                                ></div>
                            </div>
                            <span className="lo-spacer"></span>
                            <div className="lo-view-actions">
                                <button
                                    type="button"
                                    className="ui-button ui-button-secondary lo-btn"
                                    data-lo-reset
                                    title={translate("Show the whole floor")}
                                >
                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        strokeWidth="2"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        aria-hidden="true"
                                        focusable="false"
                                    >
                                        <path d="M3 7V5a2 2 0 0 1 2-2h2"></path>
                                        <path d="M17 3h2a2 2 0 0 1 2 2v2"></path>
                                        <path d="M21 17v2a2 2 0 0 1-2 2h-2"></path>
                                        <path d="M7 21H5a2 2 0 0 1-2-2v-2"></path>
                                        <rect
                                            x="7"
                                            y="8"
                                            width="10"
                                            height="8"
                                            rx="1"
                                        ></rect>
                                    </svg>{' '}
                                    <span className="lo-btn-text">
                                        {translate("Whole floor")}</span>
                                </button>
                                <button
                                    type="button"
                                    className="ui-button ui-button-secondary lo-btn"
                                    data-lo-full
                                    aria-pressed="false"
                                    title={translate("Full screen")}
                                >
                                    <span className="lo-full-enter">
                                        <svg
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            strokeWidth="2"
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            aria-hidden="true"
                                            focusable="false"
                                        >
                                            <path d="M8 3H5a2 2 0 0 0-2 2v3"></path>
                                            <path d="M21 8V5a2 2 0 0 0-2-2h-3"></path>
                                            <path d="M3 16v3a2 2 0 0 0 2 2h3"></path>
                                            <path d="M16 21h3a2 2 0 0 0 2-2v-3"></path>
                                        </svg>
                                    </span>
                                    <span className="lo-full-exit">
                                        <svg
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            strokeWidth="2"
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            aria-hidden="true"
                                            focusable="false"
                                        >
                                            <path d="M8 3v3a2 2 0 0 1-2 2H3"></path>
                                            <path d="M21 8h-3a2 2 0 0 1-2-2V3"></path>
                                            <path d="M3 16h3a2 2 0 0 1 2 2v3"></path>
                                            <path d="M16 21v-3a2 2 0 0 1 2-2h3"></path>
                                        </svg>
                                    </span>
                                    <span
                                        className="lo-btn-text"
                                        data-lo-full-label
                                    >
                                        {translate("Full screen")}</span>
                                </button>
                            </div>
                        </div>
                        <div className="lo-stage" data-lo-stage data-sky="day">
                            <div className="lo-hud">
                                <button
                                    type="button"
                                    className="lo-pill"
                                    data-lo-daylight
                                    aria-pressed="false"
                                    title={translate("See the hotel by day, at sunset and at night")}
                                >
                                    {translate("☀️ Day shift")}</button>
                                <span
                                    className="lo-pill is-hint"
                                    data-lo-hint
                                    aria-hidden="true"
                                >
                                    {translate("Drag to rotate · Scroll to zoom · Right-drag to move")}</span>
                            </div>
                            <div
                                className="lo-caption"
                                data-lo-caption
                                hidden
                                role="region"
                                aria-label={translate("Story")}
                            >
                                <div className="lo-cap-top">
                                    <span data-cap-story></span>
                                    <span aria-hidden="true">{translate("·")}</span>
                                    <span data-cap-step></span>
                                    <button
                                        type="button"
                                        className="ui-icon-button lo-icon-btn"
                                        data-cap-stop
                                        aria-label={translate("Stop the story")}
                                        title={translate("Stop the story")}
                                    >
                                        <svg
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            strokeWidth="2"
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            aria-hidden="true"
                                            focusable="false"
                                        >
                                            <rect
                                                x="6"
                                                y="6"
                                                width="12"
                                                height="12"
                                                rx="1"
                                            ></rect>
                                        </svg>
                                    </button>
                                </div>
                                <h4 data-cap-title></h4>
                                <p data-cap-text></p>
                                <p
                                    className="lo-cap-note"
                                    data-cap-note
                                    hidden
                                ></p>
                                <span
                                    className="lo-cap-module"
                                    data-cap-module
                                ></span>
                                <div
                                    className="lo-cap-dots"
                                    data-cap-dots
                                    aria-hidden="true"
                                ></div>
                            </div>
                            <div
                                className="lo-card"
                                data-lo-card
                                hidden
                                role="dialog"
                                aria-label={translate("Person details")}
                            >
                                <div className="lo-card-top">
                                    <span
                                        className="lo-avatar is-lg"
                                        data-card-avatar
                                        aria-hidden="true"
                                    ></span>
                                    <div>
                                        <h3 data-card-name></h3>
                                        <div
                                            className="lo-card-role"
                                            data-card-role
                                        ></div>
                                    </div>
                                    <button
                                        type="button"
                                        className="ui-icon-button lo-icon-btn"
                                        data-card-close
                                        aria-label={translate("Close")}
                                        title={translate("Close (Esc)")}
                                    >
                                        <svg
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            strokeWidth="2"
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            aria-hidden="true"
                                            focusable="false"
                                        >
                                            <path d="M18 6 6 18"></path>
                                            <path d="m6 6 12 12"></path>
                                        </svg>
                                    </button>
                                </div>
                                <span
                                    className="lo-status"
                                    data-card-status
                                ></span>
                                <dl>
                                    <dt>{translate("Now")}</dt>
                                    <dd>
                                        <span
                                            className="lo-badge"
                                            data-card-kind
                                            hidden
                                        ></span>{' '}
                                        <span data-card-now></span>
                                    </dd>
                                    <dt>{translate("Live actions today")}</dt>
                                    <dd data-card-count></dd>
                                </dl>
                                <div className="lo-card-actions">
                                    <button
                                        type="button"
                                        className="ui-button ui-button-primary lo-btn"
                                        data-card-follow
                                    >
                                        {translate("Follow")}</button>
                                </div>
                            </div>
                            <div className="lo-loading" data-lo-loading>
                                <div>
                                    <span
                                        className="lo-spinner"
                                        aria-hidden="true"
                                    ></span>
                                    <p data-lo-loading-text>
                                        {translate("Building the office floor…")}</p>
                                </div>
                            </div>
                            <div className="lo-session" data-lo-session hidden>
                                <div>
                                    <span className="lo-session-icon">
                                        <svg
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            strokeWidth="2"
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            aria-hidden="true"
                                            focusable="false"
                                        >
                                            <rect
                                                width="18"
                                                height="11"
                                                x="3"
                                                y="11"
                                                rx="2"
                                            ></rect>
                                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                                        </svg>
                                    </span>
                                    <p>
                                        {translate("Your session ended, so the Live Office stopped.")}</p>
                                    <p>
                                        <a
                                            className="hr-link"
                                            href="/index.php"
                                        >
                                            {translate("Sign in again")}</a>
                                    </p>
                                </div>
                            </div>
                        </div>
                        <div className="lo-zonebar">
                            <span
                                className="lo-zonebar-label"
                                aria-hidden="true"
                            >
                                {translate("Departments")}</span>
                            <div
                                className="lo-zones"
                                data-lo-zones
                                role="group"
                                aria-label={translate("Go to a department")}
                            ></div>
                        </div>
                    </section>
                    <aside className="lo-panel" aria-label={translate("Activity")}>
                        <div className="lo-panel-head">
                            <div className="lo-panel-title">
                                <h3>{translate("Activity")}</h3>
                                <span
                                    className="lo-conn is-wait"
                                    data-lo-conn
                                    role="status"
                                >
                                    {translate("Connecting…")}</span>
                            </div>
                            <div className="lo-stats">
                                <div className="lo-stat">
                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        strokeWidth="2"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        aria-hidden="true"
                                        focusable="false"
                                    >
                                        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path>
                                        <circle cx="9" cy="7" r="4"></circle>
                                        <path d="M22 21v-2a4 4 0 0 0-3-3.87"></path>
                                        <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                                    </svg>
                                    <b data-lo-count-floor>0</b>
                                    <span>{translate("On the floor")}</span>
                                </div>
                                <div className="lo-stat">
                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        strokeWidth="2"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        aria-hidden="true"
                                        focusable="false"
                                    >
                                        <circle cx="12" cy="12" r="10"></circle>
                                        <path d="M12 6v6l4 2"></path>
                                    </svg>
                                    <b data-lo-count-duty>0</b>
                                    <span>{translate("Clocked in")}</span>
                                </div>
                                <div className="lo-stat is-live">
                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        strokeWidth="2"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        aria-hidden="true"
                                        focusable="false"
                                    >
                                        <path d="M22 12h-4l-3 9L9 3l-3 9H2"></path>
                                    </svg>
                                    <b data-lo-count-live>0</b>
                                    <span>{translate("Live actions")}</span>
                                </div>
                            </div>
                            <div
                                className="lo-seg is-full"
                                role="group"
                                aria-label={translate("Show")}
                            >
                                <button
                                    type="button"
                                    data-lo-filter="all"
                                    aria-pressed="true"
                                >
                                    {translate("All")}{' '}
                                    <span
                                        className="lo-seg-count"
                                        data-lo-filter-count="all"
                                    >
                                        0
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    data-lo-filter="live"
                                    aria-pressed="false"
                                >
                                    {translate("Live")}{' '}
                                    <span
                                        className="lo-seg-count"
                                        data-lo-filter-count="live"
                                    >
                                        0
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    data-lo-filter="demo"
                                    aria-pressed="false"
                                >
                                    {translate("Demo")}{' '}
                                    <span
                                        className="lo-seg-count"
                                        data-lo-filter-count="demo"
                                    >
                                        0
                                    </span>
                                </button>
                            </div>
                        </div>
                        <ul className="lo-log" data-lo-log></ul>
                        <div className="lo-empty" data-lo-empty hidden>
                            <strong data-lo-empty-title>{translate("No activity yet")}</strong>
                            <span data-lo-empty-text>
                                {translate("Actions show up here as people work.")}</span>
                        </div>
                        <div className="lo-legend">
                            <div>
                                <span className="lo-badge is-live">{translate("LIVE")}</span>
                                {translate("Real action from the audit trail")}</div>
                            <div>
                                <span className="lo-badge is-view">
                                    {translate("VIEWING")}</span>
                                {translate("Page someone has open (not logged)")}</div>
                            <div>
                                <span className="lo-badge">{translate("DEMO")}</span>{translate("Sample workflow of a department")}</div>
                            <div>
                                <span className="lo-badge is-story">{translate("STORY")}</span>
                                {translate("One process followed across departments")}</div>
                            <div>{translate("Click a person or a row to follow them.")}</div>
                        </div>
                        <div
                            className="lo-sr"
                            aria-live="polite"
                            data-lo-announce
                        ></div>
                    </aside>
                </div>
                <noscript>
                    <p>{translate("The Live Office needs JavaScript.")}</p>
                </noscript>
            </main>
        </>
    );
});

export default function LiveOffice({ config }: Props) {
    useEffect(() => mountOffice(config), [config]);
    return (
        <>
            <Head title={translate("Live Office · ATIERA")} />
            <Floor />
        </>
    );
}
