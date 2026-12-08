import { handoffRecords } from './handoff-review';
import { filterHandoffReport } from './handoffs';
import { emptyReport, textCell as T, moneyCell as C, moneyKpi as K, rptStamp, rptDay } from './report-common';
import type { ReportActor, ReportFilter } from './report-time';
export function activityReport(filter:ReportFilter,actor:ReportActor,scope:string[]){
    const data=filterHandoffReport(handoffRecords.value,filter,{name:actor.name,sites:actor.sites,resolve:false});
    const out=emptyReport('handoffs',scope);
    out.columns=['Thời điểm','Loại','Chứng từ','Bàn giao gốc','Sạp','Ca gốc','Người thực hiện','Người nhận / Chịu TN','Số tiền'];
    out.rows=data.activities.map(({handoff,event})=>({id:event.code,cells:[T(rptStamp(event.at)),T(event.kind==='receipt'?'Thực nhận':event.kind==='responsibility'?'Quyết định trách nhiệm':'Tranh chấp'),T(event.code),T(handoff.code),T('Sạp '+handoff.siteId),T(rptDay(handoff.businessDate)),T(event.by),T(event.person.name),C(event.amount)]}));
    out.kpis=[K('Thực nhận',data.totals.received),K('Trách nhiệm',data.totals.responsibility),K('Tranh chấp',data.totals.dispute)];
    out.sourceVersions=data.activities.map(({handoff,event})=>JSON.stringify([handoff.code,event]));
    out.notes=['Hoạt động phát sinh trong khoảng của bàn giao gốc cũ; không cộng lại gốc. Trách nhiệm không phải tiền thực nhận.'];return out;
}
