import test, { after } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { purchasePlans } from '../../resources/js/ui/fixtures/purchase-plans.ts';
const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
after(() => vite.close());
const { purchasePricingLines, closePurchasePrices } = await vite.ssrLoadModule('/resources/js/ui/purchase-pricing.ts');
const draft = row => ({ code: row.plan.code, id: row.line.id, cost: '14500,1234', sale: '0', notes: 'Theo hóa đơn NCC', snapshot: row.snapshot });
test('only actually received products can be priced; draft and waiting plans are excluded', () => {
    const rows = purchasePricingLines(purchasePlans);
    assert.ok(rows.length > 0);
    assert.ok(rows.every(row => row.line.received > 0 && !['draft', 'waiting'].includes(row.plan.status)));
    assert.ok(rows.some(row => row.missingCost && !row.missingSale));
    assert.ok(rows.some(row => !row.missingCost && row.missingSale));
    assert.ok(rows.some(row => row.closed));
});
test('closing selected prices keeps exact decimals, zero and quantity/product structure', () => {
    const before = structuredClone(purchasePlans), target = purchasePricingLines(before).find(row => !row.closed);
    const result = closePurchasePrices(before, [draft(target)], '2026-12-08T01:00:00Z');
    const changed = result.rows.find(row => row.code === target.plan.code).lines.find(line => line.id === target.line.id);
    assert.equal(changed.costPrice, '14500.1234');
    assert.equal(changed.salePrice, '0.0000');
    assert.equal(changed.salesFreightClosed, true); assert.equal(changed.costFreightClosed, true);
    assert.equal(changed.received, target.line.received); assert.equal(changed.planned, target.line.planned);
    assert.equal(changed.productId, target.line.productId); assert.equal(changed.supplierId, target.line.supplierId);
    assert.equal(changed.notes, target.line.notes); // price notes belong to the pricing event.
    assert.deepEqual(before, purchasePlans);
    assert.ok(purchasePricingLines(result.rows).find(row => row.key === target.key).closed);
    for (const plan of before) for (const line of plan.lines) {
        if (plan.code === target.plan.code && line.id === target.line.id) continue;
        assert.deepEqual(result.rows.find(row => row.code === plan.code).lines.find(item => item.id === line.id), line);
    }
    assert.equal(result.history[0].notes, 'Theo hóa đơn NCC');
});
test('whole batch rejects missing/invalid price, duplicate row or stale snapshot without partial change', () => {
    const rows = structuredClone(purchasePlans), [a, b] = purchasePricingLines(rows).filter(row => !row.closed);
    for (const invalid of [{ ...draft(b), cost: '' }, { ...draft(b), sale: '-1' }, { ...draft(b), cost: '1.12345' }, { ...draft(b), snapshot: 'stale' }, { ...draft(b), notes: 'x'.repeat(1001) }]) {
        assert.throws(() => closePurchasePrices(rows, [draft(a), invalid], '2026-12-08T01:00:00Z'));
        assert.deepEqual(rows, purchasePlans);
    }
    assert.throws(() => closePurchasePrices(rows, [draft(a), draft(a)], '2026-12-08T01:00:00Z'));
    assert.throws(() => closePurchasePrices(rows, [], '2026-12-08T01:00:00Z'));
    assert.throws(() => closePurchasePrices(rows, [{ ...draft(a), code: rows[0].code, id: rows[0].lines[0].id }], '2026-12-08T01:00:00Z'));
});
test('closed batch cannot be applied twice and received quantity changes invalidate review', () => {
    const rows = structuredClone(purchasePlans), target = purchasePricingLines(rows).find(row => !row.closed), d = draft(target);
    const result = closePurchasePrices(rows, [d], '2026-12-08T01:00:00Z');
    assert.throws(() => closePurchasePrices(result.rows, [d], '2026-12-08T01:00:00Z'));
    target.line.received++;
    assert.throws(() => closePurchasePrices(rows, [d], '2026-12-08T01:00:00Z'));
});
