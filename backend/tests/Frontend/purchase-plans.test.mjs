import test from 'node:test';
import assert from 'node:assert/strict';
import { filterPurchasePlans, purchaseSummary, purchaseTotals, purchaseDetails, purchaseReceiptStatus, removePurchase, savePurchaseProduct, removePurchaseProduct, savePurchasePrices, buildPurchaseDraft, nextPurchaseCode, purchaseStatusLabel, purchaseStatusKey, closePurchaseShort, canEditPurchaseProducts, purchaseFreightProgress, publishPurchaseDraft } from '../../resources/js/ui/purchase-plans.ts';
import { purchasePlans, purchaseProducts, purchaseSuppliers, purchaseSites } from '../../resources/js/ui/fixtures/purchase-plans.ts';

const draftPlan = purchasePlans.find(row => row.code === 'KH-0512-06');
const directPlan = purchasePlans.find(row => row.code === 'PN-0512-05');
const partialPlan = purchasePlans.find(row => row.code === 'PN-0312-01');
const waitingPlan = purchasePlans.find(row => row.code === 'PN-0512-04');
const receivedPlan = purchasePlans.find(row => row.code === 'PN-0512-03');

test('the complete fixture matches the four Stitch KPIs and first page', () => {
    assert.equal(purchasePlans.length, 14);
    assert.deepEqual(purchasePlans.slice(0,5).map(row => row.code), ['KH-0512-06', 'PN-0512-05', 'PN-0512-03', 'PN-0312-01', 'PN-0512-04']);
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
    const row = draftPlan;
    assert.equal(row.lines.length, 2);
    const totals = purchaseTotals(row);
    assert.equal(totals.products, 2);
    assert.equal(totals.suppliers.length, 2);
    assert.equal(totals.planned, 180000);
    assert.equal(totals.received, null);
    const search = filterPurchasePlans(purchasePlans, row.lines[1].sku, 'all', 'all');
    assert.ok(search.some(result => result.code === row.code));
});

test('excess in one product cannot cancel the shortage in another product', () => {
    const row = { ...partialPlan, lines: [
        { ...partialPlan.lines[0], planned: 10000, received: 12000 },
        { ...partialPlan.lines[1], planned: 10000, received: 8000 },
    ] };
    assert.equal(purchaseTotals(row).received, 20000);
    assert.equal(purchaseTotals(row).missing, 2000);
    assert.equal(purchaseSummary([row]).missing, 2000);
});

test('sales and cost freight closure states are independent of inventory status', () => {
    const partial = partialPlan;
    assert.equal(partial.salesFreightClosed, true);
    assert.equal(partial.costFreightClosed, false);
    const waiting = waitingPlan;
    assert.equal(waiting.status, 'waiting');
    assert.equal(waiting.salesFreightClosed, false);
    assert.equal(waiting.costFreightClosed, false);
});

test('details resolve the requested document and preserve known versus missing prices', () => {
    const details = purchaseDetails(purchasePlans, 'PN-0512-05');
    assert.equal(details.plan.code, 'PN-0512-05');
    assert.equal(details.items.length, 2);
    assert.equal(details.suppliers.length, 2);
    assert.equal(details.quantity, 150000);
    assert.equal(details.isPlanned, false);
    for (const line of details.items) {
        assert.equal(line.purchasePrice, details.plan.lines.find(item => item.id === line.id).costPrice ?? null);
        assert.equal(line.salePrice, details.plan.lines.find(item => item.id === line.id).salePrice ?? null);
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
    assert.equal(purchaseStatusLabel(draftPlan), 'Nháp - Chưa áp dụng');
    assert.equal(purchaseStatusLabel(directPlan), 'Admin nhập trực tiếp');
    assert.equal(purchaseStatusLabel(partialPlan), 'Nhận thiếu 4,000 kg');
    assert.equal(purchaseStatusLabel(waitingPlan), 'Chờ sạp nhận');
    assert.equal(purchaseStatusLabel(receivedPlan), 'Đã nhận đủ');
    const counts = { draft: 2, direct: 2, short: 1, waiting: 4, received: 5 };
    for (const [key, count] of Object.entries(counts)) {
        const rows = filterPurchasePlans(purchasePlans, '', 'all', key);
        assert.equal(rows.length, count);
        assert.ok(rows.every(row => purchaseStatusKey(row) === key));
        assert.ok(rows.every(row => canEditPurchaseProducts(row) === ['draft', 'waiting'].includes(key)));
    }
    const zeroDirect = { ...directPlan, lines: directPlan.lines.map(line => ({ ...line, received: 0 })) };
    assert.equal(canEditPurchaseProducts(zeroDirect), false);
    assert.throws(() => removePurchase([zeroDirect], zeroDirect.code), /đã nhận hàng/);
});

const productDraft = { productId: 'product-6', supplierId: 'supplier-2', quantity: '12,345', notes: '  Đóng bao riêng  ' };

test('only an unreceived document can be deleted, including a waiting document', () => {
    for (const plan of [draftPlan, waitingPlan]) {
        const rows = removePurchase(purchasePlans, plan.code);
        assert.equal(rows.length, 13);
        assert.ok(!rows.some(row => row.code === plan.code));
    }
    for (const plan of [directPlan, partialPlan]) assert.throws(() => removePurchase(purchasePlans, plan.code), /đã nhận hàng/);
    assert.equal(purchasePlans.length, 14);
});

test('unreceived products can be added, edited and removed without changing the source', () => {
    const code = draftPlan.code;
    const added = savePurchaseProduct(purchasePlans, code, productDraft, purchaseProducts, purchaseSuppliers);
    const plan = added.find(row => row.code === code);
    assert.equal(plan.lines.length, 3);
    const line = plan.lines.at(-1);
    assert.equal(line.planned, 12345);
    assert.equal(line.received, null);
    assert.equal(line.notes, 'Đóng bao riêng');
    assert.equal(line.supplierName, 'Vựa Đà Lạt Xanh');
    const edited = savePurchaseProduct(added, code, { ...productDraft, id: line.id, quantity: '10.001' }, purchaseProducts, purchaseSuppliers);
    assert.equal(edited.find(row => row.code === code).lines.at(-1).planned, 10001);
    assert.equal(removePurchaseProduct(edited, code, line.id).find(row => row.code === code).lines.length, 2);
    assert.equal(draftPlan.lines.length, 2);
});

test('received and partially received documents reject all structural product changes', () => {
    for (const plan of [directPlan, partialPlan]) {
        assert.throws(() => savePurchaseProduct(purchasePlans, plan.code, productDraft, purchaseProducts, purchaseSuppliers), /chỉ được cập nhật giá/);
        assert.throws(() => savePurchaseProduct(purchasePlans, plan.code, { ...productDraft, id: plan.lines[0].id }, purchaseProducts, purchaseSuppliers), /chỉ được cập nhật giá/);
        assert.throws(() => removePurchaseProduct(purchasePlans, plan.code, plan.lines[0].id), /chỉ được cập nhật giá/);
    }
});

test('price updates preserve quantities, products, suppliers, notes and freight states', () => {
    const plan = receivedPlan;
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
    assert.equal(receivedPlan.lines[0].costPrice, '9000.0000');
});

test('invalid values and stale line lists cannot partially mutate a document', () => {
    const plan = receivedPlan;
    const drafts = plan.lines.map(line => ({ id: line.id, cost: '100', sale: '200' }));
    for (const value of ['-1', '1e6', '12.12345', '1,000,000']) {
        assert.throws(() => savePurchasePrices(purchasePlans, plan.code, drafts.map((line,index) => index === 2 ? { ...line, cost: value } : line)), /Giá phải/);
    }
    assert.throws(() => savePurchasePrices(purchasePlans, plan.code, drafts.slice(1)), /đã thay đổi/);
    assert.throws(() => savePurchasePrices(purchasePlans, draftPlan.code, []), /sau khi nhận hàng/);
    for (const value of ['', '0', '-1', '1e3', '1.1234']) assert.throws(() => savePurchaseProduct(purchasePlans, draftPlan.code, { ...productDraft, quantity: value }, purchaseProducts, purchaseSuppliers), /Số lượng/);
    assert.equal(receivedPlan.lines[0].costPrice, '9000.0000');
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
    const original = partialPlan;
    assert.throws(() => closePurchaseShort(purchasePlans, original.code, ' '));
    assert.throws(() => closePurchaseShort(purchasePlans, directPlan.code, 'Không giao bù'));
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
    const direct = directPlan;
    assert.deepEqual(purchaseFreightProgress(direct), { cost: { count: 2, total: 2, closed: true }, sales: { count: 1, total: 2, closed: false } });
    const partial = partialPlan;
    assert.deepEqual(purchaseFreightProgress(partial), { cost: { count: 1, total: 2, closed: false }, sales: { count: 2, total: 2, closed: true } });
    const noLines = { ...direct, lines: [] };
    assert.equal(purchaseFreightProgress(noLines).cost.closed, false);
    const legacy = { ...direct, lines: direct.lines.map(({ costFreightClosed, salesFreightClosed, ...line }) => line) };
    assert.equal(purchaseFreightProgress(legacy).cost.count, 2);
    const changedPrices = savePurchasePrices(purchasePlans, direct.code, direct.lines.map(line => ({ id: line.id, cost: '123', sale: '456' })));
    assert.deepEqual(purchaseFreightProgress(changedPrices[1]), purchaseFreightProgress(direct));
    const added = savePurchaseProduct(purchasePlans, waitingPlan.code, productDraft, purchaseProducts, purchaseSuppliers);
    assert.equal(purchaseFreightProgress(added.find(row => row.code === waitingPlan.code)).cost.total, 3);
    assert.equal(purchaseFreightProgress(added.find(row => row.code === waitingPlan.code)).cost.count, 0);
});
test('publishing the existing draft keeps its code, suppliers, quantities and prices without receiving stock', () => {
    const draft = draftPlan;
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
