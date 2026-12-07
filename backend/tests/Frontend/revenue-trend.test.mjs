import test from 'node:test';
import assert from 'node:assert/strict';
import { revenueAxis, revenueView } from '../../resources/js/ui/revenue-trend.ts';

test('week includes seven business dates across month and year boundaries', () => {
    const rows = [
        { businessDate: '2026-12-27', value: 999 },
        { businessDate: '2026-12-28', value: 1 },
        { businessDate: '2027-01-03', value: 2 },
    ];
    const result = revenueView(rows, 'week');
    assert.deepEqual(result.items.map(item => item.label), ['28/12', '03/01']);
    assert.equal(result.items.reduce((sum,item) => sum + item.value, 0), 3);
    assert.match(result.caption, /28\/12\/2026 – 03\/01\/2027/);
});

test('quarter groups the included business dates by Monday week without losing or duplicating money', () => {
    const rows = [
        { businessDate: '2026-10-03', value: 999 },
        { businessDate: '2026-10-04', value: 4.15 },
        { businessDate: '2027-01-02', value: 2.2 },
        { businessDate: '2027-01-03', value: 3.3 },
    ];
    const result = revenueView(rows, 'quarter');
    assert.equal(result.items.length, 2);
    assert.deepEqual(result.items.map(item => item.value), [4.15, 5.5]);
    assert.equal(result.items[1].label, '02/01–03/01');
    assert.match(result.items[1].description, /5.500.000đ/);
});

test('month handles the end of February without including the previous period', () => {
    const result = revenueView([
        { businessDate: '2027-02-28', value: 999 },
        { businessDate: '2027-03-01', value: 10 },
        { businessDate: '2027-03-31', value: 20 },
    ], 'month');
    assert.deepEqual(result.items.map(item => item.label), ['01/03', '31/03']);
});

test('different views select different data without modifying the source', () => {
    const rows = Object.freeze(Array.from({ length: 100 }, (_,i) => Object.freeze({
        businessDate: new Date(Date.UTC(2026, 8, 1 + i)).toISOString().slice(0, 10), value: i + 1,
    })));
    const week = revenueView(rows, 'week'), month = revenueView(rows, 'month'), quarter = revenueView(rows, 'quarter');
    assert.equal(week.items.length, 7);
    assert.equal(month.items.length, 30);
    assert.ok(quarter.items.length > 12);
    assert.notDeepEqual(week.items, month.items);
    assert.notDeepEqual(month.items, quarter.items);
    assert.equal(rows[0].value, 1);
});

test('the vertical axis covers daily and aggregated values, and remains valid for no revenue', () => {
    assert.equal(revenueAxis([42.3, 54.85]).max, 60);
    for (const values of [[300.55, 405.7], [0], []]) {
        const axis = revenueAxis(values);
        assert.ok(axis.max > 0 && axis.max >= Math.max(0, ...values));
        assert.equal(axis.ticks.length, 5);
        assert.equal(axis.ticks.at(-1), 0);
    }
});

test('an empty source produces no invented revenue', () => {
    assert.deepEqual(revenueView([], 'quarter').items, []);
});

test('the shared dashboard date range takes precedence over a chart shortcut', () => {
    const result = revenueView([
        { businessDate: '2026-12-03', value: 999 },
        { businessDate: '2026-12-04', value: 54.85 },
        { businessDate: '2026-12-05', value: 999 },
    ], 'week', [new Date(2026,11,4), new Date(2026,11,4)]);
    assert.deepEqual(result.items.map(item => item.value), [54.85]);
    assert.match(result.caption, /04\/12\/2026 – 04\/12\/2026/);
});
