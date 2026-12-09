import AppLayout from '@/layouts/app-layout';
import { cleanForSave, emptyEstimate, emptyRow, formatCents, lineAmount, type EstimateForm, type EstimateRow } from '@/lib/estimate-form';
import { Head, router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

type Assignment = {
    id: number;
    year: number;
    activity_number: string;
    description: string;
    office_code: string;
    office_name: string;
    office_id: number;
    available_cents: string | null;
};
type OfficeTemplate = { circular_number: string; circular_paragraph: string; sections: EstimateForm['sections']; prepared_text?: string; recommended_text?: string; approved_text?: string };
type Props = { assignments: Assignment[]; officeTemplates?: Record<string, OfficeTemplate>; defaultCircularParagraph: string; defaultOfficeName?: string; fundOptions?: { code: string; name: string }[]; voteOptions?: { code: string; description: string }[]; editEstimate?: { id: number; reference: string; form: EstimateForm } };
type HeaderField = Exclude<keyof Omit<EstimateForm, 'sections' | 'total_in_cents' | 'incomplete'>, 'cash_expense' | 'cheque_expense' | 'circular_number'>;
const input = 'w-full min-w-0 rounded border border-input bg-background px-2 py-1.5 text-sm';
const cell = 'border border-border p-1.5 align-top';

export default function CreateEstimate({ assignments, defaultCircularParagraph, editEstimate, officeTemplates = {}, defaultOfficeName = '', fundOptions = [], voteOptions = [] }: Props) {
    const [form, setForm] = useState<EstimateForm>(() => editEstimate?.form ?? { ...emptyEstimate(defaultCircularParagraph), office_address: defaultOfficeName });
    const [assignment, setAssignment] = useState('');
    const selectedAssignment = assignments.find(
        (item) => String(item.id) === assignment
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const total = form.sections.reduce((sum, group) => sum + group.rows.reduce((n, row) => n + (lineAmount(row) ?? 0n), 0n), 0n);
    const incomplete = form.sections.some((group) => group.rows.some((row) => row.mode === 'calculated' && !!(row.quantity || row.people) && lineAmount(row) === null));
    function header(key: HeaderField, value: string) { setForm((current) => ({ ...current, [key]: value })); }
    function rowChange(group: number, index: number, change: Partial<EstimateRow>) {
        setForm((current) => ({ ...current, sections: current.sections.map((section, i) => i !== group ? section : { ...section, rows: section.rows.map((row, j) => j !== index ? row : { ...row, ...change }) }) }));
    }
    function selectAssignment(value: string) {
        if (assignment && assignment !== value && !window.confirm('Changing office loads its template and replaces the current sections and signature labels. Continue?')) return;
        setAssignment(value);
        const selected = assignments.find((item) => String(item.id) === value);
        const template = selected && officeTemplates[String(selected.office_id)];
        const base = emptyEstimate(defaultCircularParagraph);
        setForm((current) => ({ ...current, sections: template?.sections ?? base.sections, circular_paragraph: template?.circular_paragraph ?? base.circular_paragraph, circular_number: template?.circular_number ?? '', prepared_text: template?.prepared_text ?? base.prepared_text, recommended_text: template?.recommended_text ?? base.recommended_text, approved_text: template?.approved_text ?? base.approved_text }));
    }
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault(); setErrors({});
        const payload = { form: cleanForSave(form), aip_activity_office_id: assignment };
        const options = { onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: (value: Record<string, string>) => setErrors(value) };
        if (editEstimate) router.put(`/estimates/${editEstimate.id}`, payload, options);
        else router.post('/estimates', payload, options);
    }
    const field = (label: string, key: HeaderField, multiline = false) => <label className="grid gap-1 text-sm"><span>{label}</span>{multiline ?
        <textarea className={input} value={form[key]} onChange={(e) => header(key, e.target.value)} /> :
        <input className={input} value={form[key]} onChange={(e) => header(key, e.target.value)} />}</label>;
    return <AppLayout breadcrumbs={[{ title: 'Estimates', href: '/estimates' }, { title: editEstimate ? 'Edit draft' : 'Create draft', href: editEstimate ? `/estimates/${editEstimate.id}/edit` : '/estimates/create' }]}>
        <Head title={editEstimate ? 'Edit estimate draft' : 'Create estimate draft'} />
        <form onSubmit={submit} className="mx-auto max-w-screen-2xl space-y-5 p-4 md:p-6">
            <h1 className="text-center text-2xl font-semibold">ඇස්තමේන්තුව / Estimate</h1>
            <p className="text-center text-sm text-muted-foreground">Draft · Rates are examples from the supplied spreadsheet and can be changed · Section names and descriptions can be edited</p>
            {editEstimate ? <p>Reference: {editEstimate.reference}</p> : <label className="block text-sm">AIP activity and responsible office<select className={`${input} mt-1`} value={assignment} required onChange={(e) => selectAssignment(e.target.value)}><option value="">Select an activity and office</option>{assignments.map((item) => <option key={item.id} value={item.id}>{item.year} — {item.activity_number} — {item.description} — {item.office_code} — {item.office_name}</option>)}</select></label>}
            {!editEstimate && assignments.length === 0 && <p>No eligible activity-office assignments in an open year are available.</p>}
            {!editEstimate && selectedAssignment && (
                <div className="rounded border border-border bg-muted/30 p-3">
                    {selectedAssignment.available_cents === null ? (
                        <p role="status" className="text-red-600">
                            No allocation has been entered for this activity and office.
                            An estimate cannot be saved until an allocation is available.
                        </p>
                    ) : (
                        <>
                            <p role="status">
                                Available activity balance: Rs.{' '}
                                {formatCents(BigInt(selectedAssignment.available_cents))}
                            </p>

                            {total > BigInt(selectedAssignment.available_cents) && (
                                <p role="alert" className="mt-2 font-medium text-red-600">
                                    The estimate total exceeds the available activity balance.
                                    Reduce the estimate amount before saving.
                                </p>
                            )}
                        </>
                    )}
                </div>
            )}
            <div className="grid gap-3 md:grid-cols-2 lg:grid-cols-4">
                {field('මාතෘකාව / Programme title', 'title')}{field('මගේ අංකය / Letter reference', 'letter_reference')}<label className="grid gap-1 text-sm">ලිපියේ දිනය / Document date<input className={input} type={form.document_date && !/^\d{4}-\d{2}-\d{2}$/.test(form.document_date) ? 'text' : 'date'} value={form.document_date} onChange={(e) => header('document_date', e.target.value)} /></label>{field('කාර්යාලය හා ලිපිනය / Office and address', 'office_address')}
                <label className="grid gap-1 text-sm">අරමුදල් / Fund<input className={input} list="estimate-funds" value={form.fund} onChange={(e) => header('fund', e.target.value)} /><datalist id="estimate-funds">{fundOptions.map((item) => <option key={item.code} value={`${item.code} — ${item.name}`} />)}</datalist></label>
                <label className="grid gap-1 text-sm">වැය ශීර්ෂය / Vote<input className={input} list="estimate-votes" value={form.vote} onChange={(e) => header('vote', e.target.value)} /><datalist id="estimate-votes">{voteOptions.map((item) => <option key={item.code} value={`${item.code} — ${item.description}`} />)}</datalist></label>{field('ස්ථානය / Location', 'location')}{field('දිනය / Programme date(s)', 'event_dates')}
            </div>
            <p className="text-sm text-muted-foreground">Check the example rates, then enter days or hours and the number of people. For another expense, select “Manual” and enter the amount. Scroll sideways on a small screen.</p>
            <div className="overflow-x-auto rounded border border-border">
            <table className="w-full min-w-[900px] border-collapse text-sm">
                <thead><tr className="bg-muted"><th className={`${cell} w-12`}>No.</th><th className={`${cell} min-w-72 text-left`}>විස්තරය / Description</th><th className={`${cell} w-28`}>Rate (Rs.)</th><th className={`${cell} w-24`}>Days / hours</th><th className={`${cell} w-24`}>People</th><th className={`${cell} w-36`}>Amount (Rs.)</th><th className={`${cell} w-28`}>Action</th></tr></thead>
                {form.sections.map((group, gi) => <tbody key={gi}>
                    <tr className="bg-muted/50"><th className={cell}>{gi + 1}</th><td className={cell} colSpan={5}><label className="sr-only" htmlFor={`section-${gi}`}>Section {gi + 1} title</label><textarea id={`section-${gi}`} rows={Math.max(2, Math.ceil(group.title.length / 75))} className={`${input} font-semibold`} required maxLength={255} value={group.title} onChange={(e) => setForm((current) => ({ ...current, sections: current.sections.map((item, i) => i === gi ? { ...item, title: e.target.value } : item) }))} /></td><td className={cell}><button type="button" className="underline disabled:opacity-40" disabled={form.sections.length === 1} onClick={() => setForm((current) => ({ ...current, sections: current.sections.filter((_, i) => i !== gi) }))}>Remove section</button></td></tr>
                    {group.rows.map((row, ri) => <tr key={ri}>
                        <td className={`${cell} text-center`}>{gi + 1}.{ri + 1}</td>
                        <td className={cell}><label className="sr-only" htmlFor={`description-${gi}-${ri}`}>Description {gi + 1}.{ri + 1}</label><textarea id={`description-${gi}-${ri}`} rows={Math.max(2, Math.ceil(row.description.length / 45))} className={input} required maxLength={1000} value={row.description} onChange={(e) => rowChange(gi, ri, { description: e.target.value })} /></td>
                        <td className={cell}>{row.mode === 'calculated' ? <input aria-label={`Rate for ${row.description}`} className={input} inputMode="decimal" value={row.rate} onChange={(e) => rowChange(gi, ri, { rate: e.target.value })} /> : '—'}</td>
                        <td className={cell}>{row.mode === 'calculated' ? <input aria-label={`Days or hours for ${row.description}`} className={input} inputMode="decimal" value={row.quantity} onChange={(e) => rowChange(gi, ri, { quantity: e.target.value })} /> : '—'}</td>
                        <td className={cell}>{row.mode === 'calculated' ? <input aria-label={`People for ${row.description}`} className={input} inputMode="numeric" value={row.people} onChange={(e) => rowChange(gi, ri, { people: e.target.value })} /> : '—'}</td>
                        <td className={`${cell} text-right`}>{row.mode === 'manual' ? <input aria-label={`Manual amount for ${row.description}`} className={input} inputMode="decimal" value={row.manual} onChange={(e) => rowChange(gi, ri, { manual: e.target.value })} /> : lineAmount(row) === null ? '—' : formatCents(lineAmount(row)!)}</td>
                        <td className={cell}><label className="sr-only" htmlFor={`mode-${gi}-${ri}`}>Amount method</label><select id={`mode-${gi}-${ri}`} className={input} value={row.mode} onChange={(e) => rowChange(gi, ri, { mode: e.target.value as EstimateRow['mode'] })}><option value="calculated">Calculate</option><option value="manual">Manual</option></select><button type="button" className="mt-2 underline disabled:opacity-40" disabled={group.rows.length === 1} onClick={() => setForm((current) => ({ ...current, sections: current.sections.map((item, i) => i === gi ? { ...item, rows: item.rows.filter((_, j) => j !== ri) } : item) }))}>Remove row</button></td>
                    </tr>)}
                    <tr><td className={cell} colSpan={4}><button type="button" className="underline" onClick={() => setForm((current) => ({ ...current, sections: current.sections.map((item, i) => i === gi ? { ...item, rows: [...item.rows, emptyRow()] } : item) }))}>+ Add row</button></td><th className={`${cell} text-right`}>Subtotal</th><td className={`${cell} text-right`}>{formatCents(group.rows.reduce((sum, row) => sum + (lineAmount(row) ?? 0n), 0n))}</td><td className={cell} /></tr>
                </tbody>)}
                <tfoot><tr className="bg-muted font-semibold"><td className={cell} colSpan={5}>මුළු එකතුව / Total (Rs.)</td><td className={`${cell} text-right`}>{formatCents(total)}</td><td className={cell} /></tr></tfoot>
            </table></div>
            <button type="button" className="underline" onClick={() => setForm((current) => ({ ...current, sections: [...current.sections, { title: '', rows: [emptyRow()] }] }))}>+ Add section</button>
            <div className="grid gap-3 md:grid-cols-2">{(['cash_expense', 'cheque_expense'] as const).map((key) => <label key={key} className="grid gap-1 text-sm">{key === 'cash_expense' ? 'මුදලින් වියදම / Cash expense (Rs.)' : 'චෙක් මඟින් වියදම / Cheque expense (Rs.)'}<input className={input} inputMode="decimal" value={form[key] ?? ''} onChange={(e) => setForm((current) => ({ ...current, [key]: e.target.value }))} /></label>)}</div>
            <p className="text-sm text-muted-foreground">Cash and cheque amounts are entered separately; check that they match the estimate total.</p>
            {incomplete && <p className="text-sm">Incomplete calculated rows are excluded from the total.</p>}
            <label className="grid gap-1 text-sm">Circular number<input className={input} maxLength={255} value={form.circular_number ?? ''} onChange={(e) => setForm((current) => ({ ...current, circular_number: e.target.value }))} /></label>
            {field('Circular statement', 'circular_paragraph', true)}
            <p className="text-sm text-muted-foreground">The following fields are draft text only; they do not record a signature or approval.</p>
            <div className="grid gap-3 md:grid-cols-3">
                <div className="space-y-2">{field('Prepared by', 'prepared_text')}{field('Date', 'prepared_date')}</div>
                <div className="space-y-2">{field('Recommended by', 'recommended_text')}{field('Date', 'recommended_date')}</div>
                <div className="space-y-2">{field('Approval block', 'approved_text')}{field('Date', 'approved_date')}</div>
            </div>
            {Object.entries(errors).map(([key, value]) => <p role="alert" key={key} className="text-red-600">{value}</p>)}
            <button className="rounded bg-primary px-5 py-2 text-primary-foreground disabled:opacity-50" disabled={busy || (!editEstimate && assignments.length === 0)}>{busy ? 'Saving...' : 'Save draft'}</button>
        </form>
    </AppLayout>;
}
