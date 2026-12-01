import AppLayout from '@/layouts/app-layout';
import { formatCents, type EstimateForm } from '@/lib/estimate-form';
import { Head, Link, useForm } from '@inertiajs/react';
import { formatSriLankaTime } from '@/lib/sri-lanka-time';

type Event = { id: number; action: string; actor: string; reason: string | null; created_at: string };
type Props = { estimate: { id: number; reference: string; draft_status: string }; form: EstimateForm; canEdit: boolean; canSubmit?: boolean; adminReview?: boolean; canDecide?: boolean; workflowEvents?: Event[] };
export default function EstimateDraftShow({ estimate, form, canEdit, canSubmit, adminReview, canDecide, workflowEvents = [] }: Props) {
    const submission = useForm({});
    const decision = useForm({ decision: 'approve', reason: '' });
    return <AppLayout breadcrumbs={[{ title: 'Estimates', href: '/estimates' }, { title: 'Estimate draft', href: `/estimates/${estimate.id}` }]}>
        <Head title="Estimate draft" /><div className="space-y-5 p-4 md:p-6">
        <h1 className="text-2xl font-semibold">ඇස්තමේන්තුව</h1>
        <p>Reference: {estimate.reference}</p><p>Status: {estimate.draft_status}</p>{estimate.draft_status === 'invalid' && <p role="alert">This draft is invalid because the responsible officer changed.</p>}
        <div className="flex gap-4"><Link className="underline" href={adminReview ? '/estimate-approvals' : '/estimates'}>Back to estimates</Link>{!adminReview && estimate.draft_status !== 'invalid' && <Link className="underline" href={`/estimates/${estimate.id}/print`}>Print / Save as PDF</Link>}{canEdit && <Link className="underline" href={`/estimates/${estimate.id}/edit`}>Edit draft</Link>}</div>
        {canSubmit && <form onSubmit={(e) => { e.preventDefault(); submission.post(`/estimates/${estimate.id}/submit`); }}><button className="rounded border px-3 py-2" disabled={submission.processing}>Submit for approval</button>{(submission.errors as Record<string, string>).decision && <p>{(submission.errors as Record<string, string>).decision}</p>}</form>}
        {canDecide && <form className="space-y-2 rounded border p-3" onSubmit={(e) => { e.preventDefault(); decision.post(`/estimate-approvals/${estimate.id}/decision`); }}><label className="block">Decision <select value={decision.data.decision} onChange={(e) => decision.setData('decision', e.target.value)} className="ml-2 rounded border bg-transparent p-2"><option value="approve" style={{ color: '#111827', backgroundColor: '#ffffff' }}>Approve</option><option value="return" style={{ color: '#111827', backgroundColor: '#ffffff' }}>Return for correction</option></select></label><label className="block">Reason {decision.data.decision === 'return' && '(required)'} <textarea className="block w-full rounded border bg-transparent p-2" value={decision.data.reason} onChange={(e) => decision.setData('reason', e.target.value)} /></label>{decision.errors.reason && <p>{decision.errors.reason}</p>}{decision.errors.decision && <p>{decision.errors.decision}</p>}<button className="rounded border px-3 py-2" disabled={decision.processing}>Save decision</button></form>}
        {workflowEvents.length > 0 && <section><h2 className="font-semibold">Approval history</h2>{workflowEvents.map((event) => <p key={event.id}>{event.action} — {event.actor} — {formatSriLankaTime(event.created_at)}{event.reason && ` — ${event.reason}`}</p>)}</section>}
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
