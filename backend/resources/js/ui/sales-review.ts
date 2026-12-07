import { ref } from 'vue';
import { salesOrders,refundCases,salesActor } from './fixtures/sales';
import { reverseSale,applyPriceCorrection,approveCancelledSale,type PriceCorrectionReview,type PriceHistory } from './sales';
export const saleRecords=ref(structuredClone(salesOrders));
export const refundRecords=ref(structuredClone(refundCases));
export const salePriceHistory=ref<PriceHistory[]>([]);
export function reverseSaleReview(code:string,snapshot:string,confirmed:boolean,reason:string) {const result=reverseSale(saleRecords.value,refundRecords.value,code,snapshot,confirmed,reason,salesActor,new Date().toISOString());saleRecords.value=result.rows;refundRecords.value=result.cases;return result;}
export function correctSalePriceReview(review:PriceCorrectionReview) {const result=applyPriceCorrection(saleRecords.value,review,salesActor,new Date().toISOString());saleRecords.value=result.rows;salePriceHistory.value.unshift(result.history);return result;}
export function approveCancellationReview(code:string,snapshot:string,input:{credit:string;refund:string;note:string}) {refundRecords.value=approveCancelledSale(refundRecords.value,code,snapshot,input,salesActor,new Date().toISOString());}
