import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    BarChart3,
    BookText,
    LayoutGrid,
    Package,
    ReceiptText,
    ShoppingCart,
    Smartphone,
    Store,
    Undo2,
    Users,
    Wallet,
} from 'lucide-react';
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

type Role = 'owner' | 'manager' | 'cashier';

const allItems: (NavItem & { roles: Role[] })[] = [
    { title: 'Dashboard', href: '/dashboard', icon: LayoutGrid, roles: ['owner', 'manager'] },
    { title: 'Sell', href: '/pos', icon: ShoppingCart, roles: ['owner', 'manager', 'cashier'] },
    { title: 'Sales', href: '/sales', icon: ReceiptText, roles: ['owner', 'manager', 'cashier'] },
    { title: 'Returns', href: '/returns', icon: Undo2, roles: ['owner', 'manager', 'cashier'] },
    { title: 'Products', href: '/products', icon: Package, roles: ['owner', 'manager', 'cashier'] },
    { title: 'Transfers', href: '/transfers', icon: ArrowLeftRight, roles: ['owner', 'manager'] },
    { title: 'Shifts', href: '/shifts', icon: Wallet, roles: ['owner', 'manager'] },
    { title: 'GCash check', href: '/gcash', icon: Smartphone, roles: ['owner', 'manager'] },
    { title: 'Stock diary', href: '/diary', icon: BookText, roles: ['owner', 'manager'] },
    { title: 'Reports', href: '/reports', icon: BarChart3, roles: ['owner', 'manager'] },
    { title: 'Users', href: '/users', icon: Users, roles: ['owner'] },
    { title: 'Branches', href: '/branches', icon: Store, roles: ['owner'] },
];

export function AppSidebar() {
    const { auth, alerts } = usePage().props;
    const role = auth.user.role;
    const badges: Record<string, number> = { Returns: alerts.returnsWaiting, Transfers: alerts.transfersIncoming, Shifts: alerts.cashOutsWaiting, 'GCash check': alerts.gcashUnchecked };
    const items = allItems
        .filter((i) => i.roles.includes(role))
        .map((i) => ({ ...i, badge: badges[i.title] || undefined }));
    const home = role === 'cashier' ? '/pos' : '/dashboard';

    return (
        <Sidebar collapsible="icon" variant="sidebar">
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
