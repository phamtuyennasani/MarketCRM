import { moneyOf as M, type SaleOrder, type SaleLine, type RefundCase, type SalesActor } from '../sales';
export const salesActor:SalesActor={name:'Chú Tư (Admin)',sites:['1','2','3','4','5','6'],reverse:true,correctPrice:true,approveLegacy:true};
const line=(id:string,name:string,lot:string,grams:number,price:number,returned=0):SaleLine=>({id,name,lot,grams,originalPrice:String(price*10000),returned});
const order=(code:string,siteId:string,customer:string,customerId:string|null,kind:'wholesale'|'retail',lines:SaleLine[],cash:number,debt:number,changes:Partial<SaleOrder>={}):SaleOrder=>({code,siteId,customerId,customer,kind,at:'2026-12-05T05:45:00+07:00',businessDate:'2026-12-04',author:'Minh Tuấn',mode:'cash',originalShiftOpen:true,beforeFreeze:false,status:'confirmed',cash:M(cash),debt:M(debt),version:1,lines,...changes});
export const salesOrders:SaleOrder[]=[
    order('DH-0512-18','1','Chị Lan','customer-42','wholesale',[line('susu','Su su loại 1','SS-041226-001',100000,15000),line('carot','Cà rốt Đà Lạt','CR-041226-001',50000,19000)],1000000,1450000),
    order('DH-0512-19','3','Bếp KCN','customer-1','wholesale',[line('bapcai','Bắp cải trắng','BC-041226-002',60000,20000)],180000,0,{status:'cancelled',author:'Thu Hà',at:'2026-12-05T05:40:00+07:00',originalShiftOpen:false}),
    order('DH-0512-17','2','Khách lẻ vãng lai',null,'retail',[line('raucu','Rau củ tổng hợp','RC-041226-001',17000,20000)],340000,0,{author:'Hoàng Nam',at:'2026-12-05T05:18:00+07:00'}),
    ...Array.from({length:138},(_,index)=>{
        const whole=index<96,siteId=String(index%6+1),lines=index===137?[line('rau','Rau củ tổng hợp',`RC-DEMO-${index}`,132000,20700),line('can','Rau ăn lá',`RA-DEMO-${index}`,500,20200)]:[line('rau','Rau củ tổng hợp',`RC-DEMO-${index}`,33000,17500)];
        const total=index===137?2742500:577500,debt=whole?320833+(index<32?1:0):0;
        return order(`DH-DEMO-${String(index+1).padStart(3,'0')}`,siteId,whole?'Bếp KCN':'Khách lẻ vãng lai',whole?'customer-1':null,whole?'wholesale':'retail',lines,total-debt,debt,{author:'Nhân viên Sạp '+siteId,at:'2026-12-05T04:30:00+07:00',originalShiftOpen:index%3!==0});
    }),
    order('DH-0512-20','2','Khách lẻ cần đối soát',null,'retail',[line('huy','Rau ăn lá','RA-041226-005',10000,20000)],0,0,{status:'cancelled',originalShiftOpen:false,cashKnown:false}),
    order('DH-0112-04','2','Bếp KCN','customer-1','wholesale',[line('old-carot','Cà rốt Đà Lạt','CR-301126-001',120000,18000)],0,0,{mode:'inventory',beforeFreeze:true,originalShiftOpen:false,businessDate:'2026-11-30',at:'2026-12-01T05:15:00+07:00'}),
    order('DH-0412-11','1','Chị Lan','customer-42','wholesale',[line('returned-carot','Cà rốt Đà Lạt','CR-031226-001',50000,20000,10000)],1000000,0,{originalShiftOpen:false,businessDate:'2026-12-03',at:'2026-12-04T05:15:00+07:00'}),
    order('DH-0412-RET-02','2','Khách lẻ vãng lai',null,'retail',[line('return-2','Rau ăn lá','RA-031226-002',4000,20000,4000)],80000,0,{originalShiftOpen:false,businessDate:'2026-12-03',at:'2026-12-04T05:10:00+07:00'}),
    order('DH-0412-RET-03','1','Chị Lan','customer-42','wholesale',[line('return-3','Cà rốt Đà Lạt','CR-031226-003',10000,20000,5000)],200000,0,{originalShiftOpen:false,businessDate:'2026-12-03',at:'2026-12-04T05:05:00+07:00'}),
    order('DH-0412-RET-04','4','Nhà hàng Sen Hồng','customer-3','wholesale',[line('return-4','Cà rốt Đà Lạt','CR-031226-004',6000,20000,3000)],100000,20000,{originalShiftOpen:false,businessDate:'2026-12-03',at:'2026-12-04T05:00:00+07:00'}),
    order('DH-3011-09','2','Bếp KCN','customer-1','wholesale',[line('legacy-1','Rau củ tổng hợp','RC-291126-001',30000,20000,15000)],600000,0,{originalShiftOpen:false,businessDate:'2026-11-29',at:'2026-11-30T05:00:00+07:00'}),
    order('DH-3011-06','1','Chị Lan','customer-42','wholesale',[line('legacy-2','Rau ăn lá','RA-291126-001',10000,20000,5000)],200000,0,{originalShiftOpen:false,businessDate:'2026-11-29',at:'2026-11-30T04:30:00+07:00'}),
];
const automatic=(code:string,siteId:string,customer:string,customerId:string|null,value:number,debt:number,paid:number,changes:Partial<RefundCase>={}):RefundCase=>{const credit=Math.min(value,debt);return {code,type:'automatic',siteId,customerId,customer,orderCode:'DH-0412-11',description:'Trả hàng theo giao dịch gốc · Snapshot nợ tại thời điểm trả.',value:M(value),debtBefore:M(debt),credit:M(credit),refund:M(value-credit),debtAfter:M(debt-credit),collected:null,payments:paid?[{code:code.replace('TH-','PC-'),by:(siteId==='1'?'Minh Tuấn':'Nhân viên Sạp '+siteId)+' (Sạp '+siteId+')',at:'2026-12-05T06:15:00+07:00',reason:'Chi trước tiền mặt tại quầy · Có ảnh biên nhận',amount:M(paid)}]:[],status:'approved',version:1,...changes};};
export const refundCases:RefundCase[]=[
    automatic('TH-0512-01','1','Chị Lan','customer-42',200000,150000,20000,{description:'10 kg Cà rốt (lũy kế đã trả 10 / 50 kg)'}),
    {code:'TH-0112-09',type:'legacy',siteId:'2',customerId:'customer-1',customer:'Bếp KCN',orderCode:'DH-3011-09',description:'Hồ sơ cũ chia thủ công · Đã chốt lịch sử.',value:M(300000),debtBefore:null,credit:M(100000),refund:M(200000),debtAfter:null,collected:null,payments:[],status:'historical',version:1},
    {code:'HD-0512-04',type:'cancellation',siteId:'3',customerId:'customer-1',customer:'Bếp KCN',orderCode:'DH-0512-19',description:'Đơn đã hủy lúc 05:40 · Khách đã cọc tiền mặt.',value:M(180000),debtBefore:null,credit:M(0),refund:M(180000),debtAfter:null,collected:M(180000),payments:[],status:'pending',version:1},
    automatic('TH-0512-02','2','Khách lẻ vãng lai',null,80000,0,80000,{orderCode:'DH-0412-RET-02'}),
    automatic('TH-0512-03','1','Chị Lan','customer-42',100000,130000,0,{orderCode:'DH-0412-RET-03'}),
    automatic('TH-0512-04','4','Nhà hàng Sen Hồng','customer-3',60000,20000,0,{orderCode:'DH-0412-RET-04'}),
    {code:'TH-3011-06',type:'legacy',siteId:'1',customerId:'customer-42',customer:'Chị Lan',orderCode:'DH-3011-06',description:'Lưu nguyên cách chia tiền cũ, không tính lại.',value:M(100000),debtBefore:null,credit:M(0),refund:M(100000),debtAfter:null,collected:null,payments:[],status:'historical',version:1},
    {code:'HD-0512-05',type:'cancellation',siteId:'2',customerId:null,customer:'Khách lẻ cần đối soát',orderCode:'DH-0512-20',description:'Chưa xác minh tiền khách đã giao, cần bổ sung căn cứ.',value:M(0),debtBefore:null,credit:M(0),refund:M(0),debtAfter:null,collected:null,payments:[],status:'pending',version:1},
];
