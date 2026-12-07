import { parsePurchasePrice, type PurchasePlan } from './purchase-plans';

export type PricingDraft = { code: string; id: string; cost: string; sale: string; notes: string; snapshot: string };
export type PricingHistory = { code: string; id: string; productName: string; cost: string; sale: string; notes: string; createdAt: string };
export const pricingKey = (code: string, id: string) => JSON.stringify([code, id]);
export function purchasePricingLines(plans: readonly PurchasePlan[]) {
    return plans.flatMap(plan => plan.status === 'draft' || plan.status === 'waiting' ? [] : plan.lines.filter(line => (line.received ?? 0) > 0).map(line => ({
        key: pricingKey(plan.code, line.id), plan, line,
        missingCost: line.costPrice == null, missingSale: line.salePrice == null,
        closed: line.costPrice != null && line.salePrice != null && (line.costFreightClosed ?? plan.costFreightClosed) && (line.salesFreightClosed ?? plan.salesFreightClosed),
        snapshot: JSON.stringify([plan.status, line.received, line.costPrice ?? null, line.salePrice ?? null, line.costFreightClosed ?? plan.costFreightClosed, line.salesFreightClosed ?? plan.salesFreightClosed]),
    })));
}

// Validate the entire selection before returning a new state; never partly close a batch.
export function closePurchasePrices(plans: readonly PurchasePlan[], drafts: readonly PricingDraft[], createdAt: string) {
    if (!drafts.length) throw new Error('Vui lòng chọn ít nhất một dòng sản phẩm để chốt giá.');
    const available = new Map(purchasePricingLines(plans).map(row => [row.key, row]));
    const updates = new Map<string, { costPrice: string; salePrice: string }>();
    const history: PricingHistory[] = [];
    for (const draft of drafts) {
        const key = pricingKey(draft.code, draft.id), current = available.get(key);
        if (!current || current.closed || current.snapshot !== draft.snapshot || updates.has(key)) throw new Error('Dòng sản phẩm đã thay đổi hoặc đã chốt. Vui lòng tải lại danh sách.');
        const costPrice = parsePurchasePrice(draft.cost), salePrice = parsePurchasePrice(draft.sale);
        if (costPrice === null || salePrice === null) throw new Error(`${current.line.productName}: nhập đủ giá vốn và giá bán trước khi chốt.`);
        if (draft.notes.length > 1000) throw new Error('Ghi chú chốt giá tối đa 1.000 ký tự.');
        updates.set(key, { costPrice, salePrice });
        history.push({ code: draft.code, id: draft.id, productName: current.line.productName, cost: costPrice, sale: salePrice, notes: draft.notes.trim(), createdAt });
    }
    const rows = plans.map(plan => ({ ...plan, lines: plan.lines.map(line => {
        const prices = updates.get(pricingKey(plan.code, line.id));
        return prices ? { ...line, ...prices, costFreightClosed: true, salesFreightClosed: true } : line;
    }) }));
    return { rows, history };
}
