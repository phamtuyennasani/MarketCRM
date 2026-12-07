import test, { after } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
after(() => vite.close());
const d = await vite.ssrLoadModule('/resources/js/ui/opening-stock.ts');
const f = await vite.ssrLoadModule('/resources/js/ui/fixtures/opening-stock.ts');
const inventory = await vite.ssrLoadModule('/resources/js/ui/fixtures/inventory.ts');
const { openingDocuments: rows, openingSites: sites, openingActor: actor, openingProducts: products } = f;
const [draft, empty] = rows;
const at = '2026-12-08T12:00:00+07:00';
const line = (changes = {}) => ({ mode: 'existing', lot: 'LOT-CT-01', productId: 'ignored', status: 'HOLD', quantity: '200', cost: '0', supplier: 'ignored', receivedAt: '', fifoAt: '', costDue: '', fifoReason: '', note: 'Tách HOLD theo kiểm đếm', ...changes });
const save = (input, source = rows, who = actor, snapshot = d.openingSnapshot(draft)) => d.saveOpeningLine(source, sites, draft.id, snapshot, input, products, who);
const post = (source = rows, document = draft, counted = '1250', verified = true, who = actor, snapshot = d.openingSnapshot(document), currentSites = sites) => d.postOpeningDocument(source, currentSites, document.id, snapshot, counted, verified, who, at);

test('opening fixtures preserve quantity, shared lot attributes and missing cost distinct from zero', () => {
    assert.equal(d.openingTotal(draft), 1250000); assert.equal(d.openingTotal(empty), 0);
    for (const document of rows) d.validateOpeningDocument(document);
    assert.equal(draft.lines[1].cost, null);
    assert.equal(d.openingMoment('2026-12-04T06:00'), Date.parse('2026-12-03T23:00:00Z'));
    for (const value of ['2026-02-30T06:00', '2026-12-04T25:00', 'not-a-date']) assert.throws(() => d.openingMoment(value));
});
test('existing lot reuses immutable SP/NCC/FIFO/cost and allows another condition without double-counting before save', () => {
    const before = JSON.stringify(rows), updated = save(line());
    assert.equal(JSON.stringify(rows), before);
    const added = updated[0].lines.at(-1);
    assert.equal(d.openingTotal(updated[0]), 1450000);
    for (const key of ['productId','product','supplier','fifoAt','receivedAt','cost','costDue','fifoReason']) assert.equal(added[key], draft.lines[0][key], key);
    assert.equal(added.status, 'HOLD');
    assert.throws(() => save(line({ status: 'SELLABLE' })), /trùng/);
    assert.throws(() => save(line({ mode: 'new', productId: 'product-5' })), /Dùng lô sẵn có/);
});
test('one product can have several distinct lots; optional cost zero survives and unknown receipt date requires FIFO reason', () => {
    const input = line({ mode: 'new', lot: 'LOT-CT-NEW', productId: 'product-5', status: 'SELLABLE', quantity: '0,001', cost: '0', fifoAt: '2026-12-02T06:00' });
    assert.throws(() => save(input), /lý do FIFO/);
    const updated = save({ ...input, fifoReason: 'Ước tính theo phiếu cân.' });
    assert.equal(updated[0].lines.at(-1).quantity, 1); assert.equal(updated[0].lines.at(-1).cost, '0.0000');
    assert.equal(save({ ...input, fifoReason: 'Theo biên bản', cost: '' })[0].lines.at(-1).cost, null);
    assert.throws(() => save({ ...input, fifoAt: '2026-12-05T06:00', fifoReason: 'Ước tính' }), /không được sau/);
    const known = save({ ...input, receivedAt: '2026-12-03T05:00', fifoAt: '2026-12-01T00:00' })[0].lines.at(-1);
    assert.equal(known.fifoAt, known.receivedAt);
});
test('metadata changes validate all lines, code uniqueness and stale versions atomically', () => {
    const meta = (input, snapshot = d.openingSnapshot(draft)) => d.saveOpeningMeta(rows, sites, draft.id, snapshot, input, actor);
    assert.throws(() => meta({ code: draft.code, at: '2026-12-01T06:00', note: '' }), /FIFO/);
    assert.throws(() => meta({ code: rows[1].code, at: draft.at, note: '' }), /đã được sử dụng/);
    assert.throws(() => meta({ code: draft.code, at: draft.at, note: '' }, 'old'), /thay đổi/);
    assert.equal(meta({ code: 'TD-NEW-01', at: draft.at, note: '  Ghi chú  ' })[0].note, 'Ghi chú');
    assert.equal(rows[0].code, 'TD-SAP4-01');
});
test('counting requires exact total and a separate confirmation, rejects replay and never posts by viewing', () => {
    const before = JSON.stringify(rows);
    assert.throws(() => post(rows, draft, '1200'), /phải khớp/);
    assert.throws(() => post(rows, draft, '1250', false), /xác nhận/);
    assert.equal(JSON.stringify(rows), before);
    const result = post();
    assert.equal(result.posted.status, 'posted'); assert.equal(result.posted.counted, 1250000);
    assert.equal(result.sites.find(site => site.id === '4').ready, true);
    assert.deepEqual(result.posted.lines, draft.lines);
    assert.equal(d.openingLedgerLots(result.rows).reduce((sum, row) => sum + row.increase, 0), 1250000);
    assert.throws(() => post(result.rows, result.posted, '1250', true, actor, d.openingSnapshot(result.posted), result.sites), /Chỉ sửa/);
    assert.throws(() => d.removeOpeningLine(result.rows, result.sites, result.posted.id, d.openingSnapshot(result.posted), result.posted.lines[0].id, actor));
});
test('an empty site may post a verified zero document without inventing stock lots', () => {
    const result = post(rows, empty, '0');
    assert.equal(result.posted.status, 'posted'); assert.equal(result.posted.lines.length, 0);
    assert.equal(result.sites.find(site => site.id === '5').ready, true);
    assert.equal(d.openingLedgerLots(result.rows).length, 0);
    assert.throws(() => post(rows, empty, '', true), /kiểm đếm hợp lệ/);
    assert.throws(() => post(rows, empty, '0', false), /xác nhận/);
});
test('permissions, ready sites, invalid quantities, stale editing and deleting the last line all preserve existing records', () => {
    assert.throws(() => save(line(), rows, { ...actor, manage: false }), /quyền/);
    assert.throws(() => save(line(), rows, { ...actor, sites: ['1'] }), /quyền/);
    assert.throws(() => save(line(), rows, actor, 'stale'), /thay đổi/);
    assert.throws(() => save(line({ quantity: '0' })), /lớn hơn 0/);
    assert.throws(() => save(line({ quantity: '1,2345' })), /hợp lệ/);
    let changed = rows;
    for (const old of draft.lines) changed = d.removeOpeningLine(changed, sites, draft.id, d.openingSnapshot(changed[0]), old.id, actor);
    assert.equal(changed[0].lines.length, 0); assert.equal(draft.lines.length, 3);
});
test('ledger day and before-cutoff calculations reconcile with running-stock fixtures without new warehouse writes', () => {
    const lot = inventory.inventoryLots.find(row => row.code === 'CR-041226-002');
    const day = d.ledgerAt(lot, inventory.inventoryMovements, Date.parse('2026-12-05T00:00:00+07:00'), Date.parse('2026-12-05T23:59:59+07:00'));
    assert.deepEqual({ before: day.before, increase: day.increase, decrease: day.decrease, ending: day.ending }, { before: 0, increase: 27000, decrease: 4500, ending: 22500 });
    const before = d.ledgerAt(lot, inventory.inventoryMovements, Date.parse(lot.from) - 1, Date.parse(lot.from) - 1);
    assert.equal(before.ending, lot.before);
    assert.equal(Object.is(before.decrease, -0), false, 'zero decrease must not render as a negative zero');
});

test('opening ledger carries older stock as a starting balance without counting it again on later days', () => {
    const result = post(), midnight = Date.parse('2026-12-04T00:00:00+07:00');
    assert.equal(d.openingLedgerLots(result.rows, midnight, d.openingMoment(draft.at) - 1).length, 0);
    const sameDay = d.openingLedgerLots(result.rows, midnight, midnight + 86400000 - 1);
    assert.equal(sameDay.reduce((sum,row) => sum + row.increase, 0), 1250000);
    const nextDay = d.openingLedgerLots(result.rows, midnight + 86400000, midnight + 2 * 86400000 - 1);
    assert.equal(nextDay.reduce((sum,row) => sum + row.before, 0), 1250000);
    assert.equal(nextDay.reduce((sum,row) => sum + row.increase, 0), 0);
    assert.equal(nextDay.reduce((sum,row) => sum + row.ending, 0), 1250000);
});

test('readonly condition history includes losses and HOLD receipts without relabeling admin adjustments as losses', () => {
    const before = JSON.stringify(inventory);
    const history = d.stockConditionHistory(inventory.inventoryLots, inventory.inventoryMovements, inventory.inventoryHistory, Date.parse('2026-12-04T00:00:00+07:00'), Date.parse('2026-12-05T23:59:59+07:00'));
    const loss = history.find(row => row.code === 'HH-0412-01');
    assert.equal(loss.label, 'Hao hụt'); assert.equal(loss.before, 115000); assert.equal(loss.delta, -3000); assert.equal(loss.after, 112000);
    const returned = history.find(row => row.id === 'cr-hold');
    assert.equal(returned.label, 'Nhập tạm giữ từ hàng trả'); assert.equal(returned.before, 0); assert.equal(returned.after, 22500);
    assert.equal(history.find(row => row.code === 'DC-0512-03').label, 'Điều chỉnh HOLD');
    assert.equal(history.find(row => row.code === 'DC-0512-04').after, 22500);
    assert.equal(JSON.stringify(inventory), before);
});
