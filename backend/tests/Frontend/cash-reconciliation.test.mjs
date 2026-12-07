import test, { after } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
after(() => vite.close());
const domain = await vite.ssrLoadModule('/resources/js/ui/cash-reconciliation.ts');
const fixtures = await vite.ssrLoadModule('/resources/js/ui/fixtures/cash-reconciliation.ts');
const { cashActor, cashCounts, cashDeposits, cashReceipts } = fixtures;
const { cashOverview, cashCountTotal, cashCountDifference, parseCashAmount, cashSnapshot, decideCashCount, confirmCashDeposit, cancelCashDeposit } = domain;
const at = '2026-12-08T08:00:00+07:00';
const pending = cashCounts[0], deposit = cashDeposits[0], cancelTarget = cashDeposits.find(row => row.code === 'NP-0512-04');
const confirm = (rows = cashDeposits, row = deposit, input = { actual: '8.000.000đ', verifiedNotDelivered: true, note: 'Đã đối chiếu 2 triệu chưa giao.' }, actor = cashActor, snapshot = cashSnapshot(row)) => confirmCashDeposit(rows, row.code, snapshot, input, actor, at);

test('cash fixture reconciles 24 receipts, eight debt receipts, refund split and denomination differences', () => {
    assert.equal(cashReceipts.length, 24);
    assert.equal(new Set(cashReceipts.map(row => row.code)).size, 24);
    assert.deepEqual(cashOverview(cashReceipts, cashCounts, cashDeposits, cashActor), { sales: 46200000, debt: 6400000, debtReceipts: 8, refunds: 20000, counts: 1, deposits: 3 });
    assert.equal(fixtures.cashRefundCase.payable - fixtures.cashRefundCase.paid, 30000);
    assert.equal(cashCountTotal(pending), 8600000);
    assert.equal(cashCountDifference(pending), -50000);
    assert.equal(cashCountDifference(cashCounts[1]), 0);
});
test('cash input preserves exact integer đồng and rejects negative, fractions, exponents and unsafe integers', () => {
    for (const input of ['8000000', '8.000.000', '8.000.000đ', ' 8.000.000 đ ']) assert.equal(parseCashAmount(input), 8000000);
    assert.equal(parseCashAmount('0'), 0);
    for (const value of ['', '-1', '1,5', '1.50', '1e6', '1 000', '9.007.199.254.740.993', 'NaN', 'Infinity']) assert.throws(() => parseCashAmount(value));
});
test('approving a cash count preserves book, denominations, discrepancy and every other document', () => {
    const before = JSON.stringify([cashCounts, cashDeposits, cashReceipts]);
    const rows = decideCashCount(cashCounts, pending.code, cashSnapshot(pending), 'approve', '', cashActor, at);
    assert.equal(rows[0].status, 'approved'); assert.equal(rows[0].version, 2);
    assert.equal(rows[0].book, 8650000); assert.equal(cashCountDifference(rows[0]), -50000);
    assert.deepEqual(rows[0].denominations, pending.denominations);
    assert.equal(rows[0].decision.actor, 'Chú Tư');
    assert.deepEqual(rows.slice(1), cashCounts.slice(1));
    assert.equal(JSON.stringify([cashCounts, cashDeposits, cashReceipts]), before);
    assert.throws(() => decideCashCount(rows, pending.code, cashSnapshot(pending), 'approve', '', cashActor, at), /thay đổi/);
});
test('return and cancellation require reasons and every count decision rechecks state, permission, site and snapshot', () => {
    for (const action of ['return', 'cancel']) {
        assert.throws(() => decideCashCount(cashCounts, pending.code, cashSnapshot(pending), action, '', cashActor, at), /lý do/);
        const rows = decideCashCount(cashCounts, pending.code, cashSnapshot(pending), action, 'Đã đối chiếu chứng từ.', cashActor, at);
        assert.equal(rows[0].status, action === 'return' ? 'returned' : 'cancelled');
        assert.equal(cashCountTotal(rows[0]), 8600000);
    }
    for (const actor of [{ ...cashActor, approveCount: false }, { ...cashActor, sites: ['1'] }]) assert.throws(() => decideCashCount(cashCounts, pending.code, cashSnapshot(pending), 'approve', '', actor, at), /quyền/);
    assert.throws(() => decideCashCount(cashCounts, cashCounts[1].code, cashSnapshot(cashCounts[1]), 'approve', '', cashActor, at), /chờ duyệt/);
    assert.throws(() => decideCashCount([{ ...pending, book: 9000000 }], pending.code, cashSnapshot(pending), 'approve', '', cashActor, at), /thay đổi/);
});
test('partial deposit confirmation requires verified non-delivery and reason, and never changes planned amount or receipts', () => {
    assert.throws(() => confirm(cashDeposits, deposit, { actual: '8000000', verifiedNotDelivered: false, note: 'Ghi chú' }), /chưa được giao/);
    assert.throws(() => confirm(cashDeposits, deposit, { actual: '8000000', verifiedNotDelivered: true, note: '' }), /lý do/);
    const before = JSON.stringify([cashDeposits, cashReceipts]);
    const rows = confirm();
    assert.equal(rows[0].status, 'confirmed'); assert.equal(rows[0].actual, 8000000); assert.equal(rows[0].notDelivered, 2000000);
    assert.equal(rows[0].expected, 10000000); assert.equal(rows[0].version, 2);
    assert.equal(JSON.stringify([cashDeposits, cashReceipts]), before);
    assert.throws(() => confirm(rows, deposit), /thay đổi/);
    assert.throws(() => confirm(rows, rows[0]), /Chờ xác nhận/);
});
test('deposit confirmation rechecks recipient, permission, original shift and whole snapshot', () => {
    for (const actor of [{ ...cashActor, id: 'OTHER' }, { ...cashActor, confirmDeposit: false }, { ...cashActor, sites: ['6'] }]) assert.throws(() => confirm(cashDeposits, deposit, undefined, actor));
    const closed = { ...deposit, shiftOpen: false };
    assert.throws(() => confirm([closed], closed), /Ca gốc/);
    assert.throws(() => confirm([{ ...deposit, expected: 9000000 }], deposit), /thay đổi/);
    assert.throws(() => confirm(cashDeposits, deposit, { actual: '10000001', verifiedNotDelivered: true, note: 'Lớn hơn' }), /lớn hơn/);
    const full = confirm(cashDeposits, deposit, { actual: '10000000', verifiedNotDelivered: false, note: '' });
    assert.equal(full[0].notDelivered, 0);
    const zero = confirm(cashDeposits, deposit, { actual: '0', verifiedNotDelivered: true, note: 'Xác minh chưa giao toàn bộ.' });
    assert.equal(zero[0].actual, 0); assert.equal(zero[0].notDelivered, 10000000);
});
test('cancellation retains document and expected cash, requires explicit evidence, and cannot cancel confirmed or readonly deposits', () => {
    const call = (rows, row, verified, note, actor = cashActor) => cancelCashDeposit(rows, row.code, cashSnapshot(row), verified, note, actor, at);
    assert.throws(() => call(cashDeposits, cancelTarget, false, 'Lý do'), /chưa được giao/);
    assert.throws(() => call(cashDeposits, cancelTarget, true, ''), /lý do/);
    assert.throws(() => call(cashDeposits, cashDeposits[1], true, 'Lý do'), /quyền/);
    assert.throws(() => call(cashDeposits, cancelTarget, true, 'Lý do', { ...cashActor, cancelDeposit: false }), /quyền/);
    const rows = call(cashDeposits, cancelTarget, true, 'Bấm nhầm, xác minh tiền còn tại sạp.');
    const result = rows.find(row => row.code === cancelTarget.code);
    assert.equal(result.status, 'cancelled'); assert.equal(result.expected, 6000000); assert.equal(result.actual, undefined);
    assert.equal(rows.length, cashDeposits.length);
    assert.throws(() => call(rows, result, true, 'Lặp'), /Chờ xác nhận/);
    const confirmed = confirm();
    assert.throws(() => call(confirmed, confirmed[0], true, 'Đã nhận một phần'), /Chờ xác nhận/);
});
