import { openingMoment } from './opening-stock';
import { reportInTime, type ReportActor, type ReportFilter, type ReportKind } from './report-time';
import type { ReportWorld, ReportResult, ReportRow, ReceiptFact } from './report-types';
import { emptyReport, textCell as T, moneyCell as C, numberCell as N, moneyKpi as K, rptMoney as money, rptSum as sum, rptAdd as add, rptNeg as neg, rptStamp as stamp, rptCustomer as customer, rptPerson as person, rptDay as day, reportScope, reportMetaSelected, reportDimensions, reportBounds, reportRecord } from './report-common';
type Money=string;
const total=(values:{value:Money|null}[])=>values.some(row=>row.value===null)?null:sum(values.map(row=>row.value!));
export function financialReport(world:ReportWorld,kind:ReportKind,filter:ReportFilter,actor:ReportActor,scope:string[]):ReportResult {
    const out=emptyReport(kind,scope),cutoff=openingMoment(filter.cutoff),bounds=reportBounds(filter,world.periods);
    if(kind==='collections'){
        out.columns=['Mã · Loại','Sạp · Ngày ca','Thời gian','Người thu','Thu bán hàng','Thu nợ / Delta','Phần phải hoàn','Thực giữ / Delta','Chi tiết & Lịch sử sửa'];
        const base=world.receipts.filter(row=>reportScope(row,filter,actor)&&reportDimensions(row,filter,kind));
        const parts=(row:ReceiptFact,value:ReceiptFact['versions'][number])=>{
            if(row.customers.length>1&&!value.segments)throw new Error('Thiếu phân bổ nhiều khách của phiếu thu. Không gán toàn bộ phiếu cho một khách.');
            const segments=value.segments??[{customer:row.customers[0]!,sale:value.sale,debt:value.debt,historicalRefund:value.historicalRefund}];
            if(sum(segments.map(s=>s.sale))!==value.sale||sum(segments.map(s=>s.debt))!==value.debt||sum(segments.map(s=>s.historicalRefund))!==value.historicalRefund)throw new Error('Phân bổ phiếu thu không khớp số tổng.');
            const selected=segments.filter(s=>filter.customer==='all'||s.customer===filter.customer);
            return {sale:sum(selected.map(s=>s.sale)),debt:sum(selected.map(s=>s.debt)),refund:sum(selected.map(s=>s.historicalRefund)),segments:selected};
        };
        let sale='0',debt='0',refund='0',retained='0',delta='0';
        for(const row of base){
            const versions=row.versions.filter(v=>Date.parse(v.at)<=cutoff).sort((a,b)=>a.version-b.version),version=filter.basis==='original'?versions[0]:versions.at(-1);if(!version)continue;
            const p=parts(row,version),held=add(p.sale,p.debt,p.refund),rootIncluded=reportInTime(row.at,row.day,filter)&&p.segments.length>0;
            const hasActivity=versions.some((v,i)=>i>0&&reportInTime(v.at,v.day===undefined?row.day:v.day,filter)&&(parts(row,v).segments.length>0||parts(row,versions[i-1]!).segments.length>0));
            if(!rootIncluded&&!hasActivity)continue;
            if(rootIncluded){sale=add(sale,p.sale);debt=add(debt,p.debt);refund=add(refund,p.refund);retained=add(retained,held);}
            if(BigInt(add(version.sale,version.debt,version.historicalRefund))!==BigInt(version.given)-BigInt(version.change))throw new Error('Tiền thực giữ không khớp tiền đưa trừ tiền thối.');
            if(rootIncluded)out.rows.push({id:row.code,cells:[T(row.code+' · Phiếu thu'),T('Sạp '+row.site,{secondary:day(row.day)}),T(stamp(row.at)),T(person(row.collector??'')),C(p.sale),C(p.debt),C(p.refund),C(held,{tone:'green'}),T(`Phân bổ (${p.segments.length} khách) · Lịch sử`,{record:row.code})]});
            out.records.push(reportRecord(row.code,'Phiếu thu tại mốc báo cáo',row,{'Phiên bản':'v'+version.version,'Tiền đưa toàn phiếu':money(version.given),'Tiền thối toàn phiếu':money(version.change),'Thu bán hàng':money(p.sale),'Thu nợ':money(p.debt),'Phần phải hoàn':money(p.refund),'Thực giữ trong phạm vi':money(held)},actor.customers?p.segments.map((s,i)=>reportRecord(row.code+'-segment-'+i,'Phân bổ theo khách',row,{'Khách hàng':customer(s.customer),'Thu bán hàng':money(s.sale),'Thu nợ':money(s.debt),'Phần phải hoàn':money(s.historicalRefund)})):undefined));
            out.sourceVersions.push(row.code+':v'+version.version);
            for(let index=1;index<versions.length;index++){const v=versions[index]!,before=versions[index-1]!;if(!reportInTime(v.at,v.day===undefined?row.day:v.day,filter))continue;const p1=parts(row,before),p2=parts(row,v);if(!p1.segments.length&&!p2.segments.length)continue;const dd=add(p2.debt,neg(p1.debt)),dr=add(add(p2.sale,p2.debt,p2.refund),neg(add(p1.sale,p1.debt,p1.refund)));delta=add(delta,dr);const code='DC-'+row.code+'-v'+v.version;
                out.rows.push({id:code,cells:[T(code+' · Điều chỉnh đã duyệt'),T('Sạp '+row.site,{secondary:day(row.day)}),T(stamp(v.at)),T(person(row.collector??'')),C(add(p2.sale,neg(p1.sale))),C(dd),C(add(p2.refund,neg(p1.refund))),C(dr),T('Liên kết '+row.code,{record:row.code})]});
            }
        }
        out.kpis=[K('Tiền thu bán hàng',sale),K('Tiền thu nợ',debt),K('Phần phải hoàn trong tiền đã thu',refund),K('Tiền thực giữ',retained,undefined,'green'),K('Delta điều chỉnh (riêng)',delta,'Không cộng trùng vào tổng')];
        out.notes.push('Thực giữ = Thu bán + Thu nợ + Phần phải hoàn trong tiền đã thu. Chi hoàn không giảm lịch sử tiền đã thu lần nữa. Dòng delta chỉ giải thích, không cộng lại vào tổng hiệu lực.');
        if(filter.seller!=='all')out.notes.push('Đang lọc thu gắn đơn của người bán; phiếu thu nợ độc lập không có người bán nên không được tính.');
    } else if(kind==='debt'){
        out.columns=['Sạp · Mã & Tên khách','Trạng thái tại mốc','Nợ đầu','Tăng','Giảm','Nợ cuối','Truy cập'];
        const values=world.debts.filter(row=>reportScope(row,filter,actor)&&(filter.customer==='all'||row.customer===filter.customer)).map(row=>{
            const known=row.knownAt!==null&&Date.parse(row.knownAt)<=bounds.end,openingKnown=known&&(bounds.from===-Infinity||Date.parse(row.knownAt!)<=bounds.from);
            const entries=row.entries.filter(e=>Date.parse(e.at)<=bounds.end),inside=entries.filter(e=>reportInTime(e.at,e.day,filter)),opening=openingKnown?add(row.opening!,sum(entries.filter(e=>Date.parse(e.at)<bounds.from).map(e=>e.amount))):null;
            const increase=known?sum(inside.filter(e=>BigInt(e.amount)>0n).map(e=>e.amount)):null,decrease=known?sum(inside.filter(e=>BigInt(e.amount)<0n).map(e=>neg(e.amount))):null,closing=known?add(row.opening!,sum(entries.map(e=>e.amount))):null;
            out.rows.push({id:row.id,cells:[T(`Sạp ${row.site} · ${row.code} · ${customer(row.customer)}`),T(known?'Đã khởi tạo':'Chưa khởi tạo',{badge:true,tone:known?'green':'warning'}),C(opening),C(increase),C(decrease),C(closing,{tone:known?'green':'warning'}),T(known?'Mở sổ nợ · Số dư đầu':'Xem trạng thái nợ đầu →',{record:row.id})]});
            out.records.push(reportRecord(row.id,'Sổ nợ tại mốc báo cáo',{site:row.site,day:filter.firstDay,at:new Date(bounds.end).toISOString()},{'Khách hàng':customer(row.customer),'Trạng thái':known?'Đã khởi tạo':'Chưa khởi tạo tại mốc','Nợ đầu':money(opening),'Tăng':money(increase),'Giảm':money(decrease),'Nợ cuối':money(closing)},known?inside.map(e=>reportRecord(e.code,e.label,{site:row.site,day:e.day,at:e.at},{'Biến động có dấu':money(e.amount)})):[]));
            out.sourceVersions.push(row.id+':'+(known?entries.map(e=>e.code).join(','):'uninitialized'));return{opening,increase,decrease,closing,known};
        });
        out.missing=values.filter(row=>!row.known).length;out.complete=values.every(row=>row.opening!==null&&row.closing!==null);
        out.kpis=[K('Nợ đầu',total(values.map(row=>({value:row.opening}))),out.complete?undefined:'Phần đã biết: '+money(sum(values.flatMap(row=>row.opening===null?[]:[row.opening])))),K('Phát sinh tăng',total(values.map(row=>({value:row.increase})))),K('Giảm (mọi loại giảm)',total(values.map(row=>({value:row.decrease})))),K('Nợ cuối',total(values.map(row=>({value:row.closing}))),out.complete?undefined:'Phần đã biết: '+money(sum(values.flatMap(row=>row.closing===null?[]:[row.closing])))),{label:'Đã khởi tạo / Chưa khởi tạo',text:`${values.filter(row=>row.known).length} / ${out.missing} khách`}];
        if(!out.complete)out.notes.push('Tổng chưa xác định vì có tài khoản thiếu số đầu hoặc chưa khởi tạo tại mốc. Không coi phần chưa biết là 0. Báo cáo chỉ đọc, không khởi tạo nợ hộ.');
    } else if(kind==='refunds'){
        out.columns=['Chứng từ nguồn','Sạp','Khách hàng','Đầu','Phát sinh','Thực chi','Cuối','Còn tại mốc','Đang dành','Chưa dành','Trạng thái'];
        let pending='0';const values=[];
        for(const row of world.refunds.filter(row=>reportScope(row,filter,actor)&&(filter.customer==='all'||row.customer===filter.customer)&&Date.parse(row.approvedAt)<=cutoff)){
            if(row.pending){if(reportInTime(row.approvedAt,row.day,filter))pending=add(pending,row.approved);continue;}
            const paidBefore=sum(row.payouts.filter(e=>Date.parse(e.at)<bounds.from).map(e=>e.amount)),opening=Date.parse(row.approvedAt)<bounds.from?add(row.approved,neg(paidBefore)):'0',added=reportInTime(row.approvedAt,row.day,filter)?row.approved:'0',paid=sum(row.payouts.filter(e=>reportInTime(e.at,row.day,filter)).map(e=>e.amount)),closing=add(opening,added,neg(paid)),remaining=add(row.approved,neg(sum(row.payouts.filter(e=>Date.parse(e.at)<=cutoff).map(e=>e.amount)))),reserved=sum(row.reservations.filter(e=>Date.parse(e.at)<=cutoff).map(e=>e.amount)),available=add(remaining,neg(reserved));
            if(BigInt(opening)===0n&&BigInt(added)===0n&&BigInt(paid)===0n)continue;
            if(BigInt(remaining)<0n||BigInt(available)<0n)throw new Error('Nghĩa vụ hoàn không khớp thực chi hoặc tiền đang dành.');
            const status=BigInt(remaining)===0n?'Hoàn tất':BigInt(reserved)>0n?'Đang dành chi':'Chưa dành';
            out.rows.push({id:row.code,cells:[T(row.code,{record:row.code}),T('Sạp '+row.site),T(customer(row.customer)),C(opening),C(added),C(paid),C(closing),C(remaining),C(reserved),C(available),T(status,{badge:true,tone:BigInt(remaining)===0n?'green':'warning'})]});
            out.records.push(reportRecord(row.code,'Nghĩa vụ hoàn và thực chi',row,{'Khách hàng':customer(row.customer),'Nghĩa vụ đã duyệt':money(row.approved),'Còn tại mốc':money(remaining),'Đang dành':money(reserved),'Chưa dành':money(available)},row.payouts.filter(e=>Date.parse(e.at)<=cutoff).map(e=>reportRecord(e.code,'Chi hoàn thực tế',{...row,at:e.at},{'Tiền đã chi':money(e.amount)}))));
            values.push({opening,added,paid,closing,remaining,reserved,available});out.sourceVersions.push(row.code+':'+row.payouts.filter(e=>Date.parse(e.at)<=cutoff).map(e=>e.code).join(',')+':'+reserved);
        }
        out.kpis=[K('Dư phải hoàn đầu khoảng',sum(values.map(v=>v.opening))),K('Nghĩa vụ hoàn phát sinh',sum(values.map(v=>v.added))),K('Thực chi trong khoảng',sum(values.map(v=>v.paid))),K('Dư phải hoàn cuối khoảng',sum(values.map(v=>v.closing))),K('Còn phải hoàn tại mốc',sum(values.map(v=>v.remaining))),K('Đang dành để chi',sum(values.map(v=>v.reserved))),K('Phần nghĩa vụ chưa dành',sum(values.map(v=>v.available)))];
        out.notes.push('Cuối = Đầu + Phát sinh − Thực chi; Còn tại mốc = Đang dành + Chưa dành. Chi hoàn thực hiện tiền mặt tại sạp.');out.notes.push('Chờ duyệt riêng: '+money(pending)+' (chưa cộng vào Phát sinh).');
    } else if(kind==='cash'){
        out.columns=['Mã phiên quỹ','Sạp · Ngày ca','Người phụ trách','Cơ sở số liệu','Tiền dự kiến','Số kiểm (POSTED)','Lệch','Đang dành','Khả dụng','Nguồn'];
        let received='0',refund='0',remit='0',correction='0',variance='0',unknownVariance=false;
        for(const row of world.cash.filter(row=>reportScope(row,filter,actor)&&Date.parse(row.at)<=cutoff&&(filter.mode==='range'?[row.at,...row.events.map(e=>e.at),...(row.count?[row.count.at]:[])].some(at=>reportInTime(at,row.day,filter)):reportInTime(row.at,row.day,filter)))){
            const events=row.events.filter(e=>Date.parse(e.at)<=cutoff),expected=row.opening===null?null:add(row.opening,sum(events.map(e=>e.amount))),count=row.count&&Date.parse(row.count.at)<=cutoff?row.count:null,basis=row.basis==='CLOSED'&&!count?'COUNTING':row.basis,difference=count&&expected!==null?add(count.value,neg(expected)):null,available=basis==='OPEN'&&expected!==null?add(expected,neg(row.reserved)):null;
            for(const event of events.filter(e=>reportInTime(e.at,row.day,filter))){if(event.kind==='received')received=add(received,event.amount);else if(event.kind==='refund')refund=add(refund,neg(event.amount));else if(event.kind==='remit')remit=add(remit,neg(event.amount));else correction=add(correction,event.amount);}
            if(count&&reportInTime(count.at,row.day,filter)){if(difference===null)unknownVariance=true;else variance=add(variance,difference);}
            out.rows.push({id:row.code,cells:[T(row.code),T('Sạp '+row.site,{secondary:day(row.day)}),T(row.keeper),T(basis,{badge:true,tone:basis==='OPEN'?'green':basis==='LEGACY_UNAVAILABLE'?'warning':'muted'}),C(expected),count?C(count.value,{secondary:'POSTED'}):T(basis==='LEGACY_UNAVAILABLE'?'Chưa xác định':'—',{secondary:basis==='LEGACY_UNAVAILABLE'?undefined:'Chưa có số kiểm đã ghi sổ'}),count||basis==='LEGACY_UNAVAILABLE'?C(difference):T('—'),C(row.opening===null?null:row.reserved),available===null?T('—'):C(available),T(basis==='LEGACY_UNAVAILABLE'?'Dữ liệu cũ':'Biên bản · Nguồn',{record:row.code})]});
            out.records.push(reportRecord(row.code,'Phiên quỹ tại mốc báo cáo',row,{'Người phụ trách':row.keeper,'Cơ sở':basis,'Tiền dự kiến':money(expected),'Số kiểm đã ghi sổ':count?money(count.value):'Chưa có','Lệch':money(difference),'Khả dụng':available===null?'Chỉ có tại cơ sở OPEN':money(available)},events.map(e=>reportRecord(e.code,'Biến động quỹ',{...row,at:e.at},{'Biến động có dấu':money(e.amount)}))));
            out.sourceVersions.push(row.code+':'+basis+':'+events.map(e=>e.code).join(',')+':'+(count?.value??'no-count'));
        }
        out.kpis=[K('Tiền thực giữ trong khoảng',received),K('Hoàn đã chi',refund),K('Tiền thực nộp chủ',remit),K('Điều chỉnh quỹ',correction),K('Chênh lệch kiểm đếm',unknownVariance?null:variance)];out.notes.push('Số kiểm và chênh lệch chỉ hiển thị khi kiểm quỹ đã ghi sổ. Khả dụng chỉ có trên cơ sở OPEN; không cộng số dư giữa các snapshot thành một tổng tiền.');
    } else if(kind==='handoffs'){
        out.columns=['Mã bàn giao gốc','Sạp · Ngày ca','Người giao → Nhận','Đích nhận','Gửi','Nhận','Đã xử lý','Còn treo','Trạng thái','Chi tiết'];let sent='0',received='0',resolved='0',remaining='0';
        for(const row of world.custody.filter(row=>reportMetaSelected(row,filter,actor,kind))){
            const receipts=row.receipts.filter(e=>Date.parse(e.at)<=cutoff),decisions=row.decisions.filter(e=>Date.parse(e.at)<=cutoff),paid=sum(receipts.map(e=>e.amount)),liability=sum(decisions.map(e=>e.amount)),left=add(row.sent,neg(paid),neg(liability));if(BigInt(left)<0n)throw new Error('Bàn giao có tổng thực nhận và trách nhiệm vượt tiền gửi.');
            sent=add(sent,row.sent);received=add(received,paid);resolved=add(resolved,liability);remaining=add(remaining,left);
            out.rows.push({id:row.code,cells:[T(row.code),T('Sạp '+row.site,{secondary:day(row.day)}),T(row.giver+' → '+row.receiver),T(row.target),C(row.sent),C(paid),C(liability),C(left,{tone:BigInt(left)>0n?'red':'green'}),T(BigInt(left)>0n?'Còn treo':BigInt(liability)>0n?'Đã xử lý trách nhiệm':'Đã nhận',{badge:true,tone:BigInt(left)>0n?'warning':'green'}),T('Phiếu con · Biên nhận · Quyết định',{record:row.code})]});
            out.records.push(reportRecord(row.code,'Bàn giao tại mốc báo cáo',row,{'Người giao':row.giver,'Người nhận':row.receiver,'Đích nhận':row.target,'Số tiền gửi':money(row.sent),'Thực nhận':money(paid),'Trách nhiệm':money(liability),'Còn treo':money(left)},[...receipts.map(e=>reportRecord(e.code,'Biên nhận thực tế',{...row,at:e.at},{'Số tiền':money(e.amount)})),...decisions.map(e=>reportRecord(e.code,'Quyết định nghĩa vụ, không phải tiền nhận',{...row,at:e.at},{'Số tiền':money(e.amount)}))]));out.sourceVersions.push(row.code+':'+receipts.map(e=>e.code).join(',')+':'+decisions.map(e=>e.code).join(','));
        }
        const balances=world.custodyBalances.filter(row=>reportScope(row,filter,actor)&&Date.parse(row.at)<=cutoff),known=scope.filter(site=>world.custodyBalances.some(row=>row.site===site)).every(site=>balances.some(row=>row.site===site));
        out.kpis=[K('Đã phân bổ trong khoảng',sent),K('Đã nhận',received),K('Đã xử lý',resolved),K('Chưa xử lý',remaining),K('Thực giữ chưa phân bổ',known?sum(balances.map(v=>v.unallocated)):null,'Số dư tại mốc'),K('Đã nhận chưa vào quỹ',known?sum(balances.map(v=>v.unused)):null,'Số dư tại mốc'),K('Đã vào quỹ',known?sum(balances.map(v=>v.used)):null,'Số dư tại mốc')];out.notes.push('Bốn KPI đầu theo bàn giao gốc phát sinh trong khoảng. Ba KPI nguồn tiền là số dư tại mốc của toàn phạm vi, gồm cả nguồn cũ; không cộng hoặc trừ chéo hai nhóm.');
    }
    return out;
}
