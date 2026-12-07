import AppLayout from '@/layouts/app-layout';
import { emptyEstimate, emptyRow, type EstimateRow, type EstimateSection } from '@/lib/estimate-form';
import { Head, router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type Template = { circular_number: string; circular_paragraph: string; sections: EstimateSection[]; prepared_text: string; recommended_text: string; approved_text: string };
type Props = { offices: { id: number; code: string; name: string }[]; officeId: number | null; template: Template | null; revision: number };
const input = 'w-full rounded border bg-background p-2';
export default function OfficeEstimateTemplate({ offices, officeId, template, revision }: Props) {
    const defaults = emptyEstimate('');
    const initial: Template = { circular_number: '', circular_paragraph: '', sections: defaults.sections, prepared_text: defaults.prepared_text, recommended_text: defaults.recommended_text, approved_text: defaults.approved_text, ...template };
    const { data, setData, put, processing, errors, recentlySuccessful } = useForm({ revision, template: initial });
    function rowChange(gi: number, ri: number, values: Partial<EstimateRow>) {
        setData('template', { ...data.template, sections: data.template.sections.map((section, i) => i !== gi ? section : { ...section, rows: section.rows.map((row, j) => j === ri ? { ...row, ...values } : row) }) });
    }
    function submit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        if (officeId && window.confirm('This changes the template for new estimates in the selected office. Save?')) put(`/estimate-templates/${officeId}`, { onSuccess: () => window.location.assign(`/estimate-templates?office=${officeId}`) });
    }
    return <AppLayout breadcrumbs={[{ title: 'Estimate templates', href: '/estimate-templates' }]}><Head title="Office estimate template" />
        <div className="space-y-4 p-4 md:p-6"><h1 className="text-2xl font-semibold">Office estimate template</h1>
        <p>Changes apply to new estimates in the selected office. Existing drafts remain unchanged.</p>
        <label className="block">Office<select className={`${input} mt-1`} value={officeId ?? ''} onChange={(e) => { if (e.target.value && (!officeId || window.confirm('Switch office? Unsaved changes will be lost.'))) router.get('/estimate-templates', { office: e.target.value }, { preserveState: false }); }}><option value="">Select an office</option>{offices.map((office) => <option key={office.id} value={office.id}>{office.code} — {office.name}</option>)}</select></label>
        {officeId && <form onSubmit={submit} className="space-y-4"><p>Revision: {revision}</p>
        <label className="block">Circular number<input className={input} maxLength={255} value={data.template.circular_number} onChange={(e) => setData('template', { ...data.template, circular_number: e.target.value })} /></label>
        <label className="block">Circular statement<textarea className={input} rows={4} maxLength={10000} value={data.template.circular_paragraph} onChange={(e) => setData('template', { ...data.template, circular_paragraph: e.target.value })} /></label>
        <section className="space-y-2 rounded border p-3"><h2 className="font-semibold">Signature labels for new estimates</h2>
        {([['Prepared by', 'prepared_text'], ['Recommended by', 'recommended_text'], ['Approved by', 'approved_text']] as const).map(([label, key]) => <label className="block" key={key}>{label}<textarea className={input} maxLength={1000} value={data.template[key]} onChange={(e) => setData('template', { ...data.template, [key]: e.target.value })} /></label>)}
        </section>
        {data.template.sections.map((section, gi) => <section key={gi} className="space-y-2 rounded border p-3"><label className="block">Section {gi + 1}<textarea className={input} required maxLength={255} value={section.title} onChange={(e) => setData('template', { ...data.template, sections: data.template.sections.map((item, i) => i === gi ? { ...item, title: e.target.value } : item) })} /></label>
        {section.rows.map((row, ri) => <div key={ri} className="grid gap-2 rounded border p-2 md:grid-cols-[1fr_12rem_auto]"><label>Description<textarea className={input} rows={Math.max(2, Math.ceil(row.description.length / 45))} required maxLength={1000} value={row.description} onChange={(e) => rowChange(gi, ri, { description: e.target.value })} /></label><div><label>Amount method<select className={input} value={row.mode} onChange={(e) => rowChange(gi, ri, { mode: e.target.value as EstimateRow['mode'] })}><option value="calculated">Calculated</option><option value="manual">Manual</option></select></label><label>{row.mode === 'manual' ? 'Example amount (Rs.)' : 'Example rate (Rs.)'}<input className={input} inputMode="decimal" value={row.mode === 'manual' ? row.manual : row.rate} onChange={(e) => rowChange(gi, ri, row.mode === 'manual' ? { manual: e.target.value } : { rate: e.target.value })} /></label></div><button className="underline disabled:opacity-40" type="button" disabled={section.rows.length === 1} onClick={() => setData('template', { ...data.template, sections: data.template.sections.map((item, i) => i === gi ? { ...item, rows: item.rows.filter((_, j) => j !== ri) } : item) })}>Remove row</button></div>)}
        <button className="underline" type="button" onClick={() => setData('template', { ...data.template, sections: data.template.sections.map((item, i) => i === gi ? { ...item, rows: [...item.rows, emptyRow()] } : item) })}>+ Add row</button>{' '}<button className="underline disabled:opacity-40" type="button" disabled={data.template.sections.length === 1} onClick={() => setData('template', { ...data.template, sections: data.template.sections.filter((_, i) => i !== gi) })}>Remove section</button></section>)}
        <button className="underline" type="button" onClick={() => setData('template', { ...data.template, sections: [...data.template.sections, { title: '', rows: [emptyRow()] }] })}>+ Add section</button>
        {Object.entries(errors).map(([key, value]) => <p role="alert" className="text-red-600" key={key}>{String(value)}</p>)}
        <div><button type="submit" disabled={processing} className="rounded bg-primary px-4 py-2 text-primary-foreground disabled:opacity-50">{processing ? 'Saving...' : 'Save office template'}</button></div>
        {recentlySuccessful && <p role="status">Office template saved.</p>}</form>}</div></AppLayout>;
}
