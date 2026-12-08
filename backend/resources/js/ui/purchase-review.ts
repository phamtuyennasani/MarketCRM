import { ref, shallowRef, toRaw } from 'vue';
import { purchasePlans } from './fixtures/purchase-plans';
import { productSuppliers } from './fixtures/products';
import { activeProductOptions, productOptions } from './product-review';
import { removePurchase, savePurchaseProduct, removePurchaseProduct, savePurchasePrices, closePurchaseShort, publishPurchaseDraft, purchaseTotals, type PurchasePlan, type PurchaseLineDraft, type PurchasePriceDraft } from './purchase-plans';
import { applyReceiptReview, deliveryReference, duplicateDelivery, type ReceiptEvent, type ReceiptForm, type ReceiptReview, buildReceiptReview } from './purchase-flow';
import { closePurchasePrices, type PricingDraft, type PricingHistory } from './purchase-pricing';

export const purchasePricingHistory = ref<PricingHistory[]>([]);
export function closePricesReview(drafts: readonly PricingDraft[]) {
    const result = closePurchasePrices(purchaseRecords.value, drafts, new Date().toISOString());
    purchaseRecords.value = result.rows;
    purchasePricingHistory.value = [...result.history, ...purchasePricingHistory.value];
}

export const readyPurchaseSites = ['1', '2', '5', '6'];
export const receiptReview = shallowRef<ReceiptReview | null>(null);
let receiptSequence = 0;
// Historical examples for the review UI only; no real receipt or FIFO lot is claimed.
export const purchaseReceipts = ref<ReceiptEvent[]>(purchasePlans.filter(plan => plan.lines.some(line => (line.received ?? 0) > 0)).map((plan, index) => ({
    id: `fixture-${index}`, code: `PTN-DEMO-${String(index + 1).padStart(3, '0')}`, planCode: plan.code, deliveryRef: deliveryReference(plan), siteId: plan.siteId,
    createdAt: `${plan.deliveryDate}T02:45:00+07:00`, notes: 'Kiểm nhận hàng tại sạp (dữ liệu minh họa).', excessReason: '', outcome: { remaining: purchaseTotals(plan).missing, excess: 0 },
    lines: plan.lines.filter(line => (line.received ?? 0) > 0).map((line, position) => ({ id: line.id, productName: line.productName, supplierName: line.supplierName, quantity: line.received!, condition: 'SELLABLE', costPrice: line.costPrice ?? null, lotCode: `LO-DEMO-${index + 1}-${position + 1}` })),
})));
export function prepareReceiptReview(code: string, form: ReceiptForm) {
    const plan = purchaseRecords.value.find(row => row.code === code);
    if (!plan) throw new Error('Không tìm thấy phiếu nhập.');
    receiptReview.value = buildReceiptReview(plan, purchaseReceipts.value, purchaseRecords.value, form, readyPurchaseSites, `review-${++receiptSequence}`);
}
export function confirmReceiptReview(review: ReceiptReview) {
    const result = applyReceiptReview(purchaseRecords.value, purchaseReceipts.value, review, readyPurchaseSites, new Date().toISOString());
    purchaseRecords.value = result.rows; purchaseReceipts.value = result.events;
    return result.result;
}

// Frontend review state only. Reloading restores fixtures; no request is sent.
export const purchaseRecords = ref(structuredClone(purchasePlans));
export function createPurchaseReview(plan: PurchasePlan) {
    if (purchaseRecords.value.some(row => row.code === plan.code)) throw new Error('Mã phiếu đã tồn tại. Vui lòng xem lại phiếu.');
    if (plan.direct && (!readyPurchaseSites.includes(plan.siteId) || duplicateDelivery(purchaseRecords.value, purchaseReceipts.value, deliveryReference(plan)))) throw new Error('Sạp chưa sẵn sàng hoặc mã lần giao đã được nhận trước đó.');
    purchaseRecords.value = [structuredClone(toRaw(plan)), ...purchaseRecords.value];
    if (plan.direct) purchaseReceipts.value.push({
        id: `direct-${plan.code}`, code: plan.code, planCode: plan.code, deliveryRef: deliveryReference(plan), siteId: plan.siteId, createdAt: new Date().toISOString(), notes: plan.notes ?? '', excessReason: '',
        lines: plan.lines.map((line, position) => ({ id: line.id, productName: line.productName, supplierName: line.supplierName, quantity: line.received ?? 0, condition: 'SELLABLE', costPrice: line.costPrice ?? null, lotCode: `LO-DEMO-${plan.code}-${position + 1}` })), outcome: { remaining: 0, excess: 0 },
    });
}
export function deletePurchaseReview(code: string) { purchaseRecords.value = removePurchase(purchaseRecords.value, code); }
export function saveProductReview(code: string, draft: PurchaseLineDraft) {
    const current = purchaseRecords.value.find(row => row.code === code)?.lines.find(line => line.id === draft.id);
    const retained = current?.productId === draft.productId ? productOptions.value.filter(product => product.id === draft.productId && product.disabled) : [];
    purchaseRecords.value = savePurchaseProduct(purchaseRecords.value, code, draft, [...activeProductOptions.value, ...retained], productSuppliers);
}
export function deleteProductReview(code: string, id: string) { purchaseRecords.value = removePurchaseProduct(purchaseRecords.value, code, id); }
export function savePricesReview(code: string, drafts: PurchasePriceDraft[]) { purchaseRecords.value = savePurchasePrices(purchaseRecords.value, code, drafts); }
export function closePurchaseReview(code: string, reason: string) { purchaseRecords.value = closePurchaseShort(purchaseRecords.value, code, reason); }
export function publishPurchaseReview(code: string) { purchaseRecords.value = publishPurchaseDraft(purchaseRecords.value, code); }
