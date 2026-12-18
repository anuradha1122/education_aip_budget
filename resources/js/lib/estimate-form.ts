export type EstimateRow = { description: string; mode: 'calculated' | 'manual'; rate: string; quantity: string; people: string; manual: string; amount_in_cents?: string | null };
export type EstimateSection = { title: string; rows: EstimateRow[]; subtotal_in_cents?: string };
export type EstimateForm = {
    programme_type_id?: string | number | null;
    programme_type_name?: string | null;
    programme_start_date?: string | null;
    programme_end_date?: string | null;
    planned_participants?: Partial<
        Record<
            | 'teachers'
            | 'students'
            | 'isas'
            | 'principals'
            | 'officers'
            | 'non_academic'
            | 'community',
            string | number | null
        >
    > | null;
    circular_number?: string; title: string; letter_reference: string; office_address: string; document_date: string;
    fund: string; vote: string; location: string; event_dates: string; circular_paragraph: string;
    cash_expense?: string; cheque_expense?: string;
    prepared_text: string; prepared_date: string; recommended_text: string; recommended_date: string;
    approved_text: string; approved_date: string; sections: EstimateSection[];
    total_in_cents?: string; incomplete?: boolean;
};
export const emptyRow = (description = ''): EstimateRow => ({ description, mode: 'calculated', rate: '', quantity: '', people: '', manual: '' });
const sampleRow = (description: string, rate: string): EstimateRow => ({ ...emptyRow(description), rate });
export const emptyEstimate = (circular: string): EstimateForm => ({
    circular_number: '', title: '', letter_reference: '', office_address: '', document_date: '', fund: '', vote: '', location: '', event_dates: '', circular_paragraph: circular, cash_expense: '', cheque_expense: '',
    prepared_text: 'විෂය අධ්‍යක්ෂ', prepared_date: '', recommended_text: 'සහකාර අධ්‍යාපන අධ්‍යක්ෂ (සංවර්ධන)', recommended_date: '', approved_text: 'කලාප අධ්‍යාපන අධ්‍යක්ෂ', approved_date: '',
    sections: [
        { title: "සහභාගීවන්නන් සඳහා (එකතුව)", rows: [sampleRow("i. නේවාසික", "500"), sampleRow("ii. අනේවාසික", "400"), sampleRow("iii. කණිෂ්ඨ කාර්යය මණ්ඩල", "300")] },
        { title: "සංවිධාන හා මෙහෙයවීම - වැඩමුළු දිනක් සඳහා  (එක් අයකුට පමණි) ", rows: [sampleRow("සංවිධාන හා මෙහෙයවීම - වැඩමුළු දිනක් සඳහා  (එක් අයකුට පමණි) ", "750")] },
        { title: "අධීක්ෂණ :වැඩමුළු දිනක් සඳහා \n(එක් අයෙකුට පමණක් ලෙස)", rows: [sampleRow("අධීක්ෂණ :වැඩමුළු දිනක් සඳහා \n(එක් අයෙකුට පමණක් ලෙස)", "600")] },
        { title: "මූල්‍ය අධීක්ෂණ : වැඩමුළු දිනක් සඳහා (එක් අයෙකුට පමණක් ලෙස)", rows: [sampleRow("මූල්‍ය අධීක්ෂණ : වැඩමුළු දිනක් සඳහා (එක් අයෙකුට පමණක් ලෙස)", "600")] },
        { title: "මධ්‍යස්ථානාධීපති දීමනා වැඩමුළු දිනක් සදහා (එක් අයකුට  පමණි)", rows: [sampleRow("මධ්‍යස්ථානාධීපති දීමනා වැඩමුළු දිනක් සදහා (එක් අයකුට  පමණි)", "450")] },
        { title: "මධ්‍යස්ථාන ගාස්තු (දේශන ශාලා ගාස්තු) ", rows: [sampleRow("මධ්‍යස්ථාන ගාස්තු (දේශන ශාලා ගාස්තු) ", "")] },
        { title: "සහය කාර්යමණ්ඩල සඳහා (උපරිම දෙදෙනෙකු සඳහා පමණයි)  එකතුව", rows: [sampleRow("i. කළමනාකරණ සහකාර   - ආයතන", "450"), sampleRow("ii. කළමනාකරණ සහකාර   -ගිණුම්", "450")] },
        { title: "යතුරු ලේඛක/පරිගණක ක්‍රියාකරු/ලිපි පරිගණක ගත කිරීම", rows: [sampleRow("යතුරු ලේඛක/පරිගණක ක්‍රියාකරු/ලිපි පරිගණක ගත කිරීම", "300")] },
        { title: "කා.කා.ස/කම්කරු සඳහා වැඩමුළු දිනක් සඳහා (එක් අයෙකුට පමණි)", rows: [sampleRow("කා.කා.ස/කම්කරු සඳහා වැඩමුළු දිනක් සඳහා (එක් අයෙකුට පමණි)", "200")] },
        { title: "දේශන දිනකට පැය 03 ක හා සතියට පැය 08 ක උපරිමයට යටත්ව    ( එකතුව)", rows: [sampleRow("i. පිළිගත් විශ්ව විද්‍යාල ජ්‍යෙෂ්ඨ මහාචාර්යවරුන්/මහාචාර්යවරු/කථිකාචාර්ය වරු පැය 1 දීමනාව", "2400"), sampleRow("ii. ශ්‍රී ලංකා පරිපාලන සේවාය හා සමාන්තර දීප ව්‍යාප්ත සේවා වල විශේෂ ශ්‍රේණියේ නිලධාරීන් සඳහා", "2400"), sampleRow("iii. ශ්‍රී ලංකා පරිපාලන සේවාය හා සමාන්තර දීප ව්‍යාප්ත සේවා වල 1 ශ්‍රේණියේ නිලධාරීන් සඳහා", "2000"), sampleRow("IV. ජාතික අධ්‍යාපන ආයතන හා සමාන්තර අධයාපනආයතනවල අධ්‍යක්ෂ හෝ ඊට ඉහළ තනතුරු දරන්නන්හා කථීකාචාර්යවරුන් සඳහා", "2000"), sampleRow("V. ශ්‍රී ලංකා පරිපාලන සේවාය හා සමාන්තර දීප ව්‍යාප්ත සේවා වල ii ශ්‍රේණියේ නිලධාරීන් /ගුරු අධ්‍යාපනඥ සේවයේ ii පන්තියේසඳහා", "1800"), sampleRow("Vi ගුරු අධ්‍යාපනඥ සේවයේ iii  පන්තියේ නිලධාරීන් සදහා", "1600"), sampleRow("Vii සිට, viii ශ්‍රී ලංකා පරිපාලන සේවය හා සමාන්තර දීප ව්‍යාප්ත සේවාවල iiiහා iiiපන්තියේ නිලධාරීන් /ගුරු අධ්‍යාපනඥ සේවයේ iii පන්තියේ", "1600"), sampleRow("ix ඉහත තනතුරු නොදරන උපාධිදාරීන් ", "1400"), sampleRow("XI  අනිකුත් සුදුසුකම් සහිත නිලධාරීන්", "1200")] },
        { title: "ආහාරපාන හා සංග්‍රහ කටයුතු  එකතුව", rows: [sampleRow("i. එක් අයෙකුට එක් දිනක් සඳහා ", "1300"), sampleRow("ii. එක් අයෙකුට එක් දිනක් සඳහා (නේවාසික) ", "2000")] },
        { title: "ලිපි ද්‍රව්‍ය එකතුව", rows: [sampleRow("i.  එක් වැඩමුළුවක සහභාගීවන්නෙකු සදහා ලිපි ද්‍රව්‍ය", "100"), sampleRow("ii. කණ්ඩායම් ක්‍රියාකාරකම් සඳහා අවශ්‍ය  ලිපි ද්‍රව්‍ය", "")] },
        { title: "ඉන්ධන වියදම්  (ධාවනය වන කිලෝමීටර් ගණන .....................)", rows: [sampleRow("ඉන්ධන වියදම්  (ධාවනය වන කිලෝමීටර් ගණන .....................)", "")] },
        { title: "වෙනත්  වියදම් එකතුව(කාරණය පහතින් සඳහන් කරන්න)", rows: [sampleRow("i අනපේක්ෂිත ", ""), sampleRow("ii මල්ටිමීඩියා/ wifi", ""), sampleRow("iii. නේවාසික", ""), sampleRow("iv. සේවා ගාස්තු", "")] },
    ],
});
const scaled = (text: string): bigint | null => {
    const m = /^(\d{1,10})(?:\.(\d{1,2}))?$/.exec(text.trim());
    return m ? BigInt(m[1]) * 100n + BigInt((m[2] ?? '').padEnd(2, '0')) : null;
};
export const formatCents = (value: bigint): string => `${value / 100n}.${String(value % 100n).padStart(2, '0')}`;
export function lineAmount(row: EstimateRow): bigint | null {
    if (row.mode === 'manual') return row.manual.trim() === '' ? null : scaled(row.manual);
    if (!row.rate.trim() || !row.quantity.trim() || !/^\d{1,7}$/.test(row.people.trim())) return null;
    const rate = scaled(row.rate); const quantity = scaled(row.quantity);
    return rate === null || quantity === null ? null : (rate * quantity * BigInt(row.people.trim()) + 50n) / 100n;
}
export function cleanForSave(form: EstimateForm): EstimateForm {
    const { total_in_cents: _total, incomplete: _incomplete, sections, ...header } = form;
    return { ...header, sections: sections.map(({ title, rows }) => ({ title, rows: rows.map(({ amount_in_cents: _amount, ...row }) => row) })) };
}
