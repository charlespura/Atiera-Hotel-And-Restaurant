import { t as translate } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { SidebarIcon } from './sidebar-icon';

/** main's phone top bar: the menu button and the workspace name (shown below 768px by sidebar.css). */
export function MobileBar({
    dashboard,
    open,
    onToggle,
}: {
    dashboard: string;
    open: boolean;
    onToggle: () => void;
}) {
    return (
        <div className="mobile-page-bar">
            <button
                type="button"
                id="mobile-menu-button"
                className="mobile-menu-button"
                aria-label={translate("Open navigation")}
                aria-controls="sidebar"
                aria-expanded={open}
                onClick={onToggle}
            >
                <SidebarIcon name="menu" />
            </button>
            <Link className="mobile-workspace-brand" href={dashboard}>
                <strong>ATIERA</strong>
                <span>Hotel &amp; Restaurant</span>
            </Link>
        </div>
    );
}

/** The dimmed background behind the open phone menu; a tap closes it. */
export function MobileOverlay({
    open,
    onClose,
}: {
    open: boolean;
    onClose: () => void;
}) {
    return (
        <button
            type="button"
            id="mobile-menu-overlay"
            className="mobile-menu-overlay"
            aria-label={translate("Close navigation")}
            tabIndex={-1}
            hidden={!open}
            onClick={onClose}
        />
    );
}
