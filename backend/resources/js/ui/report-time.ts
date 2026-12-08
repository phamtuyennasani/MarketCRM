import { openingMoment } from './opening-stock';
export type ReportMode = 'period' | 'periods' | 'range' | 'all';
export type ReportBasis = 'original' | 'effective';
export type ReportKind = 'revenue'|'collections'|'debt'|'refunds'|'cash'|'handoffs'|'overview'|'sales'|'stock'|'costs'|'losses'|'legacy';
export type ReportFilter = {
    site:string; mode:ReportMode; cutoff:string; costCutoff:string; firstDay:string; lastDay:string; from:string; to:string;
    basis:ReportBasis; seller:string; collector:string; customer:string; product:string; lot:string; supplier:string; condition:string; stockFrom:string;
};
export type ReportActor = { id:string; name:string; sites:readonly string[]; reports:boolean; sales:boolean; payments:boolean; cash:boolean; customers:boolean; costs:boolean; stock:boolean; export:boolean };
export class ReportError extends Error { constructor(public field:string,message:string){super(message);this.name='ReportError';} }
export const operationalKinds:readonly ReportKind[]=['overview','sales','stock','costs','losses','legacy'];
export const salesFilterKinds:readonly ReportKind[]=['revenue','collections','overview','sales','costs'];
export const stockFilterKinds:readonly ReportKind[]=['overview','stock','costs','losses','legacy'];
export const costFilterKinds:readonly ReportKind[]=['overview','costs','losses'];
export const financialKinds:readonly ReportKind[]=['revenue','collections','debt','refunds','cash','handoffs'];
export const reportRoutes:Record<ReportKind,string>={revenue:'ST-052',collections:'ST-053',debt:'ST-054',refunds:'ST-089',cash:'ST-055',handoffs:'ST-056',overview:'ST-057',sales:'ST-058',stock:'ST-059',costs:'ST-048',losses:'ST-060',legacy:'ST-061'};
export const reportNames:Record<ReportKind,string>={revenue:'Doanh thu',collections:'Thực thu',debt:'Công nợ',refunds:'Hoàn tiền',cash:'Quỹ tiền mặt',handoffs:'Bàn giao - Người giữ tiền',overview:'Tổng quan',sales:'Bán hàng',stock:'Tồn kho',costs:'Giá vốn & Lãi gộp',losses:'Hao hụt',legacy:'Điều chuyển cũ'};
export const reportDays=['2026-12-02','2026-12-03','2026-12-04','2026-12-05'];
export const reportModeOptions=[{id:'period',label:'Một ngày ca',detail:'Hiện bộ chọn một ngày ca',code:'ONE'},{id:'periods',label:'Khoảng ngày ca',detail:'Hiện thêm Từ ngày ca và Đến ngày ca',code:'RANGE'},{id:'range',label:'Khoảng ngày-giờ [Từ, Đến)',detail:'Hiện hai mốc ngày-giờ Từ và Đến',code:'DATES'},{id:'all',label:'Tất cả đến mốc dữ liệu',detail:'Không hiện hoặc gửi Ngày ca, Từ, Đến',code:'ALL'}];
export const reportDayOptions=reportDays.map(id=>({id,label:'Ca ngày '+id.split('-').reverse().join('/')}));
export function defaultReportFilter(kind:ReportKind):ReportFilter {
    return {site:'all',mode:kind==='revenue'?'periods':kind==='collections'?'range':['cash','stock','losses','legacy'].includes(kind)?'all':'period',cutoff:'2026-12-04T20:00',costCutoff:'2026-12-04T19:45',firstDay:kind==='revenue'?'2026-12-03':'2026-12-04',lastDay:'2026-12-04',from:'2026-12-04T00:00',to:'2026-12-05T00:00',basis:'effective',seller:'all',collector:'all',customer:'all',product:'all',lot:'all',supplier:'all',condition:'all',stockFrom:'2026-12-04T00:00'};
}
export function readReportFilter(query:Record<string,unknown>,kind:ReportKind):ReportFilter {
    const defaults=defaultReportFilter(kind),result={...defaults};
    for(const key of Object.keys(defaults) as (keyof ReportFilter)[]){const value=query[key];if(value!=null)(result as Record<string,string>)[key]=typeof value==='string'?value:'__invalid__';}
    return result;
}
export function reportQuery(filter:ReportFilter,kind:ReportKind):Record<string,string> {
    // Hidden time fields never leave the selector in a different mode.
    const out:Record<string,string>={site:filter.site,cutoff:filter.cutoff,basis:filter.basis};
    const timed=financialKinds.includes(kind)||salesFilterKinds.includes(kind);
    if(timed)out.mode=filter.mode;
    if(timed&&(filter.mode==='period'||filter.mode==='periods'))out.firstDay=filter.firstDay;
    if(timed&&filter.mode==='periods')out.lastDay=filter.lastDay;
    if(timed&&filter.mode==='range'){out.from=filter.from;out.to=filter.to;}
    if(['revenue','collections','overview','sales','costs'].includes(kind))out.seller=filter.seller;
    if(kind==='collections')out.collector=filter.collector;
    if(['revenue','collections','debt','refunds','overview','sales','costs'].includes(kind))out.customer=filter.customer;
    if(!financialKinds.includes(kind)){
        for(const key of ['product','lot','supplier'] as const)out[key]=filter[key];
        if(costFilterKinds.includes(kind))out.costCutoff=filter.costCutoff;
        if(['overview','stock','costs','losses'].includes(kind))out.condition=filter.condition;
        if(['overview','stock','costs','losses','legacy'].includes(kind))out.stockFrom=filter.stockFrom;
    }
    return out;
}
export function validateReportFilter(filter:ReportFilter,kind:ReportKind,actor:ReportActor,observedAt:string) {
    const required:Record<ReportKind,boolean>={revenue:actor.sales,collections:actor.payments,debt:actor.payments&&actor.customers,refunds:actor.payments&&actor.customers,cash:actor.cash,handoffs:actor.cash,overview:actor.stock&&actor.sales,sales:actor.sales,stock:actor.stock,costs:actor.stock&&actor.sales&&actor.costs,losses:actor.stock,legacy:actor.stock};
    if(!actor.reports||!required[kind])throw new ReportError('permission','Bạn không có quyền xem báo cáo này.');
    const timed=financialKinds.includes(kind)||salesFilterKinds.includes(kind);
    if(filter.site!=='all'&&!actor.sites.includes(filter.site))throw new ReportError('site','Sạp yêu cầu nằm ngoài phạm vi được xem.');
    if(timed&&!['period','periods','range','all'].includes(filter.mode)||!['original','effective'].includes(filter.basis)||operationalKinds.includes(kind)&&filter.basis!=='effective')throw new ReportError('mode','Kiểu thời gian hoặc cơ sở số liệu không hợp lệ.');
    const cutoff=openingMoment(filter.cutoff);if(cutoff>Date.parse(observedAt))throw new ReportError('cutoff','Mốc dữ liệu không được vượt thời điểm bản dữ liệu minh họa được chụp.');
    const validDay=(day:string)=>{try{return /^\d{4}-\d{2}-\d{2}$/.test(day)&&new Date(day+'T00:00:00Z').toISOString().slice(0,10)===day;}catch{return false;}};
    let from=-Infinity,to=Infinity;
    if(timed&&(filter.mode==='period'||filter.mode==='periods')){
        if(!validDay(filter.firstDay)||filter.mode==='periods'&&(!validDay(filter.lastDay)||filter.firstDay>filter.lastDay))throw new ReportError('period','Chọn khoảng ngày ca hợp lệ.');
    }
    if(timed&&filter.mode==='range'){from=openingMoment(filter.from);to=openingMoment(filter.to);if(from>=to)throw new ReportError('time','Mốc Từ phải trước mốc Đến; khoảng sử dụng [Từ, Đến).');if(from>cutoff)throw new ReportError('time','Mốc Từ không được sau Mốc dữ liệu.');}
    if(!financialKinds.includes(kind)){
        if(costFilterKinds.includes(kind)&&actor.costs&&openingMoment(filter.costCutoff)>Date.parse(observedAt))throw new ReportError('costCutoff','Mốc giá vốn không được vượt thời điểm chụp dữ liệu.');
        if(['overview','stock','costs','losses','legacy'].includes(kind)&&openingMoment(filter.stockFrom)>cutoff)throw new ReportError('stockFrom','Mốc tính chuyển động kho phải trước hoặc bằng mốc dữ liệu.');
        if(kind!=='sales'&&kind!=='legacy'&&!['all','SELLABLE','HOLD'].includes(filter.condition))throw new ReportError('condition','Tình trạng tồn kho không hợp lệ.');
    }
    if(!actor.customers&&(salesFilterKinds.includes(kind)||['debt','refunds'].includes(kind))&&filter.customer!=='all')throw new ReportError('customer','Bạn không có quyền lọc thông tin khách hàng.');
    if(['debt','refunds'].includes(kind)&&!actor.customers)throw new ReportError('permission','Báo cáo này cần quyền xem khách hàng trong toàn bộ phạm vi.');
    if(['overview','sales','costs'].includes(kind)&&!actor.sales)throw new ReportError('permission','Báo cáo này có số liệu bán hàng, cần quyền xem bán hàng.');
    return {cutoff,from,to,scope:filter.site==='all'?[...actor.sites]:[filter.site]};
}
export function reportInTime(at:string,day:string|null,filter:ReportFilter) {
    const time=Date.parse(at);if(time>openingMoment(filter.cutoff))return false;
    if(filter.mode==='all')return true;
    if(filter.mode==='range')return time>=openingMoment(filter.from)&&time<openingMoment(filter.to);
    return day!==null&&(filter.mode==='period'?day===filter.firstDay:day>=filter.firstDay&&day<=filter.lastDay);
}
export function reportMoment(value:string) {
    try{const time=openingMoment(value),parts=new Intl.DateTimeFormat('en-GB',{timeZone:'Asia/Ho_Chi_Minh',day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).formatToParts(new Date(time));const read=(type:string)=>parts.find(part=>part.type===type)?.value??'';return `${read('day')}/${read('month')}/${read('year')} ${read('hour')}:${read('minute')}`;}catch{return 'Ngày giờ không hợp lệ';}
}
