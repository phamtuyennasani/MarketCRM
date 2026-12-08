import { reportInTime, type ReportActor, type ReportFilter } from './report-time';
import { emptyReport, textCell as T, moneyCell as C, kgCell as G, numberCell as N, moneyKpi as K, kgKpi, rptSum as sum, rptAdd as add, rptNeg as neg, rptMoney, rptProduct, rptDay, reportScope, reportDimensions, reportRecord } from './report-common';
import type { ReportWorld } from './report-types';

export function revenueReport(world:ReportWorld,filter:ReportFilter,actor:ReportActor,scope:string[]){
    const out=emptyReport('revenue',scope),orders=new Set<string>();
    out.columns=['Sạp · Ngày ca · Sản phẩm','Số đơn','Kg gốc','Kg hủy','Kg trả','Kg thuần','Tiền gốc','Tiền hủy','Tiền trả','Điều chỉnh giá','Doanh thu thuần','Nguồn'];
    let grams=0,gross='0',cancel='0',returned='0',price='0';
    for(const row of world.trades.filter(row=>reportScope(row,filter,actor)&&reportDimensions(row,filter,'revenue')&&(filter.customer==='all'||row.customer===filter.customer))){
        const included=reportInTime(row.at,row.day,filter),cancels=row.cancellations.filter(e=>reportInTime(e.at,row.day,filter)),returns=row.returns.filter(e=>reportInTime(e.at,row.day,filter)),prices=row.prices.filter(e=>reportInTime(e.at,row.day,filter));
        if(!included&&!cancels.length&&!returns.length&&!prices.length)continue;
        row.orders.forEach(id=>orders.add(id));
        const g=included?row.grams:0,cg=cancels.reduce((s,e)=>s+e.grams,0),rg=returns.reduce((s,e)=>s+e.grams,0),m=included?row.gross:'0',cm=sum(cancels.map(e=>e.money)),rm=sum(returns.map(e=>e.money)),pm=sum(prices.map(e=>e.money)),net=add(m,neg(cm),neg(rm),pm);
        grams+=g-cg-rg;gross=add(gross,m);cancel=add(cancel,cm);returned=add(returned,rm);price=add(price,pm);
        out.rows.push({id:row.id,cells:[T(`Sạp ${row.site} · ${rptDay(row.day)} · ${rptProduct(row.product)}`),N(row.orders.length),G(g),G(cg),G(rg),G(g-cg-rg),C(m),C(cm),C(rm),C(pm),C(net,{tone:'green'}),T(`${row.orders.length+cancels.length+returns.length+prices.length} nguồn`,{record:row.id})]});
        out.records.push(reportRecord(row.id,'Nguồn doanh thu tại mốc',row,{'Sản phẩm':rptProduct(row.product),'Lô':row.lot,'Doanh thu thuần':rptMoney(net),'Số đơn duy nhất trong nhóm':String(row.orders.length)},row.orders.map(id=>reportRecord(id,'Đơn bán trong nhóm báo cáo',row,{'Mã đơn':id,'Phạm vi':'Một đơn có thể có nhiều sản phẩm; không cộng số đơn giữa các nhóm.'}))));
        out.sourceVersions.push(row.id+':'+[...cancels,...returns,...prices].map(e=>e.at).join(','));
    }
    out.kpis=[{label:'Số đơn duy nhất',text:orders.size+' đơn'},kgKpi('Kg thuần',grams),K('Tiền gốc',gross),K('Tiền hủy',cancel),K('Tiền trả',returned),K('Điều chỉnh giá',price),K('Doanh thu thuần',add(gross,neg(cancel),neg(returned),price),undefined,'green')];
    out.notes.push('Số đơn toàn phạm vi đếm mã đơn duy nhất; một đơn có nhiều sản phẩm có thể xuất hiện ở nhiều nhóm. Doanh thu thuần = Gốc − Hủy − Trả + Điều chỉnh giá được duyệt.');
    return out;
}
