import { moneyOf as M } from '../sales';
import { cloneReceiptState, type ReceiptRecord, type ReceiptWorld, type CorrectionActor } from '../receipt-corrections';

export const receiptActor: CorrectionActor = { name: 'Chú Tư (Admin)', sites: ['1','2','3','4','5','6'], request: true, approve: true, viewCustomers: true };
const receipt = (code: string, kind: ReceiptRecord['kind'], amount: number, siteId: string, customer: string, customerId: string | null, at: string, changes: Partial<ReceiptRecord> = {}): ReceiptRecord => {
    const accountId = customerId === 'customer-42' ? 'lan-1' : 'bep-2';
    const facts = { given: M(code === 'PT-0512-08' ? 2000000 : amount), change: M(code === 'PT-0512-08' ? 500000 : 0), retained: M(amount), allocations: kind === 'collection' ? [{ id: code+'-collection-1', accountId, amount: M(amount), kind: 'collection' as const }] : [], refund: M(0) };
    return { code, kind, customerId, customer, siteId, fundId: 'cash-'+siteId, processingFundId: 'cash-'+siteId, at, businessDate: '2026-12-04', by: siteId === '1' ? 'Minh Tuấn' : 'Hoàng Nam', notes: 'Phiếu thu đã ghi tại sạp; CRM đối soát chứng từ gốc.', proof: 'verified', original: cloneReceiptState(facts), effective: cloneReceiptState(facts), version: 1, ...changes };
};
export function receiptFixture(targetDebt = 3100000): ReceiptWorld {
    return {
        receipts: [
            receipt('PT-0512-08','collection',1500000,'1','Chị Lan','customer-42','2026-12-05T06:05:00+07:00',{notes:'Gạch trừ vào số dư nợ cũ ca ngày 03/12 của Chị Lan tại Sạp 1.'}),
            receipt('PC-0512-01','return-refund',20000,'1','Chị Lan','customer-42','2026-12-05T06:15:00+07:00',{source:'TH-0512-01',notes:'Chi trước 20.000đ tại quầy · Còn phải hoàn 30.000đ theo phiếu trả.'}),
            receipt('PT-0512-07','collection',4200000,'2','Bếp KCN','customer-1','2026-12-05T05:30:00+07:00',{fundId:'bank-2',proof:'pending',notes:'Chuyển khoản thu nợ · Chờ đối soát chứng từ tại sạp.'}),
            ...Array.from({length:12},(_,index)=>receipt(`PT-DEMO-${String(index+1).padStart(2,'0')}`,'collection',index===11?1700000:1000000,index%2?'2':'1',index%2?'Bếp KCN':'Chị Lan',index%2?'customer-1':'customer-42','2026-12-05T05:00:00+07:00')),
            receipt('PC-DEMO-02','return-refund',300000,'2','Bếp KCN','customer-1','2026-12-05T04:30:00+07:00'),
            receipt('PC-DEMO-03','cancel-refund',300000,'1','Chị Lan','customer-42','2026-12-05T04:15:00+07:00'),
            receipt('PT-0312-02','collection',500000,'1','Chị Lan','customer-42','2026-12-04T05:00:00+07:00',{fundId:'cash-closed-1',businessDate:'2026-12-03'}),
            receipt('PT-SALE-DEMO','sale',1000000,'1','Chị Lan','customer-42','2026-12-04T05:15:00+07:00',{businessDate:'2026-12-03',source:'DH-0412-11',notes:'Thanh toán đơn bán chỉ xem; không đổi khách hàng tại đây.'}),
        ],
        accounts: [
            {id:'lan-1',customerId:'customer-42',name:'Chị Lan',siteId:'1',initialized:true,debt:M(4250000),version:1},
            {id:'co-ba-1',customerId:'receipt-co-ba',name:'Quán Ăn Cô Ba',siteId:'1',initialized:true,debt:M(targetDebt),version:1},
            {id:'chu-nam-1',customerId:'receipt-chu-nam',name:'Chú Năm Bún Bò',siteId:'1',initialized:true,debt:M(850000),version:1},
            {id:'bep-2',customerId:'customer-1',name:'Bếp KCN',siteId:'2',initialized:true,debt:M(5200000),version:1},
            {id:'unknown-1',customerId:'receipt-unknown',name:'Khách chưa khởi tạo',siteId:'1',initialized:false,debt:null,version:1},
        ],
        funds: [
            {id:'cash-1',label:'Tiền mặt quầy Sạp 1',siteId:'1',channel:'cash',state:'open',balance:M(10000000),reserved:M(0),version:1},
            {id:'cash-2',label:'Tiền mặt quầy Sạp 2',siteId:'2',channel:'cash',state:'open',balance:M(8600000),reserved:M(0),version:1},
            {id:'bank-2',label:'Chuyển khoản',siteId:'2',channel:'bank',state:'open',balance:M(20000000),reserved:M(0),version:1},
            {id:'cash-closed-1',label:'Quỹ ca nguồn đã chốt · Sạp 1',siteId:'1',channel:'cash',state:'closed',balance:M(3000000),reserved:M(0),version:1},
        ],
        sites: Array.from({length:6},(_,index)=>({id:String(index+1),ready:true,finance:true,version:1})), requests: [],
    };
}
