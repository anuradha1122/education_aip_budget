import test from 'node:test';
import assert from 'node:assert/strict';
import { emptyEstimate, emptyRow, lineAmount, formatCents, cleanForSave } from '../resources/js/lib/estimate-form.ts';

test('template preserves spreadsheet sections and sample rates', () => {
    const form = emptyEstimate('');
    assert.equal(form.sections.length, 14);
    assert.equal(form.sections[0].rows[0].rate, '500');
    assert.equal(form.sections[9].rows[0].rate, '2400');
    assert.equal(form.sections[13].rows[1].description, 'ii මල්ටිමීඩියා/ wifi');
    assert.equal(cleanForSave(form).sections.length, 14);
});
test('fractional hours and manual amounts are calculated in cents', () => {
    const row = { ...emptyRow('Lecture'), rate: '1200.50', quantity: '4.50', people: '2' };
    assert.equal(formatCents(lineAmount(row)), '10804.50');
    assert.equal(lineAmount({ ...row, mode: 'manual', manual: '10.25' }), 1025n);
    assert.equal(lineAmount({ ...row, rate: '' }), null);
    assert.equal(lineAmount({ ...row, rate: '0.01', quantity: '0.50', people: '1' }), 1n);
});
