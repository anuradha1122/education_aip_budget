import AppLayout from '@/layouts/app-layout';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type Subject = {
    id: number;
    code: string;
    name: string;
    is_active: boolean | number;
};

type FinancialYear = {
    id: number;
    year: number | string;
    is_closed: boolean | number;
};

type OfficeOption = {
    id: number;
    code: string;
    name: string;
    is_active: boolean | number;
};

type Balance = {
    allocation_cents: string | null;
    expenditure_cents: string;
    held_cents: string;
    available_cents: string | null;
};

type Totals = Balance & {
    activity_count: number;
    missing_allocation_count: number;
};

type Activity = {
    assignment_id: number;
    activity_number: string;
    activity_description: string;
    subject_code: string | null;
    subject_name: string | null;
    balance: Balance;
};

type OfficeReport = {
    office_id: number;
    office_code: string;
    office_name: string;
    totals: Totals;
    activities: Activity[];
};

type Report = {
    subject: {
        id: number;
        code: string;
        name: string;
    } | null;
    financial_year: {
        id: number;
        year: number | string;
    };
    offices: OfficeReport[];
    totals: Totals;
};

type Filters = {
    financial_year_id: number | null;
    subject_id: number | null;
    office_id: number | null;
};

type Props = {
    subjects: Subject[];
    financialYears: FinancialYear[];
    offices: OfficeOption[];
    filters: Filters;
    scopeRole: string;
    canChooseOffice: boolean;
    report: Report | null;
};

function filterValue(value: number | null): string {
    return value === null ? '' : String(value);
}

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
        case 'provincial_admin':
            return 'Reporting access: all offices.';
        case 'zonal_admin':
            return 'Reporting access: your office.';
        case 'subject_director':
            return 'Reporting access: your assigned activities.';
        default:
            return '';
    }
}

function TotalsTable({ totals }: { totals: Totals }) {
    return (
        <>
            <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <tbody>
                        <tr className="border-b">
                            <th className="p-2">Activities</th>
                            <td className="p-2">{totals.activity_count}</td>
                        </tr>

                        <tr className="border-b">
                            <th className="p-2">Allocation (Rs.)</th>
                            <td className="p-2">
                                {formatCents(totals.allocation_cents)}
                            </td>
                        </tr>

                        <tr className="border-b">
                            <th className="p-2">
                                Actual expenditure, including stationery (Rs.)
                            </th>
                            <td className="p-2">
                                {formatCents(totals.expenditure_cents)}
                            </td>
                        </tr>

                        <tr className="border-b">
                            <th className="p-2">
                                Approved estimates on hold (Rs.)
                            </th>
                            <td className="p-2">
                                {formatCents(totals.held_cents)}
                            </td>
                        </tr>

                        <tr className="border-b">
                            <th className="p-2">Available balance (Rs.)</th>
                            <td className="p-2">
                                {formatCents(totals.available_cents)}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {totals.missing_allocation_count > 0 && (
                <p role="status" className="mt-2 text-sm text-amber-600">
                    Allocation has not been entered for{' '}
                    {totals.missing_allocation_count}{' '}
                    {totals.missing_allocation_count === 1
                        ? 'activity'
                        : 'activities'}
                    . The complete allocation and available balance are
                    therefore unknown.
                </p>
            )}
        </>
    );
}

export default function SubjectSummary(props: Props) {
    /*
     * Recreate the form when the server-applied filters change. This keeps
     * the selections aligned with the report after navigation or submission.
     */
    const formKey = [
        props.filters.financial_year_id ?? '',
        props.filters.subject_id ?? '',
        props.filters.office_id ?? '',
        props.scopeRole,
    ].join(':');

    return <SummaryPage key={formKey} {...props} />;
}

function SummaryPage({
    subjects,
    financialYears,
    offices,
    filters,
    scopeRole,
    canChooseOffice,
    report,
}: Props) {
    const { data, setData, get, processing, errors } = useForm({
        financial_year_id: filterValue(filters.financial_year_id),
        subject_id: filterValue(filters.subject_id),
        office_id: filterValue(filters.office_id),
    });

    const filtersMatchReport =
        data.financial_year_id === filterValue(filters.financial_year_id) &&
        data.subject_id === filterValue(filters.subject_id) &&
        (
            !canChooseOffice ||
            data.office_id === filterValue(filters.office_id)
        );

    const visibleReport = filtersMatchReport ? report : null;

    const returnFilters = new URLSearchParams();
    if (filters.financial_year_id !== null) {
        returnFilters.set('financial_year_id', String(filters.financial_year_id));
    }
    if (filters.subject_id !== null) {
        returnFilters.set('subject_id', String(filters.subject_id));
    }
    if (canChooseOffice && filters.office_id !== null) {
        returnFilters.set('office_id', String(filters.office_id));
    }
    const summaryReturn = `/subject-summary?${returnFilters.toString()}`;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        get('/subject-summary', {
            preserveState: false,
            preserveScroll: true,
        });
    }

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Activity ledger', href: '/activity-ledger' },
                { title: 'Budget summary', href: '/subject-summary' },
            ]}
        >
            <Head title="Budget summary" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold">
                        Budget summary
                    </h1>

                    <p className="mt-2 text-sm text-muted-foreground">
                        {scopeDescription(scopeRole)}
                    </p>

                    <p className="mt-1 text-sm text-muted-foreground">
                        Select a financial year. Leave the optional filters
                        blank to include all subjects and offices within your
                        reporting scope.
                    </p>
                </div>

                <form
                    onSubmit={submit}
                    className="grid max-w-4xl gap-4 rounded-lg border p-4 md:grid-cols-2"
                >
                    <div>
                        <label
                            htmlFor="financial_year_id"
                            className="mb-1 block text-sm font-medium"
                        >
                            Financial year
                        </label>

                        <select
                            id="financial_year_id"
                            value={data.financial_year_id}
                            onChange={(event) =>
                                setData(
                                    'financial_year_id',
                                    event.target.value,
                                )
                            }
                            required
                            className="w-full rounded border bg-background p-2"
                        >
                            <option value="">Select a financial year</option>

                            {financialYears.map((year) => (
                                <option key={year.id} value={year.id}>
                                    {year.year}
                                    {Number(year.is_closed) === 1
                                        ? ' (closed)'
                                        : ''}
                                </option>
                            ))}
                        </select>

                        {errors.financial_year_id && (
                            <p className="mt-1 text-sm text-red-600">
                                {errors.financial_year_id}
                            </p>
                        )}
                    </div>

                    <div>
                        <label
                            htmlFor="subject_id"
                            className="mb-1 block text-sm font-medium"
                        >
                            Subject
                        </label>

                        <select
                            id="subject_id"
                            value={data.subject_id}
                            onChange={(event) =>
                                setData('subject_id', event.target.value)
                            }
                            className="w-full rounded border bg-background p-2"
                        >
                            <option value="">All subjects</option>

                            {subjects.map((subject) => (
                                <option key={subject.id} value={subject.id}>
                                    {subject.code} — {subject.name}
                                    {Number(subject.is_active) === 0
                                        ? ' (inactive)'
                                        : ''}
                                </option>
                            ))}
                        </select>

                        {errors.subject_id && (
                            <p className="mt-1 text-sm text-red-600">
                                {errors.subject_id}
                            </p>
                        )}
                    </div>

                    {canChooseOffice && (
                        <div>
                            <label
                                htmlFor="office_id"
                                className="mb-1 block text-sm font-medium"
                            >
                                Office
                            </label>

                            <select
                                id="office_id"
                                value={data.office_id}
                                onChange={(event) =>
                                    setData('office_id', event.target.value)
                                }
                                className="w-full rounded border bg-background p-2"
                            >
                                <option value="">All offices</option>

                                {offices.map((office) => (
                                    <option key={office.id} value={office.id}>
                                        {office.code} — {office.name}
                                        {Number(office.is_active) === 0
                                            ? ' (inactive)'
                                            : ''}
                                    </option>
                                ))}
                            </select>

                            {errors.office_id && (
                                <p className="mt-1 text-sm text-red-600">
                                    {errors.office_id}
                                </p>
                            )}
                        </div>
                    )}

                    <div className="flex items-end gap-4 md:col-span-2">
                        <button
                            type="submit"
                            disabled={processing}
                            className="rounded bg-primary px-4 py-2 text-primary-foreground disabled:opacity-50"
                        >
                            {processing ? 'Loading...' : 'Show summary'}
                        </button>

                        <Link href="/activity-ledger" className="underline">
                            Back to activity ledger
                        </Link>
                    </div>
                </form>

                {visibleReport && (
                    <div className="flex flex-wrap gap-3">
                        <a
                            href={`/subject-summary/export/all-programmes?${returnFilters.toString()}`}
                            className="inline-block rounded border px-4 py-2 text-sm font-medium hover:bg-muted"
                        >
                            Download All Programmes (Excel)
                        </a>


                    </div>
                )}

                {report && !filtersMatchReport && (
                    <p role="status" className="text-sm">
                        Filters have changed. Select a year and click
                        <strong> Show summary</strong> to load the matching
                        report.
                    </p>
                )}

                {visibleReport && (
                    <>
                        <section className="rounded-lg border p-4">
                            <h2 className="text-lg font-semibold">
                                {visibleReport.subject
                                    ? `${visibleReport.subject.code} — ${visibleReport.subject.name}`
                                    : 'All subjects'}
                            </h2>

                            <p className="mt-1 text-sm text-muted-foreground">
                                Financial year:{' '}
                                {visibleReport.financial_year.year}
                            </p>

                            <div className="mt-4">
                                <TotalsTable totals={visibleReport.totals} />
                            </div>
                        </section>

                        {visibleReport.offices.length === 0 ? (
                            <p>
                                No matching activity assignments were found
                                within your reporting scope.
                            </p>
                        ) : (
                            visibleReport.offices.map((office) => (
                                <section
                                    key={office.office_id}
                                    className="rounded-lg border p-4"
                                >
                                    <h2 className="text-lg font-semibold">
                                        {office.office_code} —{' '}
                                        {office.office_name}
                                    </h2>

                                    {visibleReport.offices.length > 1 && (
                                        <div className="mt-4">
                                            <TotalsTable
                                                totals={office.totals}
                                            />
                                        </div>
                                    )}

                                    <div className="mt-4 overflow-x-auto">
                                        <table className="w-full text-left text-sm">
                                            <thead>
                                                <tr className="border-b">
                                                    <th className="p-2">
                                                        Activity
                                                    </th>
                                                    <th className="p-2">
                                                        Description
                                                    </th>
                                                    <th className="p-2">
                                                        Subject
                                                    </th>
                                                    <th className="p-2">
                                                        Available balance (Rs.)
                                                    </th>
                                                    <th className="p-2">
                                                        Details
                                                    </th>
                                                </tr>
                                            </thead>

                                            <tbody>
                                                {office.activities.map(
                                                    (activity) => (
                                                        <tr
                                                            key={
                                                                activity.assignment_id
                                                            }
                                                            className="border-b"
                                                        >
                                                            <td className="p-2">
                                                                {
                                                                    activity.activity_number
                                                                }
                                                            </td>

                                                            <td className="p-2">
                                                                {
                                                                    activity.activity_description
                                                                }
                                                            </td>

                                                            <td className="p-2">
                                                                {activity.subject_code
                                                                    ? `${activity.subject_code} — ${activity.subject_name}`
                                                                    : 'Not assigned'}
                                                            </td>

                                                            <td className="p-2">
                                                                {formatCents(
                                                                    activity
                                                                        .balance
                                                                        .available_cents,
                                                                )}
                                                            </td>

                                                            <td className="p-2">
                                                                <Link
                                                                    href={`/activity-ledger/${activity.assignment_id}?return_to=${encodeURIComponent(summaryReturn)}`}
                                                                    className="underline"
                                                                >
                                                                    View ledger
                                                                </Link>
                                                            </td>
                                                        </tr>
                                                    ),
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </section>
                            ))
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}