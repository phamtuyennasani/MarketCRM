export type DebtSite = {
    id: string;
    opening: number;
    newDebt: number;
    collected: number;
    offset: number;
    grossSales: number;
    returns: number;
};
export type DebtDay = { businessDate: string; sites: readonly DebtSite[] };

export function debtMovement(days: readonly DebtDay[], businessDate: string, siteId = 'all') {
    const sites = days.find(day => day.businessDate === businessDate)?.sites.filter(site => siteId === 'all' || site.id === siteId);
    if (!sites?.length) return null;
    return summarizeDebt(sites);
}

export function debtMovementBySite(days: readonly DebtDay[], businessDate: string, siteId = 'all') {
    const sites = days.find(day => day.businessDate === businessDate)?.sites.filter(site => siteId === 'all' || site.id === siteId) ?? [];
    return sites.map(site => ({ id: site.id, label: `Sạp ${site.id}`, ...summarizeDebt([site]) }));
}

function summarizeDebt(sites: readonly DebtSite[]) {
    const sum = (key: keyof Omit<DebtSite, 'id'>) => sites.reduce((total,site) => total + site[key], 0);
    const opening = sum('opening'), newDebt = sum('newDebt'), collected = sum('collected'), offset = sum('offset');
    const grossSales = sum('grossSales'), returns = sum('returns');
    return { opening, newDebt, collected, offset, closing: opening + newDebt - collected - offset, grossSales, returns, netSales: grossSales - returns };
}
