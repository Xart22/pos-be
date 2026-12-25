import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { Link } from '@inertiajs/react';
import { BookOpenText, CircleDollarSign, ClipboardCheck, Database, FileText, History, LayoutGrid, Lock, MessageCircle, Trash2, User, Utensils, Wallet } from 'lucide-react';
import AppLogo from './app-logo';

const mainNavItems = [
    {
        title: 'Dashboard',
        url: '/dashboard',
        icon: LayoutGrid,
        isAdmin: false,
    },
    {
        title: 'Transactions',
        url: '/transactions/',
        icon: CircleDollarSign,
        isAdmin: false,
    },
    {
        title: 'Users',
        url: '/users',
        icon: User,
        isAdmin: true,
    },
    {
        title: 'Kasbon',
        url: '/cashbon',
        icon: Wallet,
        isAdmin: true,
    },
    {
        title: 'Master Data',
        isAdmin: false,
        icon: Utensils,
        items: [
            {
                title: 'Menu',
                url: '/master-data/menu',
                isAdmin: false,
            },
            {
                title: 'Categories',
                url: '/master-data/categories',
                isAdmin: false,
            },
            {
                title: 'Variants',
                url: '/master-data/variants',
                isAdmin: false,
            },
            {
                title: 'Bahan Baku',
                url: '/master-data/bahan-baku',
                isAdmin: true,
            },
            {
                title: 'Recipes',
                url: '/master-data/recipes',
                isAdmin: false,
            },
        ],
    },
    {
        title: 'CashFlow',
        icon: CircleDollarSign,
        isAdmin: true,
        items: [
            {
                title: 'Cash Out',
                url: '/cash-flow/cash-out',
                isAdmin: true,
            },
            {
                title: 'Operational',
                url: '/cash-flow/operational',
                isAdmin: true,
            },
            {
                title: 'Rekening & Bank',
                url: '/cash-flow/bank-accounts',
                isAdmin: true,
            },
            {
                title: 'Settlement',
                url: '/cash-flow/settlements',
                isAdmin: true,
            },
            {
                title: 'Import Mutasi',
                url: '/cash-flow/bank-imports',
                isAdmin: true,
            },
        ],
    },
    {
        title: 'Stock Opname',
        url: '/stock-opname',
        icon: Database,
        isAdmin: true,
    },
    {
        title: 'Stock Adjustment',
        url: '/stock-adjustments',
        icon: ClipboardCheck,
        isAdmin: true,
    },
    {
        title: 'Stock Movement',
        url: '/stock-movements',
        icon: History,
        isAdmin: true,
    },
    {
        title: 'Waste',
        url: '/waste',
        icon: Trash2,
        isAdmin: true,
    },
    {
        title: 'Tutup Periode',
        url: '/period-closings',
        icon: Lock,
        isAdmin: true,
    },
    {
        title: 'WhatsApp',
        url: '/settings/whatsapp',
        icon: MessageCircle,
        isAdmin: true,
    },
    {
        title: 'Activity Log',
        url: '/activity-logs',
        icon: FileText,
        isAdmin: true,
    },
    {
        title: 'Report',
        url: '/report',
        icon: BookOpenText,
        isAdmin: true,
    },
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
