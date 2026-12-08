import { ref } from 'vue';
import { cutoverActor, cutoverFixture } from './fixtures/cutover';
import { prepareCutover, freezeCutover, activateCutover, postCutoverOpening, cutoverDebtWorld, type CutoverDraft, type FreezePreview, type ActivatePreview } from './cutover';
import type { DebtPreview } from './debt-ledger';
import { periodRecords } from './business-period-review';

export const cutoverWorld = ref(cutoverFixture());
export function prepareCutoverReview(draft: CutoverDraft) { cutoverWorld.value = prepareCutover(cutoverWorld.value, draft, cutoverActor, new Date().toISOString()); }
export function freezeCutoverReview(review: FreezePreview) { cutoverWorld.value = freezeCutover(cutoverWorld.value, review, cutoverActor, new Date().toISOString()); }
export function activateCutoverReview(review: ActivatePreview) { cutoverWorld.value = activateCutover(cutoverWorld.value, review, periodRecords.value, cutoverActor, new Date().toISOString()); }
export const viewCutoverDebt = (code: string) => cutoverDebtWorld(cutoverWorld.value, code, cutoverActor);
export function commitCutoverOpening(code: string, review: DebtPreview) { cutoverWorld.value = postCutoverOpening(cutoverWorld.value, code, review, cutoverActor, new Date().toISOString()); }
