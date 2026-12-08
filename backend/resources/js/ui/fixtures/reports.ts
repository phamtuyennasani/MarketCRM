import { moneyOf as M } from '../sales';
import type { ReportActor } from '../report-time';
import type { ReportWorld } from '../report-types';
export const reportActor:ReportActor={id:'admin-tu',name:'Chú Tư',sites:['1','2','3','4','5','6'],reports:true,sales:true,payments:true,cash:true,customers:true,costs:true,stock:true,export:true};
export const reportProducts=[{id:'ct',label:'Cải thảo'},{id:'cr',label:'Cà rốt đỏ'},{id:'kt',label:'Khoai tây'}];
export const reportSuppliers=[{id:'htx',label:'HTX Lâm Đồng'},{id:'duc-trong',label:'Nông trại Đức Trọng'},{id:'da-lat',label:'Vựa Đà Lạt Xanh'}];
export const reportPeople=[{id:'be-hai',label:'Bé Hai'},{id:'anh-ba',label:'Anh Ba'},{id:'chi-hoa',label:'Chị Hoa'}];
export const reportCustomers=[{id:'lan',label:'Chị Lan'},{id:'co-ba',label:'Cô Ba'},{id:'anh-tu',label:'Anh Tư'},{id:'chu-bay',label:'Chú Bảy'}];
export const reportSites=[{id:'all',label:'Tất cả sạp trong quyền'},...Array.from({length:6},(_,i)=>({id:String(i+1),label:`Sạp ${i+1}`}))];
const at=(hour:string,day='04')=>`2026-12-${day}T${hour}:00+07:00`;
const meta=(site:string,extra={})=>({site,day:'2026-12-04',at:at('08:00'),...extra});
export function reportFixture():ReportWorld{const world:ReportWorld={
    frozen:[],
    observedAt:at('20:00','08'),version:1,
    // Explicit business-day boundaries. No clock-hour heuristic is used.
    periods:[{day:'2026-12-02',from:at('00:00','02'),to:at('08:00','03')},{day:'2026-12-03',from:at('08:00','03'),to:at('06:00','04')},{day:'2026-12-04',from:at('06:00','04'),to:at('08:00','05')},{day:'2026-12-05',from:at('08:00','05'),to:at('08:00','06')}],
    trades:[
        {...meta('1'),id:'TRADE-CT',product:'ct',lot:'LOT-CT-01',supplier:'htx',seller:'be-hai',customer:'lan',orders:Array.from({length:8},(_,i)=>`DH-0412-${String(i+1).padStart(2,'0')}`),grams:100000,gross:M(2000000),cancellations:[{at:at('10:00'),grams:10000,money:M(200000)}],returns:[{at:at('11:00'),grams:5000,money:M(100000)}],prices:[{at:at('12:00'),money:M(-50000)}]},
        {...meta('1'),id:'TRADE-CR',product:'cr',lot:'LOT-CR-02',supplier:'duc-trong',seller:'be-hai',customer:'co-ba',orders:[1,2,3,9,10,11].map(i=>`DH-0412-${String(i).padStart(2,'0')}`),grams:90000,gross:M(1800000),cancellations:[],returns:[{at:at('11:00'),grams:10000,money:M(250000)}],prices:[{at:at('12:00'),money:M(-50000)}]},
        {...meta('2'),id:'TRADE-KT',costs:[{at:at('05:00'),unit:'120000000',version:1,code:'GV-KT-SOLD-02-v1'}],product:'kt',lot:'LOT-KT-SOLD-02',supplier:'da-lat',seller:'anh-ba',customer:'anh-tu',orders:Array.from({length:7},(_,i)=>`DH-0412-${String(i+12).padStart(2,'0')}`),grams:80000,gross:M(1400000),cancellations:[],returns:[],prices:[]},
    ],
    stock:[
        {...meta('1'),id:'LOT-CT-01',product:'ct',supplier:'htx',condition:'SELLABLE',opening:100000,openingAt:at('23:00','03'),movements:[{code:'PN-0412-01',at:at('09:00'),kind:'receipt',grams:50000},{code:'8 đơn bán',at:at('11:00'),kind:'sale',grams:-40000},{code:'TH-0412-02',at:at('12:00'),kind:'return',grams:5000},{code:'HH-0412-01',at:at('13:00'),kind:'waste',grams:-3000},{code:'KK-0412-S1',at:at('14:00'),kind:'count',grams:2000}],prices:[{code:'GV-CT-01-v1',at:at('05:00'),unit:'100000000',version:1},{code:'GV-CT-01-v2',at:at('06:15'),unit:'120000000',version:2}],age:2,legacyWaste:2000,legacyLosses:[{code:'HH-OLD-CT',at:at('12:30'),grams:2000}]},
        {...meta('1'),id:'LOT-CR-02',product:'cr',supplier:'duc-trong',condition:'SELLABLE',opening:120000,openingAt:at('23:00','03'),movements:[{code:'PN-0412-02',at:at('09:00'),kind:'receipt',grams:80000},{code:'6 đơn bán',at:at('11:00'),kind:'sale',grams:-35000},{code:'HH-0412-02',at:at('13:00'),kind:'waste',grams:-5000}],prices:[{code:'GV-CR-02-v1',at:at('05:00'),unit:'120000000',version:1}],age:1,legacyWaste:0,legacyLosses:[]},
        {...meta('2'),id:'LOT-KT-03',product:'kt',supplier:'da-lat',condition:'HOLD',opening:50000,openingAt:at('23:00','03'),movements:[{code:'HH-0412-03',at:at('13:00'),kind:'waste',grams:-2000},{code:'DC-0412-03',at:at('14:00'),kind:'admin',grams:-8000}],prices:[],age:3,legacyWaste:2000,legacyLosses:[{code:'HH-OLD-KT',at:at('12:30'),grams:2000}]},
    ],
    receipts:[
        {...meta('1',{at:at('08:15')}),code:'PT-0412-08',collector:'be-hai',seller:'be-hai',customers:['lan','co-ba'],versions:[{at:at('08:15'),version:1,sale:M(1000000),debt:M(1000000),historicalRefund:M(120000),given:M(2320000),change:M(200000),reason:'Phần phải hoàn tách khỏi thu bán và thu nợ.',segments:[{customer:'lan',sale:M(1000000),debt:M(500000),historicalRefund:M(0)},{customer:'co-ba',sale:M(0),debt:M(500000),historicalRefund:M(120000)}]}]},
        {...meta('1',{at:at('09:40')}),code:'PT-0412-11',collector:'be-hai',seller:'be-hai',customers:['lan'],versions:[{at:at('09:40'),version:1,sale:M(1500000),debt:M(500000),historicalRefund:M(0),given:M(2000000),change:M(0),reason:''}]},
        {...meta('2',{at:at('10:15')}),code:'PT-0412-05',collector:'anh-ba',customers:['anh-tu'],versions:[{at:at('10:15'),version:1,sale:M(0),debt:M(1000000),historicalRefund:M(0),given:M(1000000),change:M(0),reason:''},{at:at('11:05'),version:2,sale:M(0),debt:M(800000),historicalRefund:M(0),given:M(800000),change:M(0),reason:'DC-PT-0412-05 · Sửa số tiền đã duyệt; delta riêng −200.000đ.'}]},
        {...meta('2',{at:at('11:15')}),code:'PT-0412-15',collector:'anh-ba',customers:['anh-tu'],versions:[{at:at('11:15'),version:1,sale:M(0),debt:M(0),historicalRefund:M(30000),given:M(30000),change:M(0),reason:'Phiếu chỉ giữ khoản phải hoàn, không tạo thêm doanh thu.'}]},
    ],
    debts:[
        {id:'RPT-LAN-S1',site:'1',customer:'lan',code:'KH-0042',opening:M(4250000),knownAt:at('18:00','03'),entries:[{code:'NO-0412-01',day:'2026-12-04',at:at('10:00'),amount:M(1800000),label:'Nợ bán hàng'},{code:'PT-NO-0412-01',day:'2026-12-04',at:at('11:00'),amount:M(-1600000),label:'Thu nợ / giảm nợ'}]},
        {id:'RPT-BA-S1',site:'1',customer:'co-ba',code:'KH-0051',opening:M(3100000),knownAt:at('18:00','03'),entries:[{code:'NO-0412-02',day:'2026-12-04',at:at('10:00'),amount:M(800000),label:'Nợ bán hàng'},{code:'PT-NO-0412-02',day:'2026-12-04',at:at('11:00'),amount:M(-500000),label:'Thu nợ / giảm nợ'}]},
        {id:'RPT-BAY-S3',site:'3',customer:'chu-bay',code:'KH-0089',opening:null,knownAt:null,entries:[]},
    ],
    refunds:[
        {...meta('1'),code:'PT-0412-08',customer:'co-ba',approved:M(120000),approvedAt:at('09:00'),payouts:[{code:'PC-0412-01',at:at('10:00'),amount:M(100000)}],reservations:[{code:'CHO-0412-01',at:at('11:00'),amount:M(20000)}],pending:false},
        {...meta('1'),code:'TH-0412-02',customer:'lan',approved:M(50000),approvedAt:at('12:00'),payouts:[{code:'PC-0412-02',at:at('13:00'),amount:M(50000)}],reservations:[],pending:false},
        {...meta('2'),code:'PT-0412-15',customer:'anh-tu',approved:M(30000),approvedAt:at('11:15'),payouts:[],reservations:[],pending:false},
        {...meta('2'),code:'TH-CHO-0412',customer:'anh-tu',approved:M(60000),approvedAt:at('15:00'),payouts:[],reservations:[],pending:true},
    ],
    cash:[
        {...meta('1'),code:'PQ-0412-S1',keeper:'Bé Hai',basis:'OPEN',opening:M(2000000),events:[{code:'THU-0412-S1',at:at('10:00'),kind:'received',amount:M(18500000)},{code:'CHI-0412-S1',at:at('12:00'),kind:'refund',amount:M(-150000)},{code:'NOP-0412-S1',at:at('13:00'),kind:'remit',amount:M(-12000000)},{code:'DC-QUY-0412-S1',at:at('14:00'),kind:'correction',amount:M(-100000)}],count:null,reserved:M(20000)},
        {...meta('2'),code:'PQ-0412-S2',keeper:'Anh Ba',basis:'COUNTING',opening:M(6000000),events:[],count:null,reserved:M(0)},
        {...meta('1',{day:'2026-12-03',at:at('18:00','03')}),code:'PQ-0312-S1',keeper:'Bé Hai',basis:'CLOSED',opening:M(4250000),events:[],count:{at:at('06:00'),value:M(4200000)},reserved:M(0)},
        {...meta('3',{day:'2026-12-02',at:at('18:00','02')}),code:'PQ-0212-S3',keeper:'Chị Hoa',basis:'LEGACY_UNAVAILABLE',opening:null,events:[],count:null,reserved:M(0)},
    ],
    custody:[
        {...meta('1',{at:at('06:00')}),code:'BG-0412-01',giver:'Bé Hai',receiver:'Cô Sáu',target:'Quỹ ca sau',sent:M(9000000),receipts:[{code:'BN-0412-01',at:at('07:00'),amount:M(8500000)}],decisions:[{code:'QD-0412-01',at:at('09:00'),amount:M(200000)}]},
        {...meta('2',{at:at('06:00')}),code:'BG-0412-02',giver:'Anh Ba',receiver:'Chú Tư',target:'Chủ chợ giữ',sent:M(4000000),receipts:[{code:'BN-0412-02',at:at('07:00'),amount:M(4000000)}],decisions:[]},
        {...meta('1',{at:at('06:00')}),code:'BG-0412-03',giver:'Bé Hai',receiver:'Chị Hoa',target:'Quỹ dự phòng',sent:M(2000000),receipts:[{code:'BN-0412-03',at:at('07:00'),amount:M(2000000)}],decisions:[]},
    ],
    custodyBalances:[{site:'1',at:at('19:00'),unallocated:M(1400000),unused:M(700000),used:M(9000000)},{site:'2',at:at('19:00'),unallocated:M(700000),unused:M(500000),used:M(3800000)}],
    legacy:[
        {...meta('1'),code:'DC-OLD-009',status:'completed',supplier:'da-lat',destination:'2',product:'kt',lot:'LOT-KT-03',planned:80000,sent:80000,received:75000,returned:0,missing:5000,excess:0},
        {...meta('2'),code:'DC-OLD-008',status:'completed',supplier:'duc-trong',destination:'1',product:'cr',lot:'LOT-CR-01',planned:60000,sent:60000,received:55000,returned:5000,missing:0,excess:0},
        {...meta('1'),code:'DC-OLD-007',status:'completed',supplier:'htx',destination:'3',product:'ct',lot:'LOT-CT-00',planned:40000,sent:40000,received:35000,returned:0,missing:5000,excess:0},
    ],

};
    // Exact source set saved at the demonstrated close, independent of live
    // rows inserted later (even with an identical wall-clock timestamp).
    world.frozen=[{site:'1',day:'2026-12-03',cutoff:'2026-12-04T06:00',data:structuredClone({
        trades:[],stock:[],receipts:[],debts:world.debts.filter(row=>row.site==='1'&&row.knownAt!==null&&Date.parse(row.knownAt)<=Date.parse('2026-12-04T06:00:00+07:00')),refunds:[],cash:world.cash.filter(row=>row.code==='PQ-0312-S1'),custody:[],custodyBalances:[],legacy:[],
    })}];
    world.periodStates=Array.from({length:6},(_,i)=>({site:String(i+1),day:'2026-12-04',events:[{at:at('08:00'),state:i===5?'not-operating' as const:'open' as const},...(i>=2&&i<=4?[{at:at('18:00'),state:'closed' as const}]:[])]}));
    return world;
}
