import AppLayout from '@/layouts/app-layout';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type LinkData = { id: number; year: number; activity_number: string; description: string; office_name: string; officer_id: number | null; subject_id: number | null; is_closed: boolean | number };
type Pair = { officer_id: number; officer_name: string; subject_id: number; subject_code: string; subject_name: string };
export default function CorrectOfficer({ link, pairs }: { link: LinkData; pairs: Pair[] }) {
    const form = useForm({ officer_id: link.officer_id ? String(link.officer_id) : '', subject_id: link.subject_id ? String(link.subject_id) : '', original_officer_id: link.officer_id ? String(link.officer_id) : '', original_subject_id: link.subject_id ? String(link.subject_id) : '' });
    function submit(e: FormEvent<HTMLFormElement>) { e.preventDefault(); form.put(`/aip-activity-offices/${link.id}/correct-officer`); }
    return <AppLayout breadcrumbs={[{ title: 'Activity offices', href: '/aip-activity-offices' }, { title: 'Change responsible officer', href: `/aip-activity-offices/${link.id}/correct-officer` }]}>
        <Head title="Change responsible officer" /><div className="space-y-4 p-4 md:p-6"><h1 className="text-2xl font-semibold">Change responsible officer</h1>
        <p>{link.year} · {link.activity_number} · {link.description} · {link.office_name}</p>
        <p>Changing the officer invalidates drafts for this office activity. Submitted and approved estimates retain their status.</p>
        {Boolean(link.is_closed) && <p role="alert">This financial year is closed. Reopen it before making changes.</p>}
        <form onSubmit={submit} className="max-w-3xl space-y-4 rounded border p-4"><label className="block">Officer and subject
        <select className="mt-1 block w-full rounded border bg-background p-2" required value={form.data.officer_id && form.data.subject_id ? `${form.data.officer_id}:${form.data.subject_id}` : ''} onChange={e => { const [officer, subject] = e.target.value.split(':'); form.setData(data => ({ ...data, officer_id: officer || '', subject_id: subject || '' })); }}>
        <option value="">Select an active officer and subject</option>{pairs.map(pair => <option key={`${pair.officer_id}:${pair.subject_id}`} value={`${pair.officer_id}:${pair.subject_id}`}>{pair.officer_name} (Officer ID: {pair.officer_id}) — {pair.subject_code} {pair.subject_name}</option>)}</select></label>
        {form.errors.officer_id && <p role="alert" className="text-red-600">{form.errors.officer_id}</p>}{form.errors.subject_id && <p role="alert" className="text-red-600">{form.errors.subject_id}</p>}
        <button disabled={form.processing || Boolean(link.is_closed)} className="rounded bg-primary px-4 py-2 text-primary-foreground disabled:opacity-50">Save change</button></form>
        <Link href="/aip-activity-offices" className="underline">Back to activity offices</Link></div></AppLayout>;
}
