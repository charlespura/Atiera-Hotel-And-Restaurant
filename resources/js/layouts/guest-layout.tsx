import { LanguageToggle } from '@/components/language-toggle';
import { t as translate } from '@/lib/i18n';
import { Head, usePage } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';

export type SiteInfo = {
    tagline: string;
    address: string;
    phone: string;
    email: string;
    deposit_nights: number;
    checkin_text: string;
    checkout_text: string;
};
export type Flash = {
    type: 'success' | 'info' | 'warning' | 'danger' | 'dev';
    message: string;
    link: string | null;
};
export type SiteProps = { info: SiteInfo; flashes: Flash[]; year: string };

const dial = (phone: string) => phone.replace(/[^0-9+]/g, '');

/** The guest website's header, flash messages and footer (legacy booking_open() / booking_close()). */
export default function GuestLayout({
    title,
    description = 'Book a room or a table at ATIERA Hotel & Restaurant. See free rooms and the price for your whole stay, VAT included.',
    noindex = false,
    refresh,
    children,
}: {
    title: string;
    description?: string;
    noindex?: boolean;
    /** Seconds until the browser reloads the page (live order status). */
    refresh?: number;
    children: ReactNode;
}) {
    const { site } = usePage<{ site: SiteProps }>().props;
    const { info, flashes, year } = site;
    const [menu, setMenu] = useState(false);
    const [scrolled, setScrolled] = useState(false);
    const home = '/booking/index.php';

    useEffect(() => {
        (
            window as Window & { HRTheme?: { refresh: () => void } }
        ).HRTheme?.refresh();
        const onScroll = () => setScrolled(window.scrollY > 8);
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    return (
        <>
            <Head>
                <title>{`${title} · ATIÉRA Hotel & Restaurant`}</title>
                <meta name="description" content={description} />
                {noindex && <meta name="robots" content="noindex" />}
                {refresh && (
                    <meta httpEquiv="refresh" content={String(refresh)} />
                )}
            </Head>
            <a className="site-skip" href="#main">
                {translate("Skip to content")}</a>
            <header
                className={'site-header' + (scrolled ? ' is-scrolled' : '')}
            >
                <div className="site-wrap site-header-inner">
                    <a className="site-brand" href={home}>
                        <img
                            src="/picture/logo2.png"
                            alt=""
                            width={22}
                            height={28}
                        />
                        <span className="site-brand-word">ATIÉRA</span>
                        <span className="site-brand-sub">
                            Hotel &amp; Restaurant
                        </span>
                    </a>
                    <LanguageToggle />
                    <button
                        className="ui-icon-button site-menu-button"
                        type="button"
                        aria-expanded={menu}
                        aria-controls="site-nav"
                        onClick={() => setMenu(!menu)}
                    >
                        <span></span>
                        <span className="sr-only">{translate("Menu")}</span>
                    </button>
                    <nav
                        className={'site-nav' + (menu ? ' is-open' : '')}
                        id="site-nav"
                        aria-label={translate("Main")}
                        onClick={(event) => {
                            if ((event.target as Element).closest('a'))
                                setMenu(false);
                        }}
                    >
                        {[
                            ['#stay', 'Stay'],
                            ['#dine', 'Dine'],
                            ['#events', 'Events'],
                            ['#visit', 'Find us'],
                        ].map(([anchor, label]) => (
                            <a key={anchor} href={home + anchor}>
                                {label}
                            </a>
                        ))}
                        <a
                            className="ui-button ui-button-primary site-nav-pill"
                            href="/booking/account.php"
                        >
                            {translate("My booking")}</a>
                        <button
                            type="button"
                            className="ui-icon-button site-theme"
                            data-theme-toggle
                            aria-pressed="false"
                            title="Light or dark"
                        >
                            <svg
                                className="site-theme-moon"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z" />
                            </svg>
                            <svg
                                className="site-theme-sun"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <circle cx="12" cy="12" r="4" />
                                <path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" />
                            </svg>
                            <span className="sr-only" data-theme-label>
                                {translate("Dark mode")}</span>
                        </button>
                    </nav>
                </div>
            </header>
            <main id="main" className="site-main">
                {flashes.length > 0 && (
                    <div className="site-wrap site-flashes">
                        {flashes.map((flash, index) => (
                            <div
                                key={index}
                                className={`hr-alert hr-alert-${flash.type}`}
                                role={
                                    flash.type === 'danger' ? 'alert' : 'status'
                                }
                            >
                                {flash.type === 'dev' && (
                                    <>
                                        <strong>{translate("Local dev mode:")}</strong>{' '}
                                    </>
                                )}
                                {flash.message}
                                {flash.link && (
                                    <>
                                        {' '}
                                        <a
                                            href={flash.link}
                                            data-native-navigation
                                        >
                                            {flash.link}
                                        </a>
                                    </>
                                )}
                            </div>
                        ))}
                    </div>
                )}
                {children}
            </main>
            <footer className="site-footer">
                <div className="site-wrap site-footer-grid">
                    <div>
                        <p className="site-footer-brand">
                            <img
                                src="/picture/logo2.png"
                                alt=""
                                width={18}
                                height={23}
                            />{' '}
                            ATIÉRA
                        </p>
                        <p>{info.tagline}</p>
                    </div>
                    <div>
                        <h2>{translate("Visit")}</h2>
                        <p>{info.address}</p>
                        <p>
                            {info.phone !== '' && (
                                <>
                                    <a href={`tel:${dial(info.phone)}`}>
                                        {info.phone}
                                    </a>
                                    <br />
                                </>
                            )}{' '}
                            {info.email !== '' && (
                                <a href={`mailto:${info.email}`}>
                                    {info.email}
                                </a>
                            )}
                        </p>
                    </div>
                    <div>
                        <h2>{translate("Stay")}</h2>
                        <p>
                            {translate("Check-in")} {info.checkin_text}  {translate("· Check-out")}{' '}
                            {info.checkout_text}
                        </p>
                        <p>
                            Bookings are requests: nothing is charged online. We
                            confirm by email and ask for a deposit of{' '}
                            {info.deposit_nights}  {translate("night(s).")}</p>
                        <p>
                            <a href="/booking/lost-found.php">
                                Lost something? Tell us
                            </a>
                        </p>
                    </div>
                </div>
                <div className="site-wrap site-footer-base">
                    <span>© {year} ATIÉRA Hotel &amp; Restaurant</span>
                    <span>
                        Your details are handled under the Data Privacy Act of
                        2012 (RA 10173).
                    </span>
                </div>
            </footer>
        </>
    );
}
