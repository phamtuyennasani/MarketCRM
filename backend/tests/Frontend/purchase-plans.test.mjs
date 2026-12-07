import test from 'node:test';
import assert from 'node:assert/strict';
import { filterPurchasePlans, purchaseSummary, purchaseTotals, purchaseDetails, purchaseReceiptStatus, removePurchase, savePurchaseProduct, removePurchaseProduct, savePurchasePrices, buildPurchaseDraft, nextPurchaseCode, purchaseStatusLabel, purchaseStatusKey, closePurchaseShort, canEditPurchaseProducts, purchaseFreightProgress, publishPurchaseDraft } from '../../resources/js/ui/purchase-plans.ts';
import { purchasePlans, purchaseProducts, purchaseSuppliers, purchaseSites } from '../../resources/js/ui/fixtures/purchase-plans.ts';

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
    assert.equal(waiting.costFreightClosed, false);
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
    assert.equal(rows.length, 5);
    assert.equal(purchaseSummary(rows).confirmed, 5);
    assert.equal(rows.slice(4,8).length, 1);
    const siteRows = filterPurchasePlans(purchasePlans, 'PN-0312-01', '1', 'short');
    assert.equal(siteRows.length, 1);
    assert.equal(purchaseSummary(siteRows).missing, 4000);
    assert.deepEqual(filterPurchasePlans(purchasePlans, 'khong co du lieu', 'all', 'all'), []);
});

test('all five business statuses have distinct labels, filters and edit rules', () => {
    assert.equal(purchaseStatusLabel(purchasePlans[0]), 'Nháp - Chưa áp dụng');
    assert.equal(purchaseStatusLabel(purchasePlans[1]), 'Admin nhập trực tiếp');
    assert.equal(purchaseStatusLabel(purchasePlans[2]), 'Nhận thiếu 4,000 kg');
    assert.equal(purchaseStatusLabel(purchasePlans[3]), 'Chờ sạp nhận');
    assert.equal(purchaseStatusLabel(purchasePlans[9]), 'Đã nhận đủ');
    const counts = { draft: 2, direct: 2, short: 1, waiting: 4, received: 5 };
    for (const [key, count] of Object.entries(counts)) {
        const rows = filterPurchasePlans(purchasePlans, '', 'all', key);
        assert.equal(rows.length, count);
        assert.ok(rows.every(row => purchaseStatusKey(row) === key));
        assert.ok(rows.every(row => canEditPurchaseProducts(row) === ['draft', 'waiting'].includes(key)));
    }
    const zeroDirect = { ...purchasePlans[1], lines: purchasePlans[1].lines.map(line => ({ ...line, received: 0 })) };
    assert.equal(canEditPurchaseProducts(zeroDirect), false);
    assert.throws(() => removePurchase([zeroDirect], zeroDirect.code), /đã nhận hàng/);
});

const productDraft = { productId: 'product-6', supplierId: 'supplier-2', quantity: '12,345', notes: '  Đóng bao riêng  ' };

test('only an unreceived document can be deleted, including a waiting document', () => {
    for (const index of [0, 3]) {
        const rows = removePurchase(purchasePlans, purchasePlans[index].code);
        assert.equal(rows.length, 13);
        assert.ok(!rows.some(row => row.code === purchasePlans[index].code));
    }
    for (const index of [1, 2]) assert.throws(() => removePurchase(purchasePlans, purchasePlans[index].code), /đã nhận hàng/);
    assert.equal(purchasePlans.length, 14);
});

test('unreceived products can be added, edited and removed without changing the source', () => {
    const code = purchasePlans[0].code;
    const added = savePurchaseProduct(purchasePlans, code, productDraft, purchaseProducts, purchaseSuppliers);
    const plan = added.find(row => row.code === code);
    assert.equal(plan.lines.length, 4);
    const line = plan.lines.at(-1);
    assert.equal(line.planned, 12345);
    assert.equal(line.received, null);
    assert.equal(line.notes, 'Đóng bao riêng');
    assert.equal(line.supplierName, 'Vựa Đà Lạt Xanh');
    const edited = savePurchaseProduct(added, code, { ...productDraft, id: line.id, quantity: '10.001' }, purchaseProducts, purchaseSuppliers);
    assert.equal(edited.find(row => row.code === code).lines.at(-1).planned, 10001);
    assert.equal(removePurchaseProduct(edited, code, line.id).find(row => row.code === code).lines.length, 3);
    assert.equal(purchasePlans[0].lines.length, 3);
});

test('received and partially received documents reject all structural product changes', () => {
    for (const index of [1, 2]) {
        const plan = purchasePlans[index];
        assert.throws(() => savePurchaseProduct(purchasePlans, plan.code, productDraft, purchaseProducts, purchaseSuppliers), /chỉ được cập nhật giá/);
        assert.throws(() => savePurchaseProduct(purchasePlans, plan.code, { ...productDraft, id: plan.lines[0].id }, purchaseProducts, purchaseSuppliers), /chỉ được cập nhật giá/);
        assert.throws(() => removePurchaseProduct(purchasePlans, plan.code, plan.lines[0].id), /chỉ được cập nhật giá/);
    }
});

test('price updates preserve quantities, products, suppliers, notes and freight states', () => {
    const plan = purchasePlans[1];
    const drafts = plan.lines.map((line,index) => ({ id: line.id, cost: index === 0 ? '0' : index === 1 ? '12500,1234' : '', sale: '20000' }));
    const rows = savePurchasePrices(purchasePlans, plan.code, drafts);
    const saved = rows.find(row => row.code === plan.code);
    assert.equal(saved.lines[0].costPrice, '0.0000');
    assert.equal(saved.lines[1].costPrice, '12500.1234');
    assert.equal(saved.lines[2].costPrice, null);
    assert.equal(saved.lines[0].salePrice, '20000.0000');
    const withoutPrices = ({ costPrice, salePrice, ...line }) => line;
    assert.deepEqual(saved.lines.map(withoutPrices), plan.lines.map(withoutPrices));
    assert.equal(saved.salesFreightClosed, plan.salesFreightClosed);
    assert.equal(saved.costFreightClosed, plan.costFreightClosed);
    assert.equal(purchaseDetails(rows, plan.code).items[1].purchasePrice, '12500.1234');
    assert.equal(purchasePlans[1].lines[0].costPrice, undefined);
});

test('invalid values and stale line lists cannot partially mutate a document', () => {
    const plan = purchasePlans[1];
    const drafts = plan.lines.map(line => ({ id: line.id, cost: '100', sale: '200' }));
    for (const value of ['-1', '1e6', '12.12345', '1,000,000']) {
        assert.throws(() => savePurchasePrices(purchasePlans, plan.code, drafts.map((line,index) => index === 2 ? { ...line, cost: value } : line)), /Giá phải/);
    }
    assert.throws(() => savePurchasePrices(purchasePlans, plan.code, drafts.slice(1)), /đã thay đổi/);
    assert.throws(() => savePurchasePrices(purchasePlans, purchasePlans[0].code, []), /sau khi nhận hàng/);
    for (const value of ['', '0', '-1', '1e3', '1.1234']) assert.throws(() => savePurchaseProduct(purchasePlans, purchasePlans[0].code, { ...productDraft, quantity: value }, purchaseProducts, purchaseSuppliers), /Số lượng/);
    assert.equal(purchasePlans[1].lines[0].costPrice, undefined);
});

const newDraft = { siteId: '2', deliveryDate: '2026-12-08', notes: '  Cổng A  ', lines: [
    { productId: 'product-1', supplierId: 'supplier-1', quantity: '100,125', notes: 'Bao riêng' },
    { productId: 'product-2', supplierId: 'supplier-2', quantity: '10.001', notes: '' },
] };
test('creating a multi-supplier document validates before changing state and preserves blank prices', () => {
    const plan = buildPurchaseDraft(purchasePlans, newDraft, purchaseSites, purchaseProducts, purchaseSuppliers);
    assert.equal(plan.deliveryDate, '2026-12-08');
    assert.equal(plan.notes, 'Cổng A');
    assert.equal(plan.status, 'draft');
    assert.equal(purchaseTotals(plan).planned, 110126);
    assert.equal(purchaseTotals(plan).received, null);
    assert.equal(purchaseTotals(plan).suppliers.length, 2);
    assert.ok(plan.lines.every(line => line.costPrice == null && line.salePrice == null));
    assert.equal(plan.salesFreightClosed, false);
    assert.notEqual(nextPurchaseCode([...purchasePlans, plan], plan.deliveryDate), plan.code);
    assert.equal(buildPurchaseDraft(purchasePlans, newDraft, purchaseSites, purchaseProducts, purchaseSuppliers, 'waiting').status, 'waiting');
    assert.equal(purchasePlans.length, 14);
    for (const change of [{ siteId: '' }, { deliveryDate: '2026-02-30' }, { lines: [] }, { lines: [{ ...newDraft.lines[0], quantity: '0' }] }, { lines: [{ ...newDraft.lines[0], supplierId: 'missing' }] }])
        assert.throws(() => buildPurchaseDraft(purchasePlans, { ...newDraft, ...change }, purchaseSites, purchaseProducts, purchaseSuppliers));
});
test('closing a shortage keeps received quantities and prices intact and cannot run twice', () => {
    const original = purchasePlans[2];
    assert.throws(() => closePurchaseShort(purchasePlans, original.code, ' '));
    assert.throws(() => closePurchaseShort(purchasePlans, purchasePlans[1].code, 'Không giao bù'));
    const rows = closePurchaseShort(purchasePlans, original.code, 'Không giao bù: đã đối soát.');
    const closed = rows.find(row => row.code === original.code);
    assert.equal(closed.shortClosed, true);
    assert.deepEqual(closed.lines, original.lines);
    assert.equal(purchaseTotals(closed).missing, 4000);
    assert.equal(purchaseStatusLabel(closed), 'Nhận thiếu 4,000 kg');
    assert.equal(purchaseSummary(rows).short, 0);
    assert.throws(() => closePurchaseShort(rows, original.code, 'Lần hai'));
    assert.equal(original.shortClosed, undefined);
});

test('freight progress counts each product line and does not infer closure from prices', () => {
    const direct = purchasePlans[1];
    assert.deepEqual(purchaseFreightProgress(direct), { cost: { count: 3, total: 3, closed: true }, sales: { count: 2, total: 3, closed: false } });
    const partial = purchasePlans[2];
    assert.deepEqual(purchaseFreightProgress(partial), { cost: { count: 1, total: 3, closed: false }, sales: { count: 3, total: 3, closed: true } });
    const noLines = { ...direct, lines: [] };
    assert.equal(purchaseFreightProgress(noLines).cost.closed, false);
    const legacy = { ...direct, lines: direct.lines.map(({ costFreightClosed, salesFreightClosed, ...line }) => line) };
    assert.equal(purchaseFreightProgress(legacy).cost.count, 3);
    const changedPrices = savePurchasePrices(purchasePlans, direct.code, direct.lines.map(line => ({ id: line.id, cost: '123', sale: '456' })));
    assert.deepEqual(purchaseFreightProgress(changedPrices[1]), purchaseFreightProgress(direct));
    const added = savePurchaseProduct(purchasePlans, purchasePlans[3].code, productDraft, purchaseProducts, purchaseSuppliers);
    assert.equal(purchaseFreightProgress(added[3]).cost.total, 4);
    assert.equal(purchaseFreightProgress(added[3]).cost.count, 0);
});
test('publishing the existing draft keeps its code, suppliers, quantities and prices without receiving stock', () => {
    const draft = purchasePlans[0];
    const rows = publishPurchaseDraft(purchasePlans, draft.code);
    assert.equal(rows[0].code, draft.code);
    assert.equal(rows[0].status, 'waiting');
    assert.deepEqual(rows[0].lines, draft.lines);
    assert.equal(purchaseTotals(rows[0]).received, null);
    assert.equal(canEditPurchaseProducts(rows[0]), true);
    assert.equal(draft.status, 'draft');
    assert.throws(() => publishPurchaseDraft(rows, draft.code));
    for (const row of purchasePlans.filter(row => row.status !== 'draft')) assert.throws(() => publishPurchaseDraft(purchasePlans, row.code));
    assert.throws(() => publishPurchaseDraft([{ ...draft, lines: [] }], draft.code), /ít nhất một sản phẩm/);
});
