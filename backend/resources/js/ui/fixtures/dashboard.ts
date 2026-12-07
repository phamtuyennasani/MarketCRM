import type { LocalOption } from '../state';
import { format, subDays } from 'date-fns';
import type { RevenueDay } from '../revenue-trend';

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
    return {
        businessDate: format(subDays(new Date(2026, 11, 4), 119 - index), 'yyyy-MM-dd'),
        value: index >= 113 ? revenueTrend[index - 113]!.value : Math.round((value * (.72 + index / 420) + index % 5 * .37) * 100) / 100,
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
