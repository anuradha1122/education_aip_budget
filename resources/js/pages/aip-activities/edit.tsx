import AppLayout from '@/layouts/app-layout';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type Activity = { id: number; year: number; activity_number: string; description: string; level: string | null; location: string | null; is_closed: boolean | number };
export default function EditActivity({ activity }: { activity: Activity }) {
    const form = useForm({ description: activity.description, level: activity.level ?? '', location: activity.location ?? '',
        original_description: activity.description, original_level: activity.level ?? '', original_location: activity.location ?? '' });
    function submit(event: FormEvent<HTMLFormElement>) { event.preventDefault(); form.put(`/aip-activities/${activity.id}`); }
    return <AppLayout breadcrumbs={[{ title: 'AIP activities', href: '/aip-activities' }, { title: 'Edit activity', href: `/aip-activities/${activity.id}/edit` }]}>
        <Head title="Edit activity" /><div className="space-y-4 p-4 md:p-6"><h1 className="text-2xl font-semibold">Edit activity</h1>
        <p>Financial year: {activity.year} · Activity number: {activity.activity_number}</p>
        <p>This activity is shared. Changes apply to all linked offices.</p>
        {Boolean(activity.is_closed) && <p role="alert">This financial year is closed. Reopen it before making changes.</p>}
        <form onSubmit={submit} className="max-w-3xl space-y-4 rounded border p-4">
        <label className="block">Activity description<textarea className="mt-1 block w-full rounded border bg-background p-2" value={form.data.description} onChange={e => form.setData('description', e.target.value)} required /></label>{form.errors.description && <p role="alert" className="text-red-600">{form.errors.description}</p>}
        <label className="block">Programme level<input className="mt-1 block w-full rounded border bg-background p-2" value={form.data.level} onChange={e => form.setData('level', e.target.value)} maxLength={255} /></label>{form.errors.level && <p role="alert">{form.errors.level}</p>}
        <label className="block">Physical location<input className="mt-1 block w-full rounded border bg-background p-2" value={form.data.location} onChange={e => form.setData('location', e.target.value)} maxLength={255} /></label>{form.errors.location && <p role="alert">{form.errors.location}</p>}
        <button className="rounded bg-primary px-4 py-2 text-primary-foreground disabled:opacity-50" disabled={form.processing || Boolean(activity.is_closed)}>Save changes</button>
        </form><Link className="underline" href="/aip-activities">Back to AIP activities</Link></div></AppLayout>;
}
