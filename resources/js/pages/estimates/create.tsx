import AppLayout from '@/layouts/app-layout';
import {
    cleanForSave,
    emptyEstimate,
    emptyRow,
    formatCents,
    lineAmount,
    type EstimateForm,
    type EstimateRow,
} from '@/lib/estimate-form';
import { Head, router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import ActivityBalancePanel from './activity-balance-panel';

type ActivityBalance = {
    allocation_cents: string | null;
    expenditure_cents: string;
    held_cents: string;
    available_cents: string | null;
};

type Assignment = {
    id: number;
    year: number;
    activity_number: string;
    description: string;
    office_code: string;
    office_name: string;
    office_id: number;
    available_cents: string | null;
    balance: ActivityBalance;
    funding: {
        fund_label: string;
        vote_label: string;
    } | null;
};

type OfficeTemplate = {
    circular_number: string;
    circular_paragraph: string;
    sections: EstimateForm['sections'];
    prepared_text?: string;
    recommended_text?: string;
    approved_text?: string;
};

type Props = {
    programmeTypeOptions?: {
        id: number;
        code: string;
        name: string;
        is_active: boolean | number;
    }[];
    assignments: Assignment[];
    officeTemplates?: Record<string, OfficeTemplate>;
    defaultCircularParagraph: string;
    defaultOfficeName?: string;
    fundOptions?: { code: string; name: string }[];
    voteOptions?: { code: string; description: string }[];
    editBalance?: ActivityBalance;
    editEstimate?: {
        id: number;
        reference: string;
        form: EstimateForm;
    };
};

type HeaderField = Exclude<
    keyof Omit<EstimateForm, 'sections' | 'total_in_cents' | 'incomplete'>,
    'cash_expense' | 'cheque_expense' | 'circular_number'
>;

const input =
    'w-full min-w-0 rounded border border-input bg-background px-2 py-1.5 text-sm';

const cell = 'border border-border p-1.5 align-top';

export default function CreateEstimate({
    assignments,
    defaultCircularParagraph,
    editEstimate,
    editBalance,
    officeTemplates = {},
    defaultOfficeName = '',
    fundOptions = [],
    voteOptions = [],
    programmeTypeOptions = [],
}: Props) {
    const [form, setForm] = useState<EstimateForm>(
        () =>
            editEstimate?.form ?? {
                ...emptyEstimate(defaultCircularParagraph),
                office_address: defaultOfficeName,
            },
    );

    const [assignment, setAssignment] = useState('');

    const selectedAssignment = assignments.find(
        (item) => String(item.id) === assignment,
    );

    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    const total = form.sections.reduce(
        (sum, group) =>
            sum +
            group.rows.reduce(
                (sectionTotal, row) =>
                    sectionTotal + (lineAmount(row) ?? 0n),
                0n,
            ),
        0n,
    );

    const incomplete = form.sections.some((group) =>
        group.rows.some(
            (row) =>
                row.mode === 'calculated' &&
                !!(row.quantity || row.people) &&
                lineAmount(row) === null,
        ),
    );

    const displayedBalance = editEstimate
        ? editBalance
        : selectedAssignment?.balance;

    function header(key: HeaderField, value: string) {
        setForm((current) => ({
            ...current,
            [key]: value,
        }));
    }

    function rowChange(
        group: number,
        index: number,
        change: Partial<EstimateRow>,
    ) {
        setForm((current) => ({
            ...current,
            sections: current.sections.map((section, i) =>
                i !== group
                    ? section
                    : {
                          ...section,
                          rows: section.rows.map((row, j) =>
                              j !== index ? row : { ...row, ...change },
                          ),
                      },
            ),
        }));
    }

    function selectAssignment(value: string) {
        if (
            assignment &&
            assignment !== value &&
            !window.confirm(
                'Changing office loads its template and replaces the current sections and signature labels. Continue?',
            )
        ) {
            return;
        }

        setAssignment(value);

        const selected = assignments.find(
            (item) => String(item.id) === value,
        );

        const template =
            selected && officeTemplates[String(selected.office_id)];

        const base = emptyEstimate(defaultCircularParagraph);

        setForm((current) => ({
            ...current,
            fund: selected?.funding?.fund_label ?? '',
            vote: selected?.funding?.vote_label ?? '',
            sections: template?.sections ?? base.sections,
            circular_paragraph:
                template?.circular_paragraph ?? base.circular_paragraph,
            circular_number: template?.circular_number ?? '',
            prepared_text: template?.prepared_text ?? base.prepared_text,
            recommended_text:
                template?.recommended_text ?? base.recommended_text,
            approved_text: template?.approved_text ?? base.approved_text,
        }));
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setErrors({});

        const payload = {
            form: cleanForSave(form),
            aip_activity_office_id: assignment,
        };

        const options = {
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onError: (value: Record<string, string>) => setErrors(value),
        };

        if (editEstimate) {
            router.put(`/estimates/${editEstimate.id}`, payload, options);
        } else {
            router.post('/estimates', payload, options);
        }
    }

    const field = (
        label: string,
        key: HeaderField,
        multiline = false,
    ) => (
        <label className="grid gap-1 text-sm">
            <span>{label}</span>

            {multiline ? (
                <textarea
                    className={input}
                    value={form[key]}
                    onChange={(event) =>
                        header(key, event.target.value)
                    }
                />
            ) : (
                <input
                    className={input}
                    value={form[key]}
                    onChange={(event) =>
                        header(key, event.target.value)
                    }
                />
            )}
        </label>
    );

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Estimates',
                    href: '/estimates',
                },
                {
                    title: editEstimate ? 'Edit draft' : 'Create draft',
                    href: editEstimate
                        ? `/estimates/${editEstimate.id}/edit`
                        : '/estimates/create',
                },
            ]}
        >
            <Head
                title={
                    editEstimate
                        ? 'Edit estimate draft'
                        : 'Create estimate draft'
                }
            />

            <form
                onSubmit={submit}
                className="mx-auto max-w-screen-2xl space-y-5 p-4 md:p-6"
            >
                <h1 className="text-center text-2xl font-semibold">
                    ඇස්තමේන්තුව / Estimate
                </h1>

                <p className="text-center text-sm text-muted-foreground">
                    Draft · Rates are examples from the supplied spreadsheet
                    and can be changed · Section names and descriptions can be
                    edited
                </p>

                {editEstimate ? (
                    <p>Reference: {editEstimate.reference}</p>
                ) : (
                    <label className="block text-sm">
                        AIP activity and responsible office

                        <select
                            className={`${input} mt-1`}
                            value={assignment}
                            required
                            onChange={(event) =>
                                selectAssignment(event.target.value)
                            }
                        >
                            <option value="">
                                Select an activity and office
                            </option>

                            {assignments.map((item) => (
                                <option
                                    key={item.id}
                                    value={item.id}
                                >
                                    {item.year} — {item.activity_number} —{' '}
                                    {item.description} — {item.office_code} —{' '}
                                    {item.office_name}
                                </option>
                            ))}
                        </select>
                    </label>
                )}

                {!editEstimate && assignments.length === 0 && (
                    <p>
                        No eligible activity-office assignments in an open
                        year are available.
                    </p>
                )}

                {displayedBalance && (
                    <ActivityBalancePanel
                        balance={displayedBalance}
                        estimateTotalCents={total}
                    />
                )}

                <div className="grid gap-3 md:grid-cols-2 lg:grid-cols-4">
                    {field('මාතෘකාව / Programme title', 'title')}

                    {field(
                        'මගේ අංකය / Letter reference',
                        'letter_reference',
                    )}

                    <label className="grid gap-1 text-sm">
                        ලිපියේ දිනය / Document date

                        <input
                            className={input}
                            type={
                                form.document_date &&
                                !/^\d{4}-\d{2}-\d{2}$/.test(
                                    form.document_date,
                                )
                                    ? 'text'
                                    : 'date'
                            }
                            value={form.document_date}
                            onChange={(event) =>
                                header('document_date', event.target.value)
                            }
                        />
                    </label>

                    {field(
                        'කාර්යාලය හා ලිපිනය / Office and address',
                        'office_address',
                    )}

                    <label className="grid gap-1 text-sm">
                        අරමුදල් / Fund

                        <input
                            className={input}
                            value={form.fund}
                            readOnly
                        />

                        <datalist id="estimate-funds">
                            {fundOptions.map((item) => (
                                <option
                                    key={item.code}
                                    value={`${item.code} — ${item.name}`}
                                />
                            ))}
                        </datalist>
                    </label>

                    <label className="grid gap-1 text-sm">
                        වැය ශීර්ෂය / Vote

                        <input
                            className={input}
                            value={form.vote}
                            readOnly
                        />

                        <datalist id="estimate-votes">
                            {voteOptions.map((item) => (
                                <option
                                    key={item.code}
                                    value={`${item.code} — ${item.description}`}
                                />
                            ))}
                        </datalist>
                    </label>

                    {!editEstimate && selectedAssignment && !selectedAssignment.funding && (
                        <p role="alert" className="text-sm text-red-600 md:col-span-2">
                            This activity does not have a valid AIP fund and
                            vote. Add its funding details before saving an
                            estimate.
                        </p>
                    )}
                    {field('ස්ථානය / Location', 'location')}
                    {field('දිනය / Programme date(s)', 'event_dates')}
                </div>

                <section className="space-y-4 rounded-lg border p-4">
                    <div>
                        <h2 className="font-semibold">
                            Programme reporting details
                        </h2>

                        <p className="mt-1 text-sm text-muted-foreground">
                            These optional details are used for system reports.
                            They do not appear on the printed estimate.
                        </p>
                    </div>

                    <div className="grid gap-3 md:grid-cols-2">
                        <label className="grid gap-1 text-sm">
                            Programme start date

                            <input
                                type="date"
                                className={input}
                                value={form.programme_start_date ?? ''}
                                onChange={(event) =>
                                    setForm((current) => ({
                                        ...current,
                                        programme_start_date:
                                            event.target.value,
                                    }))
                                }
                            />
                        </label>

                        <label className="grid gap-1 text-sm">
                            Programme end date

                            <input
                                type="date"
                                className={input}
                                value={form.programme_end_date ?? ''}
                                onChange={(event) =>
                                    setForm((current) => ({
                                        ...current,
                                        programme_end_date:
                                            event.target.value,
                                    }))
                                }
                            />
                        </label>
                    </div>

                    <p className="text-sm text-muted-foreground">
                        Enter both dates if known. Reported days include
                        the start and end dates.
                    </p>

                    <label className="grid gap-1 text-sm">
                        Programme type

                        <select
                            className={input}
                            value={form.programme_type_id ?? ''}
                            onChange={(event) =>
                                setForm((current) => ({
                                    ...current,
                                    programme_type_id: event.target.value,
                                }))
                            }
                        >
                            <option value="">Select a programme type</option>

                            {programmeTypeOptions
                                .filter(
                                    (type) =>
                                        Number(type.is_active) === 1 ||
                                        String(type.id) ===
                                            String(form.programme_type_id ?? ''),
                                )
                                .map((type) => (
                                    <option
                                        key={type.id}
                                        value={type.id}
                                        disabled={Number(type.is_active) === 0}
                                    >
                                        {type.code} — {type.name}
                                        {Number(type.is_active) === 0
                                            ? ' (inactive)'
                                            : ''}
                                    </option>
                                ))}
                        </select>
                    </label>

                    <h3 className="font-medium">
                        Planned participants
                    </h3>

                    <div className="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
                        {([
                            ['teachers', 'Teachers'],
                            ['students', 'Students'],
                            ['isas', 'ISAs'],
                            ['principals', 'Principals'],
                            ['officers', 'Officers'],
                            ['non_academic', 'Non-academic staff'],
                            ['community', 'Community'],
                        ] as const).map(([key, label]) => (
                            <label
                                key={key}
                                className="grid gap-1 text-sm"
                            >
                                {label}

                                <input
                                    type="number"
                                    min="0"
                                    max="1000000"
                                    step="1"
                                    className={input}
                                    value={
                                        form.planned_participants?.[key] ?? ''
                                    }
                                    onChange={(event) => {
                                        const value = event.target.value;

                                        setForm((current) => ({
                                            ...current,
                                            planned_participants: {
                                                ...(current.planned_participants ?? {}),
                                                [key]: value,
                                            },
                                        }));
                                    }}
                                />
                            </label>
                        ))}
                    </div>

                    <p className="text-sm text-muted-foreground">
                        Leave a count blank when it is not known. Enter zero
                        when there are no planned participants in that category.
                    </p>
                </section>

                <p className="text-sm text-muted-foreground">
                    Check the example rates, then enter days or hours and the
                    number of people. For another expense, select “Manual” and
                    enter the amount. Scroll sideways on a small screen.
                </p>

                <div className="overflow-x-auto rounded border border-border">
                    <table className="w-full min-w-[900px] border-collapse text-sm">
                        <thead>
                            <tr className="bg-muted">
                                <th className={`${cell} w-12`}>No.</th>

                                <th className={`${cell} min-w-72 text-left`}>
                                    විස්තරය / Description
                                </th>

                                <th className={`${cell} w-28`}>
                                    Rate (Rs.)
                                </th>

                                <th className={`${cell} w-24`}>
                                    Days / hours
                                </th>

                                <th className={`${cell} w-24`}>
                                    People
                                </th>

                                <th className={`${cell} w-36`}>
                                    Amount (Rs.)
                                </th>

                                <th className={`${cell} w-28`}>
                                    Action
                                </th>
                            </tr>
                        </thead>

                        {form.sections.map((group, groupIndex) => (
                            <tbody key={groupIndex}>
                                <tr className="bg-muted/50">
                                    <th className={cell}>
                                        {groupIndex + 1}
                                    </th>

                                    <td className={cell} colSpan={5}>
                                        <label
                                            className="sr-only"
                                            htmlFor={`section-${groupIndex}`}
                                        >
                                            Section {groupIndex + 1} title
                                        </label>

                                        <textarea
                                            id={`section-${groupIndex}`}
                                            rows={Math.max(
                                                2,
                                                Math.ceil(
                                                    group.title.length / 75,
                                                ),
                                            )}
                                            className={`${input} font-semibold`}
                                            required
                                            maxLength={255}
                                            value={group.title}
                                            onChange={(event) =>
                                                setForm((current) => ({
                                                    ...current,
                                                    sections:
                                                        current.sections.map(
                                                            (item, index) =>
                                                                index ===
                                                                groupIndex
                                                                    ? {
                                                                          ...item,
                                                                          title: event
                                                                              .target
                                                                              .value,
                                                                      }
                                                                    : item,
                                                        ),
                                                }))
                                            }
                                        />
                                    </td>

                                    <td className={cell}>
                                        <button
                                            type="button"
                                            className="underline disabled:opacity-40"
                                            disabled={
                                                form.sections.length === 1
                                            }
                                            onClick={() =>
                                                setForm((current) => ({
                                                    ...current,
                                                    sections:
                                                        current.sections.filter(
                                                            (_, index) =>
                                                                index !==
                                                                groupIndex,
                                                        ),
                                                }))
                                            }
                                        >
                                            Remove section
                                        </button>
                                    </td>
                                </tr>

                                {group.rows.map((row, rowIndex) => (
                                    <tr key={rowIndex}>
                                        <td
                                            className={`${cell} text-center`}
                                        >
                                            {groupIndex + 1}.{rowIndex + 1}
                                        </td>

                                        <td className={cell}>
                                            <label
                                                className="sr-only"
                                                htmlFor={`description-${groupIndex}-${rowIndex}`}
                                            >
                                                Description {groupIndex + 1}.
                                                {rowIndex + 1}
                                            </label>

                                            <textarea
                                                id={`description-${groupIndex}-${rowIndex}`}
                                                rows={Math.max(
                                                    2,
                                                    Math.ceil(
                                                        row.description
                                                            .length / 45,
                                                    ),
                                                )}
                                                className={input}
                                                required
                                                maxLength={1000}
                                                value={row.description}
                                                onChange={(event) =>
                                                    rowChange(
                                                        groupIndex,
                                                        rowIndex,
                                                        {
                                                            description:
                                                                event.target
                                                                    .value,
                                                        },
                                                    )
                                                }
                                            />
                                        </td>

                                        <td className={cell}>
                                            {row.mode === 'calculated' ? (
                                                <input
                                                    aria-label={`Rate for ${row.description}`}
                                                    className={input}
                                                    inputMode="decimal"
                                                    value={row.rate}
                                                    onChange={(event) =>
                                                        rowChange(
                                                            groupIndex,
                                                            rowIndex,
                                                            {
                                                                rate: event
                                                                    .target
                                                                    .value,
                                                            },
                                                        )
                                                    }
                                                />
                                            ) : (
                                                '—'
                                            )}
                                        </td>

                                        <td className={cell}>
                                            {row.mode === 'calculated' ? (
                                                <input
                                                    aria-label={`Days or hours for ${row.description}`}
                                                    className={input}
                                                    inputMode="decimal"
                                                    value={row.quantity}
                                                    onChange={(event) =>
                                                        rowChange(
                                                            groupIndex,
                                                            rowIndex,
                                                            {
                                                                quantity:
                                                                    event.target
                                                                        .value,
                                                            },
                                                        )
                                                    }
                                                />
                                            ) : (
                                                '—'
                                            )}
                                        </td>

                                        <td className={cell}>
                                            {row.mode === 'calculated' ? (
                                                <input
                                                    aria-label={`People for ${row.description}`}
                                                    className={input}
                                                    inputMode="numeric"
                                                    value={row.people}
                                                    onChange={(event) =>
                                                        rowChange(
                                                            groupIndex,
                                                            rowIndex,
                                                            {
                                                                people: event
                                                                    .target
                                                                    .value,
                                                            },
                                                        )
                                                    }
                                                />
                                            ) : (
                                                '—'
                                            )}
                                        </td>

                                        <td className={`${cell} text-right`}>
                                            {row.mode === 'manual' ? (
                                                <input
                                                    aria-label={`Manual amount for ${row.description}`}
                                                    className={input}
                                                    inputMode="decimal"
                                                    value={row.manual}
                                                    onChange={(event) =>
                                                        rowChange(
                                                            groupIndex,
                                                            rowIndex,
                                                            {
                                                                manual: event
                                                                    .target
                                                                    .value,
                                                            },
                                                        )
                                                    }
                                                />
                                            ) : lineAmount(row) === null ? (
                                                '—'
                                            ) : (
                                                formatCents(lineAmount(row)!)
                                            )}
                                        </td>

                                        <td className={cell}>
                                            <label
                                                className="sr-only"
                                                htmlFor={`mode-${groupIndex}-${rowIndex}`}
                                            >
                                                Amount method
                                            </label>

                                            <select
                                                id={`mode-${groupIndex}-${rowIndex}`}
                                                className={input}
                                                value={row.mode}
                                                onChange={(event) =>
                                                    rowChange(
                                                        groupIndex,
                                                        rowIndex,
                                                        {
                                                            mode: event.target
                                                                .value as EstimateRow['mode'],
                                                        },
                                                    )
                                                }
                                            >
                                                <option value="calculated">
                                                    Calculate
                                                </option>

                                                <option value="manual">
                                                    Manual
                                                </option>
                                            </select>

                                            <button
                                                type="button"
                                                className="mt-2 underline disabled:opacity-40"
                                                disabled={
                                                    group.rows.length === 1
                                                }
                                                onClick={() =>
                                                    setForm((current) => ({
                                                        ...current,
                                                        sections:
                                                            current.sections.map(
                                                                (
                                                                    item,
                                                                    index,
                                                                ) =>
                                                                    index ===
                                                                    groupIndex
                                                                        ? {
                                                                              ...item,
                                                                              rows: item.rows.filter(
                                                                                  (
                                                                                      _,
                                                                                      rowNumber,
                                                                                  ) =>
                                                                                      rowNumber !==
                                                                                      rowIndex,
                                                                              ),
                                                                          }
                                                                        : item,
                                                            ),
                                                    }))
                                                }
                                            >
                                                Remove row
                                            </button>
                                        </td>
                                    </tr>
                                ))}

                                <tr>
                                    <td className={cell} colSpan={4}>
                                        <button
                                            type="button"
                                            className="underline"
                                            onClick={() =>
                                                setForm((current) => ({
                                                    ...current,
                                                    sections:
                                                        current.sections.map(
                                                            (item, index) =>
                                                                index ===
                                                                groupIndex
                                                                    ? {
                                                                          ...item,
                                                                          rows: [
                                                                              ...item.rows,
                                                                              emptyRow(),
                                                                          ],
                                                                      }
                                                                    : item,
                                                        ),
                                                }))
                                            }
                                        >
                                            + Add row
                                        </button>
                                    </td>

                                    <th className={`${cell} text-right`}>
                                        Subtotal
                                    </th>

                                    <td className={`${cell} text-right`}>
                                        {formatCents(
                                            group.rows.reduce(
                                                (sum, row) =>
                                                    sum +
                                                    (lineAmount(row) ?? 0n),
                                                0n,
                                            ),
                                        )}
                                    </td>

                                    <td className={cell} />
                                </tr>
                            </tbody>
                        ))}

                        <tfoot>
                            <tr className="bg-muted font-semibold">
                                <td className={cell} colSpan={5}>
                                    මුළු එකතුව / Total (Rs.)
                                </td>

                                <td className={`${cell} text-right`}>
                                    {formatCents(total)}
                                </td>

                                <td className={cell} />
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <button
                    type="button"
                    className="underline"
                    onClick={() =>
                        setForm((current) => ({
                            ...current,
                            sections: [
                                ...current.sections,
                                {
                                    title: '',
                                    rows: [emptyRow()],
                                },
                            ],
                        }))
                    }
                >
                    + Add section
                </button>

                <div className="grid gap-3 md:grid-cols-2">
                    {(
                        ['cash_expense', 'cheque_expense'] as const
                    ).map((key) => (
                        <label key={key} className="grid gap-1 text-sm">
                            {key === 'cash_expense'
                                ? 'මුදලින් වියදම / Cash expense (Rs.)'
                                : 'චෙක් මඟින් වියදම / Cheque expense (Rs.)'}

                            <input
                                className={input}
                                inputMode="decimal"
                                value={form[key] ?? ''}
                                onChange={(event) =>
                                    setForm((current) => ({
                                        ...current,
                                        [key]: event.target.value,
                                    }))
                                }
                            />
                        </label>
                    ))}
                </div>

                <p className="text-sm text-muted-foreground">
                    Cash and cheque amounts are entered separately; check that
                    they match the estimate total.
                </p>

                {incomplete && (
                    <p className="text-sm">
                        Incomplete calculated rows are excluded from the
                        total.
                    </p>
                )}

                <label className="grid gap-1 text-sm">
                    Circular number

                    <input
                        className={input}
                        maxLength={255}
                        value={form.circular_number ?? ''}
                        onChange={(event) =>
                            setForm((current) => ({
                                ...current,
                                circular_number: event.target.value,
                            }))
                        }
                    />
                </label>

                {field('Circular statement', 'circular_paragraph', true)}

                <p className="text-sm text-muted-foreground">
                    The following fields are draft text only; they do not
                    record a signature or approval.
                </p>

                <div className="grid gap-3 md:grid-cols-3">
                    <div className="space-y-2">
                        {field('Prepared by', 'prepared_text')}
                        {field('Date', 'prepared_date')}
                    </div>

                    <div className="space-y-2">
                        {field('Recommended by', 'recommended_text')}
                        {field('Date', 'recommended_date')}
                    </div>

                    <div className="space-y-2">
                        {field('Approval block', 'approved_text')}
                        {field('Date', 'approved_date')}
                    </div>
                </div>

                {Object.entries(errors).map(([key, value]) => (
                    <p role="alert" key={key} className="text-red-600">
                        {value}
                    </p>
                ))}

                <button
                    className="rounded bg-primary px-5 py-2 text-primary-foreground disabled:opacity-50"
                    disabled={
                        busy || (!editEstimate && assignments.length === 0)
                    }
                >
                    {busy ? 'Saving...' : 'Save draft'}
                </button>
            </form>
        </AppLayout>
    );
}