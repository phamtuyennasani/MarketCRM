import { ref } from 'vue';
import { cashCounts, cashDeposits, cashActor } from './fixtures/cash-reconciliation';
import { cancelCashDeposit, confirmCashDeposit, decideCashCount, type CashCountAction } from './cash-reconciliation';
export const cashCountRecords = ref(structuredClone(cashCounts));
export const cashDepositRecords = ref(structuredClone(cashDeposits));
// Review session only: no API, receipt writer, fund/source writer, shift transition or ledger posting.
export function decideCountReview(code: string, snapshot: string, action: CashCountAction, note: string) {
    cashCountRecords.value = decideCashCount(cashCountRecords.value, code, snapshot, action, note, cashActor, new Date().toISOString());
}
export function confirmDepositReview(code: string, snapshot: string, actual: string, verifiedNotDelivered: boolean, note: string) {
    cashDepositRecords.value = confirmCashDeposit(cashDepositRecords.value, code, snapshot, { actual, verifiedNotDelivered, note }, cashActor, new Date().toISOString());
}
export function cancelDepositReview(code: string, snapshot: string, verifiedNotDelivered: boolean, note: string) {
    cashDepositRecords.value = cancelCashDeposit(cashDepositRecords.value, code, snapshot, verifiedNotDelivered, note, cashActor, new Date().toISOString());
}
