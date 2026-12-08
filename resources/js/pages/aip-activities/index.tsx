import AppLayout from '@/layouts/app-layout';
import { Head, Link, router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

type Year = { id: number; year: number };
type Officer = { id: number; name: string; office_name: string; is_active: number | boolean };
type Assignment = { officer_id: number; subject_id: number; subject_code: string; subject_name: string; subject_active: number | boolean };
type OfficeAssignment = { id: number; office_code: string; office_name: string; subject_code: string | null; subject_name: string | null; officer_name: string | null; allocation_amount: string | number | null };
type Funding = { fund_code: string; fund_name: string; vote_code: string; vote_description: string };
type Activity = { id: number; activity_number: string; description: string; level: string | null; location: string | null; financial_year: { year: number }; subject: { code: string; name: string } | null; officer: { name: string } | null; office_assignments: OfficeAssignment[]; funding: Funding | null };
type PageLink = { url: string | null; label: string; active: boolean };
type Props = { defaultFinancialYearId: number | null; years: Year[]; officers: Officer[]; assignments: Assignment[]; search: string; canImportAip: boolean; canManageAip: boolean; canManageAipAssignments: boolean; canCreateAip: boolean; activities: { data: Activity[]; links: PageLink[] } };

export default function AipActivities({ search, activities, canImportAip, canManageAip, canManageAipAssignments, canCreateAip }: Props) {
    const [searchText, setSearchText] = useState(search);
    function searchActivities(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get('/aip-activities', { search: searchText }, { preserveState: true });
    }
    return <AppLayout breadcrumbs={[{ title: 'Dashboard', href: '/dashboard' }, { title: 'AIP activities', href: '/aip-activities' }]}>
        <Head title="AIP activities" />
        <div className="flex flex-col gap-6 p-4 md:p-6">
            <div>
                <h1 className="text-2xl font-semibold">AIP activities</h1><p className="mt-2 text-sm text-muted-foreground">Create and review activities for a financial year.</p>
                {(canCreateAip || canManageAip || canManageAipAssignments) && <div className="mt-3 flex flex-wrap items-center gap-x-6 gap-y-2">
                    {canCreateAip && <Link href="/aip-activities/create" className="rounded bg-primary px-4 py-2 text-primary-foreground">Add AIP activity</Link>}
                    {canCreateAip && <a href="/aip-activities/audit" className="inline-block underline">
                        View audit history
                    </a>}

                    {canManageAipAssignments && <><Link
                        href="/aip-activity-offices"
                        className="inline-block underline"
                    >
                        Manage activity offices
                    </Link>

                    <Link href="/aip-funding-entries" className="underline">
                        Manage votes and funds
                    </Link></>}

                    {canImportAip && (
                        <>
                            <a href="/aip-activities/import/template" className="underline">
                                Download AIP import template
                            </a>
                            <Link href="/aip-activities/import" className="underline">
                                Import AIP
                            </Link>
                        </>
                    )}
                </div>}
            </div>
            <section>
                <h2 className="text-lg font-semibold">Activity register</h2>
                <form onSubmit={searchActivities} className="mt-3 flex flex-wrap gap-2">
                    <label>
                        <span className="sr-only">Search activities</span>
                        <input value={searchText} onChange={(event) => setSearchText(event.target.value)} placeholder="Search number, description, office, subject or year" className="rounded border bg-background p-2" />
                    </label>
                    <button type="submit" className="rounded border px-3 py-2">Search</button>
                    <Link href="/aip-activities" onClick={() => setSearchText('')} className="rounded border px-3 py-2">Clear</Link>
                </form>
                {activities.data.length === 0 ?
                <p className="mt-3">No activities found.</p> :
                 <div className="mt-3 overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="border-b">
                                <th className="p-2">Year</th>
                                <th className="p-2">Activity number</th>
                                <th className="p-2">Description</th>
                                <th className="p-2">Level</th>
                                <th className="p-2">Physical location</th>
                                <th className="p-2">Office assignments</th>
                                <th className="p-2">Activity-level assignment</th>
                                <th className="p-2">Vote</th>
                                <th className="p-2">Fund</th>
                            </tr>
                        </thead>
                        <tbody>{activities.data.map((activity) =>
                            <tr className="border-b" key={activity.id}>
                                <td className="p-2">{activity.financial_year.year}</td>
                                <td className="p-2">{activity.activity_number}</td>
                                <td className="p-2">{activity.description}{canCreateAip && <div><Link href={`/aip-activities/${activity.id}/edit`} className="underline">Edit activity</Link></div>}</td>
                                <td className="p-2">{activity.level ?? '—'}</td>
                                <td className="p-2">{activity.location ?? '—'}</td>
                                <td className="p-2 align-top">
                                    {activity.office_assignments.length === 0 ? '—' : (
                                        <ul className="space-y-2">
                                            {activity.office_assignments.map((assignment) => (
                                                <li key={assignment.id}>
                                                    <div>{assignment.office_code} — {assignment.office_name}</div>
                                                    <div>Subject: {assignment.subject_code ? `${assignment.subject_code} — ${assignment.subject_name ?? ''}` : '—'}</div>
                                                    <div>Officer: {assignment.officer_name ?? '—'}</div>
                                                    <div>Allocation: {assignment.allocation_amount == null ? 'Not entered' : `Rs. ${assignment.allocation_amount}`}</div>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </td>
                                <td className="p-2 align-top">
                                    {activity.subject || activity.officer ? (
                                        <>
                                            <div>Subject: {activity.subject ? `${activity.subject.code} — ${activity.subject.name}` : '—'}</div>
                                            <div>Officer: {activity.officer?.name ?? '—'}</div>
                                        </>
                                    ) : '—'}
                                </td>
                                <td className="p-2 align-top">{activity.funding ? `${activity.funding.vote_code} — ${activity.funding.vote_description}` : '—'}</td>
                                <td className="p-2 align-top">{activity.funding ? `${activity.funding.fund_code} — ${activity.funding.fund_name}` : '—'}</td>
                            </tr>)}
                        </tbody>
                    </table>
                </div>}
                <nav aria-label="Activity pages" className="mt-4 flex flex-wrap gap-2">{activities.links.map((link, i) => { const label = link.label.replace(/&laquo;|&raquo;/g, '').trim(); return link.url ? <Link key={i} href={link.url} aria-current={link.active ? 'page' : undefined} className="rounded border px-3 py-2 text-sm">{label}</Link> : <span key={i} className="rounded border px-3 py-2 text-sm opacity-50">{label}</span>; })}</nav>
            </section>
        </div>
    </AppLayout>;
}
