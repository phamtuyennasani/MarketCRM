import type { ReceiptEvent } from './purchase-flow';
import type { PurchasePlan } from './purchase-plans';

// Historical results are scoped by both document and receipt. Invalid URL
// parameters never fall back to the currently prepared receipt review.
export function historicalPurchaseReceipt(code: unknown, receipt: unknown, events: readonly ReceiptEvent[], plans: readonly PurchasePlan[]) {
    if (typeof code !== 'string' || typeof receipt !== 'string' || !code || !receipt) return undefined;
    const plan = plans.find(row => row.code === code);
    return plan ? events.find(event => event.planCode === code && event.code === receipt && event.siteId === plan.siteId) : undefined;
}

export function duplicatePurchaseReceiptLink(code: string, reference: string, events: readonly ReceiptEvent[]) {
    const event = events.find(row => row.planCode === code && row.deliveryRef.toUpperCase() === reference.trim().toUpperCase());
    return event ? { name: 'ST-050', query: { code, receipt: event.code } } : { name: 'ST-010', params: { code } };
}
