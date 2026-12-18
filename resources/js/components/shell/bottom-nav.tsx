import { t as translate } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { SidebarIcon } from './sidebar-icon';
import type { ShellLink } from './types';

/** main's phone bottom bar: up to five links of the current section (Shell.php picks them). */
export function BottomNav({ links }: { links: ShellLink[] }) {
    return (
        <nav className="bottom-nav" aria-label={translate("Mobile shortcuts")}>
            {links.map((link) => {
                const props = {
                    className: `bottom-nav-item${link.active ? ' active' : ''}`,
                    'aria-current': link.active ? ('page' as const) : undefined,
                };
                const content = (
                    <>
                        <SidebarIcon name={link.icon} />
                        <span>{link.short}</span>
                    </>
                );

                return link.reload ? (
                    <a key={link.label} href={link.href} {...props}>
                        {content}
                    </a>
                ) : (
                    <Link key={link.label} href={link.href} {...props}>
                        {content}
                    </Link>
                );
            })}
        </nav>
    );
}
