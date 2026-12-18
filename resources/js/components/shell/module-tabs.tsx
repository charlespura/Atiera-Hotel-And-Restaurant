import { t as translate } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { ChevronDown, Settings } from 'lucide-react';
import { useCallback, useRef, useState } from 'react';
import { useDismiss } from './page-title';
import { TabIcon } from './tab-icon';
import type { ShellTab } from './types';

/** main's hr_module_tabs(): the module's tabs in a `module-nav` row; Configure tabs in a drop-down. */
export function ModuleTabs({
    module,
    tabs,
}: {
    module: string;
    tabs: ShellTab[];
}) {
    const [open, setOpen] = useState(false);
    const close = useCallback(() => setOpen(false), []);
    const menu = useRef<HTMLDivElement>(null);
    useDismiss(menu, open, close);

    const links = tabs.filter((tab) => !tab.configure);
    const configure = tabs.filter((tab) => tab.configure);
    if (tabs.length === 0) {
        return null;
    }
    const menuId = `configure-${module.toLowerCase().replace(/[^a-z0-9]+/g, '-')}`;

    return (
        <nav
            className="module-nav relative flex flex-wrap"
            aria-label={translate(':module navigation', { module })}
        >
            {links.map((tab) => (
                <TabLink key={tab.href + tab.label} tab={tab} />
            ))}
            {configure.length > 0 && (
                <div className="module-nav-dropdown relative" ref={menu}>
                    <button
                        type="button"
                        aria-controls={menuId}
                        aria-expanded={open}
                        className={
                            configure.some((tab) => tab.active)
                                ? 'is-active'
                                : undefined
                        }
                        onClick={() => setOpen((value) => !value)}
                    >
                        <Settings aria-hidden="true" />
                        <span>{translate("Configure")}</span>
                        <ChevronDown
                            aria-hidden="true"
                            className={open ? 'rotate-180' : undefined}
                        />
                    </button>
                    <div
                        id={menuId}
                        className="module-nav-menu absolute z-50"
                        hidden={!open}
                    >
                        {configure.map((tab) => (
                            <TabLink
                                key={tab.href + tab.label}
                                tab={tab}
                                onClick={close}
                            />
                        ))}
                    </div>
                </div>
            )}
        </nav>
    );
}

function TabLink({ tab, onClick }: { tab: ShellTab; onClick?: () => void }) {
    const content = (
        <>
            <TabIcon name={tab.icon} />
            <span>{tab.label}</span>
        </>
    );
    const props = {
        className: tab.active ? 'nav-link is-active' : 'nav-link',
        'aria-current': tab.active ? ('page' as const) : undefined,
        onClick,
    };
    if (tab.external) {
        return (
            <a href={tab.href} target="_blank" rel="noopener" {...props}>
                {content}
            </a>
        );
    }

    return (
        <Link href={tab.href} {...props}>
            {content}
        </Link>
    );
}
