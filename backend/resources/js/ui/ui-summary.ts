import { queryReport } from './report-engine';
import { defaultReportFilter,readReportFilter,reportQuery,type ReportFilter,type ReportActor,type ReportKind } from './report-time';
import { reportBounds } from './report-common';
import { openingMoment } from './opening-stock';
import type { ReportWorld,ReportResult } from './report-types';
export type SummaryCard={label:string;text:string;note:string;route:string;tone?:string};
export type SummarySnapshot={owner:string;query:Record<string,string>;cards:SummaryCard[];fingerprint:string};
export function readSummaryFilter(query:Record<string,unknown>):ReportFilter{
    const allowed=['site','mode','cutoff','firstDay','lastDay','from','to'];
    return readReportFilter(Object.fromEntries(allowed.filter(k=>query[k]!=null).map(k=>[k,query[k]])),'overview');
}
export function summaryBoard(world:ReportWorld,filter:ReportFilter,actor:ReportActor){
    if(!['period','periods','range','all'].includes(filter.mode))throw new Error('Kiểu thời gian không hợp lệ.');
    const cutoff=openingMoment(filter.cutoff);
    if(cutoff>Date.parse(world.observedAt))throw new Error('Mốc dữ liệu vượt snapshot đang xem.');
    if(filter.site!=='all'&&!actor.sites.includes(filter.site))throw new Error('Sạp ngoài phạm vi được xem.');
    if(filter.mode==='range'&&(openingMoment(filter.from)>=openingMoment(filter.to)||openingMoment(filter.from)>cutoff))throw new Error('Chọn khoảng [Từ, Đến) hợp lệ, không sau mốc dữ liệu.');
    if(filter.mode==='periods'&&filter.firstDay>filter.lastDay)throw new Error('Từ ngày ca phải trước hoặc bằng Đến ngày ca.');
    const bounds=reportBounds(filter,world.periods);
    const from=Number.isFinite(bounds.from)?bounds.from:Math.min(...world.stock.map(s=>Date.parse(s.openingAt)),cutoff);
    const common={...filter,basis:'effective' as const,costCutoff:filter.cutoff,stockFrom:new Date(from+7*3600000).toISOString().slice(0,16)};
    const signatures:unknown[]=[];
    const read=(kind:ReportKind,original=false):ReportResult|null=>{
        try{const value=queryReport(world,kind,{...common,basis:original?'original':'effective'},actor);signatures.push([kind,original,value.kpis,value.sourceVersions,value.scope]);return value;}
        catch(e){signatures.push([kind,original,e instanceof Error?e.message:'Không đọc được']);return null;}
    };
    const revenue=read('revenue'),original=read('revenue',true),collections=read('collections'),debt=read('debt'),refunds=read('refunds'),cash=read('cash'),handoffs=read('handoffs'),stock=read('stock'),costs=read('costs'),losses=read('losses');
    const metric=(r:ReportResult|null,index:number)=>r===null?'Không có dữ liệu trong quyền':r.kpis[index]?.text??'Chưa có cơ sở';
    const hanging=handoffs?.rows.find(r=>r.cells[7]?.numeric&&Number(r.cells[7].raw)>0)?.cells[2]?.text;
    const cards:SummaryCard[]=[
        {label:'Doanh thu (Gốc / Hiệu lực)',text:metric(original,6)+' / '+metric(revenue,6),note:'Số gốc cần snapshot đã chốt của đúng phạm vi.',route:'ST-052'},
        {label:'Thực thu & Công nợ phát sinh',text:'Giữ '+metric(collections,3)+' · Nợ '+metric(debt,1),note:'Thực giữ và phát sinh nợ là hai chỉ số riêng.',route:'ST-053'},
        {label:'Phải hoàn / Thực chi / Còn tại mốc',text:metric(refunds,1)+' / '+metric(refunds,2)+' / '+metric(refunds,4),note:'Không trừ chi hoàn vào lịch sử thực thu lần nữa.',route:'ST-089'},
        {label:'Quỹ tiền & Bàn giao (Người giữ)',text:'Giữ '+metric(cash,0)+' · Treo '+metric(handoffs,3),note:hanging??'Không cộng các số dư quỹ giữa nhiều ngày ca.',route:'ST-055'},
        {label:'Kho & Giá vốn hàng bán',text:'Tồn '+metric(stock,2)+' · Vốn '+metric(costs,0),note:'Tồn tại mốc; vốn của lượng bán trong khoảng.',route:'ST-048'},
        {label:'Hao hụt kiểm kê',text:metric(losses,0),note:'Từ đầu khoảng đến mốc dữ liệu; chưa có mẫu số tính tỷ lệ.',route:'ST-060',tone:'warning'},
    ];
    const query={...reportQuery(common,'revenue'),stockFrom:common.stockFrom,costCutoff:common.costCutoff};
    return {cards,query,fingerprint:JSON.stringify([query,signatures,cards])};
}
export function captureSummary(world:ReportWorld,filter:ReportFilter,actor:ReportActor):SummarySnapshot{
    if(!actor.export||!actor.reports)throw new Error('Không có quyền xuất dữ liệu.');
    return {owner:actor.id,...JSON.parse(JSON.stringify(summaryBoard(world,filter,actor)))};
}
export function summaryCsv(snapshot:SummarySnapshot,world:ReportWorld,filter:ReportFilter,actor:ReportActor){
    if(!actor.reports||!actor.export||actor.id!==snapshot.owner)throw new Error('Bạn không còn quyền xuất bản dữ liệu này.');
    const current=summaryBoard(world,filter,actor);
    if(current.fingerprint!==snapshot.fingerprint||JSON.stringify(current.cards)!==JSON.stringify(snapshot.cards)||JSON.stringify(current.query)!==JSON.stringify(snapshot.query))throw new Error('Số liệu đã thay đổi. Xem lại trước khi xuất.');
    const escape=(s:string)=>'"'+(/^[\s]*[=+\-@]/.test(s)?"'"+s:s).replaceAll('"','""')+'"';
    const dimensions=['site','mode','cutoff','firstDay','lastDay','from','to','costCutoff','stockFrom'];
    return '\uFEFF'+[['Nhóm','Giá trị','Ghi chú','Sạp','Chế độ','Mốc dữ liệu','Từ ngày ca','Đến ngày ca','Từ ngày giờ','Đến ngày giờ','Mốc giá vốn','Từ thời điểm kho'],...snapshot.cards.map(c=>[c.label,c.text,c.note,...dimensions.map(key=>snapshot.query[key]??'')])].map(row=>row.map(escape).join(',')).join('\r\n')+'\r\n';
}
export const defaultSummaryFilter=()=>defaultReportFilter('overview');
