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

test('a fixed chart window ends at its own latest business date', () => {
    const result = revenueView([
        { businessDate: '2026-12-03', value: 999 },
        { businessDate: '2026-12-04', value: 54.85 },
        { businessDate: '2026-12-05', value: 999 },
    ], 'week');
    assert.deepEqual(result.items.map(item => item.value), [999, 54.85, 999]);
    assert.match(result.caption, /29\/11\/2026 – 05\/12\/2026/);
});

const siteDays = [
    { businessDate: '2026-11-30', value: 999, sites: [{ id: 'a', label: 'Sạp 1', value: 1.1 }, { id: 'b', label: 'Sạp 2', value: 2.2 }] },
    { businessDate: '2026-12-01', value: 999, sites: [{ id: 'a', label: 'Sạp 1', value: 3.3 }, { id: 'b', label: 'Sạp 2', value: 4.4 }] },
    { businessDate: '2026-12-04', value: 999, sites: [{ id: 'a', label: 'Sạp 1', value: 5.5 }, { id: 'b', label: 'Sạp 2', value: 0 }] },
];

test('each system point is calculated from the per-site points, including zero revenue', () => {
    const result = revenueView(siteDays, 'week');
    assert.deepEqual(result.items.map(item => item.value), [3.3, 7.7, 5.5]);
    assert.equal(result.series.length, 3);
    assert.equal(result.series[0].label, 'Tổng hệ thống');
    assert.equal(result.series[2].items.at(-1).value, 0);
    for (let i = 0; i < result.items.length; i++) {
        assert.equal(Math.round(result.items[i].value * 100), result.series.slice(1).reduce((sum,series) => sum + Math.round(series.items[i].value * 100), 0));
    }
});

test('quarter grouping preserves the per-site sums, labels and colors', () => {
    const week = revenueView(siteDays, 'week'), quarter = revenueView(siteDays, 'quarter');
    assert.deepEqual(quarter.items.map(item => item.value), [16.5]);
    assert.deepEqual(quarter.series.slice(1).map(series => series.items[0].value), [9.9, 6.6]);
    assert.deepEqual(quarter.series.map(series => [series.id,series.label,series.color]), week.series.map(series => [series.id,series.label,series.color]));
    for (const series of quarter.series) assert.equal(series.items[0].label, quarter.items[0].label);
});
