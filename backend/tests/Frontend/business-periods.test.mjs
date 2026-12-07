import test from 'node:test';
import assert from 'node:assert/strict';
import { activateBusinessPeriod, cancelBusinessPeriod, closeBusinessPeriod, createBusinessPeriod, nextPeriodDate, periodLabel, periodProgress, skipBusinessParticipant, validPeriodDate } from '../../resources/js/ui/business-periods.ts';
import { businessPeriods, periodSites } from '../../resources/js/ui/fixtures/business-periods.ts';
const current = code => businessPeriods.find(period => period.code === code);

test('period calendar handles leap/month/year boundaries and uses start-day shift labels', () => {
    assert.equal(nextPeriodDate('2026-12-31'), '2027-01-01');
    assert.equal(nextPeriodDate('2028-02-28'), '2028-02-29');
    assert.equal(nextPeriodDate('2028-02-29'), '2028-03-01');
    for (const value of ['2026-02-29', '2026-04-31', '2026-13-01', 'not-date']) assert.equal(validPeriodDate(value), false);
    assert.equal(periodLabel(current('KY-0412')), 'Ca ngày 04/12/2026');
});
test('draft creation snapshots all sites, requires next-day end and rejects duplicate date/code', () => {
    const draft = { start: '2026-12-06', end: '2026-12-07', code: '' };
    const before = structuredClone(businessPeriods);
    const result = createBusinessPeriod(before, draft, periodSites);
    assert.equal(result[0].status, 'draft');
    assert.equal(result[0].participants.length, periodSites.length);
    assert.equal(result[0].participants[2].status, 'not-operating');
    assert.ok(result[0].participants.filter(site => site.siteId !== '3').every(site => site.status === 'not-open' && !site.shiftCode));
    assert.deepEqual(before, businessPeriods);
    for (const invalid of [{ ...draft, end: '2026-12-08' }, { ...draft, start: '2026-12-04', end: '2026-12-05' }, { ...draft, code: 'ky-0412' }, { ...draft, code: 'bad code' }]) assert.throws(() => createBusinessPeriod(before, invalid, periodSites));
    const replacement = createBusinessPeriod(before, { start: '2026-12-01', end: '2026-12-02', code: 'KY-0112-NEW' }, periodSites);
    assert.equal(replacement.filter(row => row.start === '2026-12-01').length, 2);
    assert.equal(replacement.find(row => row.code === 'KY-0112').status, 'cancelled');
    assert.throws(() => createBusinessPeriod(before, draft, [...periodSites, periodSites[0]]));
});
test('activation rolls former active to closing without changing any shift or older history', () => {
    const before = structuredClone(businessPeriods);
    const result = activateBusinessPeriod(before, 'KY-0512', 1);
    assert.equal(result.filter(row => row.status === 'active').length, 1);
    assert.equal(result.find(row => row.code === 'KY-0512').status, 'active');
    assert.equal(result.find(row => row.code === 'KY-0412').status, 'closing');
    for (const row of before) assert.deepEqual(result.find(item => item.code === row.code).participants, row.participants);
    assert.deepEqual(result.find(row => row.code === 'KY-0212'), current('KY-0212'));
    assert.deepEqual(before, businessPeriods);
    assert.throws(() => activateBusinessPeriod(result, 'KY-0512', 1));
    assert.throws(() => activateBusinessPeriod(result, 'KY-0512', 2));
    const older = createBusinessPeriod(before, { start: '2026-12-01', end: '2026-12-02', code: 'KY-OLD-REPLACEMENT' }, periodSites);
    assert.throws(() => activateBusinessPeriod(older, 'KY-OLD-REPLACEMENT', 1));
});
test('cancel only draft, retain record and reject replay or stale confirmations', () => {
    const result = cancelBusinessPeriod(businessPeriods, 'KY-0512', 1);
    assert.equal(result.length, businessPeriods.length);
    assert.equal(result[0].status, 'cancelled');
    assert.deepEqual(result[0].participants, businessPeriods[0].participants);
    for (const row of businessPeriods.filter(row => row.status !== 'draft')) assert.throws(() => cancelBusinessPeriod(businessPeriods, row.code, row.version));
    assert.throws(() => cancelBusinessPeriod(result, 'KY-0512', 1));
    assert.throws(() => activateBusinessPeriod(result, 'KY-0512', 2));
});
test('progress excludes skipped and not-operating snapshots; skipped site requires reason and cannot hide an open shift', () => {
    assert.equal(periodProgress(current('KY-0412')).closed, 3);
    assert.equal(periodProgress(current('KY-0412')).total, 4);
    assert.equal(periodProgress(current('KY-0412')).blockers[0].siteId, '2');
    const before = structuredClone(businessPeriods);
    for (const reason of ['', '  ', 'x'.repeat(1001)]) assert.throws(() => skipBusinessParticipant(before, 'KY-0412', 1, '2', reason));
    const result = skipBusinessParticipant(before, 'KY-0412', 1, '2', '  Sửa điện  ');
    const period = result.find(row => row.code === 'KY-0412');
    assert.equal(periodProgress(period).total, 3);
    assert.equal(periodProgress(period).blockers.length, 0);
    assert.equal(period.participants.find(site => site.siteId === '2').reason, 'Sửa điện');
    assert.deepEqual(before, businessPeriods);
    assert.throws(() => skipBusinessParticipant(result, 'KY-0412', 1, '2', 'Trùng'));
    for (const site of current('KY-0312').participants.filter(site => site.status !== 'not-open')) assert.throws(() => skipBusinessParticipant(before, 'KY-0312', 1, site.siteId, 'Không được bỏ qua'));
});
test('closing is blocked by every unfinished status, succeeds only after all required sites completed, never closes their shifts', () => {
    for (const status of ['not-open', 'open', 'counting', 'cash-review']) {
        const rows = structuredClone(businessPeriods), period = rows.find(row => row.code === 'KY-0412');
        period.participants.find(site => site.siteId === '2').status = status;
        assert.throws(() => closeBusinessPeriod(rows, period.code, period.version));
        assert.equal(period.status, 'active');
    }
    const prepared = skipBusinessParticipant(businessPeriods, 'KY-0412', 1, '2', 'Sạp nghỉ sửa quầy');
    const result = closeBusinessPeriod(prepared, 'KY-0412', 2);
    const period = result.find(row => row.code === 'KY-0412');
    assert.equal(period.status, 'closed');
    assert.deepEqual(period.participants, prepared.find(row => row.code === period.code).participants);
    assert.throws(() => closeBusinessPeriod(result, period.code, 3));
    assert.throws(() => closeBusinessPeriod(businessPeriods, 'KY-0512', 1));
    assert.throws(() => closeBusinessPeriod(businessPeriods, 'missing', 1));
});
