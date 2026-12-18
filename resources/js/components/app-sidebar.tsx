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

    const overviewItems: NavItem[] = [
        {
            title: 'Dashboard',
            url: '/dashboard',
            icon: LayoutGrid,
        },
    ];

    const planningItems: NavItem[] = [];
    const estimateItems: NavItem[] = [];
    const masterDataItems: NavItem[] = [];
    const administrationItems: NavItem[] = [];

    if (permissions?.view_aip_register) {
        planningItems.push({
            title: 'AIP activities',
            url: '/aip-activities',
            icon: LayoutGrid,
        });
    }

    if (permissions?.view_programme_actuals) {
        planningItems.push(
            {
                title: 'Budget summary',
                url: '/subject-summary',
                icon: Landmark,
            },
            {
                title: 'Activity ledger',
                url: '/activity-ledger',
                icon: LayoutGrid,
            },
        );
    }

    if (permissions?.access_estimate_drafts) {
        estimateItems.push({
            title: 'Estimates',
            url: '/estimates',
            icon: LayoutGrid,
        });
    }

    if (permissions?.manage_estimate_approvals) {
        estimateItems.push({
            title: 'Estimate approvals',
            url: '/estimate-approvals',
            icon: LayoutGrid,
        });
    }

    if (permissions?.manage_estimate_templates) {
        estimateItems.push({
            title: 'Estimate templates',
            url: '/estimate-templates',
            icon: LayoutGrid,
        });
    }

    if (permissions?.correct_estimate_references) {
        estimateItems.push({
            title: 'Estimate references',
            url: '/estimate-references',
            icon: LayoutGrid,
        });
    }

    if (permissions?.view_programme_actuals) {
        estimateItems.push({
            title: 'Programme actuals',
            url: '/programme-actuals',
            icon: LayoutGrid,
        });
    }

    if (permissions?.manage_organisational_data) {
        masterDataItems.push(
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
            {
                title: 'Officer–subject assignments',
                url: '/officer-subject-assignments',
                icon: Building2,
            },
        );
    }

    if (permissions?.manage_user_accounts) {
        administrationItems.push({
            title: 'Users',
            url: '/user-management',
            icon: Building2,
        });
    }

    if (permissions?.manage_financial_years) {
        administrationItems.push({
            title: 'Financial years',
            url: '/financial-years',
            icon: Landmark,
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

            <SidebarContent className="gap-4">
                <NavMain title="Overview" items={overviewItems} />

                <NavMain
                    title="Planning and budget"
                    items={planningItems}
                />

                <NavMain
                    title="Estimates and actuals"
                    items={estimateItems}
                />

                <NavMain
                    title="Master data"
                    items={masterDataItems}
                />

                <NavMain
                    title="Administration"
                    items={administrationItems}
                />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}