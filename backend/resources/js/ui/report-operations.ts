import { openingMoment } from './opening-stock';
import { revenueGroups, revenueReport } from './report-revenue';
import { emptyReport, reportScope, reportRecord, rptKg, rptMoney, rptProduct, rptSupplier, rptDay, rptStamp, rptSum, rptAdd, rptNeg, textCell as T, kgCell as G, moneyCell as C, numberCell as N, priceCell as P, moneyKpi as K, kgKpi } from './report-common';
import type { ReportActor, ReportFilter, ReportKind } from './report-time';
import type { ReportWorld, ReportMeta, ReportRow, StockFact } from './report-types';

const sumGrams=(values:readonly number[])=>values.reduce((n,v)=>n+v,0);
const costValue=(grams:number,unit:string|null)=>grams===0?'0':unit===null?null:(BigInt(grams)*BigInt(unit)).toString();
function priceAt(versions:StockFact['prices'],cutoff:string){
    const result=versions.filter(v=>Date.parse(v.at)<=openingMoment(cutoff)).sort((a,b)=>Date.parse(b.at)-Date.parse(a.at)||b.version-a.version)[0];
    if(result&&!/^\d+$/.test(result.unit))throw new Error('Phiên giá vốn không hợp lệ.');
    return result;
}
function shared(meta:ReportMeta,filter:ReportFilter,actor:ReportActor){
    return reportScope(meta,filter,actor)&&(['product','lot','supplier'] as const).every(field=>filter[field]==='all'||filter[field]===meta[field]);
}
const knownTotal=(values:(string|null)[])=>values.some(v=>v===null)?null:rptSum(values as string[]);
const knownPart=(values:(string|null)[])=>rptSum(values.filter((v):v is string=>v!==null));
const stockKey=(row:StockFact)=>`lot:${row.site}:${row.id}`;
const signedKg=(n:number)=>G(n,{text:(n>0?'+':'')+rptKg(n)});

export function operationalStock(world:ReportWorld,filter:ReportFilter,actor:ReportActor,withCosts=false){
    const cutoff=openingMoment(filter.cutoff),from=openingMoment(filter.stockFrom);
    return world.stock.filter(row=>shared({...row,lot:row.id},filter,actor)&&(filter.condition==='all'||filter.condition===row.condition)&&Date.parse(row.openingAt)<=cutoff).map(row=>{
        const moves=row.movements.filter(m=>Date.parse(m.at)<=cutoff),inside=moves.filter(m=>Date.parse(m.at)>=from);
        const openingInRange=Date.parse(row.openingAt)>=from?row.opening:0;
        const before=(openingInRange?0:row.opening)+sumGrams(moves.filter(m=>Date.parse(m.at)<from).map(m=>m.grams));
        const ending=row.opening+sumGrams(moves.map(m=>m.grams));
        if(!Number.isSafeInteger(ending)||ending<0)throw new Error('Sổ kho có số lượng không hợp lệ.');
        const amount=(kind:StockFact['movements'][number]['kind'])=>sumGrams(inside.filter(m=>m.kind===kind).map(m=>m.grams));
        const bootstrap=openingInRange+amount('opening'),receipt=amount('receipt'),sale=-amount('sale')-amount('sale-reversal'),returned=amount('return'),waste=-amount('waste');
        const adjustment=amount('count')+amount('count-compensation')+amount('admin')+amount('condition')+amount('legacy');
        if(before+bootstrap+receipt-sale+returned-waste+adjustment!==ending)throw new Error('Các nhóm biến động kho không khớp tồn cuối.');
        const price=withCosts?priceAt(row.prices,filter.costCutoff):undefined;
        const legacy=(row.legacyLosses??[]).filter(e=>Date.parse(e.at)>=from&&Date.parse(e.at)<=cutoff);
        return {row,moves,inside,before,bootstrap,receipt,sale,returned,waste,adjustment,ending,price,legacy,legacyKg:sumGrams(legacy.map(e=>e.grams))};
    });
}

function movementDetails(item:ReturnType<typeof operationalStock>[number]):ReportRow[]{
    const {row,inside,before,bootstrap,ending}=item,key=stockKey(row);
    const kinds:StockFact['movements'][number]['kind'][]=['receipt','sale','sale-reversal','return','waste','count','count-compensation','admin'];
    const labels=['Nhập NCC','Bán','Đảo bán','Khách trả','Hao hụt','Điều chỉnh kiểm kê','Bù kiểm kê','Điều chỉnh quản trị'];
    const details:ReportRow[]=[{id:'before',cells:[T('Tồn trước mốc từ'),G(before),T('Sổ đầu và biến động trước mốc')]},{id:'bootstrap',cells:[T('Tồn đầu ghi sổ trong khoảng'),G(bootstrap),T(bootstrap?'Biên bản tồn đầu':'—',{record:bootstrap?key:undefined})]}];
    kinds.forEach((kind,index)=>{const events=inside.filter(m=>m.kind===kind);details.push({id:kind,cells:[T(labels[index]!),signedKg(sumGrams(events.map(e=>e.grams))),T(events.length?events.map(e=>e.code).join(' · '):'—',{record:events.length===1?key+':'+events[0]!.code:events.length?key:undefined})]});});
    for(const kind of ['condition','legacy'] as const){const events=inside.filter(m=>m.kind===kind),incoming=sumGrams(events.filter(m=>m.grams>0).map(m=>m.grams)),outgoing=-sumGrams(events.filter(m=>m.grams<0).map(m=>m.grams));details.push({id:kind,cells:[T(kind==='condition'?'Chuyển tình trạng vào / ra':'Điều chuyển cũ vào / ra'),T(rptKg(incoming)+' / '+rptKg(outgoing)),T(events.length?events.map(e=>e.code).join(' · '):'—',{record:events.length?key:undefined})]});}
    details.push({id:'net',cells:[T('Biến động ròng'),signedKg(ending-before),T('Bao gồm tồn đầu ghi sổ trong khoảng')]},{id:'ending',cells:[T('Tồn cuối'),G(ending,{tone:'green'}),T('Khớp sổ kho')]});return details;
}

export function operationalReport(world:ReportWorld,kind:ReportKind,filter:ReportFilter,actor:ReportActor,scope:string[]){
    const withCosts=actor.costs&&['overview','costs','losses'].includes(kind);
    if(kind==='sales'){
        const out=revenueReport(world,filter,actor,scope,'sales'),k=out.kpis;
        out.kpis=[k[0]!,k[1]!,k[2]!,{label:'Tiền hủy / Trả',text:k[3]!.text+' / '+k[4]!.text},k[5]!,k[6]!];return out;
    }
    const out=emptyReport(kind,scope),cutoff=openingMoment(filter.cutoff);
    if(kind==='legacy'){
        out.columns=['Mã phiếu','Sạp đi → Sạp đến','Sản phẩm · Lô','Kế hoạch','Gửi','Nhận','Trả','Đang đi','Thiếu / Thừa','Trạng thái','Nguồn'];
        const rows=world.legacy.filter(row=>actor.sites.includes(row.site)&&(filter.site==='all'||row.site===filter.site||row.destination===filter.site)&&shared({...row,site:filter.site==='all'?row.site:filter.site},filter,actor)&&Date.parse(row.at)>=openingMoment(filter.stockFrom)&&Date.parse(row.at)<=cutoff);
        for(const row of rows){
            if(!actor.sites.includes(row.destination))throw new Error('Không đủ quyền xem cả hai sạp của lịch sử điều chuyển.');
            const transit=row.sent-row.received-row.returned-row.missing+row.excess;
            if(transit<0||row.status==='completed'&&transit!==0)throw new Error('Lịch sử điều chuyển không khớp số lượng.');
            out.rows.push({id:row.code,cells:[T(row.code),T(`Sạp ${row.site} → Sạp ${row.destination}`),T(rptProduct(row.product)+' · '+row.lot),G(row.planned),G(row.sent),G(row.received),G(row.returned),G(transit),signedKg(row.excess-row.missing),T(row.status==='in-transit'?'Đang đi (lịch sử)':'Hoàn tất',{badge:true}),T('Chi tiết',{record:row.code})]});
            out.records.push(reportRecord(row.code,'Lịch sử điều chuyển cũ — chỉ đọc',row,{'Sạp đi':row.site,'Sạp đến':row.destination,'Sản phẩm':rptProduct(row.product),'Lô':row.lot,'Gửi':rptKg(row.sent),'Nhận':rptKg(row.received),'Trả':rptKg(row.returned),'Thiếu':rptKg(row.missing),'Thừa':rptKg(row.excess),'Đang đi':rptKg(transit)}));
            out.sourceVersions.push(JSON.stringify(row));
        }
        const sum=(field:'sent'|'received'|'returned'|'missing'|'excess')=>sumGrams(rows.map(row=>row[field]));
        out.kpis=[{label:'Số phiếu lịch sử',text:rows.length+' phiếu'},kgKpi('Kg gửi',sum('sent')),kgKpi('Kg nhận',sum('received')),kgKpi('Kg trả',sum('returned')),kgKpi('Đang đi tại mốc',sum('sent')-sum('received')-sum('returned')-sum('missing')+sum('excess')),{label:'Thiếu / Thừa',text:rptKg(-sum('missing'))+' / '+rptKg(sum('excess'))}];
        out.notes.push('Chỉ đọc chứng từ cũ; không tạo, nhận, đảo hoặc áp lại điều chuyển giữa sạp. Thiếu hàng đối soát không tự trở thành hao hụt vận chuyển.');return out;
    }
    const stocks=operationalStock(world,filter,actor,withCosts),sellable=sumGrams(stocks.filter(s=>s.row.condition==='SELLABLE').map(s=>s.ending)),hold=sumGrams(stocks.filter(s=>s.row.condition==='HOLD').map(s=>s.ending));
    const stockValues=stocks.map(s=>costValue(s.ending,s.price?.unit??null)),wasteValues=stocks.map(s=>costValue(s.waste,s.price?.unit??null));
    for(const item of stocks){
        const {row,moves,price}=item,key=stockKey(row),meta={...row,day:null,at:new Date(cutoff).toISOString()},fields:Record<string,string>={'Sản phẩm':rptProduct(row.product),'Lô':row.id,'NCC':rptSupplier(row.supplier),'Tình trạng':row.condition,'Tồn cuối':rptKg(item.ending)};
        if(withCosts){fields['Đơn giá vốn']=P(price?.unit??null).text;fields['Phiên giá']=price?`v${price.version} · ${rptStamp(price.at)}`:'Chưa xác định';}
        const children=moves.map(m=>({...reportRecord(m.code,'Biến động kho đã ghi sổ',{...meta,at:m.at},{'Loại':m.kind,'Khối lượng có dấu':rptKg(m.grams)}),id:key+':'+m.code}));
        if(kind==='losses'){
            if(row.legacyWaste>0&&!row.legacyLosses)throw new Error('Thiếu mốc của hao hụt vận chuyển cũ; không tự gán vào khoảng đang xem.');
            children.push(...item.legacy.map(m=>({...reportRecord(m.code,'Hao hụt vận chuyển cũ',{...meta,at:m.at},{'Loại':'Hao hụt vận chuyển cũ — không trừ tồn sạp lần nữa','Khối lượng có dấu':rptKg(m.grams)}),id:key+':'+m.code})));
        }
        const root={...reportRecord(row.id,'Lô tại mốc báo cáo',meta,fields,children),id:key};out.records.push(root,...children);
        out.sourceVersions.push(JSON.stringify([key,row.opening,row.openingAt,moves,...(withCosts?[price??null,item.legacy]:[])]));
    }
    if(kind==='stock'){
        const includeBootstrap=stocks.some(s=>s.bootstrap!==0);
        out.columns=['Sạp · Sản phẩm · Lô','Tình trạng','Tồn đầu',...(includeBootstrap?['Tồn đầu ghi sổ']:[]),'Nhập','Xuất','Trả','Hao hụt','Điều chỉnh','Tồn cuối','Tuổi lô','Chi tiết'];
        out.rows=stocks.map(s=>({id:stockKey(s.row),cells:[T(`Sạp ${s.row.site} · ${rptProduct(s.row.product)} · ${s.row.id}`),T(s.row.condition,{badge:true}),G(s.before),...(includeBootstrap?[G(s.bootstrap)]:[]),G(s.receipt),G(s.sale),G(s.returned),G(s.waste),signedKg(s.adjustment),G(s.ending,{tone:'green'}),N(s.row.age,' ngày'),T('Chi tiết biến động lô →',{detail:stockKey(s.row)})]}));
        out.inventoryDetails=stocks.map(s=>({id:stockKey(s.row),label:`Sạp ${s.row.site} · ${rptProduct(s.row.product)} · ${s.row.id} (${s.row.condition})`,rows:movementDetails(s)}));
        out.kpis=[kgKpi('Tồn bán được (SELLABLE)',sellable),kgKpi('Tạm giữ (HOLD)',hold),kgKpi('Tổng tồn cuối',sellable+hold)];out.notes.push('Từ thời điểm chỉ phân chia tồn trước mốc và phát sinh; không thay đổi tồn cuối tại Mốc dữ liệu.');return out;
    }
    if(kind==='losses'){
        out.columns=['Sản phẩm · Lô · Tình trạng','Sạp','Kg hao hụt tại sạp','Kg hao hụt vận chuyển cũ',...(withCosts?['Chi phí phần biết giá','Kg thiếu giá']:[]),'Nguồn'];
        const losses=stocks.filter(s=>s.waste||s.legacyKg),costs=losses.map(s=>costValue(s.waste+s.legacyKg,s.price?.unit??null));
        const unknown=sumGrams(losses.filter((_,i)=>costs[i]===null).map(s=>s.waste+s.legacyKg));
        out.rows=losses.map((s,i)=>({id:stockKey(s.row),cells:[T(`${rptProduct(s.row.product)} · ${s.row.id} · ${s.row.condition}`),T('Sạp '+s.row.site),G(s.waste),G(s.legacyKg),...(withCosts?[C(costs[i]??null),G(costs[i]===null?s.waste+s.legacyKg:0)]:[]),T('Chứng từ hao hụt',{record:stockKey(s.row)})]}));
        out.kpis=[kgKpi('Hao hụt tại sạp',sumGrams(losses.map(s=>s.waste))),kgKpi('Hao hụt vận chuyển cũ',sumGrams(losses.map(s=>s.legacyKg))),...(withCosts?[K('Chi phí phần biết giá',knownPart(costs),'Không phải tổng đủ giá khi còn kg thiếu giá'),kgKpi('Kg thiếu giá',unknown)]:[])];
        out.complete=!withCosts||unknown===0;out.missing=withCosts?costs.filter(c=>c===null).length:0;
        out.notes.push('Hao hụt tại sạp và hao hụt vận chuyển cũ là chứng từ riêng; không suy hao hụt từ chênh lệch nhận hàng.');return out;
    }
    const groups=revenueGroups(world,filter,actor,'sales');
    const sales=groups.map(g=>{
        const lot=world.stock.find(s=>s.site===g.row.site&&s.id===g.row.lot),price=withCosts?priceAt(lot?lot.prices:g.row.costs??[],filter.costCutoff):undefined,cost=withCosts?costValue(g.netGrams,price?.unit??null):null;
        if(withCosts)out.sourceVersions.push(JSON.stringify([g.row.id,price??null]));
        return {...g,cost,profit:cost===null?null:rptAdd(g.net,rptNeg(cost))};
    });
    const salesCost=knownTotal(sales.map(s=>s.cost)),profit=knownTotal(sales.map(s=>s.profit)),value=knownTotal(stockValues),wasteCost=knownTotal(wasteValues);
    const unknownLots=stocks.filter((s,i)=>stockValues[i]===null||wasteValues[i]===null),unpricedKg=sumGrams(stocks.filter((_,i)=>stockValues[i]===null).map(s=>s.ending));
    const knownKg=sellable+hold-unpricedKg,coverage=sellable+hold?(100*knownKg/(sellable+hold)).toLocaleString('vi-VN',{maximumFractionDigits:1})+'%':'—';
    if(withCosts){out.complete=salesCost!==null&&value!==null&&wasteCost!==null;out.missing=unknownLots.length+sales.filter(s=>s.cost===null).length;}
    if(kind==='costs'){
        out.columns=['Sạp · Sản phẩm · Lô','Tình trạng','Kg tồn','Đơn giá vốn','Phiên bản · Thời điểm ghi giá','Giá trị tồn','Chi phí hao hụt','FIFO · Tuổi lô','Nguồn'];
        out.rows=stocks.map((s,i)=>({id:stockKey(s.row),cells:[T(`Sạp ${s.row.site} · ${rptProduct(s.row.product)} · ${s.row.id}`),T(s.row.condition,{badge:true}),G(s.ending),P(s.price?.unit??null),T(s.price?`v${s.price.version} · ${rptStamp(s.price.at)}`:'—'),C(stockValues[i]??null),C(wasteValues[i]??null),T(`FIFO #${i+1} · ${s.row.age} ngày`),T(s.price?'Phiếu giá':'Xem trạng thái chờ giá →',{record:stockKey(s.row)})]}));
        out.kpis=[K('Giá vốn bán thuần',salesCost,salesCost===null?'Phần đã biết: '+rptMoney(knownPart(sales.map(s=>s.cost))):'Đủ giá vốn (Live)'),K('Lãi gộp',profit,'Theo các dòng đã bán (Live)'),K('Giá trị tồn',value,value===null?'Phần đã biết: '+rptMoney(knownPart(stockValues)):undefined),K('Chi phí hao hụt',wasteCost,wasteCost===null?'Phần hao đã biết: '+rptMoney(knownPart(wasteValues)):undefined),{label:'Độ phủ giá vốn',text:coverage,detail:`${unknownLots.length} lô / ${rptKg(unpricedKg)} thiếu giá`}];
        out.notes.push('Mốc dữ liệu quyết định lượng; Mốc giá vốn chọn phiên giá biết tại lúc xem. Lô đã bán hết và lô tồn hiện tại là nguồn riêng; thiếu giá không quy về 0.');return out;
    }
    // Overview combines two independent scopes; stock filters never narrow sales.
    const revenue=rptSum(groups.map(g=>g.net)),orders=new Set(groups.flatMap(g=>g.row.orders)),grams=sumGrams(groups.map(g=>g.netGrams));
    const selectedDay=filter.mode==='period'?filter.firstDay:filter.mode==='periods'?filter.lastDay:[...world.periods].reverse().find(p=>Date.parse(p.from)<=cutoff)?.day;
    const states=scope.map(site=>world.periodStates?.find(s=>s.site===site&&s.day===selectedDay)?.events.filter(e=>Date.parse(e.at)<=cutoff).sort((a,b)=>Date.parse(b.at)-Date.parse(a.at))[0]?.state);
    const progress=states.some(s=>s===undefined)?'Chưa xác định':`${states.filter(s=>s==='closed').length} / ${states.filter(s=>s!=='not-operating').length} sạp`;
    out.kpis=[{label:'Đơn duy nhất (DISTINCT)',text:orders.size+' đơn',detail:'Tổng lượt theo dòng sản phẩm: '+groups.reduce((n,g)=>n+g.row.orders.length,0)},{label:'Kg bán thuần · Doanh thu thuần',text:rptKg(grams)+' · '+rptMoney(revenue),detail:'Theo nhóm lọc Bán hàng'},{label:'Tồn SELLABLE / HOLD (đồng bộ Tồn kho)',text:(sellable/1000).toLocaleString('vi-VN')+' / '+rptKg(hold),detail:'Tổng tồn: '+rptKg(sellable+hold)+' · Theo nhóm lọc Tồn kho'},{label:'Sạp đã chốt ngày ca',text:progress,detail:'Tiến độ đóng ca được ghi nhận tại mốc'},...(withCosts?[{label:'Giá vốn bán / Lãi gộp',text:rptMoney(salesCost)+' / '+rptMoney(profit),detail:salesCost===null?'Thiếu giá ở dòng đã bán':'Đủ giá vốn ở các dòng đã bán'},{label:'Giá trị tồn / Phí hao',text:value===null||wasteCost===null?'Chờ giá vốn':rptMoney(value)+' / '+rptMoney(wasteCost),detail:`${unknownLots.length} lô · ${rptKg(unpricedKg)} thiếu giá vốn`}]:[])];
    out.columns=['Sạp · Ngày ca · Sản phẩm','Đơn','Kg bán thuần','Doanh thu thuần',...(withCosts?['Giá vốn bán','Lãi gộp']:[])];
    out.rows=sales.map(s=>({id:s.row.id,cells:[T(`Sạp ${s.row.site} · ${rptDay(s.row.day)} · ${rptProduct(s.row.product)}`,{record:s.row.id}),N(s.row.orders.length),G(s.netGrams),C(s.net),...(withCosts?[C(s.cost),C(s.profit,{tone:s.profit===null?'warning':'green'})]:[])]}));
    for(const sale of sales){out.records.push(reportRecord(sale.row.id,'Nhóm bán tại mốc báo cáo',sale.row,{'Sản phẩm':rptProduct(sale.row.product),'Lô':sale.row.lot,'Kg bán thuần':rptKg(sale.netGrams),'Doanh thu thuần':rptMoney(sale.net),...(withCosts?{'Giá vốn bán':rptMoney(sale.cost),'Lãi gộp':rptMoney(sale.profit)}:{})}));out.sourceVersions.push(JSON.stringify([sale.row.id,sale.g,sale.cg,sale.rg,sale.m,sale.cm,sale.rm,sale.pm]));}
    out.sourceVersions.push(JSON.stringify([selectedDay,states]));
    out.chart=Array.from(new Set(groups.map(g=>g.row.site))).map(site=>({label:'Sạp '+site,value:rptSum(groups.filter(g=>g.row.site===site).map(g=>g.net))}));
    out.notes.push('Người bán/ngày ca chỉ lọc phần bán. Tình trạng/Từ thời điểm chỉ lọc kho. Tiến độ ca theo Sạp và ngày ca đang xem, không theo sản phẩm.');return out;
}
