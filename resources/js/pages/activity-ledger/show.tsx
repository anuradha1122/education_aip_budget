import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/estimate-form';
import { Head, Link, usePage } from '@inertiajs/react';

type LedgerEstimate = {
    id: number;
    reference: string | null;
    title: string;
    estimate_total_cents: string | null;
    balance_status: 'held' | 'actual_recorded';
    expenditure_amount: string | null;
    stationery_amount: string | null;
};

type Ledger = {
    assignment: {
        assignment_id: number;
        activity_number: string;
        activity_description: string;
        year: number;
        office_code: string;
        office_name: string;
    };
    balance: {
        allocation_cents: string | null;
        expenditure_cents: string;
        held_cents: string;
        available_cents: string | null;
    };
    estimates: LedgerEstimate[];
};

type Props = {
    ledger: Ledger;
};

function moneyFromCents(value: string | null): string {
    if (value === null) {
        return 'Not entered';
    }

    const cents = BigInt(value);

    if (cents < 0n) {
        return `-Rs. ${formatCents(-cents)}`;
    }

    return `Rs. ${formatCents(cents)}`;
}

function savedAmount(value: string | null): string {
    return value === null ? '—' : `Rs. ${value}`;
}

/**
 * Accept only the local budget-summary route and its numeric filters.
 */
function budgetSummaryReturn(pageUrl: string): string | null {
    const page = new URL(pageUrl, 'http://localhost');
    const target = page.searchParams.get('return_to');

    if (!target || !target.startsWith('/subject-summary?')) {
        return null;
    }

    const parsed = new URL(target, 'http://localhost');

    if (
        parsed.origin !== 'http://localhost' ||
        parsed.pathname !== '/subject-summary'
    ) {
        return null;
    }

    const allowed = [
        'financial_year_id',
        'subject_id',
        'office_id',
    ];

    const clean = new URLSearchParams();

    for (const key of allowed) {
        const values = parsed.searchParams.getAll(key);

        if (
            values.length > 1 ||
            (values.length === 1 && !/^[1-9][0-9]*$/.test(values[0]))
        ) {
            return null;
        }

        if (values.length === 1) {
            clean.set(key, values[0]);
        }
    }

    if (!clean.has('financial_year_id')) {
        return null;
    }

    return `/subject-summary?${clean.toString()}`;
}

export default function ActivityLedgerShow({ ledger }: Props) {
    const { assignment, balance, estimates } = ledger;
    const returnToSummary = budgetSummaryReturn(usePage().url);

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Activity ledger',
                    href: '/activity-ledger',
                },
                {
                    title: 'Ledger details',
                    href: `/activity-ledger/${assignment.assignment_id}`,
                },
            ]}
        >
            <Head title="Activity ledger details" />

            <div className="mx-auto max-w-screen-xl space-y-5 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">
                    Activity ledger
                </h1>

                <div className="flex flex-wrap gap-4">
                    {returnToSummary && (
                        <Link
                            href={returnToSummary}
                            className="underline"
                        >
                            Back to budget summary
                        </Link>
                    )}

                    <Link
                        href="/activity-ledger"
                        className="underline"
                    >
                        Back to activity list
                    </Link>

                    <Link
                        href={`/activity-ledger/${assignment.assignment_id}/history`}
                        className="underline"
                    >
                        View history
                    </Link>

                    <a
                        href={`/activity-ledger/${assignment.assignment_id}/export/excel`}
                        className="underline"
                    >
                        Download Excel
                    </a>
                </div>

                <section className="grid gap-2 rounded border p-4 md:grid-cols-2">
                    <p>
                        <strong>Year:</strong> {assignment.year}
                    </p>

                    <p>
                        <strong>Office:</strong>{' '}
                        {assignment.office_code} — {assignment.office_name}
                    </p>

                    <p>
                        <strong>Activity:</strong>{' '}
                        {assignment.activity_number}
                    </p>

                    <p>
                        <strong>Description:</strong>{' '}
                        {assignment.activity_description}
                    </p>
                </section>

                <section className="space-y-3 rounded border p-4">
                    <h2 className="text-lg font-semibold">
                        Current balance
                    </h2>

                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <p>
                            <strong>Allocation:</strong>
                            <br />
                            {moneyFromCents(balance.allocation_cents)}
                        </p>

                        <p>
                            <strong>Recorded actual expenditure:</strong>
                            <br />
                            {moneyFromCents(balance.expenditure_cents)}
                        </p>

                        <p>
                            <strong>Approved estimates on hold:</strong>
                            <br />
                            {moneyFromCents(balance.held_cents)}
                        </p>

                        <p>
                            <strong>Available balance:</strong>
                            <br />
                            {moneyFromCents(balance.available_cents)}
                        </p>
                    </div>

                    <p className="text-sm text-muted-foreground">
                        Available balance is allocation less recorded actual
                        expenditure and approved estimates on hold.
                    </p>

                    {balance.allocation_cents === null && (
                        <p role="status" className="text-red-700">
                            No allocation has been entered for this activity
                            and office.
                        </p>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        Approved estimates
                    </h2>

                    <p className="text-sm text-muted-foreground">
                        A held estimate has no counted actual record yet.
                        Recorded actual expenditure includes stationery when
                        it is entered separately.
                    </p>

                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr>
                                    <th className="p-2">Reference</th>
                                    <th className="p-2">Title</th>
                                    <th className="p-2">Estimate total</th>
                                    <th className="p-2">Balance status</th>
                                    <th className="p-2">Expenditure</th>
                                    <th className="p-2">Stationery</th>
                                </tr>
                            </thead>

                            <tbody>
                                {estimates.map((estimate) => (
                                    <tr
                                        key={estimate.id}
                                        className="border-t"
                                    >
                                        <td className="p-2">
                                            {estimate.reference ?? '—'}
                                        </td>

                                        <td className="p-2">
                                            {estimate.title}
                                        </td>

                                        <td className="p-2">
                                            {moneyFromCents(
                                                estimate.estimate_total_cents,
                                            )}
                                        </td>

                                        <td className="p-2">
                                            {estimate.balance_status === 'held'
                                                ? 'On hold'
                                                : 'Actual recorded'}
                                        </td>

                                        <td className="p-2">
                                            {savedAmount(
                                                estimate.expenditure_amount,
                                            )}
                                        </td>

                                        <td className="p-2">
                                            {savedAmount(
                                                estimate.stationery_amount,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {estimates.length === 0 && (
                        <p>No approved estimates for this activity.</p>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}