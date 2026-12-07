import test from 'node:test';
import assert from 'node:assert/strict';
import { filterPurchasePlans, purchaseSummary, purchaseTotals, purchaseDetails, purchaseReceiptStatus } from '../../resources/js/ui/purchase-plans.ts';
import { purchasePlans } from '../../resources/js/ui/fixtures/purchase-plans.ts';

test('the complete fixture matches the four Stitch KPIs and first page', () => {
    assert.equal(purchasePlans.length, 14);
    assert.deepEqual(purchasePlans.slice(0,4).map(row => row.code), ['KH-0512-06', 'PN-0512-05', 'PN-0312-01', 'PN-0512-04']);
    assert.deepEqual(purchaseSummary(purchasePlans), { drafts: 2, waiting: 4, planned: 530000, confirmed: 7, direct: 2, field: 5, short: 1, shortCode: 'PN-0312-01', missing: 4000 });
});

test('search handles Vietnamese accents, supplier names and delivery codes', () => {
    const suppliers = filterPurchasePlans(purchasePlans, 'lam dong', 'all', 'all');
    assert.ok(suppliers.length > 0);
    assert.equal(suppliers.every(row => row.lines.some(line => line.supplierName === 'HTX Rau Sạch Lâm Đồng')), true);
    assert.equal(filterPurchasePlans(purchasePlans, 'LG-0512-A2', 'all', 'all')[0].code, 'PN-0512-05');
    assert.equal(filterPurchasePlans(purchasePlans, '  PN-0312-01 ', 'all', 'all').length, 1);
});

test('one plan contains multiple products and suppliers, quantities are summed by line', () => {
    const row = purchasePlans[0];
    assert.equal(row.lines.length, 3);
    const totals = purchaseTotals(row);
    assert.equal(totals.products, 3);
    assert.equal(totals.suppliers.length, 3);
    assert.equal(totals.planned, 180000);
    assert.equal(totals.received, null);
    const search = filterPurchasePlans(purchasePlans, row.lines[1].sku, 'all', 'all');
    assert.ok(search.some(result => result.code === row.code));
});

test('excess in one product cannot cancel the shortage in another product', () => {
    const row = { ...purchasePlans[2], lines: [
        { ...purchasePlans[2].lines[0], planned: 10000, received: 12000 },
        { ...purchasePlans[2].lines[1], planned: 10000, received: 8000 },
    ] };
    assert.equal(purchaseTotals(row).received, 20000);
    assert.equal(purchaseTotals(row).missing, 2000);
    assert.equal(purchaseSummary([row]).missing, 2000);
});

test('sales and cost freight closure states are independent of inventory status', () => {
    const partial = purchasePlans[2];
    assert.equal(partial.salesFreightClosed, true);
    assert.equal(partial.costFreightClosed, false);
    const waiting = purchasePlans[3];
    assert.equal(waiting.status, 'waiting');
    assert.equal(waiting.salesFreightClosed, false);
    assert.equal(waiting.costFreightClosed, true);
});

test('details resolve the requested document and leave both price columns empty', () => {
    const details = purchaseDetails(purchasePlans, 'PN-0512-05');
    assert.equal(details.plan.code, 'PN-0512-05');
    assert.equal(details.items.length, 3);
    assert.equal(details.suppliers.length, 3);
    assert.equal(details.quantity, 150000);
    assert.equal(details.isPlanned, false);
    for (const line of details.items) {
        assert.equal(line.purchasePrice, null);
        assert.equal(line.salePrice, null);
        assert.equal(line.notes, '');
        assert.equal(line.supplierName, details.plan.lines.find(item => item.id === line.id).supplierName);
    }
    assert.equal(purchaseDetails(purchasePlans, 'unknown'), null);
    assert.equal(purchaseDetails(purchasePlans, ''), null);
});

test('detail quantities distinguish planned documents from actual receipts', () => {
    assert.equal(purchaseDetails(purchasePlans, 'KH-0512-06').quantity, 180000);
    const waiting = purchaseDetails(purchasePlans, 'PN-0512-04');
    assert.equal(waiting.isPlanned, true);
    assert.equal(waiting.quantity, 120000);
    const partial = purchaseDetails(purchasePlans, 'PN-0312-01');
    assert.equal(partial.isPlanned, false);
    assert.equal(partial.quantity, 96000);
});

test('combined filters and KPIs use the whole result, not the displayed page', () => {
    const rows = filterPurchasePlans(purchasePlans, '', 'all', 'received');
    assert.equal(rows.length, 8);
    assert.equal(purchaseSummary(rows).confirmed, 7);
    assert.equal(rows.slice(4,8).length, 4);
    const siteRows = filterPurchasePlans(purchasePlans, 'PN-0312-01', '1', 'received');
    assert.equal(siteRows.length, 1);
    assert.equal(purchaseSummary(siteRows).missing, 4000);
    assert.deepEqual(filterPurchasePlans(purchasePlans, 'khong co du lieu', 'all', 'all'), []);
});

test('display status and filters expose only newly created or received documents', () => {
    assert.equal(purchaseReceiptStatus(purchasePlans[0]), 'new');
    assert.equal(purchaseReceiptStatus(purchasePlans[1]), 'received');
    assert.equal(purchaseReceiptStatus(purchasePlans[2]), 'received');
    assert.equal(purchaseReceiptStatus(purchasePlans[3]), 'new');
    assert.equal(filterPurchasePlans(purchasePlans, '', 'all', 'new').length, 6);
    assert.equal(filterPurchasePlans(purchasePlans, '', 'all', 'received').length, 8);
});
