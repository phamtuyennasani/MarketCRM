import test from 'node:test';
import assert from 'node:assert/strict';
import { debtMovement, debtMovementBySite } from '../../resources/js/ui/debt-movement.ts';
import { debtDays } from '../../resources/js/ui/fixtures/dashboard.ts';

test('the viewed day reconciles opening + new - collected - offset = closing', () => {
    const previous = debtMovement(debtDays, '2026-12-03');
    const current = debtMovement(debtDays, '2026-12-04');
    assert.equal(previous.closing, 46_400_000);
    assert.deepEqual(current, { opening: 46_400_000, newDebt: 8_800_000, collected: 6_400_000, offset: 150_000, closing: 48_650_000, grossSales: 55_000_000, returns: 150_000, netSales: 54_850_000 });
    assert.equal(current.opening, previous.closing);
});

test('per-site reconciliation and daily continuity match the total', () => {
    let closingTotal = 0;
    for (const site of debtDays[1].sites) {
        const current = debtMovement(debtDays, '2026-12-04', site.id);
        const previous = debtMovement(debtDays, '2026-12-03', site.id);
        assert.equal(current.opening, previous.closing);
        assert.equal(current.closing, current.opening + current.newDebt - current.collected - current.offset);
        closingTotal += current.closing;
    }
    assert.equal(closingTotal, debtMovement(debtDays, '2026-12-04').closing);
});

test('real zero balances remain distinct from missing data', () => {
    assert.equal(debtMovement(debtDays, '2026-12-04', '6').closing, 0);
    assert.equal(debtMovement(debtDays, '2026-12-05'), null);
    assert.equal(debtMovement(debtDays, '2026-12-04', '99'), null);
    assert.equal(debtMovement([], '2026-12-04'), null);
});

test('per-site table totals reconcile every column with the summary for the same date', () => {
    for (const day of debtDays) {
        const rows = debtMovementBySite(debtDays, day.businessDate);
        const total = debtMovement(debtDays, day.businessDate);
        assert.equal(rows.length, 6);
        assert.deepEqual(rows.map(row => row.label), ['Sạp 1', 'Sạp 2', 'Sạp 3', 'Sạp 4', 'Sạp 5', 'Sạp 6']);
        for (const key of Object.keys(total)) assert.equal(rows.reduce((sum,row) => sum + row[key], 0), total[key]);
    }
});

test('per-site view respects the selected site and cannot show rows from another day', () => {
    const rows = debtMovementBySite(debtDays, '2026-12-04', '1');
    assert.equal(rows.length, 1);
    assert.equal(rows[0].id, '1');
    assert.equal(rows[0].closing, 8_350_000);
    assert.deepEqual(debtMovementBySite(debtDays, '2026-12-05'), []);
    assert.deepEqual(debtMovementBySite(debtDays, '2026-12-04', '99'), []);
});
