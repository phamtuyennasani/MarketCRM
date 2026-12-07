import test from 'node:test';
import assert from 'node:assert/strict';
import { shiftProgress } from '../../resources/js/ui/shift-progress.ts';

const days = [
    { businessDate: '2026-12-03', sites: [{ id: '1', label: 'Sạp 1', status: 'closed' }, { id: '2', label: 'Sạp 2', status: 'closed' }] },
    { businessDate: '2026-12-04', sites: [{ id: '1', label: 'Sạp 1', status: 'open' }, { id: '2', label: 'Sạp 2', status: 'closed' }, { id: '3', label: 'Sạp 3', status: 'counting' }, { id: '4', label: 'Sạp 4', status: 'off' }] },
];

test('progress uses only the selected business date, never adds earlier shifts', () => {
    assert.equal(shiftProgress(days, '2026-12-03').percent, 100);
    const result = shiftProgress(days, '2026-12-04');
    assert.equal(result.groups.closed.length, 1);
    assert.equal(result.active, 3);
    assert.equal(result.remaining, 2);
    assert.equal(result.percent, 33);
    assert.ok(Math.abs(Object.values(result.widths).reduce((sum,value) => sum + value, 0) - 100) < .0001);
});

test('selected site controls the numerator, denominator and names', () => {
    const result = shiftProgress(days, '2026-12-04', '2');
    assert.equal(result.percent, 100);
    assert.equal(result.active, 1);
    assert.equal(result.remaining, 0);
    assert.deepEqual(result.groups.closed.map(site => site.label), ['Sạp 2']);
});

test('off sites remain visible but do not imply zero percent or divide by zero', () => {
    const result = shiftProgress(days, '2026-12-04', '4');
    assert.equal(result.available, true);
    assert.equal(result.active, 0);
    assert.equal(result.percent, null);
    assert.equal(result.groups.off.length, 1);
    assert.deepEqual(Object.values(result.widths), [0, 0, 0]);
});

test('a missing day or site has no data and cannot reuse the latest snapshot', () => {
    for (const result of [shiftProgress(days, '2026-12-05'), shiftProgress(days, '2026-12-04', '99'), shiftProgress([], '2026-12-04')]) {
        assert.equal(result.available, false);
        assert.equal(result.percent, null);
        assert.equal(result.groups.closed.length, 0);
    }
});
