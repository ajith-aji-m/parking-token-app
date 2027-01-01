import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/react';
import { Car, ChartColumn, History, IndianRupee, LayoutGrid, MapPin, Receipt, ScrollText, Users, Wallet } from 'lucide-react';
import AppLogo from './app-logo';

const mainNavItems: NavItem[] = [
    { title: 'Today', url: '/dashboard', icon: LayoutGrid },
    { title: 'Vehicles inside', url: '/visits/inside', icon: Car },
    { title: 'History', url: '/visits/history', icon: History },
    { title: 'Payments', url: '/payments', icon: Receipt },
    { title: 'Shifts', url: '/shifts', icon: Wallet },
    { title: 'Reports', url: '/reports', icon: ChartColumn },
    { title: 'Branches', url: '/branches', icon: MapPin },
    { title: 'Attendants', url: '/attendants', icon: Users },
    { title: 'Rates', url: '/rates', icon: IndianRupee },
    { title: 'Audit log', url: '/audit', icon: ScrollText },
];

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
