import AppLayout from '@/layouts/app-layout';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type Props = { link: { id: number; activity_number: string; description: string; year: number; is_closed: boolean | number; office_name: string; amount: string | null; revision: number | null }; events: { old_amount: string | null; new_amount: string | null; created_at: string; actor: string | null }[] };
export default function Allocation({ link, events }: Props) {
    const { data, setData, put, processing, errors } = useForm({ amount: link.amount ?? '', revision: link.revision ?? 0 });
    function submit(e: FormEvent) { e.preventDefault(); put(`/aip-activity-offices/${link.id}/allocation`, { onSuccess: () => window.location.reload() }); }
    return <AppLayout breadcrumbs={[{ title: 'Activity offices', href: '/aip-activity-offices' }, { title: 'Allocation', href: `/aip-activity-offices/${link.id}/allocation` }]}><Head title="Activity allocation" /><div className="space-y-4 p-4"><h1 className="text-2xl font-semibold">Activity allocation</h1><p>{link.year} — {link.office_name} — {link.activity_number} — {link.description}</p>
    <form onSubmit={submit} className="space-y-3"><label className="block">Allocation (Rs.)<input className="block rounded border bg-background p-2" inputMode="decimal" value={data.amount} onChange={(e) => setData('amount', e.target.value)} /></label><p>Leave blank if not yet entered. Zero is a recorded allocation.</p>{link.is_closed ? <p>Financial year is closed.</p> : <button className="rounded bg-primary px-4 py-2 text-primary-foreground" disabled={processing}>Save allocation</button>}{Object.entries(errors).map(([k,v]) => <p role="alert" className="text-red-600" key={k}>{v}</p>)}</form>
    <h2 className="text-lg font-semibold">History</h2>{events.length ? <table className="w-full text-left"><thead><tr><th>Date</th><th>Changed by</th><th>Previous</th><th>New</th></tr></thead><tbody>{events.map((e,i) => <tr key={i}><td>{e.created_at}</td><td>{e.actor ?? 'Unknown'}</td><td>{e.old_amount ?? 'Not entered'}</td><td>{e.new_amount ?? 'Not entered'}</td></tr>)}</tbody></table> : <p>No changes recorded.</p>}<Link href="/aip-activity-offices" className="underline">Back to activity offices</Link></div></AppLayout>;
}
