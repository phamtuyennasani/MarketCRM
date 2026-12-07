import type { LocalOption } from '../state';
import { format, subDays } from 'date-fns';
import type { RevenueDay } from '../revenue-trend';
import type { ShiftDay, ShiftStatus } from '../shift-progress';
import type { DebtDay } from '../debt-movement';
import type { CashDay } from '../cash-composition';

export const cashDays: CashDay[] = [
    { businessDate: '2026-12-03', values: [[7.6, .8, 0], [10.2, 1, 0], [8, .6, .01], [8.4, .8, 0], [10.8, .4, 0], [0, 0, 0]] },
    { businessDate: '2026-12-04', values: [[9, 1, .02], [10.2, 1.6, 0], [8.1, 1.2, 0], [8.9, 1.1, 0], [10, 1.5, 0], [0, 0, 0]] },
].map(day => ({ businessDate: day.businessDate, sites: day.values.map((values,index) => ({ id: String(index + 1), sales: Math.round(values[0]! * 1_000_000), debt: Math.round(values[1]! * 1_000_000), refunds: Math.round(values[2]! * 1_000_000) })) }));

// Integer VND fixtures, kept separate from range KPIs and the revenue chart.
export const debtDays: DebtDay[] = [
    { businessDate: '2026-12-03', values: [
        [7.4, 1.4, .8, 0, 9, 0], [11.2, 1.8, 1, 0, 12, 0],
        [8.8, 1.4, .6, .2, 9.6, .2], [9.2, 1.6, .8, 0, 10, 0],
        [6.2, 1.2, .4, 0, 12, 0], [0, 0, 0, 0, 0, 0],
    ] },
    { businessDate: '2026-12-04', values: [
        [8, 1.5, 1, .15, 10.15, .15], [12, 2, 1.6, 0, 12.45, 0],
        [9.4, 1.8, 1.2, 0, 9.8, 0], [10, 1.6, 1.1, 0, 10.4, 0],
        [7, 1.9, 1.5, 0, 12.2, 0], [0, 0, 0, 0, 0, 0],
    ] },
].map(day => ({
    businessDate: day.businessDate,
    sites: day.values.map((values,index) => {
        const [opening, newDebt, collected, offset, grossSales, returns] = values.map(value => Math.round(value * 1_000_000)) as [number, number, number, number, number, number];
        return { id: String(index + 1), opening, newDebt, collected, offset, grossSales, returns };
    }),
}));

// Two explicit review snapshots; missing dates must show unavailable, not stale counts.
export const shiftDays: ShiftDay[] = [
    { businessDate: '2026-12-03', statuses: ['closed', 'closed', 'closed', 'closed', 'closed', 'off'] },
    { businessDate: '2026-12-04', statuses: ['open', 'open', 'counting', 'closed', 'closed', 'off'] },
].map(day => ({
    businessDate: day.businessDate,
    sites: day.statuses.map((status,index) => ({ id: String(index + 1), label: `Sạp ${index + 1}`, status: status as ShiftStatus })),
}));

export const revenueTrend = [
    { label: '28/11', value: 42.3 },
    { label: '29/11', value: 47.85 },
    { label: '30/11', value: 45.6 },
    { label: '01/12', value: 51.2 },
    { label: '02/12', value: 49.35 },
    { label: '03/12', value: 52.4 },
    { label: '04/12', value: 54.85 },
] as const;

// Local design fixture only: enough business dates to review all three chart views.
export const revenueDays: RevenueDay[] = Array.from({ length: 120 }, (_,index) => {
    const value = revenueTrend[index % revenueTrend.length]!.value;
    const total = index >= 113 ? revenueTrend[index - 113]!.value : Math.round((value * (.72 + index / 420) + index % 5 * .37) * 100) / 100;
    const weights = [18 + index % 7, 20 + index % 5, 15 + index % 11, 17 + index % 3, 18 + index % 9, index % 8 ? 5 + index % 4 : 0];
    const weightTotal = weights.reduce((sum,weight) => sum + weight, 0);
    let allocated = 0;
    const shares = weights.map((weight,site) => {
        const cents = site === weights.length - 1 ? Math.round(total * 100) - allocated : Math.floor(total * 100 * weight / weightTotal);
        allocated += cents; return cents / 100;
    });
    // Last day matches the six per-site values in the approved design exactly.
    if (index === 119) shares.splice(0, 6, 10, 12.45, 9.8, 10.4, 12.2, 0);
    return {
        businessDate: format(subDays(new Date(2026, 11, 4), 119 - index), 'yyyy-MM-dd'),
        value: total,
        sites: shares.map((value,site) => ({ id: `site-${site + 1}`, label: `Sạp ${site + 1}`, value })),
    };
});

// Approved Stitch design values, only for the frontend review entry.
// Never consumed by Laravel, API handlers or the existing Inertia application.
export const siteOptions: LocalOption[] = [
    { id: 'all', label: 'Tất cả sạp trong quyền (6 sạp)' },
    { id: '1', label: 'Sạp 1 · Khu A (Minh Tuấn)' },
    { id: '2', label: 'Sạp 2 · Khu A (Hoàng Nam)' },
    { id: '3', label: 'Sạp 3 · Khu B (Thu Hà)' },
    { id: '4', label: 'Sạp 4 · Khu C (Quốc Bảo)' },
    { id: '5', label: 'Sạp 5 · Khu D (Văn Hùng)' },
    { id: '6', label: 'Sạp 6 · Khu D (Lan Anh)' },
];
