import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';

type Estimate = {
    id: number;
    reference: string | null;
    title: string;
    activity_number: string;
    year: number;
    office_name: string;
    actual_id: number | null;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type Props = {
    estimates: {
        data: Estimate[];
        links: PaginationLink[];
    };
    canEdit: boolean;
};

export default function ProgrammeActualIndex({
    estimates,
    canEdit,
}: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Programme actuals',
                    href: '/programme-actuals',
                },
            ]}
        >
            <Head title="Programme actuals" />

            <div className="space-y-4 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">
                    Programme actuals
                </h1>

                <p className="text-sm text-muted-foreground">
                    {canEdit
                        ? 'Enter actual programme data for approved estimates in your office.'
                        : 'View actual programme data for your assigned activities.'}
                </p>

                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr>
                                <th className="p-2">Year</th>
                                <th className="p-2">Activity</th>
                                <th className="p-2">Reference</th>
                                <th className="p-2">Title</th>
                                <th className="p-2">Office</th>
                                <th className="p-2">Actual data</th>
                                <th className="p-2">Action</th>
                            </tr>
                        </thead>

                        <tbody>
                            {estimates.data.map((estimate) => (
                                <tr
                                    key={estimate.id}
                                    className="border-t"
                                >
                                    <td className="p-2">
                                        {estimate.year}
                                    </td>

                                    <td className="p-2">
                                        {estimate.activity_number}
                                    </td>

                                    <td className="p-2">
                                        {estimate.reference ?? '—'}
                                    </td>

                                    <td className="p-2">
                                        {estimate.title}
                                    </td>

                                    <td className="p-2">
                                        {estimate.office_name}
                                    </td>

                                    <td className="p-2">
                                        {estimate.actual_id === null
                                            ? 'Not entered'
                                            : 'Entered'}
                                    </td>

                                    <td className="p-2">
                                        <Link
                                            className="underline"
                                            href={`/programme-actuals/${estimate.id}`}
                                        >
                                            {canEdit ? 'Open' : 'View'}
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {estimates.data.length === 0 && (
                    <p>No approved estimates are available.</p>
                )}

                <div className="flex flex-wrap gap-3">
                    {estimates.links.map((link, index) =>
                        link.url ? (
                            <Link
                                key={index}
                                href={link.url}
                                className={
                                    link.active ? 'font-bold' : ''
                                }
                                dangerouslySetInnerHTML={{
                                    __html: link.label,
                                }}
                            />
                        ) : (
                            <span
                                key={index}
                                dangerouslySetInnerHTML={{
                                    __html: link.label,
                                }}
                            />
                        ),
                    )}
                </div>
            </div>
        </AppLayout>
    );
}