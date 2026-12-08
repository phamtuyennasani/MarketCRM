import test, { after } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
after(() => vite.close());
const d = await vite.ssrLoadModule('/resources/js/ui/cutover.ts');
const debt = await vite.ssrLoadModule('/resources/js/ui/debt-ledger.ts');
const { cutoverFixture, cutoverActor: actor } = await vite.ssrLoadModule('/resources/js/ui/fixtures/cutover.ts');
const { businessPeriods } = await vite.ssrLoadModule('/resources/js/ui/fixtures/business-periods.ts');
const clone = value => JSON.parse(JSON.stringify(value));
const at = '2026-12-08T02:00:00Z';
const draft = changes => ({ siteId: '4', code: 'CS-SAP4-NEW', source: 'BB-BAN-GIAO-04', notes: 'Đối chiếu số cũ', proposed: '', ...changes });
const prepared = changes => d.prepareCutover(cutoverFixture(), draft(changes), actor, at);
const frozen = () => { const world = prepared(); return d.freezeCutover(world, d.previewFreeze(world, 'CS-SAP4-NEW', 'Đã kiểm đếm cuối ca', actor, at), actor, at); };

test('preparation selects one batch but does not freeze, enable finance, initialize debt or change other sites', () => {
    const world = cutoverFixture(), original = JSON.stringify(world), next = d.prepareCutover(world, draft(), actor, at);
    const batch = next.batches[0], site = next.sites.find(row => row.id === '4');
    assert.equal(batch.state, 'preparing'); assert.equal(batch.frozen, undefined); assert.equal(site.finance, false); assert.equal(site.selected, batch.code);
    assert.deepEqual(next.debt, world.debt); assert.deepEqual(next.sites.filter(row => row.id !== '4'), world.sites.filter(row => row.id !== '4'));
    assert.equal(JSON.stringify(world), original);
    assert.throws(() => d.prepareCutover(next, draft({ code: 'SECOND' }), actor, at), /đã có đợt/);
    for (const change of [{ siteId: '1' }, { code: 'bad code' }, { code: 'CS-SAP2-2026' }, { source: '' }, { notes: 'x'.repeat(1001) }, { proposed: '2026-02-30' }]) assert.throws(() => prepared(change));
    assert.throws(() => d.prepareCutover(world, draft(), { ...actor, manage: false }, at));
    assert.throws(() => d.prepareCutover(world, draft(), { ...actor, sites: ['2'] }, at));
});

test('freeze validates site-local blockers, latest basis, cutoff and snapshot again, and assigns confirmation time once', () => {
    const world = prepared(), before = JSON.stringify(world), review = d.previewFreeze(world, 'CS-SAP4-NEW', 'Căn cứ kiểm đếm', actor, at);
    assert.equal(JSON.stringify(world), before);
    const next = d.freezeCutover(world, review, actor, '2026-12-08T02:01:00Z');
    assert.equal(next.batches[0].frozen.at, '2026-12-08T02:01:00Z'); assert.equal(next.batches[0].frozen.by, actor.name);
    assert.deepEqual(next.batches[0].frozen.basis, world.sites.find(row => row.id === '4').legacy);
    assert.equal(next.sites.find(row => row.id === '4').finance, false); assert.deepEqual(next.debt, world.debt);
    assert.throws(() => d.freezeCutover(next, review, actor, at), /đóng băng lại/);
    for (const mutate of [w => { w.sites[3].openShift = 'OPEN'; }, w => { w.sites[3].counting = 'KK'; }, w => { w.sites[3].ready = false; }, w => { w.sites[3].legacy.fingerprint = 'changed'; }, w => { w.sites[3].legacy.version++; }, w => { w.sites[3].selected = null; }, w => { w.batches[0].version++; }]) {
        const changed = clone(world); mutate(changed); const saved = JSON.stringify(changed);
        assert.throws(() => d.freezeCutover(changed, review, actor, at)); assert.equal(JSON.stringify(changed), saved);
    }
    assert.throws(() => d.previewFreeze(prepared({ proposed: '2026-12-09' }), 'CS-SAP4-NEW', 'Căn cứ', actor, at), /Chưa đến/);
    assert.throws(() => d.previewFreeze(world, 'CS-SAP4-NEW', '', actor, at), /Nhập căn cứ/);
    assert.throws(() => d.previewFreeze(world, 'CS-SAP4-NEW', 'Căn cứ', actor, '2026-12-03T01:00:00Z'), /Thời điểm/);
    const blocked = prepared({ siteId: '3', code: 'CS-SAP3-NEW' });
    assert.match(d.freezeBlockers(blocked, 'CS-SAP3-NEW', actor, at).join(' '), /CA-0412-S3.*KK-0412-02/);
    assert.deepEqual(d.freezeBlockers(world, 'CS-SAP4-NEW', actor, at), [], 'site 3 blockers must not block site 4');
});

test('activation selects by starting business day, active period and site participation rather than freeze time', () => {
    const world = cutoverFixture();
    assert.deepEqual(d.eligibleCutoverPeriods(world, 'CS-SAP2-2026', businessPeriods, actor).map(row => row.code), ['KY-0412']);
    const target = clone(businessPeriods.find(row => row.code === 'KY-0412'));
    assert.equal(target.start, world.batches[0].frozen.basis.start.replace('03', '04'));
    for (const mutate of [p => { p.status = 'draft'; }, p => { p.start = '2026-12-03'; }, p => { p.participants[1].status = 'skipped'; }, p => { p.participants[1].shiftCode = 'EXISTING-CLOSED-SHIFT'; }, p => { p.participants[1].status = 'closed'; }]) {
        const period = clone(target); mutate(period); assert.ok(d.activationBlock(world, 'CS-SAP2-2026', period, actor));
    }
    const record = clone(world); record.sites[1].legacy.snapshot = 'OTHER'; assert.match(d.activationBlock(record, 'CS-SAP2-2026', target, actor), /đã thay đổi/);
    assert.deepEqual(d.eligibleCutoverPeriods(frozen(), 'CS-SAP4-NEW', businessPeriods, actor), [], 'site 4 is skipped in the current active period');
});

test('activation is reviewed once, allows unfinished debt and preserves unknown balances, basis and stock-only state', () => {
    const world = cutoverFixture(), before = JSON.stringify(world), periods = clone(businessPeriods);
    const review = d.previewActivation(world, 'CS-SAP2-2026', 'KY-0412', periods, actor);
    assert.deepEqual(review.progress, { initialized: 8, total: 12 }); assert.equal(JSON.stringify(world), before);
    const next = d.activateCutover(world, review, periods, actor, at);
    assert.equal(next.batches[0].state, 'active'); assert.equal(next.sites[1].finance, true); assert.ok(next.batches[0].activation.epoch);
    assert.deepEqual(next.debt, world.debt); assert.deepEqual(next.batches[0].frozen, world.batches[0].frozen);
    assert.equal(next.debt.accounts.filter(row => row.siteId === '2' && row.debt === null).length, 4);
    assert.deepEqual(next.sites.filter(row => row.id !== '2'), world.sites.filter(row => row.id !== '2'));
    assert.throws(() => d.activateCutover(next, review, periods, actor, at));
    for (const change of [p => { p[1].version++; }, p => { p[1].participants[1].status = 'skipped'; }, p => { p[1].status = 'closing'; }]) {
        const changed = clone(periods); change(changed); assert.throws(() => d.activateCutover(world, review, changed, actor, at));
    }
    assert.throws(() => d.activateCutover(world, review, periods, { ...actor, manage: false }, at));
    const changed = clone(world); changed.debt.accounts[8].initialized = true; assert.throws(() => d.activateCutover(changed, review, periods, actor, at), /đã thay đổi/);
    assert.throws(() => d.activateCutover(world, { ...review, periodCode: 'KY-0512' }, periods, actor, at));
    periods[1].status = 'closed'; assert.equal(next.batches[0].activation.period.code, 'KY-0412', 'result stores the effective period at activation');
});

test('opening debt is scoped to the frozen batch before finance activation, with zero distinct from unknown and separate permissions', () => {
    const world = cutoverFixture(), projected = d.cutoverDebtWorld(world, 'CS-SAP2-2026', actor);
    assert.equal(projected.sites[0].finance, false); assert.equal(projected.accounts.length, 12);
    const input = { kind: 'opening', accountId: 'cutover-2-9', amount: '0', code: 'ND-CUTOVER-NEW', reason: '', evidence: 'Khách xác nhận không có nợ cũ.' };
    const review = debt.previewDebt(projected, input, d.cutoverDebtActor(actor));
    assert.equal(review.before, null); assert.equal(review.amount, '0');
    const next = d.postCutoverOpening(world, 'CS-SAP2-2026', review, { ...actor, manage: false }, at);
    assert.deepEqual(d.cutoverDebtProgress(next, 'CS-SAP2-2026', actor), { initialized: 9, total: 12 });
    assert.equal(next.debt.accounts[8].debt, '0'); assert.equal(next.debt.accounts[9].debt, null); assert.equal(next.sites[1].finance, false);
    assert.deepEqual(next.batches, world.batches); assert.deepEqual(next.sites, world.sites);
    assert.deepEqual(next.debt.accounts.filter(row => row.siteId !== '2'), world.debt.accounts.filter(row => row.siteId !== '2'));
    assert.throws(() => d.postCutoverOpening(next, 'CS-SAP2-2026', review, actor, at), /khởi tạo/);
    assert.throws(() => d.postCutoverOpening(world, 'CS-SAP1-2026', review, actor, at));
    for (const denied of [{ ...actor, opening: false }, { ...actor, viewDebt: false }, { ...actor, sites: ['4'] }]) assert.throws(() => d.postCutoverOpening(world, 'CS-SAP2-2026', review, denied, at));
    assert.equal(d.cutoverDebtWorld(world, 'missing', actor), null);
    assert.equal(d.cutoverDebtWorld(world, 'CS-SAP2-2026', { ...actor, viewDebt: false }), null);
    assert.equal(d.cutoverDebtProgress(world, 'CS-SAP2-2026', { ...actor, viewDebt: false }), null);
    assert.equal(d.cutoverDebtWorld(prepared(), 'CS-SAP4-NEW', actor), null);
    assert.throws(() => debt.previewDebt(projected, { ...input, kind: 'adjustment', amount: '1', reason: 'Điều chỉnh' }, d.cutoverDebtActor(actor)), /quyền/);
});
