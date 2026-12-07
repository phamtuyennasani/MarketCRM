import { addDays, format, parseISO, startOfWeek, subDays, subMonths } from 'date-fns';

export type RevenueView = 'week' | 'month' | 'quarter';
export type RevenueDay = { businessDate: string; value: number };
export type RevenuePoint = { label: string; value: number; description?: string };

// businessDate is the start date of the shift, already assigned by the data source.
// This presentation helper never derives a business date from a transaction timestamp.
export function revenueView(days: readonly RevenueDay[], view: RevenueView, range?: readonly [Date, Date]) {
    const sorted = [...days].sort((a,b) => a.businessDate.localeCompare(b.businessDate));
    const last = sorted.at(-1);
    if (!last) return { items: [] as RevenuePoint[], caption: 'Chưa có dữ liệu doanh thu', title: '' };
    const end = range?.[1] ?? parseISO(last.businessDate);
    const start = range?.[0] ?? revenueRangeStart(end, view);
    const startKey = format(start, 'yyyy-MM-dd');
    const endKey = format(end, 'yyyy-MM-dd');
    const rows = sorted.filter(day => day.businessDate >= startKey && day.businessDate <= endKey);
    const money = new Intl.NumberFormat('vi-VN');
    let items: RevenuePoint[];
    if (view === 'quarter') {
        const buckets = new Map<string, RevenueDay[]>();
        for (const row of rows) {
            const key = format(startOfWeek(parseISO(row.businessDate), { weekStartsOn: 1 }), 'yyyy-MM-dd');
            const bucket = buckets.get(key) ?? []; bucket.push(row); buckets.set(key, bucket);
        }
        items = [...buckets.values()].map(bucket => {
            const from = bucket[0]!, to = bucket.at(-1)!;
            const value = bucket.reduce((total,row) => total + Math.round(row.value * 100), 0) / 100;
            const label = `${format(parseISO(from.businessDate), 'dd/MM')}–${format(parseISO(to.businessDate), 'dd/MM')}`;
            return { label, value, description: `Các ca ngày ${label}: ${money.format(value * 1_000_000)}đ` };
        });
    } else items = rows.map(row => ({ label: format(parseISO(row.businessDate), 'dd/MM'), value: row.value }));
    return {
        items,
        title: view === 'quarter' ? 'Tổng hợp theo tuần' : `${rows.length} ca trong khoảng`,
        caption: `${format(start, 'dd/MM/yyyy')} – ${format(end, 'dd/MM/yyyy')} · ${view === 'quarter' ? 'Tổng hợp theo tuần' : 'Theo ngày bắt đầu ca'}`,
    };
}

export function revenueRangeStart(end: Date, view: RevenueView) {
    return view === 'week' ? subDays(end, 6) : addDays(subMonths(end, view === 'month' ? 1 : 3), 1);
}

export function revenueAxis(values: readonly number[]) {
    const peak = Math.max(1, ...values.filter(Number.isFinite));
    const rawStep = peak / 4;
    const magnitude = 10 ** Math.floor(Math.log10(rawStep));
    const step = ([1, 1.5, 2, 2.5, 5, 10].find(value => value * magnitude >= rawStep) ?? 10) * magnitude;
    const max = step * 4;
    return { max, ticks: [max, step * 3, step * 2, step, 0] };
}
