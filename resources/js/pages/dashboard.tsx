import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarDays,
    CircleAlert,
    ClipboardList,
    Landmark,
    Wallet,
} from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

type FinancialYear = {
    id: number;
    year: number | string;
    is_closed: boolean | number;
};

type Totals = {
    activity_count: number;
    missing_allocation_count: number;
    allocation_cents: string | null;
    expenditure_cents: string;
    held_cents: string;
    available_cents: string | null;
};

type Summary = {
    financial_year: {
        id: number;
        year: number | string;
    };
    totals: Totals;
};

type Props = {
    reporting: {
        role: string;
    } | null;
    financialYears: FinancialYear[];
    selectedYearId: number | null;
    summary: Summary | null;
};

function formatCents(value: string | null): string {
    if (value === null) {
        return 'Not entered';
    }

    const negative = value.startsWith('-');
    const digits = (negative ? value.slice(1) : value).padStart(3, '0');

    const whole = digits
        .slice(0, -2)
        .replace(/\B(?=(\d{3})+(?!\d))/g, ',');

    const fraction = digits.slice(-2);

    return `${negative ? '-' : ''}${whole}.${fraction}`;
}

function scopeDescription(role: string): string {
    switch (role) {
        case 'system_admin':
            return 'Showing activities across all offices.';

        case 'provincial_admin':
            return 'Showing activities across all offices in your reporting scope.';

        case 'zonal_admin':
            return 'Showing activities in your office.';

        case 'subject_director':
            return 'Showing activities assigned to you in your office.';

        default:
            return '';
    }
}

type StatCardProps = {
    label: string;
    value: string;
    description: string;
    icon: typeof Wallet;
};

function StatCard({
    label,
    value,
    description,
    icon: Icon,
}: StatCardProps) {
    return (
        <div className="rounded-xl border bg-card p-5 text-card-foreground shadow-sm">
            <div className="flex items-start justify-between gap-4">
                <div>
                    <p className="text-sm font-medium text-muted-foreground">
                        {label}
                    </p>

                    <p className="mt-2 text-2xl font-semibold tracking-tight">
                        {value}
                    </p>
                </div>

                <div className="rounded-lg bg-accent p-2 text-accent-foreground">
                    <Icon className="size-5" aria-hidden="true" />
                </div>
            </div>

            <p className="mt-3 text-xs text-muted-foreground">
                {description}
            </p>
        </div>
    );
}

export default function Dashboard({
    reporting,
    financialYears,
    selectedYearId,
    summary,
}: Props) {
    function changeYear(yearId: string) {
        if (yearId === '') {
            return;
        }

        router.get(
            '/dashboard',
            { financial_year_id: yearId },
            {
                preserveState: false,
                preserveScroll: true,
            },
        );
    }

    const summaryUrl = selectedYearId === null
        ? '/subject-summary'
        : `/subject-summary?financial_year_id=${encodeURIComponent(
              String(selectedYearId),
          )}`;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="rounded-xl border bg-card p-5 shadow-sm md:p-6">
                    <div className="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
                        <div>
                            <p className="text-sm font-medium text-primary">
                                Sabaragamuwa Province
                            </p>

                            <h1 className="mt-1 text-2xl font-semibold tracking-tight">
                                Programme budget dashboard
                            </h1>

                            <p className="mt-2 text-sm text-muted-foreground">
                                {reporting
                                    ? scopeDescription(reporting.role)
                                    : 'Welcome. Use the sidebar to access the functions available to your account.'}
                            </p>
                        </div>

                        {reporting && financialYears.length > 0 && (
                            <label className="grid gap-1 text-sm font-medium">
                                <span className="flex items-center gap-2">
                                    <CalendarDays
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Financial year
                                </span>

                                <select
                                    value={
                                        selectedYearId === null
                                            ? ''
                                            : String(selectedYearId)
                                    }
                                    onChange={(event) =>
                                        changeYear(event.target.value)
                                    }
                                    className="min-w-44 rounded-md border bg-background px-3 py-2 text-foreground"
                                >
                                    {financialYears.map((year) => (
                                        <option
                                            key={year.id}
                                            value={year.id}
                                        >
                                            {year.year}
                                            {Number(year.is_closed) === 1
                                                ? ' (closed)'
                                                : ''}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                    </div>
                </div>

                {reporting && !summary && (
                    <div className="rounded-xl border bg-card p-5 text-sm text-muted-foreground">
                        No financial year is available yet.
                    </div>
                )}

                {summary && (
                    <>
                        <div className="flex flex-col gap-1">
                            <h2 className="text-lg font-semibold">
                                Financial year {summary.financial_year.year}
                            </h2>

                            <p className="text-sm text-muted-foreground">
                                Current budget position for your reporting
                                scope.
                            </p>
                        </div>

                        {summary.totals.missing_allocation_count > 0 && (
                            <div
                                role="status"
                                className="flex gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                            >
                                <CircleAlert
                                    className="mt-0.5 size-5 shrink-0"
                                    aria-hidden="true"
                                />

                                <p>
                                    Allocation has not been entered for{' '}
                                    {summary.totals.missing_allocation_count}{' '}
                                    {summary.totals.missing_allocation_count === 1
                                        ? 'activity-office assignment'
                                        : 'activity-office assignments'}
                                    . The complete allocation and available
                                    balance are unknown.
                                </p>
                            </div>
                        )}

                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                            <StatCard
                                label="Activity-office assignments"
                                value={String(summary.totals.activity_count)}
                                description="Activities linked to offices in this scope."
                                icon={ClipboardList}
                            />

                            <StatCard
                                label="Allocation (Rs.)"
                                value={formatCents(
                                    summary.totals.allocation_cents,
                                )}
                                description="Total entered allocation for the selected scope."
                                icon={Landmark}
                            />

                            <StatCard
                                label="Actual expenditure (Rs.)"
                                value={formatCents(
                                    summary.totals.expenditure_cents,
                                )}
                                description="Includes recorded stationery expenditure."
                                icon={Wallet}
                            />

                            <StatCard
                                label="Approved estimates on hold (Rs.)"
                                value={formatCents(
                                    summary.totals.held_cents,
                                )}
                                description="Approved estimates awaiting recorded actuals."
                                icon={ClipboardList}
                            />

                            <StatCard
                                label="Available balance (Rs.)"
                                value={formatCents(
                                    summary.totals.available_cents,
                                )}
                                description="Allocation less actual expenditure and approved holds."
                                icon={Wallet}
                            />
                        </div>

                        <div className="rounded-xl border bg-card p-5 shadow-sm">
                            <h2 className="text-lg font-semibold">
                                Explore the budget
                            </h2>

                            <p className="mt-1 text-sm text-muted-foreground">
                                Open the budget summary to filter by subject
                                and view the activity ledger.
                            </p>

                            <Link
                                href={summaryUrl}
                                className="mt-4 inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:opacity-90"
                            >
                                Open budget summary
                                <ArrowRight
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}