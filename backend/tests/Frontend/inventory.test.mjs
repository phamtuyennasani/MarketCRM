import test, { after } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
after(() => vite.close());
const domain = await vite.ssrLoadModule('/resources/js/ui/inventory.ts');
const fixture = await vite.ssrLoadModule('/resources/js/ui/fixtures/inventory.ts');
const { inventoryLots: lots, inventoryHistory: history, inventoryMovements: movements, inventoryActor: actor } = fixture;
const { stockPairs, stockSnapshot, stockScope, stockLedger, parseStock, reviewStockAdjustment, applyStockAdjustment, adjustmentTotals } = domain;
const at = '2026-12-08T10:00:00+07:00';
function draft(changes = {}) { const scope = stockScope(lots, '2', 'product-2', 'HOLD'); return { siteId: '2', productId: 'product-2', status: 'HOLD', mode: 'correct', amount: '18', reason: 'damaged', evidence: '', note: 'Loại bỏ 4,5 kg cà rốt hỏng.', reference: '', allocations: [{ lot: 'CR-041226-002', amount: '-4,5' }], snapshot: stockSnapshot(scope), ...changes }; }
const post = (input = draft(), records = lots, documents = history, who = actor, code = 'DC-DEMO-0001') => applyStockAdjustment(records, documents, movements, input, who, code, at);

test('stock fixtures reconcile 12 product/site rows, 17 actual lots and every readonly lot ledger', () => {
    const pairs = stockPairs(lots, actor.sites);
    assert.equal(pairs.length, 12); assert.equal(lots.length, 17);
    assert.equal(pairs.reduce((sum, row) => sum + row.total, 0), 1797500);
    assert.equal(pairs.reduce((sum, row) => sum + row.sellable, 0), 1760000);
    assert.equal(pairs.reduce((sum, row) => sum + row.hold, 0), 37500);
    assert.equal(lots.filter(row => row.status === 'HOLD').length, 2);
    assert.equal(history.length, 9);
    for (const lot of lots) assert.equal(stockLedger(lot, movements).ending, lot.quantity, lot.code);
    const sample = stockLedger(lots.find(row => row.code === 'LOT-CT-01'), movements);
    assert.equal(sample.net, 14000); assert.equal(sample.ending, 114000); assert.equal(sample.amount('opening'), 0);
    assert.equal(sample.amount('legacy_in') + sample.amount('legacy_out'), 0);
    assert.equal(stockPairs(lots, ['2']).length, 2);
});
test('kg parsing is exact to grams, accepts signed allocation and rejects rounding or ambiguous invalid input', () => {
    for (const [value, grams] of [['22,5', 22500], ['0.001', 1], ['999999999.999', 999999999999], ['0', 0]]) assert.equal(parseStock(value), grams);
    assert.equal(parseStock('-4,5', true), -4500); assert.equal(parseStock('+2', true), 2000);
    for (const value of ['1,2345', '1.234,5', '1e3', '-1', 'Infinity', '', 'NaN', '1 000']) assert.throws(() => parseStock(value));
});
test('review is read only; posting changes only allocated HOLD lot and adds immutable linked history and ledger', () => {
    const before = JSON.stringify({ lots, history, movements });
    const review = reviewStockAdjustment(lots, history, draft(), actor);
    assert.equal(review.lines[0].after, 18000);
    assert.equal(JSON.stringify({ lots, history, movements }), before);
    const result = post();
    assert.equal(result.lots.find(row => row.code === 'CR-041226-002').quantity, 18000);
    assert.deepEqual(result.lots.filter(row => row.code !== 'CR-041226-002'), lots.filter(row => row.code !== 'CR-041226-002'));
    assert.deepEqual(result.history.slice(1), history);
    assert.equal(result.movements.length, movements.length + 1);
    assert.equal(stockLedger(result.lots.find(row => row.code === 'CR-041226-002'), result.movements).matches, true);
    assert.equal(result.document.actor, actor.name); assert.equal(result.document.at, at);
});
test('manual allocation must be unique, same scope, same direction and exactly equal the delta', () => {
    const scope = stockScope(lots, '2', 'product-2', 'SELLABLE');
    const input = draft({ status: 'SELLABLE', mode: 'delta', amount: '-3', snapshot: stockSnapshot(scope), allocations: [{ lot: 'CR-041226-001', amount: '-1' }, { lot: 'CR-041226-003', amount: '-2' }] });
    assert.equal(post(input).document.lines.length, 2);
    for (const allocations of [[{ lot: 'CR-041226-001', amount: '-1' }], [{ lot: 'CR-041226-001', amount: '-4' }, { lot: 'CR-041226-003', amount: '+1' }], [{ lot: 'CR-041226-001', amount: '-1' }, { lot: 'CR-041226-001', amount: '-2' }], [{ lot: 'CR-041226-002', amount: '-3' }], [{ lot: 'SS-041226-001', amount: '-3' }]]) assert.throws(() => post({ ...input, allocations }));
    assert.throws(() => post(draft({ amount: '0', allocations: [{ lot: 'CR-041226-002', amount: '-23' }] })));
});
test('increase requires evidence and corrections retain the original document and never silently reverse it', () => {
    const increase = draft({ mode: 'delta', amount: '+4,5', allocations: [{ lot: 'CR-041226-002', amount: '+4,5' }], reason: 'weighing', reference: 'DC-0512-03' });
    assert.throws(() => post(increase), /căn cứ nguồn/);
    const result = post({ ...increase, evidence: 'BB-QA-01' });
    assert.equal(result.lots.find(row => row.code === 'CR-041226-002').quantity, 27000);
    assert.equal(result.history[0].reference, 'DC-0512-03');
    assert.deepEqual(result.history.find(row => row.code === 'DC-0512-03'), history[0]);
    assert.throws(() => post({ ...increase, evidence: 'BB-QA-01', reference: 'DC-0412-02' }), /tham chiếu/);
});
test('permissions, counting sites, missing reason/note, zero changes and stale snapshots reject atomically', () => {
    const before = JSON.stringify(lots);
    assert.throws(() => post(draft(), lots, history, { ...actor, adjust: false }), /quyền/);
    assert.throws(() => post(draft(), lots, history, { ...actor, sites: ['1'] }), /quyền/);
    assert.throws(() => post(draft(), lots, history, { ...actor, readySites: ['1'] }), /kiểm kê/);
    for (const input of [draft({ reason: '' }), draft({ note: ' ' }), draft({ amount: '22,5' }), draft({ snapshot: 'old' }), draft({ mode: 'invalid' })]) assert.throws(() => post(input));
    const changed = lots.map(row => row.code === 'CR-041226-002' ? { ...row, quantity: row.quantity - 1 } : row);
    assert.throws(() => post(draft(), changed), /thay đổi/);
    assert.equal(JSON.stringify(lots), before);
});
test('a posted document cannot be confirmed twice; adjustments do not merge independent sites or stock conditions', () => {
    const input = draft(), result = post(input);
    assert.throws(() => post(input, result.lots, result.history), /đã được ghi nhận/);
    assert.throws(() => post(input, result.lots, result.history, actor, 'DC-DEMO-0002'), /thay đổi/);
    assert.deepEqual(adjustmentTotals(result.document), { before: 22500, delta: -4500, after: 18000 });
    assert.equal(stockPairs(result.lots, actor.sites).find(row => row.id === '2:product-2').sellable, 240000);
});
