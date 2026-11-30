import AppLayout from '@/layouts/app-layout';
import { formatCents, type EstimateForm } from '@/lib/estimate-form';
import { Head, Link } from '@inertiajs/react';

type Props = { estimate: { id: number; reference: string; draft_status: string }; form: EstimateForm; canEdit: boolean };
export default function EstimateDraftShow({ estimate, form, canEdit }: Props) {
    return <AppLayout breadcrumbs={[{ title: 'Estimates', href: '/estimates' }, { title: 'Estimate draft', href: `/estimates/${estimate.id}` }]}>
        <Head title="Estimate draft" /><div className="space-y-5 p-4 md:p-6">
        <h1 className="text-2xl font-semibold">ඇස්තමේන්තුව — Draft</h1>
        <p>Reference: {estimate.reference}</p><p>This is a draft. Text in the signature sections does not constitute approval.</p>
        <div className="flex gap-4"><Link className="underline" href="/estimates">Back to estimates</Link><Link className="underline" href={`/estimates/${estimate.id}/print`}>Print / Save as PDF</Link>{canEdit && <Link className="underline" href={`/estimates/${estimate.id}/edit`}>Edit draft</Link>}</div>
        <div className="grid gap-2 md:grid-cols-2"><p>මාතෘකාව / Title: {form.title}</p><p>මගේ අංකය / Letter reference: {form.letter_reference || '—'}</p>
        <p className="whitespace-pre-wrap">Office and address: {form.office_address || '—'}</p><p>Document date: {form.document_date || '—'}</p>
        <p>අරමුදල් / Fund: {form.fund || '—'}</p><p>වැය ශීර්ෂය / Vote: {form.vote || '—'}</p><p>ස්ථානය / Location: {form.location || '—'}</p><p>දිනය / Programme date(s): {form.event_dates || '—'}</p></div>
        {form.sections.map((group, i) => <section key={i} className="space-y-2"><h2 className="font-semibold">{i + 1}. {group.title}</h2><div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr><th>Description</th><th>Rate (Rs.)</th><th>Days / hours</th><th>People</th><th>Amount (Rs.)</th></tr></thead><tbody>{group.rows.map((row, j) => <tr key={j} className="border-t"><td className="p-2">{row.description}</td><td className="p-2">{row.mode === 'manual' ? 'Manual' : row.rate || '—'}</td><td className="p-2">{row.mode === 'manual' ? '—' : row.quantity || '—'}</td><td className="p-2">{row.mode === 'manual' ? '—' : row.people || '—'}</td><td className="p-2">{row.amount_in_cents == null ? '—' : formatCents(BigInt(row.amount_in_cents))}</td></tr>)}</tbody></table></div><p>Section total: Rs. {formatCents(BigInt(group.subtotal_in_cents ?? '0'))}</p></section>)}
        <p className="font-semibold">මුළු එකතුව / Total: Rs. {formatCents(BigInt(form.total_in_cents ?? '0'))}{form.incomplete && ' (incomplete rows excluded)'}</p>
        <p>මුදලින් වියදම / Cash: {form.cash_expense || '—'} · චෙක් මඟින් වියදම / Cheque: {form.cheque_expense || '—'}</p>
        <p>Circular number: {form.circular_number || '—'}</p>
        <p className="whitespace-pre-wrap">{form.circular_paragraph || 'No circular statement entered.'}</p>
        <div className="grid gap-3 md:grid-cols-3"><p className="whitespace-pre-wrap">Prepared block: {form.prepared_text || '—'}<br />Date: {form.prepared_date || '—'}</p><p className="whitespace-pre-wrap">Recommended block: {form.recommended_text || '—'}<br />Date: {form.recommended_date || '—'}</p><p className="whitespace-pre-wrap">Approval block: {form.approved_text || '—'}<br />Date: {form.approved_date || '—'}</p></div>
        </div></AppLayout>;
}
