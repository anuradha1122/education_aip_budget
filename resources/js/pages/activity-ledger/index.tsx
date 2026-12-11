import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';

type Assignment = {
    id: number;
    year: number;
    activity_number: string;
    description: string;
    office_code: string;
    office_name: string;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type Props = {
    assignments: {
        data: Assignment[];
        links: PaginationLink[];
    };
};

export default function ActivityLedgerIndex({
    assignments,
}: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Activity ledger',
                    href: '/activity-ledger',
                },
            ]}
        >
            <Head title="Activity ledger" />

            <div className="space-y-4 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">
                    Activity ledger
                </h1>

                <p className="text-sm text-muted-foreground">
                    Select an activity and office to view its allocation,
                    approved estimate holds, recorded actual expenditure,
                    and available balance.
                </p>

                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr>
                                <th className="p-2">Year</th>
                                <th className="p-2">Activity</th>
                                <th className="p-2">Description</th>
                                <th className="p-2">Office code</th>
                                <th className="p-2">Office</th>
                                <th className="p-2">Action</th>
                            </tr>
                        </thead>

                        <tbody>
                            {assignments.data.map((item) => (
                                <tr
                                    key={item.id}
                                    className="border-t"
                                >
                                    <td className="p-2">
                                        {item.year}
                                    </td>

                                    <td className="p-2">
                                        {item.activity_number}
                                    </td>

                                    <td className="p-2">
                                        {item.description}
                                    </td>

                                    <td className="p-2">
                                        {item.office_code}
                                    </td>

                                    <td className="p-2">
                                        {item.office_name}
                                    </td>

                                    <td className="p-2">
                                        <Link
                                            className="underline"
                                            href={`/activity-ledger/${item.id}`}
                                        >
                                            View ledger
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {assignments.data.length === 0 && (
                    <p>No activities are available for your access.</p>
                )}

                <div className="flex flex-wrap gap-3">
                    {assignments.links.map((link, index) =>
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