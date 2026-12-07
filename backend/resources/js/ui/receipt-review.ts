import { ref } from 'vue';
import { receiptFixture, receiptActor } from './fixtures/receipts';
import { previewReceiptCorrection, createReceiptDraft, sendReceiptCorrection, refreshReceiptCorrection, decideReceiptCorrection, type ReceiptCorrectionInput } from './receipt-corrections';

// Stitch examples B and C show different snapshots for the same customer.
// Keep example C in its own explicitly identified session context; never rewrite B's debt to show C.
export type ReceiptContext = 'standard' | 'refund';
export const receiptWorlds = ref({ standard: receiptFixture(), refund: receiptFixture(1300000) });
export function prepareReceiptDraft(context: ReceiptContext, code: string, input: ReceiptCorrectionInput) {
    const world = receiptWorlds.value[context], preview = previewReceiptCorrection(world, code, input, receiptActor);
    const next = createReceiptDraft(world, preview, receiptActor, new Date().toISOString());
    receiptWorlds.value[context] = next;
    return next.requests.at(-1)!;
}
export function sendReceiptDraft(context: ReceiptContext, id: string) { receiptWorlds.value[context] = sendReceiptCorrection(receiptWorlds.value[context], id, receiptActor); }
export function recheckReceiptDraft(context: ReceiptContext, id: string) { receiptWorlds.value[context] = refreshReceiptCorrection(receiptWorlds.value[context], id, receiptActor, new Date().toISOString()); }
export function decideReceiptDraft(context: ReceiptContext, id: string, version: number, decision: 'approve'|'reject', note: string) { receiptWorlds.value[context] = decideReceiptCorrection(receiptWorlds.value[context], id, version, decision, note, receiptActor, new Date().toISOString()); }
