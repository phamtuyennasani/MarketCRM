import { ref } from 'vue';
import { inventoryLots, inventoryHistory, inventoryMovements, inventoryActor } from './fixtures/inventory';
import { applyStockAdjustment, type AdjustmentDraft } from './inventory';
export const inventoryLotRecords = ref(structuredClone(inventoryLots));
export const inventoryAdjustmentRecords = ref(structuredClone(inventoryHistory));
export const inventoryMovementRecords = ref(structuredClone(inventoryMovements));
let sequence = 0;
export function postInventoryReview(draft: AdjustmentDraft) {
    const code = `DC-DEMO-${String(++sequence).padStart(4, '0')}`;
    const result = applyStockAdjustment(inventoryLotRecords.value, inventoryAdjustmentRecords.value, inventoryMovementRecords.value, draft, inventoryActor, code, new Date().toISOString());
    inventoryLotRecords.value = result.lots; inventoryAdjustmentRecords.value = result.history; inventoryMovementRecords.value = result.movements;
    return result.document;
}
