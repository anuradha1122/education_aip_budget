import AppLayout from '@/layouts/app-layout';
import { formatSriLankaTime } from '@/lib/sri-lanka-time';
import { Head, Link } from '@inertiajs/react';

type Event = { id: number; estimate_id: number; estimate_title: string; office_name: string; actor_name: string; old_reference: string; new_reference: string; reason: string; created_at: string };
type Props = { events: { data: Event[]; links: { url: string | null; label: string; active: boolean }[] } };
export default function ReferenceHistory({ events }: Props) {
    return <AppLayout breadcrumbs={[{ title: 'Estimate references', href: '/estimate-references' }, { title: 'Correction history', href: '/estimate-references/history' }]}>
        <Head title="Reference correction history" />
        <div className="space-y-4 p-4 md:p-6"><h1 className="text-2xl font-semibold">Reference correction history</h1>
            <Link className="underline" href="/estimate-references">Back to estimate references</Link>
            <p className="text-sm text-muted-foreground">Times are shown in Sri Lanka time.</p>
            <div className="overflow-x-auto"><table className="w-full min-w-[950px] text-left text-sm"><thead><tr><th className="p-2">Date and time</th><th className="p-2">Office</th><th className="p-2">Estimate</th><th className="p-2">Changed by</th><th className="p-2">Old reference</th><th className="p-2">New reference</th><th className="p-2">Reason</th></tr></thead><tbody>
                {events.data.map((event) => <tr key={event.id} className="border-t"><td className="p-2">{formatSriLankaTime(event.created_at)}</td><td className="p-2">{event.office_name}</td><td className="p-2">{event.estimate_title}</td><td className="p-2">{event.actor_name}</td><td className="p-2">{event.old_reference}</td><td className="p-2">{event.new_reference}</td><td className="whitespace-pre-wrap p-2">{event.reason}</td></tr>)}
            </tbody></table></div>
            {events.data.length === 0 && <p>No reference corrections found.</p>}
            <nav aria-label="History pages" className="flex gap-3">{events.links.map((link, i) => link.url ? <Link key={i} href={link.url} className={link.active ? 'font-bold' : 'underline'}>{link.label.replace(/&laquo;|&raquo;/g, '')}</Link> : <span key={i}>{link.label.replace(/&laquo;|&raquo;/g, '')}</span>)}</nav>
        </div>
    </AppLayout>;
}
