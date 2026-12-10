import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/estimate-form';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type ParticipantField =
    | 'teachers'
    | 'students'
    | 'isas'
    | 'principals'
    | 'officers'
    | 'non_academic'
    | 'community';

type Estimate = {
    id: number;
    reference: string | null;
    title: string;
    activity_number: string;
    year: number;
    is_closed: boolean | number;
    office_name: string;
    actual_id: number | null;
    teachers: number | null;
    students: number | null;
    isas: number | null;
    principals: number | null;
    officers: number | null;
    non_academic: number | null;
    community: number | null;
    expenditure_amount: string | number | null;
    stationery_amount: string | number | null;
};

type Props = {
    estimate: Estimate;
    estimateTotalCents: string | number | null;
    canEdit: boolean;
};

const participantFields: {
    key: ParticipantField;
    label: string;
}[] = [
    { key: 'teachers', label: 'Teachers' },
    { key: 'students', label: 'Students' },
    { key: 'isas', label: 'ISAs' },
    { key: 'principals', label: 'Principals' },
    { key: 'officers', label: 'Officers' },
    { key: 'non_academic', label: 'Non-academic staff' },
    { key: 'community', label: 'Community' },
];

const inputClass =
    'w-full rounded border border-input bg-background px-3 py-2';

function asInput(value: string | number | null): string {
    return value === null ? '' : String(value);
}

export default function ProgrammeActualShow({
    estimate,
    estimateTotalCents,
    canEdit,
}: Props) {
    const form = useForm({
        teachers: asInput(estimate.teachers),
        students: asInput(estimate.students),
        isas: asInput(estimate.isas),
        principals: asInput(estimate.principals),
        officers: asInput(estimate.officers),
        non_academic: asInput(estimate.non_academic),
        community: asInput(estimate.community),
        expenditure_amount: asInput(estimate.expenditure_amount),
        stationery_amount: asInput(estimate.stationery_amount),
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!canEdit) {
            return;
        }

        form.put(`/programme-actuals/${estimate.id}`, {
            preserveScroll: true,
        });
    }

    const saved = estimate.actual_id !== null;

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Programme actuals',
                    href: '/programme-actuals',
                },
                {
                    title: 'Actual data',
                    href: `/programme-actuals/${estimate.id}`,
                },
            ]}
        >
            <Head title="Programme actual data" />

            <div className="mx-auto max-w-4xl space-y-5 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">
                    Programme actual data
                </h1>

                <Link
                    className="underline"
                    href="/programme-actuals"
                >
                    Back to approved estimates
                </Link>

                <div className="grid gap-2 rounded border p-4 md:grid-cols-2">
                    <p>
                        <strong>Reference:</strong>{' '}
                        {estimate.reference ?? '—'}
                    </p>

                    <p>
                        <strong>Year:</strong> {estimate.year}
                    </p>

                    <p>
                        <strong>Activity:</strong>{' '}
                        {estimate.activity_number}
                    </p>

                    <p>
                        <strong>Office:</strong> {estimate.office_name}
                    </p>

                    <p>
                        <strong>Title:</strong> {estimate.title}
                    </p>

                    <p>
                        <strong>Approved estimate total:</strong>{' '}
                        {estimateTotalCents === null
                            ? 'Unavailable'
                            : `Rs. ${formatCents(
                                  BigInt(estimateTotalCents),
                              )}`}
                    </p>
                </div>

                {!saved && (
                    <p role="status">
                        Actual programme data has not been entered yet.
                    </p>
                )}

                {!canEdit && (
                    <p className="text-sm text-muted-foreground">
                        This page is read-only.
                    </p>
                )}

                {Boolean(estimate.is_closed) && (
                    <p role="status">
                        The financial year is closed.
                    </p>
                )}

                {form.recentlySuccessful && (
                    <p
                        role="status"
                        className="text-green-700"
                    >
                        Actual programme data saved.
                    </p>
                )}

                <form onSubmit={submit} className="space-y-5">
                    <fieldset
                        disabled={!canEdit || form.processing}
                        className="space-y-5"
                    >
                        <section className="space-y-3">
                            <h2 className="text-lg font-semibold">
                                Participants
                            </h2>

                            <div className="grid gap-4 sm:grid-cols-2">
                                {participantFields.map((field) => (
                                    <label
                                        key={field.key}
                                        className="grid gap-1 text-sm"
                                    >
                                        <span>{field.label}</span>

                                        <input
                                            className={inputClass}
                                            type="number"
                                            min="0"
                                            max="4294967295"
                                            step="1"
                                            value={form.data[field.key]}
                                            onChange={(event) =>
                                                form.setData(
                                                    field.key,
                                                    event.target.value,
                                                )
                                            }
                                        />

                                        {form.errors[field.key] && (
                                            <span
                                                role="alert"
                                                className="text-red-700"
                                            >
                                                {form.errors[field.key]}
                                            </span>
                                        )}
                                    </label>
                                ))}
                            </div>
                        </section>

                        <section className="space-y-3">
                            <h2 className="text-lg font-semibold">
                                Actual expenditure
                            </h2>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <label className="grid gap-1 text-sm">
                                    <span>
                                        Expenditure excluding stationery
                                        (Rs.) *
                                    </span>

                                    <input
                                        className={inputClass}
                                        inputMode="decimal"
                                        value={form.data.expenditure_amount}
                                        required
                                        onChange={(event) =>
                                            form.setData(
                                                'expenditure_amount',
                                                event.target.value,
                                            )
                                        }
                                    />

                                    {form.errors.expenditure_amount && (
                                        <span
                                            role="alert"
                                            className="text-red-700"
                                        >
                                            {
                                                form.errors
                                                    .expenditure_amount
                                            }
                                        </span>
                                    )}
                                </label>

                                <label className="grid gap-1 text-sm">
                                    <span>
                                        Stationery, if separate (Rs.)
                                    </span>

                                    <input
                                        className={inputClass}
                                        inputMode="decimal"
                                        value={form.data.stationery_amount}
                                        onChange={(event) =>
                                            form.setData(
                                                'stationery_amount',
                                                event.target.value,
                                            )
                                        }
                                    />

                                    {form.errors.stationery_amount && (
                                        <span
                                            role="alert"
                                            className="text-red-700"
                                        >
                                            {
                                                form.errors
                                                    .stationery_amount
                                            }
                                        </span>
                                    )}
                                </label>
                            </div>

                            <p className="text-sm text-muted-foreground">
                                If stationery is entered separately, it is
                                added to expenditure. The combined amount
                                cannot exceed the approved estimate total.
                            </p>
                        </section>
                    </fieldset>

                    {'actual' in form.errors && (
                        <p role="alert" className="text-red-700">
                            {
                                (
                                    form.errors as Record<string, string>
                                ).actual
                            }
                        </p>
                    )}

                    {canEdit && (
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="rounded bg-primary px-4 py-2 text-primary-foreground disabled:opacity-50"
                        >
                            {form.processing
                                ? 'Saving...'
                                : 'Save actual data'}
                        </button>
                    )}
                </form>
            </div>
        </AppLayout>
    );
}