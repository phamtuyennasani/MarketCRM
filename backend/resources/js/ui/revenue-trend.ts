import { addDays, format, parseISO, startOfWeek, subDays, subMonths } from 'date-fns';

export type RevenueView = 'week' | 'month' | 'quarter';
export type RevenueSite = { id: string; label: string; value: number };
export type RevenueDay = { businessDate: string; value: number; sites?: readonly RevenueSite[] };
export type RevenuePoint = { label: string; value: number; description?: string };
export type RevenueSeries = { id: string; label: string; color: string; items: RevenuePoint[] };
const siteColors = ['#2563eb', '#d97706', '#7c3aed', '#0f766e', '#e11d48', '#64748b'];

// businessDate is the start date of the shift, already assigned by the data source.
// This presentation helper never derives a business date from a transaction timestamp.
export function revenueView(days: readonly RevenueDay[], view: RevenueView) {
    const sorted = [...days].sort((a,b) => a.businessDate.localeCompare(b.businessDate));
    const last = sorted.at(-1);
    if (!last) return { items: [] as RevenuePoint[], series: [] as RevenueSeries[], caption: 'Chưa có dữ liệu doanh thu', title: '' };
    const end = parseISO(last.businessDate);
    const start = revenueRangeStart(end, view);
    const startKey = format(start, 'yyyy-MM-dd');
    const endKey = format(end, 'yyyy-MM-dd');
    const rows = sorted.filter(day => day.businessDate >= startKey && day.businessDate <= endKey);
    const money = new Intl.NumberFormat('vi-VN');
    let buckets: RevenueDay[][];
    if (view === 'quarter') {
        const byWeek = new Map<string, RevenueDay[]>();
        for (const row of rows) {
            const key = format(startOfWeek(parseISO(row.businessDate), { weekStartsOn: 1 }), 'yyyy-MM-dd');
            const bucket = byWeek.get(key) ?? []; bucket.push(row); byWeek.set(key, bucket);
        }
        buckets = [...byWeek.values()];
    } else buckets = rows.map(row => [row]);
    const pointValues = (siteId?: string): RevenuePoint[] => buckets.map(bucket => {
            const from = bucket[0]!, to = bucket.at(-1)!;
            const value = bucket.reduce((total,row) => total + (siteId
                ? Math.round((row.sites?.find(site => site.id === siteId)?.value ?? 0) * 100)
                : row.sites ? row.sites.reduce((sum,site) => sum + Math.round(site.value * 100), 0) : Math.round(row.value * 100)), 0) / 100;
            const label = view === 'quarter'
                ? `${format(parseISO(from.businessDate), 'dd/MM')}–${format(parseISO(to.businessDate), 'dd/MM')}`
                : format(parseISO(from.businessDate), 'dd/MM');
            return { label, value, description: `${view === 'quarter' ? 'Các ca ngày' : 'Ca ngày'} ${label}: ${money.format(value * 1_000_000)}đ` };
        });
    const items = pointValues();
    const sites = [...new Map(sorted.flatMap(row => row.sites ?? []).map(site => [site.id, site])).values()];
    const series: RevenueSeries[] = [
        { id: 'total', label: 'Tổng hệ thống', color: '#0f5132', items },
        ...sites.map((site,index) => ({ id: site.id, label: site.label, color: siteColors[index % siteColors.length]!, items: pointValues(site.id) })),
    ];
    return {
        items,
        series,
        title: view === 'week' ? '7 ca gần nhất' : view === 'month' ? 'Tháng gần nhất' : 'Quý gần nhất',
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
