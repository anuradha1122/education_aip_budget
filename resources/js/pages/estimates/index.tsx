import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';

type Estimate = { id: number; title: string; reference: string | null; draft_status: string | null };
type Props = { estimates: { data: Estimate[]; links: { url: string | null; label: string; active: boolean }[] } };
export default function EstimateIndex({ estimates }: Props) {
    return <AppLayout breadcrumbs={[{ title: 'Dashboard', href: '/dashboard' }, { title: 'Estimates', href: '/estimates' }]}>
        <Head title="Estimates" /><div className="space-y-5 p-4 md:p-6"><h1 className="text-2xl font-semibold">Estimates</h1>
        <Link className="underline" href="/estimates/create">Create estimate draft</Link>
        {estimates.data.length === 0 ? <p>No estimates found.</p> : <div className="overflow-x-auto"><table className="w-full text-left"><thead><tr><th>Reference</th><th>Title</th><th>Status</th><th>Action</th></tr></thead><tbody>{estimates.data.map((e) => <tr key={e.id} className="border-t"><td className="p-2">{e.reference ?? 'Legacy'}</td><td className="p-2">{e.title}</td><td className="p-2">{e.draft_status ?? 'Legacy'}</td><td className="p-2"><Link className="underline" href={`/estimates/${e.id}`}>View</Link></td></tr>)}</tbody></table></div>}
        <nav className="flex gap-2" aria-label="Estimate pages">{estimates.links.map((link, i) => { const label = link.label.replace(/&laquo;|&raquo;/g, '').trim(); return link.url ? <Link key={i} href={link.url} className="rounded border px-3 py-1" aria-current={link.active ? 'page' : undefined}>{label}</Link> : <span key={i} className="rounded border px-3 py-1 opacity-50">{label}</span>; })}</nav>
        </div></AppLayout>;
}
