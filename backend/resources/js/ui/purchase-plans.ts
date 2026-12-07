export type PurchaseStatus = 'draft' | 'waiting' | 'confirmed' | 'short';
export type PurchasePlan = {
    code: string; detail: string; supplier: string; siteId: string; siteLabel: string;
    planned: number; received: number | null; status: PurchaseStatus; direct?: boolean;
};

export function filterPurchasePlans(rows: readonly PurchasePlan[], query: string, siteId: string, status: string) {
    const normalize = (value: string) => value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
    const term = normalize(query.trim());
    return rows.filter(row => (siteId === 'all' || row.siteId === siteId) && (status === 'all' || row.status === status)
        && normalize(`${row.code} ${row.detail} ${row.supplier}`).includes(term));
}

export function purchaseSummary(rows: readonly PurchasePlan[]) {
    const waiting = rows.filter(row => row.status === 'waiting');
    const confirmed = rows.filter(row => row.status === 'confirmed');
    const short = rows.filter(row => row.status === 'short');
    return {
        drafts: rows.filter(row => row.status === 'draft').length,
        waiting: waiting.length, planned: waiting.reduce((sum,row) => sum + row.planned, 0),
        confirmed: confirmed.length, direct: confirmed.filter(row => row.direct).length,
        field: confirmed.filter(row => !row.direct).length,
        short: short.length, shortCode: short[0]?.code,
        missing: short.reduce((sum,row) => sum + Math.max(0, row.planned - (row.received ?? 0)), 0),
    };
}
