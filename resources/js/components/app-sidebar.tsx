import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    Armchair,
    BarChart3,
    BookOpen,
    ClipboardList,
    CreditCard,
    History,
    LayoutGrid,
    Settings,
    ShoppingBag,
    UtensilsCrossed,
    Wallet,
} from 'lucide-react';
import AppLogo from './app-logo';

export function AppSidebar() {
    const { props } = usePage<SharedData>();
    const user = props.auth.user;

    const mainNavItems: NavItem[] = [
        {
            title: 'Beranda',
            url: route('dashboard'),
            icon: LayoutGrid,
        },
        {
            title: 'Meja',
            url: route('tables.index'),
            icon: Armchair,
        },
        {
            title: 'Pesanan',
            url: route('orders.index'),
            icon: ClipboardList,
        },
        {
            title: 'Takeaway',
            url: route('takeaway.index'),
            icon: ShoppingBag,
        },
        {
            title: 'Riwayat',
            url: route('orders.index', { view: 'history' }),
            icon: History,
        },
        {
            title: 'Shift',
            url: route('shifts.index'),
            icon: Wallet,
        },
        {
            title: 'Katalog',
            url: route('catalog.index'),
            icon: BookOpen,
        },
        ...(user?.permissions['manage-catalog']
            ? [
                  {
                      title: 'Menu & Kategori',
                      url: route('products.index'),
                      icon: UtensilsCrossed,
                  },
              ]
            : []),
        ...(user?.permissions['view-reports']
            ? [
                  {
                      title: 'Laporan',
                      url: route('reports.index'),
                      icon: BarChart3,
                  },
              ]
            : []),
        {
            title: 'Langganan',
            url: route('subscription.index'),
            icon: CreditCard,
        },
        {
            title: 'Pengaturan',
            url: route('profile.edit'),
            icon: Settings,
        },
        ...(user && props.is_platform_admin
            ? [
                  {
                      title: 'Platform',
                      url: route('platform.dashboard'),
                      icon: BarChart3,
                  },
              ]
            : []),
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={route('dashboard')} prefetch>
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
