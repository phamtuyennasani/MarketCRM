import { ref } from 'vue';
import { handoffActor, handoffFixture } from './fixtures/handoffs';
import { applyResponsibility, type ResponsibilityPreview } from './handoffs';
export const handoffRecords=ref(structuredClone(handoffFixture));
// Management decision in disposable frontend state; no receipt, fund or cash-source writer.
export function resolveHandoff(review:ResponsibilityPreview){const next=applyResponsibility(handoffRecords.value,review,handoffActor,new Date().toISOString());handoffRecords.value=next.rows;return next.event;}
