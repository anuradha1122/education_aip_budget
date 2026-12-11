import AppLayout from '@/layouts/app-layout';
import { formatSriLankaTime } from '@/lib/sri-lanka-time';
import { Head, Link } from '@inertiajs/react';

type Assignment = {
    id: number;
    activity_number: string;
    description: string;
    year: number;
    office_code: string;
    office_name: string;
};

type AllocationEvent = {
    id: number;
    old_amount: string | null;
    new_amount: string | null;
    reason: string | null;
    revision: number;
    created_at: string;
    actor_name: string | null;
};

type Snapshot = Record<string, unknown>;

type ActualEvent = {
    id: number;
    action: string;
    estimate_id: number;
    estimate_reference: string | null;
    estimate_title: string;
    old_values: Snapshot | null;
    new_values: Snapshot;
    created_at: string;
    actor_name: string | null;
};

type Props = {
    assignment: Assignment;
    history: {
        allocation_history: AllocationEvent[];
        actual_history: ActualEvent[];
    };
};

const actualFields: {
    key: string;
    label: string;
}[] = [
    {
        key: 'expenditure_amount',
        label: 'Expenditure (Rs.)',
    },
    {
        key: 'stationery_amount',
        label: 'Stationery (Rs.)',
    },
    {
        key: 'teachers',
        label: 'Teachers',
    },
    {
        key: 'students',
        label: 'Students',
    },
    {
        key: 'isas',
        label: 'ISAs',
    },
    {
        key: 'principals',
        label: 'Principals',
    },
    {
        key: 'officers',
        label: 'Officers',
    },
    {
        key: 'non_academic',
        label: 'Non-academic staff',
    },
    {
        key: 'community',
        label: 'Community',
    },
];

function amount(value: string | null): string {
    return value === null ? 'Not entered' : `Rs. ${value}`;
}

function SnapshotDetails({
    title,
    values,
}: {
    title: string;
    values: Snapshot | null;
}) {
    if (values === null) {
        return (
            <div>
                <h4 className="font-medium">{title}</h4>
                <p className="text-sm text-muted-foreground">
                    No previous values.
                </p>
            </div>
        );
    }

    return (
        <div>
            <h4 className="font-medium">{title}</h4>

            <dl className="mt-1 grid gap-1 text-sm sm:grid-cols-2">
                {actualFields.map((field) => {
                    const exists = Object.prototype.hasOwnProperty.call(
                        values,
                        field.key,
                    );

                    const value = values[field.key];

                    return (
                        <div key={field.key}>
                            <dt className="inline font-medium">
                                {field.label}:{' '}
                            </dt>

                            <dd className="inline">
                                {!exists
                                    ? 'Not recorded in this event'
                                    : value === null || value === ''
                                      ? 'Not entered'
                                      : String(value)}
                            </dd>
                        </div>
                    );
                })}
            </dl>
        </div>
    );
}

export default function ActivityLedgerHistory({
    assignment,
    history,
}: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Activity ledger',
                    href: '/activity-ledger',
                },
                {
                    title: 'Ledger details',
                    href: `/activity-ledger/${assignment.id}`,
                },
                {
                    title: 'History',
                    href: `/activity-ledger/${assignment.id}/history`,
                },
            ]}
        >
            <Head title="Activity ledger history" />

            <div className="mx-auto max-w-screen-xl space-y-6 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">
                    Activity ledger history
                </h1>

                <Link
                    href={`/activity-ledger/${assignment.id}`}
                    className="underline"
                >
                    Back to current ledger
                </Link>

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
                        {assignment.description}
                    </p>
                </section>

                <p className="text-sm text-muted-foreground">
                    These are historical changes. Return to the current
                    ledger to see the latest balance and actual amounts.
                </p>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        Allocation history
                    </h2>

                    {history.allocation_history.length === 0 ? (
                        <p>No allocation history is recorded.</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr>
                                        <th className="p-2">Revision</th>
                                        <th className="p-2">Date and time</th>
                                        <th className="p-2">Changed by</th>
                                        <th className="p-2">Previous amount</th>
                                        <th className="p-2">New amount</th>
                                        <th className="p-2">Reason</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    {history.allocation_history.map(
                                        (event) => (
                                            <tr
                                                key={event.id}
                                                className="border-t"
                                            >
                                                <td className="p-2">
                                                    {event.revision}
                                                </td>

                                                <td className="p-2">
                                                    {formatSriLankaTime(
                                                        event.created_at,
                                                    )}
                                                </td>

                                                <td className="p-2">
                                                    {event.actor_name
                                                        ?? 'Unavailable'}
                                                </td>

                                                <td className="p-2">
                                                    {amount(event.old_amount)}
                                                </td>

                                                <td className="p-2">
                                                    {amount(event.new_amount)}
                                                </td>

                                                <td className="p-2">
                                                    {event.reason ?? '—'}
                                                </td>
                                            </tr>
                                        ),
                                    )}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        Actual-data history
                    </h2>

                    {history.actual_history.length === 0 ? (
                        <p>No actual-data history is recorded.</p>
                    ) : (
                        <div className="space-y-4">
                            {history.actual_history.map((event) => (
                                <article
                                    key={event.id}
                                    className="space-y-3 rounded border p-4"
                                >
                                    <div className="grid gap-2 text-sm md:grid-cols-2">
                                        <p>
                                            <strong>Estimate:</strong>{' '}
                                            {event.estimate_reference ?? '—'}
                                            {' — '}
                                            {event.estimate_title}
                                        </p>

                                        <p>
                                            <strong>Action:</strong>{' '}
                                            {event.action}
                                        </p>

                                        <p>
                                            <strong>Date and time:</strong>{' '}
                                            {formatSriLankaTime(
                                                event.created_at,
                                            )}
                                        </p>

                                        <p>
                                            <strong>Changed by:</strong>{' '}
                                            {event.actor_name ?? 'Unavailable'}
                                        </p>
                                    </div>

                                    <div className="grid gap-4 md:grid-cols-2">
                                        <SnapshotDetails
                                            title="Previous values"
                                            values={event.old_values}
                                        />

                                        <SnapshotDetails
                                            title="New values"
                                            values={event.new_values}
                                        />
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}