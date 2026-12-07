import { ref } from 'vue';
import { openingDocuments, openingSites, openingActor, openingProducts } from './fixtures/opening-stock';
import { saveOpeningMeta, saveOpeningLine, removeOpeningLine, postOpeningDocument, type OpeningLineDraft } from './opening-stock';
export const openingRecords = ref(structuredClone(openingDocuments));
export const openingSiteRecords = ref(structuredClone(openingSites));
// Bootstrap preview fixtures are separate from the running-stock preview, not an API or ledger writer.
export function saveOpeningMetaReview(id: string, snapshot: string, input: { code: string; at: string; note: string }) { openingRecords.value = saveOpeningMeta(openingRecords.value, openingSiteRecords.value, id, snapshot, input, openingActor); }
export function saveOpeningLineReview(id: string, snapshot: string, input: OpeningLineDraft) { openingRecords.value = saveOpeningLine(openingRecords.value, openingSiteRecords.value, id, snapshot, input, openingProducts, openingActor); }
export function removeOpeningLineReview(id: string, snapshot: string, line: string) { openingRecords.value = removeOpeningLine(openingRecords.value, openingSiteRecords.value, id, snapshot, line, openingActor); }
export function postOpeningReview(id: string, snapshot: string, counted: string, verified: boolean) { const result = postOpeningDocument(openingRecords.value, openingSiteRecords.value, id, snapshot, counted, verified, openingActor, new Date().toISOString()); openingRecords.value = result.rows; openingSiteRecords.value = result.sites; return result.posted; }
