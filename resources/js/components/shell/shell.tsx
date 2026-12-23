import { t as translate } from '@/lib/i18n';
import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useLayoutEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { ConfigurationLayout } from './configuration-layout';
import { BottomNav } from './bottom-nav';
import { installInertiaLinks } from '@/lib/inertia-links';
import { ConfirmHost, installConfirm } from './confirm-dialog';
import { IdleWarning } from './idle-warning';
import { MobileBar, MobileOverlay } from './mobile-bar';
import { ModuleTabs } from './module-tabs';
import { PageHeader } from './page-header';
import { PrivacyStep } from './privacy-step';
import { FrameMessage, FrameMessageProvider } from './frame-message';
import { PageBoundary } from './page-boundary';
import { PageTitleProvider, usePageTitleState } from './page-title';
import { Sidebar } from './sidebar';
import { StepUpHost } from './step-up-dialog';
import { TableExportBars } from './table-export-bars';
import { useShell } from './types';
import { useVisitState, VisitStatus } from './visit-status';

/*
 * Main's page frame (hr_shell_open() + resources/views/layouts/navigation.php), so main's sidebar.css, app.css and
 * hr-modules.css style it with no new CSS:
 *   body.app-page > .app-page-layout > [phone bar, #sidebar, overlay, bottom bar, .app-page-content > main.hr-page]
 */
export function Shell({ children }: { children: ReactNode }) {
    const shell = useShell();
    const { props: shared, url } = usePage<{ idleSeconds?: number | null }>();
    const idleSeconds = shared.idleSeconds;
    const visit = useVisitState();
    const waiting = visit === 'loading' || visit === 'saving';
    const [menuOpen, setMenuOpen] = useState(false);
    const pageTitle = usePageTitleState();
    const closeMenu = useCallback(() => setMenuOpen(false), []);

    useEffect(() => {
        installConfirm();
        installInertiaLinks();
    }, []);
    // Before the first paint: the class makes room for the phone's top bar, so adding it later moves the page down.
    useLayoutEffect(() => {
        document.body.classList.add('app-page');

        return () => document.body.classList.remove('app-page');
    }, []);
    useEffect(() => {
        document.documentElement.classList.toggle(
            'mobile-navigation-open',
            menuOpen,
        );
    }, [menuOpen]);
    // Any visit closes the phone menu.
    useEffect(() => router.on('navigate', () => setMenuOpen(false)), []);

    const active = shell?.sections
        .flatMap((section) => section.links)
        .find((link) => link.active)?.label;
    const title =
        pageTitle.own ??
        shell?.title ??
        pageTitle.fallback ??
        active ??
        'ATIERA';

    return (
        <PageTitleProvider onChange={pageTitle.set}>
            <div
                className="app-page-layout flex h-full"
                style={{ height: '100dvh' }}
            >
                <a className="skip-link" href="#app-page-content">
                    {translate("Skip to main content")}</a>
                {shell && (
                    <>
                        <MobileBar
                            dashboard={shell.dashboard}
                            open={menuOpen}
                            onToggle={() => setMenuOpen((value) => !value)}
                        />
                        <Sidebar
                            shell={shell}
                            open={menuOpen}
                            onClose={closeMenu}
                        />
                        <MobileOverlay open={menuOpen} onClose={closeMenu} />
                        <BottomNav links={shell.mobile} />
                    </>
                )}
                <div
                    className="app-page-content flex flex-1 flex-col overflow-y-auto"
                    id="app-page-content"
                    tabIndex={-1}
                    scroll-region=""
                >
                    <VisitStatus state={visit} />
                    <main
                        className={`hr-page space-y-4 p-6${waiting ? ' is-waiting' : ''}`}
                        aria-busy={waiting}
                    >
                        {shell && (
                            <PageHeader title={title} account={shell.account} />
                        )}
                        {!shell?.configuration && shell?.module && shell.tabs.length > 0 && (
                            <ModuleTabs
                                module={shell.module}
                                tabs={shell.tabs}
                            />
                        )}
                        <FrameMessage />
                        <FrameMessageProvider>
                            <PageBoundary page={url}>
                                {shell?.configuration ? (
                                    <ConfigurationLayout configuration={shell.configuration} tabs={shell.tabs}>
                                        {children}
                                    </ConfigurationLayout>
                                ) : children}
                            </PageBoundary>
                        </FrameMessageProvider>
                    </main>
                    <ConfirmHost />
                    <PrivacyStep />
                    <StepUpHost />
                    <TableExportBars />
                    {idleSeconds ? (
                        <IdleWarning idleSeconds={idleSeconds} />
                    ) : null}
                </div>
            </div>
        </PageTitleProvider>
    );
}
