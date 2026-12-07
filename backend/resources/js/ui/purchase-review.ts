import { ref } from 'vue';
import { purchasePlans, purchaseProducts, purchaseSuppliers } from './fixtures/purchase-plans';
import { removePurchase, savePurchaseProduct, removePurchaseProduct, savePurchasePrices, type PurchaseLineDraft, type PurchasePriceDraft } from './purchase-plans';

// Frontend review state only. Reloading restores fixtures; no request is sent.
export const purchaseRecords = ref(structuredClone(purchasePlans));
export function deletePurchaseReview(code: string) { purchaseRecords.value = removePurchase(purchaseRecords.value, code); }
export function saveProductReview(code: string, draft: PurchaseLineDraft) { purchaseRecords.value = savePurchaseProduct(purchaseRecords.value, code, draft, purchaseProducts, purchaseSuppliers); }
export function deleteProductReview(code: string, id: string) { purchaseRecords.value = removePurchaseProduct(purchaseRecords.value, code, id); }
export function savePricesReview(code: string, drafts: PurchasePriceDraft[]) { purchaseRecords.value = savePurchasePrices(purchaseRecords.value, code, drafts); }
