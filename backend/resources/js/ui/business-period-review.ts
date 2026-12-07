import { ref } from 'vue';
import { businessPeriods } from './fixtures/business-periods';
export const periodRecords = ref(structuredClone(businessPeriods));
