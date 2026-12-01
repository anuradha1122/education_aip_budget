import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';

type Estimate = { id: number; reference: string; title: string; draft_status: string; office_name: string };
type Page = { data: Estimate[]; links: { url: string | null; label: string; active: boolean }[] };
export default function EstimateApprovals({ estimates }: { estimates: Page }) {
    return <AppLayout breadcrumbs={[{ title: 'Estimate approvals', href: '/estimate-approvals' }]}><Head title="Estimate approvals" />
        <div className="space-y-4 p-4 md:p-6"><h1 className="text-2xl font-semibold">Estimate approvals</h1>
        <div className="overflow-x-auto"><table className="w-full text-left"><thead><tr><th>Reference</th><th>Title</th><th>Office</th><th>Status</th><th /></tr></thead><tbody>
        {estimates.data.map((e) => <tr className="border-t" key={e.id}><td className="p-2">{e.reference}</td><td>{e.title}</td><td>{e.office_name}</td><td>{e.draft_status}</td><td><Link className="underline" href={`/estimate-approvals/${e.id}`}>Review</Link></td></tr>)}</tbody></table></div>
        {estimates.data.length === 0 && <p>No submitted or approved estimates.</p>}
        <div className="flex gap-3">{estimates.links.map((link, i) => link.url ? <Link key={i} href={link.url} className={link.active ? 'font-bold' : ''} dangerouslySetInnerHTML={{ __html: link.label }} /> : <span key={i} dangerouslySetInnerHTML={{ __html: link.label }} />)}</div>
        </div></AppLayout>;
}
