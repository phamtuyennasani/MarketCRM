export type PurchaseStatus = 'draft' | 'waiting' | 'confirmed' | 'short';
export type PurchaseLine = { id: string; productId: string; productName: string; sku: string; supplierId: string; supplierName: string; planned: number; received: number | null; notes?: string };
export type PurchasePlan = {
    code: string; detail: string; siteId: string; siteLabel: string;
    lines: PurchaseLine[]; status: PurchaseStatus; direct?: boolean; notes?: string;
    salesFreightClosed: boolean; costFreightClosed: boolean;
};

export function purchaseReceiptStatus(row: PurchasePlan): 'new' | 'received' {
    return row.lines.some(line => (line.received ?? 0) > 0) ? 'received' : 'new';
}

export function purchaseTotals(row: PurchasePlan) {
    return {
        planned: row.lines.reduce((sum,line) => sum + line.planned, 0),
        received: row.lines.some(line => line.received === null) ? null : row.lines.reduce((sum,line) => sum + (line.received ?? 0), 0),
        products: new Set(row.lines.map(line => line.productId)).size,
        suppliers: [...new Map(row.lines.map(line => [line.supplierId, line.supplierName])).values()],
        missing: row.lines.reduce((sum,line) => sum + Math.max(0, line.planned - (line.received ?? 0)), 0),
    };
}

export function purchaseDetails(rows: readonly PurchasePlan[], code: string) {
    const plan = rows.find(row => row.code === code);
    if (!plan) return null;
    const isPlanned = plan.status === 'draft' || plan.status === 'waiting';
    const items = plan.lines.map(line => ({
        ...line, quantity: isPlanned ? line.planned : line.received,
        purchasePrice: null, salePrice: null, notes: line.notes ?? '',
    }));
    return {
        plan, items, isPlanned,
        quantity: items.some(line => line.quantity === null) ? null : items.reduce((sum,line) => sum + (line.quantity ?? 0), 0),
        ...purchaseTotals(plan),
    };
}

export function filterPurchasePlans(rows: readonly PurchasePlan[], query: string, siteId: string, status: string) {
    const normalize = (value: string) => value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
    const term = normalize(query.trim());
    return rows.filter(row => (siteId === 'all' || row.siteId === siteId) && (status === 'all' || purchaseReceiptStatus(row) === status)
        && normalize(`${row.code} ${row.detail} ${row.lines.map(line => `${line.productName} ${line.sku} ${line.supplierName}`).join(' ')}`).includes(term));
}

export function purchaseSummary(rows: readonly PurchasePlan[]) {
    const waiting = rows.filter(row => row.status === 'waiting');
    const confirmed = rows.filter(row => row.status === 'confirmed');
    const short = rows.filter(row => row.status === 'short');
    return {
        drafts: rows.filter(row => row.status === 'draft').length,
        waiting: waiting.length, planned: waiting.reduce((sum,row) => sum + purchaseTotals(row).planned, 0),
        confirmed: confirmed.length, direct: confirmed.filter(row => row.direct).length,
        field: confirmed.filter(row => !row.direct).length,
        short: short.length, shortCode: short[0]?.code,
        missing: short.reduce((sum,row) => sum + purchaseTotals(row).missing, 0),
    };
}
