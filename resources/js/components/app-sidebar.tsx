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
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Building2, Landmark, LayoutGrid } from 'lucide-react';
import AppLogo from './app-logo';

type SidebarSharedData = SharedData & {
    permissions: SharedData['permissions'] & {
        view_programme_actuals: boolean;
    };
};

export function AppSidebar() {
    const { permissions } = usePage<SidebarSharedData>().props;

    const mainNavItems: NavItem[] = [
        {
            title: 'Dashboard',
            url: '/dashboard',
            icon: LayoutGrid,
        },
    ];

    if (permissions?.manage_user_accounts) {
        mainNavItems.push({
            title: 'Users',
            url: '/user-management',
            icon: Building2,
        });
    }

    if (permissions?.manage_organisational_data) {
        mainNavItems.push(
            {
                title: 'Offices',
                url: '/offices',
                icon: Building2,
            },
            {
                title: 'Funds',
                url: '/funds',
                icon: Landmark,
            },
            {
                title: 'Votes',
                url: '/votes',
                icon: Landmark,
            },
            {
                title: 'Subjects',
                url: '/subjects',
                icon: Landmark,
            },
            {
                title: 'Designations',
                url: '/designations',
                icon: Building2,
            },
            {
                title: 'Officers',
                url: '/officers',
                icon: Building2,
            },
            {
                title: 'Programme types',
                url: '/programme-types',
                icon: Building2,
            },
        );
    }

    if (permissions?.manage_financial_years) {
        mainNavItems.push({
            title: 'Financial years',
            url: '/financial-years',
            icon: Landmark,
        });
    }

    if (permissions?.manage_estimate_approvals) {
        mainNavItems.push({
            title: 'Estimate approvals',
            url: '/estimate-approvals',
            icon: LayoutGrid,
        });
    }

    if (permissions?.manage_estimate_templates) {
        mainNavItems.push({
            title: 'Estimate templates',
            url: '/estimate-templates',
            icon: LayoutGrid,
        });
    }

    if (permissions?.correct_estimate_references) {
        mainNavItems.push({
            title: 'Estimate references',
            url: '/estimate-references',
            icon: LayoutGrid,
        });
    }

    if (permissions?.view_aip_register) {
        mainNavItems.push({
            title: 'AIP activities',
            url: '/aip-activities',
            icon: LayoutGrid,
        });
    }

    if (permissions?.access_estimate_drafts) {
        mainNavItems.push({
            title: 'Estimates',
            url: '/estimates',
            icon: LayoutGrid,
        });
    }

    if (permissions?.view_programme_actuals) {
        mainNavItems.push(
            {
                title: 'Programme actuals',
                url: '/programme-actuals',
                icon: LayoutGrid,
            },
            {
                title: 'Activity ledger',
                url: '/activity-ledger',
                icon: LayoutGrid,
            },
            {
                title: 'Budget summary',
                url: '/subject-summary',
                icon: LayoutGrid,
            },
        );
    }

    if (permissions?.manage_organisational_data) {
        mainNavItems.push({
            title: 'Officer–subject assignments',
            url: '/officer-subject-assignments',
            icon: Building2,
        });
    }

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