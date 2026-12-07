export type Money = string; // Integer units of 0.0000001 dong: kg(3) × unit price(4), without float rounding.
export const moneyOf = (dong: number): Money => (BigInt(dong) * 10000000n).toString();
export const moneySum = (values: readonly Money[]): Money => values.reduce((sum,value)=>sum+BigInt(value),0n).toString();
export const moneyDifference = (left: Money,right: Money): Money => (BigInt(left)-BigInt(right)).toString();
export function salesMoney(value: Money) {
    const number=BigInt(value), absolute=number<0n?-number:number;
    const whole=(absolute/10000000n).toString().replace(/\B(?=(\d{3})+(?!\d))/g,'.');
    const fraction=(absolute%10000000n).toString().padStart(7,'0').replace(/0+$/,'');
    return (number<0n?'−':'')+whole+(fraction?','+fraction:'')+'đ';
}
export const salesKg = (grams: number) => new Intl.NumberFormat('vi-VN',{maximumFractionDigits:3}).format(grams/1000);
export class SalesError extends Error { constructor(public field: string,message: string) {super(message);this.name='SalesError';} }
export function parseSalesPrice(value: string): string {
    const text=value.trim();
    if(!/^(?:0|[1-9]\d{0,13}|[1-9]\d{0,2}(?:\.\d{3}){1,4})(?:,\d{1,4})?$/.test(text)) throw new SalesError('price','Nhập giá không âm; dấu chấm tách hàng nghìn, dấu phẩy cho tối đa 4 số lẻ.');
    const [whole,fraction='']=text.replaceAll('.','').split(',');
    return (BigInt(whole!)*10000n+BigInt(fraction.padEnd(4,'0'))).toString();
}
export function salesPriceInput(value: string) { const number=BigInt(value), whole=(number/10000n).toString().replace(/\B(?=(\d{3})+(?!\d))/g,'.'),fraction=(number%10000n).toString().padStart(4,'0').replace(/0+$/,''); return whole+(fraction?','+fraction:''); }
export const salesPrice = (value: string) => salesMoney((BigInt(value)*1000n).toString());
export const salesSnapshot = (row: unknown) => JSON.stringify(row);
export const salesSearch = (text: string) => text.normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/đ/gi,'d').toLowerCase().trim();
export type SaleLine = { id: string; name: string; lot: string; grams: number; returned: number; originalPrice: string; currentPrice?: string };
export type SaleOrder = { code: string; siteId: string; customerId: string | null; customer: string; kind: 'wholesale'|'retail'; at: string; businessDate: string; author: string; mode: 'cash'|'inventory'; originalShiftOpen: boolean; beforeFreeze: boolean; status: 'confirmed'|'cancelled'; cash: Money; cashKnown?: boolean; debt: Money; version: number; lines: SaleLine[]; reversal?: { reason: string; actor: string; at: string; claim: string | null } };
export type RefundPayment = { code: string; by: string; at: string; reason: string; amount: Money };
export type RefundCase = { code: string; type: 'automatic'|'legacy'|'cancellation'; siteId: string; customerId: string | null; customer: string; orderCode: string; description: string; value: Money; debtBefore: Money | null; credit: Money; refund: Money; debtAfter: Money | null; collected: Money | null; payments: RefundPayment[]; status: 'pending'|'approved'|'historical'; version: number; decision?: { credit: Money; refund: Money; note: string; actor: string; at: string } };
export type SalesActor = { name: string; sites: readonly string[]; reverse: boolean; correctPrice: boolean; approveLegacy: boolean };
export const saleLineMoney = (line: SaleLine): Money => (BigInt(line.originalPrice)*BigInt(line.returned)+BigInt(line.currentPrice??line.originalPrice)*BigInt(line.grams-line.returned)).toString();
export const saleTotal = (order: SaleOrder) => moneySum(order.lines.map(saleLineMoney));
export const refundPaid = (row: RefundCase) => moneySum(row.payments.map(payment=>payment.amount));
export const refundRemaining = (row: RefundCase) => moneyDifference(row.refund,refundPaid(row));
export function refundStatus(row: RefundCase) { return row.type==='legacy'?'Hồ sơ cũ · Chia thủ công':row.type==='cancellation'?row.status==='approved'?'Đã duyệt nghĩa vụ hoàn':'Chờ duyệt tài chính':BigInt(refundRemaining(row))>0n?'Chưa chi đủ':'Đã hoàn tất'; }
export function reversalBlock(order: SaleOrder,actor: SalesActor) {
    if(!actor.reverse||!actor.sites.includes(order.siteId))return 'Bạn không có quyền đảo đơn tại sạp này.';
    if(order.status!=='confirmed')return 'Đơn đã hủy, không thể đảo lần nữa.';
    if(!order.originalShiftOpen)return 'Ca bán gốc đã đóng. CRM không tự mở lại ca.';
    if(order.lines.some(line=>line.returned>0))return 'Đơn đã phát sinh trả hàng, không được đảo toàn bộ.';
    if(order.cashKnown===false)return 'Tiền đã thu chưa được xác minh. Không coi dữ liệu thiếu là 0.';
    return '';
}
export function priceCorrectionBlock(order: SaleOrder,actor: SalesActor) {
    if(!actor.correctPrice||!actor.sites.includes(order.siteId))return 'Bạn không có quyền sửa giá tại sạp này.';
    if(order.status!=='confirmed')return 'Không sửa giá đơn đã hủy.';
    if(order.mode!=='inventory'||!order.beforeFreeze)return 'Chỉ sửa đơn ca quản lý kho thuộc cơ sở cũ trước mốc đóng băng.';
    if(order.lines.every(line=>line.grams===line.returned))return 'Đơn không còn số kg đủ điều kiện sửa giá.';
    return '';
}
const noteText = (value: string,field='note') => { const note=value.trim();if(!note||note.length>1000)throw new SalesError(field,'Nhập lý do hoặc căn cứ từ 1 đến 1.000 ký tự.');return note; };
function unchanged<T extends {code:string}>(rows: readonly T[],code: string,snapshot: string) { const row=rows.find(row=>row.code===code);if(!row||salesSnapshot(row)!==snapshot)throw new SalesError('version','Chứng từ đã thay đổi. Tải lại và xem lại trước khi xác nhận.');return row; }
export function reverseSale(rows: readonly SaleOrder[],cases: readonly RefundCase[],code: string,snapshot: string,notDelivered: boolean,reason: string,actor: SalesActor,at: string) {
    const row=unchanged(rows,code,snapshot),blocked=reversalBlock(row,actor);if(blocked)throw new SalesError('permission',blocked);
    if(!notDelivered)throw new SalesError('confirmation','Xác nhận toàn bộ hàng chưa giao cho khách.');
    const note=noteText(reason,'reason');let claim:RefundCase|undefined;
    if(BigInt(row.cash)>0n) { let number=1,key=`HD-DEMO-${number}`;while(cases.some(item=>item.code===key))key=`HD-DEMO-${++number}`;
        claim={code:key,type:'cancellation',siteId:row.siteId,customerId:row.customerId,customer:row.customer,orderCode:row.code,description:'Đơn đảo trong phiên; nghĩa vụ hoàn chưa được chi.',value:row.cash,debtBefore:null,credit:moneyOf(0),refund:row.cash,debtAfter:null,collected:row.cash,payments:[],status:'pending',version:1};
    }
    const updated:SaleOrder={...row,status:'cancelled',version:row.version+1,reversal:{reason:note,actor:actor.name,at,claim:claim?.code??null}};
    return {rows:rows.map(item=>item.code===code?updated:item),cases:claim?[...cases,claim]:[...cases],row:updated,claim,restored:row.lines.map(line=>({lot:line.lot,grams:line.grams})),debtCancelled:row.debt};
}
export type PriceCorrectionReview = { code: string; snapshot: string; reason: string; lines: {id:string;name:string;grams:number;oldPrice:string;newPrice:string;difference:Money}[]; before:Money; after:Money; difference:Money };
export type PriceHistory = { code:string; reason:string; at:string; actor:string; before:Money; after:Money; lines:PriceCorrectionReview['lines'] };
export function buildPriceCorrection(row: SaleOrder,prices: readonly {id:string;value:string}[],reason: string,actor: SalesActor): PriceCorrectionReview {
    const blocked=priceCorrectionBlock(row,actor);if(blocked)throw new SalesError('permission',blocked);
    const eligible=row.lines.filter(line=>line.grams>line.returned);
    if(prices.length!==eligible.length||new Set(prices.map(price=>price.id)).size!==eligible.length||prices.some(price=>!eligible.some(line=>line.id===price.id)))throw new SalesError('version','Danh sách dòng đủ điều kiện đã thay đổi.');
    const lines=eligible.map(line=>{const input=prices.find(input=>input.id===line.id)!;let newPrice:string;try{newPrice=parseSalesPrice(input.value);}catch(error){throw new SalesError('price-'+line.id,error instanceof Error?error.message:'Giá không hợp lệ.');}const oldPrice=line.currentPrice??line.originalPrice,grams=line.grams-line.returned;return {id:line.id,name:line.name,grams,oldPrice,newPrice,difference:((BigInt(newPrice)-BigInt(oldPrice))*BigInt(grams)).toString()};});
    if(lines.every(line=>line.oldPrice===line.newPrice))throw new SalesError('prices','Chưa có giá nào thay đổi.');
    const difference=moneySum(lines.map(line=>line.difference)),before=saleTotal(row);
    return {code:row.code,snapshot:salesSnapshot(row),reason:noteText(reason,'reason'),lines,before,after:moneySum([before,difference]),difference};
}
export function applyPriceCorrection(rows: readonly SaleOrder[],review: PriceCorrectionReview,actor: SalesActor,at: string) {
    const row=unchanged(rows,review.code,review.snapshot),blocked=priceCorrectionBlock(row,actor);if(blocked)throw new SalesError('permission',blocked);
    const checked=buildPriceCorrection(row,review.lines.map(line=>({id:line.id,value:salesPriceInput(line.newPrice)})),review.reason,actor);
    if(salesSnapshot(checked)!==salesSnapshot(review))throw new SalesError('version','Bản xem lại không còn hợp lệ.');
    const updated:SaleOrder={...row,version:row.version+1,lines:row.lines.map(line=>({...line,currentPrice:review.lines.find(item=>item.id===line.id)?.newPrice??line.currentPrice}))};
    const history:PriceHistory={code:row.code,reason:review.reason,at,actor:actor.name,before:review.before,after:review.after,lines:review.lines.map(line=>({...line}))};
    return {rows:rows.map(item=>item.code===row.code?updated:item),history};
}
export function legacyApprovalBlock(row: RefundCase,actor: SalesActor) {return row.type!=='cancellation'?'Hồ sơ trả tự động và lịch sử chia thủ công chỉ xem, không duyệt thường lệ.':!actor.approveLegacy||!actor.sites.includes(row.siteId)?'Bạn không có quyền duyệt tại sạp này.':row.status!=='pending'?'Hồ sơ đã chốt quyết định.':row.collected===null?'Chưa xác minh tiền đã thu, không coi dữ liệu thiếu là 0.':'';}
export function approveCancelledSale(cases: readonly RefundCase[],code: string,snapshot: string,input:{credit:string;refund:string;note:string},actor:SalesActor,at:string) {
    const row=unchanged(cases,code,snapshot),blocked=legacyApprovalBlock(row,actor);if(blocked)throw new SalesError('permission',blocked);
    const read=(field:'credit'|'refund')=>{try{return (BigInt(parseSalesPrice(input[field]))*1000n).toString();}catch(error){throw new SalesError(field,error instanceof Error?error.message:'Số tiền không hợp lệ.');}};
    const credit=read('credit'),refund=read('refund');
    if(BigInt(credit)+BigInt(refund)!==BigInt(row.collected!))throw new SalesError('refund','Cấn nợ và phải hoàn phải bằng số tiền đã thu được xác minh.');
    if(BigInt(refund)<BigInt(refundPaid(row)))throw new SalesError('refund','Nghĩa vụ hoàn không được nhỏ hơn số đã thực chi.');
    const decision={credit,refund,note:noteText(input.note),actor:actor.name,at};
    const updated:RefundCase={...row,credit,refund,status:'approved',version:row.version+1,decision};
    return cases.map(item=>item.code===code?updated:item);
}
export type SalesFilters = {site:string;kind:string;status:string;from:string;to:string;query:string};
export const validSalesDate = (value:string) => /^\d{4}-\d{2}-\d{2}$/.test(value)&&!Number.isNaN(Date.parse(value+'T12:00:00Z'))&&new Date(value+'T12:00:00Z').toISOString().slice(0,10)===value;
export function filterSales(rows:readonly SaleOrder[],filters:SalesFilters) { const term=salesSearch(filters.query);return rows.filter(row=>(filters.site==='all'||row.siteId===filters.site)&&(filters.kind==='all'||row.kind===filters.kind)&&(filters.status==='all'||row.status===filters.status)&&row.businessDate>=filters.from&&row.businessDate<=filters.to&&salesSearch(row.code+' '+row.customer+' '+row.author+' '+row.lines.map(line=>line.name+' '+line.lot).join(' ')).includes(term)); }
export function salesSummary(rows:readonly SaleOrder[]) {const valid=rows.filter(row=>row.status==='confirmed');return {count:rows.length,wholesale:rows.filter(row=>row.kind==='wholesale').length,retail:rows.filter(row=>row.kind==='retail').length,total:moneySum(valid.map(saleTotal)),cash:moneySum(valid.map(row=>row.cash)),debt:moneySum(valid.map(row=>row.debt)),grams:valid.reduce((sum,row)=>sum+row.lines.reduce((kg,line)=>kg+line.grams,0),0),cancelled:rows.length-valid.length};}
