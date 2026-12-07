import test from 'node:test';
import assert from 'node:assert/strict';
import { cashComposition } from '../../resources/js/ui/cash-composition.ts';
import { cashDays } from '../../resources/js/ui/fixtures/dashboard.ts';

test('cash totals match the approved day and keep refunds separate from receipts', () => {
    const result = cashComposition(cashDays, '2026-12-04', '2026-12-04');
    assert.deepEqual(result.total, { sales: 46_200_000, debt: 6_400_000, received: 52_600_000, refunds: 20_000 });
    assert.equal(result.total.received, result.total.sales + result.total.debt);
    assert.equal(result.salesPercent + result.debtPercent, 100);
    for (const key of Object.keys(result.total)) assert.equal(result.rows.reduce((sum,row) => sum + row[key], 0), result.total[key]);
});

test('a multi-day range sums each included business day and each selected site', () => {
    const result = cashComposition(cashDays, '2026-12-03', '2026-12-04');
    assert.equal(result.total.received, 101_200_000);
    assert.equal(result.total.refunds, 30_000);
    const site = cashComposition(cashDays, '2026-12-03', '2026-12-04', '1');
    assert.equal(site.rows.length, 1);
    assert.equal(site.rows[0].id, '1');
    assert.deepEqual(site.total, { sales: 16_600_000, debt: 1_800_000, received: 18_400_000, refunds: 20_000 });
});

test('a real zero-revenue site has valid zero amounts and finite percentages', () => {
    const result = cashComposition(cashDays, '2026-12-04', '2026-12-04', '6');
    assert.deepEqual(result.total, { sales: 0, debt: 0, received: 0, refunds: 0 });
    assert.equal(result.salesPercent, 0);
    assert.equal(result.debtPercent, 0);
});

test('missing days or sites cannot silently return partial totals', () => {
    assert.equal(cashComposition(cashDays, '2026-12-02', '2026-12-04'), null);
    assert.equal(cashComposition(cashDays, '2026-12-05', '2026-12-05'), null);
    assert.equal(cashComposition(cashDays, '2026-12-04', '2026-12-03'), null);
    assert.equal(cashComposition(cashDays, '2026-12-04', '2026-12-04', '99'), null);
    const missingSite = [{ ...cashDays[0], sites: cashDays[0].sites.slice(1) }, cashDays[1]];
    assert.equal(cashComposition(missingSite, '2026-12-03', '2026-12-04'), null);
    assert.equal(cashComposition(missingSite, '2026-12-03', '2026-12-04', '1'), null);
});
