import AppLayout from '@/layouts/app-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

type Entry = { id: number; year: number; financial_year_id: number; vote_id: number; fund_id: number; office: string; activity_number: string; description: string; vote: string; fund: string; amount: string | null; revision: number | null };
type Transfer = { id: number; amount: string; reason: string; created_at: string; actor: string | null; source_activity: string; source_office: string; destination_activity: string; destination_office: string };
type Props = { search: string; links: Entry[]; transfers: { data: Transfer[]; links: { url: string | null; label: string; active: boolean }[] } };

export default function AllocationTransfers({ links, transfers, search }: Props) {
    const [searchText, setSearchText] = useState(search);
    const { data, setData, post, processing, errors, reset } = useForm({ source_id: '', destination_id: '', amount: '', reason: '', source_revision: 0, destination_revision: 0 });
    const source = links.find((e) => String(e.id) === data.source_id);
    const destinations = source ? links.filter((e) => e.id !== source.id && e.financial_year_id === source.financial_year_id && e.vote_id === source.vote_id && e.fund_id === source.fund_id) : [];
    const label = (e: Entry) => `${e.year} — ${e.office} — ${e.activity_number} — ${e.description} — ${e.vote}/${e.fund} — ${e.amount === null ? 'Not entered' : `Rs. ${e.amount}`}`;
    function submit(event: FormEvent<HTMLFormElement>) { event.preventDefault(); post('/aip-allocation-transfers', { onSuccess: () => reset() }); }
    return <AppLayout breadcrumbs={[{ title: 'AIP activities', href: '/aip-activities' }, { title: 'Allocation transfers', href: '/aip-allocation-transfers' }]}><Head title="Allocation transfers" /><div className="space-y-5 p-4 md:p-6">
        <h1 className="text-2xl font-semibold">Allocation transfers</h1><p>Transfer between activities with the same financial year, vote and fund.</p>
        <form onSubmit={submit} className="max-w-3xl space-y-4 rounded border p-4">
            <label className="block">Source<select required value={data.source_id} className="mt-1 block w-full rounded border bg-background p-2" onChange={(event) => { const item = links.find((e) => String(e.id) === event.target.value); setData({ ...data, source_id: event.target.value, source_revision: item?.revision ?? 0, destination_id: '', destination_revision: 0 }); }}><option value="">Select source</option>{links.filter((e) => e.amount !== null).map((e) => <option key={e.id} value={e.id}>{label(e)}</option>)}</select></label>
            <label className="block">Destination<select required value={data.destination_id} className="mt-1 block w-full rounded border bg-background p-2" onChange={(event) => { const item = destinations.find((e) => String(e.id) === event.target.value); setData({ ...data, destination_id: event.target.value, destination_revision: item?.revision ?? 0 }); }}><option value="">Select destination</option>{destinations.map((e) => <option key={e.id} value={e.id}>{label(e)}</option>)}</select></label>
            <label className="block">Amount (Rs.)<input required inputMode="decimal" value={data.amount} onChange={(e) => setData('amount', e.target.value)} className="mt-1 block w-full rounded border bg-background p-2" /></label>
            <label className="block">Reason<textarea required maxLength={2000} value={data.reason} onChange={(e) => setData('reason', e.target.value)} className="mt-1 block w-full rounded border bg-background p-2" /></label>
            {Object.entries(errors).map(([key, value]) => <p key={key} role="alert" className="text-red-600">{value}</p>)}
            <button disabled={processing} className="rounded bg-primary px-4 py-2 text-primary-foreground disabled:opacity-50">{processing ? 'Saving...' : 'Transfer allocation'}</button>
        </form>
        <h2 className="text-lg font-semibold">Transfer history</h2><a href={`/aip-allocation-transfers/export${search ? `?search=${encodeURIComponent(search)}` : ''}`} className="underline">Download Excel</a>
        <form onSubmit={(e) => { e.preventDefault(); router.get('/aip-allocation-transfers', { search: searchText }, { preserveState: true }); }} className="flex flex-wrap gap-2"><label><span className="sr-only">Search transfer history</span><input value={searchText} onChange={(e) => setSearchText(e.target.value)} placeholder="Activity number, office or reason" className="rounded border bg-background p-2" /></label><button type="submit" className="rounded border px-3 py-2">Search</button><Link href="/aip-allocation-transfers" onClick={() => setSearchText('')} className="rounded border px-3 py-2">Clear</Link></form>{transfers.data.length === 0 ? <p>No transfers recorded.</p> : <div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr><th>Date</th><th>From</th><th>To</th><th>Amount</th><th>Reason</th><th>Administrator</th></tr></thead><tbody>{transfers.data.map((t) => <tr key={t.id} className="border-t"><td>{t.created_at}</td><td>{t.source_office} — {t.source_activity}</td><td>{t.destination_office} — {t.destination_activity}</td><td>{t.amount}</td><td>{t.reason}</td><td>{t.actor ?? 'Unknown'}</td></tr>)}</tbody></table></div>}
        <nav className="flex gap-2">{transfers.links.map((link, i) => link.url ? <Link key={i} href={link.url} className="rounded border px-3 py-2" aria-current={link.active ? 'page' : undefined}>{link.label.replace(/&laquo;|&raquo;/g, '').trim()}</Link> : <span key={i} className="rounded border px-3 py-2 opacity-50">{link.label.replace(/&laquo;|&raquo;/g, '').trim()}</span>)}</nav><Link href="/aip-activities" className="underline">Back to AIP activities</Link>
    </div></AppLayout>;
}
