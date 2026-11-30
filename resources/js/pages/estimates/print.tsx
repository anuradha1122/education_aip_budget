import { formatCents, type EstimateForm } from '@/lib/estimate-form';
import { Head, Link } from '@inertiajs/react';

type Props = { estimate: { id: number; reference: string | null; activity_number: string | null }; form: EstimateForm };
const amount = (value?: string | null) => value == null ? '' : formatCents(BigInt(value));
export default function PrintEstimate({ estimate, form }: Props) {
    return <><Head title={estimate.reference || 'Estimate'} />
        <style>{`
            @media print { @page { size: 8.5in 14in; margin: 6mm; } .print-actions { display: none !important; } body { color: #000 !important; background: #fff !important; margin: 0; } .estimate-sheet { max-width: none !important; width: 100%; padding: 0 !important; } }
            .estimate-sheet { font-family: 'Noto Sans Sinhala', 'Noto Sans Tamil', 'Nirmala UI', sans-serif; color: #000; background: #fff; max-width: 8.2in; margin: auto; padding: 6px; font-size: 10pt; line-height: 1.15; }
            .estimate-sheet table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9pt; line-height: 1.12; }
            .estimate-sheet th, .estimate-sheet td { border: 1px solid #000; padding: 0 2px; vertical-align: middle; overflow-wrap: anywhere; white-space: pre-wrap; }
            .estimate-sheet tr { break-inside: avoid; } .estimate-sheet thead { display: table-header-group; }
            .estimate-sheet .rotated { writing-mode: vertical-rl; transform: rotate(180deg); margin: auto; white-space: normal; height: 64px; overflow-wrap: anywhere; } .estimate-sheet .numeric { text-align: right; } .estimate-sheet .section { font-weight: bold; }
            .estimate-sheet .letter { display: grid; grid-template-columns: 1fr 1fr; gap: 12px 28px; }
            .estimate-sheet .header { display: grid; grid-template-columns: 1fr 1fr; gap: 5px 28px; margin: 8px 0; }
            .estimate-sheet .sign-row { display: grid; grid-template-columns: 1fr 1fr; gap: 35px; margin-top: 16px; break-inside: avoid; }
            .estimate-sheet .line { border-top: 1px dotted #000; text-align: center; padding-top: 3px; white-space: pre-wrap; }
        `}</style>
        <div className="print-actions" style={{ padding: 16, display: 'flex', gap: 16 }}><Link href={`/estimates/${estimate.id}`}>Back to estimate</Link><button type="button" onClick={() => window.print()}>Print / Save as PDF</button></div>
        <main className="estimate-sheet">
            <div className="letter"><div style={{ border: '1px solid #000', minHeight: 42, padding: 6, whiteSpace: 'pre-wrap' }}>{form.title || '\u00a0'}</div><div style={{ whiteSpace: 'pre-wrap' }}>මගේ අංකය : {form.letter_reference || '........................................'}<br />{form.office_address || '........................................................'}<br />{form.document_date || '........................................................'}</div></div>
            <div className="header"><div>අරමුදල : {form.fund || '........................................'}</div><div>වැය ශීර්ෂය : {form.vote || '........................................'}</div><div>ස්ථානය : {form.location || '........................................'}</div><div>ක්‍රියාකාරකම් අංකය : {estimate.activity_number || '........................................'}</div><div>දිනය : {form.event_dates || '........................................'}</div><div>ඇස්තමේන්තු අංකය : {estimate.reference || '........................................'}</div></div>
            <table><colgroup><col style={{ width: '4.5%' }} /><col style={{ width: '4%' }} /><col style={{ width: '43%' }} /><col style={{ width: '8%' }} /><col style={{ width: '7%' }} /><col style={{ width: '7%' }} /><col style={{ width: '13%' }} /><col style={{ width: '13.5%' }} /></colgroup><thead><tr><th>අ.අ.</th><th colSpan={2}>විස්තරය</th><th><div className="rotated">අනුමත දීමනාව රුපියල්</div></th><th><div className="rotated">දින ගණන / පැය ගණන</div></th><th><div className="rotated">පුද්ගල සංඛ්‍යාව</div></th><th><div className="rotated">ඇස්තමේන්තු වියදම රුපියල්</div></th><th><div className="rotated">වියදම් එකතුව</div></th></tr></thead><tbody>
                {form.sections.map((section, i) => <FragmentSection key={i} section={section} index={i} />)}
                <tr className="section"><td colSpan={7}>මුළු එකතුව{form.incomplete ? ' — අසම්පූර්ණ පේළි ඇතුළත් නොවේ' : ''}</td><td className="numeric">{amount(form.total_in_cents)}</td></tr>
            </tbody></table>
            <p>මුදලින් වියදම : {form.cash_expense || '................................'}　 චෙක් මඟින් වියදම : {form.cheque_expense || '................................'}</p>
            <p style={{ whiteSpace: 'pre-wrap' }}>{form.circular_paragraph || ''}</p>
            <div className="sign-row"><div>දිනය : {form.prepared_date || '........................................'}</div><div className="line">{form.prepared_text || '\u00a0'}</div></div>
            <div className="sign-row"><div>දිනය : {form.recommended_date || '........................................'}</div><div className="line">{form.recommended_text || '\u00a0'}</div></div>
            <div className="sign-row"><div>දිනය : {form.approved_date || '........................................'}</div><div className="line">{form.approved_text || '\u00a0'}</div></div>
        </main></>;
}
function splitRowLabel(description: string, index: number): { label: string; description: string } {
    const match = description.match(/^\s*((?:i{1,3}|iv|v(?:i{1,3})?|ix|xi)\.?)\s+([\s\S]+)$/i);
    return match ? { label: match[1], description: match[2] } : { label: String(index + 1), description };
}
function FragmentSection({ section, index }: { section: EstimateForm['sections'][number]; index: number }) {
    const singleLine = section.rows.length === 1 && section.rows[0].description === section.title;
    const number = index + 1;
    if (singleLine) {
        const row = section.rows[0];
        return <tr><td>{number}</td><td colSpan={2} className="section">{row.description}</td><td className="numeric">{row.mode === 'manual' ? '' : row.rate || ''}</td><td className="numeric">{row.mode === 'manual' ? '' : row.quantity || ''}</td><td className="numeric">{row.mode === 'manual' ? '' : row.people || ''}</td><td className="numeric">{amount(row.amount_in_cents)}</td><td className="numeric">{amount(row.amount_in_cents)}</td></tr>;
    }
    return <><tr className="section"><td rowSpan={section.rows.length + 1}>{number}</td><td colSpan={2}>{section.title}</td><td /><td /><td /><td /><td /></tr>{section.rows.map((row, i) => <tr key={i}><td>{splitRowLabel(row.description, i).label}</td><td>{splitRowLabel(row.description, i).description}</td><td className="numeric">{row.mode === 'manual' ? '' : row.rate || ''}</td><td className="numeric">{row.mode === 'manual' ? '' : row.quantity || ''}</td><td className="numeric">{row.mode === 'manual' ? '' : row.people || ''}</td><td className="numeric">{amount(row.amount_in_cents)}</td><td className="numeric">{amount(row.amount_in_cents)}</td></tr>)}</>;
}
