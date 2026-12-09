import { Link, usePage } from '@inertiajs/react';
import { CalendarDays, ClipboardList, Scale } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { auth } = usePage().props;
    const permissions = auth?.permissions ?? [];
    const canOpenRequests = [
        'purchase.request',
        'purchase.approve',
        'budget.check',
        'purchase.order',
    ].some((permission) => permissions.includes(permission));
    const items: NavItem[] = canOpenRequests
        ? [{ title: 'Purchase requests', href: '/log1/logistics/requests', icon: ClipboardList }]
        : [];
    if (permissions.includes('facility.reserve') || permissions.includes('facility.manage')) {
        items.push({ title: 'Facilities', href: '/adm/administrative/facilities', icon: CalendarDays });
    }
    if (permissions.includes('legal.view') || permissions.includes('legal.manage')) {
        items.push({ title: 'Legal', href: '/adm/administrative/legal', icon: Scale });
    }
    const home = items[0]?.href ?? '/dashboard';

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={home} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>
            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>
            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
