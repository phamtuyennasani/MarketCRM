export type CashSite = { id: string; sales: number; debt: number; refunds: number };
export type CashDay = { businessDate: string; sites: readonly CashSite[] };

// Range totals only. A missing day/site is unavailable, never an invented zero.
export function cashComposition(days: readonly CashDay[], from: string, to: string, siteId = 'all') {
    const count = (Date.parse(to) - Date.parse(from)) / 86_400_000 + 1;
    const selected = days.filter(day => day.businessDate >= from && day.businessDate <= to);
    if (!Number.isInteger(count) || count < 1 || selected.length !== count || new Set(selected.map(day => day.businessDate)).size !== count) return null;
    const ids = selected[0]!.sites.filter(site => siteId === 'all' || site.id === siteId).map(site => site.id);
    if (!ids.length || selected.some(day => ids.some(id => !day.sites.some(site => site.id === id)) || siteId === 'all' && day.sites.length !== ids.length)) return null;
    const rows = ids.map(id => {
        const values = selected.map(day => day.sites.find(site => site.id === id)!);
        const sales = values.reduce((sum,site) => sum + site.sales, 0);
        const debt = values.reduce((sum,site) => sum + site.debt, 0);
        const refunds = values.reduce((sum,site) => sum + site.refunds, 0);
        return { id, label: `Sạp ${id}`, sales, debt, received: sales + debt, refunds };
    });
    const total = rows.reduce((sum,row) => ({ sales: sum.sales + row.sales, debt: sum.debt + row.debt, received: sum.received + row.received, refunds: sum.refunds + row.refunds }), { sales: 0, debt: 0, received: 0, refunds: 0 });
    const salesPercent = total.received ? total.sales / total.received * 100 : 0;
    return { rows, total, salesPercent, debtPercent: total.received ? 100 - salesPercent : 0 };
}
