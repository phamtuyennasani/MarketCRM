import { ref, toRaw } from 'vue';
import { customers } from './fixtures/customers';
import { createCustomer, saveCustomer, type CustomerDraft } from './customers';
// Profile changes live only in this review session; debt accounts and movements are immutable fixtures.
export const customerRecords = ref(structuredClone(customers));
export function createCustomerReview(draft: CustomerDraft, duplicateKey = '') {
    const customer = createCustomer(customerRecords.value, draft, duplicateKey);
    customerRecords.value = [customer, ...customerRecords.value];
    return customer;
}
export function saveCustomerReview(id: string, version: number, draft: CustomerDraft, duplicateKey = '') {
    customerRecords.value = saveCustomer(customerRecords.value, id, version, structuredClone(toRaw(draft)), duplicateKey);
}
