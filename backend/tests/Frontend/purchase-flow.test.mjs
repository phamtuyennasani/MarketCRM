import test, { after } from 'node:test';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';
import { purchasePlans, purchaseSites, purchaseProducts, purchaseSuppliers } from '../../resources/js/ui/fixtures/purchase-plans.ts';
import { buildPurchaseDraft, purchaseTotals, removePurchase, savePurchaseProduct } from '../../resources/js/ui/purchase-plans.ts';
const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
after(() => vite.close());
const { buildDirectReceipt, buildReceiptReview, applyReceiptReview, duplicateDelivery, canReceivePurchase, parseReceiptQuantity, priceLabel } = await vite.ssrLoadModule('/resources/js/ui/purchase-flow.ts');

const readySites = ['1', '2', '5', '6'];
const catalog = [purchaseSites, purchaseProducts, purchaseSuppliers];
const draft = { siteId: '2', deliveryDate: '2026-12-08', deliveryRef: 'LG-0812-A1', notes: 'Cổng A', lines: [
    { productId: 'product-1', supplierId: 'supplier-1', quantity: '10,125', notes: 'Bao riêng', cost: '', sale: '0' },
    { productId: 'product-2', supplierId: 'supplier-2', quantity: '20.001', notes: '', cost: '14500.1234', sale: '' },
] };
test('plan form accepts manual document/reference and optional prices, without changing source records', () => {
    const plan = buildPurchaseDraft(purchasePlans, { ...draft, code: 'kh-0812-x1' }, ...catalog);
    assert.equal(plan.code, 'KH-0812-X1');
    assert.equal(plan.deliveryRef, 'LG-0812-A1');
    assert.equal(plan.lines[0].costPrice, null);
    assert.equal(plan.lines[0].salePrice, '0.0000');
    assert.equal(plan.lines[1].costPrice, '14500.1234');
    assert.equal(purchaseTotals(plan).planned, 30126);
    assert.throws(() => buildPurchaseDraft(purchasePlans, { ...draft, code: purchasePlans[0].code.toLowerCase() }, ...catalog), /đã tồn tại/);
    assert.throws(() => buildPurchaseDraft(purchasePlans, { ...draft, code: 'bad code' }, ...catalog));
    assert.equal(purchasePlans.length, 14);
});
test('direct receipt blocks duplicates and unavailable sites, receives all lines and locks structure', () => {
    const plan = buildDirectReceipt(purchasePlans, [], draft, ...catalog, readySites);
    assert.equal(plan.direct, true);
    assert.equal(plan.status, 'confirmed');
    assert.ok(plan.code.startsWith('PN-0812-'));
    assert.equal(purchaseTotals(plan).received, 30126);
    assert.equal(plan.lines[0].salePrice, '0.0000');
    assert.throws(() => removePurchase([plan], plan.code));
    assert.throws(() => savePurchaseProduct([plan], plan.code, draft.lines[0], purchaseProducts, purchaseSuppliers));
    assert.throws(() => buildDirectReceipt(purchasePlans, [], { ...draft, deliveryRef: 'lg-0512-a2' }, ...catalog, readySites), /đã được nhận/);
    assert.throws(() => buildDirectReceipt(purchasePlans, [], { ...draft, siteId: '3' }, ...catalog, readySites), /chưa sẵn sàng/);
    assert.equal(duplicateDelivery([plan], [], ' lg-0812-a1 '), plan.code);
});
function waiting() { return { ...buildPurchaseDraft(purchasePlans, draft, ...catalog, 'waiting'), code: 'KH-TEST-RECEIVE' }; }
function form(plan) { return { deliveryRef: 'LG-TEST-NEW', notes: 'Kiểm nhận tại sạp', excessReason: '', lines: plan.lines.map((line, index) => ({ id: line.id, selected: true, quantity: index ? '5' : '4', condition: index ? 'HOLD' : 'SELLABLE', cost: index ? '0' : '' })) }; }
test('review is read-only; confirming receives selected lines once and keeps HOLD separate from SELLABLE', () => {
    const plan = waiting(), input = form(plan);
    const review = buildReceiptReview(plan, [], [plan], input, readySites, 'review-1');
    assert.equal(purchaseTotals(plan).received, null);
    const result = applyReceiptReview([plan], [], review, readySites, '2026-12-08T02:45:00Z');
    assert.equal(result.rows[0].status, 'short');
    assert.equal(purchaseTotals(result.rows[0]).received, 9000);
    assert.equal(purchaseTotals(result.rows[0]).missing, 21126);
    assert.equal(result.result.lines[1].condition, 'HOLD');
    assert.equal(result.result.lines[1].costPrice, '0.0000');
    assert.equal(result.result.lines[0].costPrice, null);
    assert.ok(result.result.code.startsWith('PTN-DEMO-'));
    const replay = applyReceiptReview(result.rows, result.events, review, readySites, '2026-12-08T03:00:00Z');
    assert.equal(replay.events.length, 1);
    assert.equal(purchaseTotals(replay.rows[0]).received, 9000);
    assert.equal(replay.result.code, result.result.code);
});
test('receiving only one line converts remaining unknown quantities to known zero and computes shortage per line', () => {
    const plan = waiting(), input = form(plan);
    input.lines[1].selected = false;
    const review = buildReceiptReview(plan, [], [plan], input, readySites, 'review-2');
    const result = applyReceiptReview([plan], [], review, readySites, '2026-12-08T02:45:00Z');
    assert.equal(purchaseTotals(result.rows[0]).received, 4000);
    assert.equal(result.rows[0].lines[1].received, 0);
    assert.equal(result.result.lines.length, 1);
});
test('overdelivery requires explanation and cannot offset another product shortage', () => {
    const plan = waiting(), input = form(plan);
    input.lines[0].quantity = '15';
    assert.throws(() => buildReceiptReview(plan, [], [plan], input, readySites, 'review-3'), /giải trình/);
    input.excessReason = 'NCC giao bù thêm cùng chuyến xe.';
    const review = buildReceiptReview(plan, [], [plan], input, readySites, 'review-3');
    assert.equal(review.excess, 4875);
    assert.equal(review.remaining, 15001);
    const result = applyReceiptReview([plan], [], review, readySites, '2026-12-08T02:45:00Z');
    assert.equal(purchaseTotals(result.rows[0]).missing, 15001);
    assert.equal(result.rows[0].status, 'short');
});
test('invalid, duplicate, closed and stale receipts cannot change quantities', () => {
    const plan = waiting(), input = form(plan);
    for (const quantity of ['0', '-1', '1e3', '1.0001', 'abc']) {
        assert.throws(() => buildReceiptReview(plan, [], [plan], { ...input, lines: [{ ...input.lines[0], quantity }] }, readySites, 'bad'));
    }
    assert.throws(() => buildReceiptReview(plan, [], [plan], { ...input, lines: [] }, readySites, 'bad'));
    assert.throws(() => buildReceiptReview(plan, [], [plan], { ...input, lines: [input.lines[0], input.lines[0]] }, readySites, 'bad'));
    assert.throws(() => buildReceiptReview({ ...plan, status: 'draft' }, [], [plan], input, readySites, 'bad'));
    assert.throws(() => buildReceiptReview({ ...plan, status: 'short', shortClosed: true }, [], [plan], input, readySites, 'bad'));
    assert.throws(() => buildReceiptReview(plan, [], [plan], input, [], 'bad'));
    assert.throws(() => buildReceiptReview(plan, [], purchasePlans, { ...input, deliveryRef: 'LG-0512-A2' }, readySites, 'bad'));
    const review = buildReceiptReview(plan, [], [plan], input, readySites, 'stale');
    assert.throws(() => applyReceiptReview([{ ...plan, notes: 'changed' }], [], review, readySites, '2026-12-08T02:45:00Z'), /đã thay đổi/);
    assert.throws(() => applyReceiptReview([plan], [], review, [], '2026-12-08T02:45:00Z'));
    assert.equal(purchaseTotals(plan).received, null);
    assert.equal(canReceivePurchase({ ...plan, direct: true }), false);
});
test('exact quantities and price formatting preserve decimal precision and zero', () => {
    assert.equal(parseReceiptQuantity('12,345'), 12345);
    assert.equal(priceLabel('12345678901234.1234'), '12.345.678.901.234,1234đ');
    assert.equal(priceLabel('0.0000'), '0đ');
    assert.equal(priceLabel(null), 'Chờ giá');
});

test('receipt field errors identify the selected line and input, preserving blank versus zero cost', () => {
    const plan = waiting(), input = form(plan);
    input.lines[0].selected = false;
    input.lines[1].cost = '-1';
    assert.throws(() => buildReceiptReview(plan, [], [plan], input, readySites, 'invalid-cost'), error => {
        assert.equal(error.name, 'ReceiptInputError');
        assert.equal(error.field, `receive-cost-${input.lines[1].id}`);
        assert.match(error.message, /^Dòng 1: Giá/);
        return true;
    });
    input.lines[1].cost = '';
    input.lines[1].quantity = '0';
    assert.throws(() => buildReceiptReview(plan, [], [plan], input, readySites, 'invalid-quantity'), error => error.field === `receive-quantity-${input.lines[1].id}`);
    input.lines[1].quantity = '1';
    assert.equal(buildReceiptReview(plan, [], [plan], input, readySites, 'blank-cost').lines[0].costPrice, null);
    input.lines[1].cost = '0';
    assert.equal(buildReceiptReview(plan, [], [plan], input, readySites, 'zero-cost').lines[0].costPrice, '0.0000');
    assert.equal(purchaseTotals(plan).received, null);
});
