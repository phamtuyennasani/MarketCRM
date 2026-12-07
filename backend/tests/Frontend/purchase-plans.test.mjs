import test from 'node:test';
import assert from 'node:assert/strict';
import { filterPurchasePlans, purchaseSummary } from '../../resources/js/ui/purchase-plans.ts';
import { purchasePlans } from '../../resources/js/ui/fixtures/purchase-plans.ts';

test('the complete fixture matches the four Stitch KPIs and first page', () => {
    assert.equal(purchasePlans.length, 14);
    assert.deepEqual(purchasePlans.slice(0,4).map(row => row.code), ['KH-0512-06', 'PN-0512-05', 'PN-0312-01', 'PN-0512-04']);
    assert.deepEqual(purchaseSummary(purchasePlans), { drafts: 2, waiting: 4, planned: 530000, confirmed: 7, direct: 2, field: 5, short: 1, shortCode: 'PN-0312-01', missing: 4000 });
});

test('search handles Vietnamese accents, supplier names and delivery codes', () => {
    assert.equal(filterPurchasePlans(purchasePlans, 'lam dong', 'all', 'all').every(row => row.supplier === 'HTX Rau Sạch Lâm Đồng'), true);
    assert.equal(filterPurchasePlans(purchasePlans, 'LG-0512-A2', 'all', 'all')[0].code, 'PN-0512-05');
    assert.equal(filterPurchasePlans(purchasePlans, '  PN-0312-01 ', 'all', 'all').length, 1);
});

test('combined filters and KPIs use the whole result, not the displayed page', () => {
    const rows = filterPurchasePlans(purchasePlans, '', 'all', 'confirmed');
    assert.equal(rows.length, 7);
    assert.equal(purchaseSummary(rows).confirmed, 7);
    assert.equal(rows.slice(4,8).length, 3);
    const siteRows = filterPurchasePlans(purchasePlans, 'da lat', '1', 'short');
    assert.equal(siteRows.length, 1);
    assert.equal(purchaseSummary(siteRows).missing, 4000);
    assert.deepEqual(filterPurchasePlans(purchasePlans, 'khong co du lieu', 'all', 'all'), []);
});
