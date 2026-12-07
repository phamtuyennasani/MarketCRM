import { parseSalesPrice, moneySum, type Money } from './sales';
import { openingMoment } from './opening-stock';
export type HandoffPerson = { id: string; name: string };
export type HandoffEvent = { code: string; kind: 'receipt'|'responsibility'|'dispute'; amount: Money; at: string; businessDate: string | null; by: string; person: HandoffPerson; note: string };
export type Handoff = { code: string; siteId: string; businessDate: string; periodId: string; createdAt: string; status: 'sent'|'received'|'cancelled'; giver: HandoffPerson; receiver: HandoffPerson; holder: HandoffPerson; sent: Money; book: Money | null; version: number; events: HandoffEvent[]; cash: { opening: Money; incoming: Money; refunds: Money; remitted: Money } | null };
export type HandoffActor = { name: string; sites: readonly string[]; resolve: boolean };
export type ResponsibilityInput = { amount: string; personId: string; note: string };
export type ResponsibilityPreview = { code: string; siteId: string; snapshot: string; input: ResponsibilityInput; person: HandoffPerson; amount: Money; before: Money; after: Money };
export class HandoffError extends Error { constructor(public field: string, message: string) { super(message); this.name='HandoffError'; } }
export const cloneHandoff = <T>(value:T):T => JSON.parse(JSON.stringify(value));
export function handoffTotals(row: Handoff, asOf = Infinity) {
    const events = row.events.filter(event => Date.parse(event.at) <= asOf);
    const sum = (kind: HandoffEvent['kind']) => moneySum(events.filter(event => event.kind === kind).map(event => event.amount));
    const received=sum('receipt'),responsibility=sum('responsibility'),dispute=sum('dispute');
    return { received, responsibility, dispute, remaining: (BigInt(row.sent)-BigInt(received)-BigInt(responsibility)).toString() };
}
export function handoffStatus(row:Handoff, asOf=Infinity) {
    if(row.status==='cancelled') return 'Đã hủy';
    const total=handoffTotals(row,asOf);
    if(BigInt(total.received)===BigInt(row.sent))return 'Đã nhận bàn giao';
    if(BigInt(total.remaining)===0n&&BigInt(total.responsibility)>0n)return 'Đã giải quyết trách nhiệm';
    return 'Đã gửi · Còn treo';
}
export function responsibilityBlock(row:Handoff,actor:HandoffActor) {
    if(!actor.resolve||!actor.sites.includes(row.siteId))return 'Bạn không có quyền giải quyết trách nhiệm tại sạp này.';
    if(row.status!=='sent')return 'Chỉ xử lý biên bản Đã gửi còn tiền treo.';
    const total=handoffTotals(row);
    if(BigInt(row.sent)<0n||BigInt(total.received)<0n||BigInt(total.responsibility)<0n||BigInt(total.remaining)<=0n)return 'Biên bản không còn phần tiền treo hợp lệ cần xử lý.';
    return '';
}
export function previewResponsibility(rows:readonly Handoff[],code:string,input:ResponsibilityInput,actor:HandoffActor):ResponsibilityPreview {
    const row=rows.find(row=>row.code===code);if(!row)throw new HandoffError('code','Không tìm thấy biên bản bàn giao.');
    const blocked=responsibilityBlock(row,actor);if(blocked)throw new HandoffError('permission',blocked);
    let amount:Money;
    try{amount=(BigInt(parseSalesPrice(input.amount))*1000n).toString();}catch{throw new HandoffError('amount','Nhập số tiền dương; chấm tách nghìn, phẩy tối đa 4 số lẻ.');}
    const before=handoffTotals(row).remaining;
    if(BigInt(amount)<=0n||BigInt(amount)>BigInt(before))throw new HandoffError('amount','Số tiền phải lớn hơn 0 và không vượt phần còn treo.');
    const person=[row.giver,row.receiver].find(person=>person.id===input.personId);if(!person)throw new HandoffError('person','Chọn đúng người giao hoặc người nhận của biên bản.');
    const note=input.note.trim();if(!note||note.length>1000)throw new HandoffError('note','Nhập lý do và căn cứ từ 1 đến 1.000 ký tự.');
    return { code,siteId:row.siteId,snapshot:JSON.stringify(row),input:{amount:input.amount.trim(),personId:person.id,note},person:cloneHandoff(person),amount,before,after:(BigInt(before)-BigInt(amount)).toString() };
}
export function applyResponsibility(rows:readonly Handoff[],review:ResponsibilityPreview,actor:HandoffActor,at:string) {
    const latest=previewResponsibility(rows,review.code,review.input,actor);
    if(JSON.stringify(latest)!==JSON.stringify(review))throw new HandoffError('review','Số liệu đã thay đổi. Xem lại biên bản trước khi xác nhận.');
    const current=rows.find(row=>row.code===review.code)!;
    if(!Number.isFinite(Date.parse(at))||Date.parse(at)<Math.max(Date.parse(current.createdAt),...current.events.map(event=>Date.parse(event.at))))throw new HandoffError('review','Thời điểm ghi nhận không hợp lệ hoặc trước sự kiện đã ghi.');
    const next=cloneHandoff([...rows]),row=next.find(row=>row.code===review.code)!;
    const used=new Set(next.flatMap(row=>row.events.map(event=>event.code)));let number=1;while(used.has(`QD-DEMO-${String(number).padStart(4,'0')}`))number++;
    // Management decisions have a real timestamp; a processing business day
    // must come from the server period, never from the old handoff's day.
    const event:HandoffEvent={code:`QD-DEMO-${String(number).padStart(4,'0')}`,kind:'responsibility',amount:review.amount,at,businessDate:null,by:actor.name,person:cloneHandoff(review.person),note:review.input.note};
    row.events.push(event);row.version++;
    return {rows:next,event};
}
export type HandoffTime = { mode:'range'|'period'|'periods'|'all'; site:string; cutoff:string; from:string; to:string; firstDay:string; lastDay:string; basis:'original'|'effective' };
export type HandoffActivity = { handoff:Handoff; event:HandoffEvent };
export function filterHandoffReport(rows:readonly Handoff[],filter:HandoffTime,actor:HandoffActor) {
    if(!['range','period','periods','all'].includes(filter.mode)||!['original','effective'].includes(filter.basis))throw new HandoffError('time','Kiểu báo cáo không hợp lệ.');
    const cutoff=openingMoment(filter.cutoff);
    let from=-Infinity,to=Infinity;
    if(filter.mode==='range'){from=openingMoment(filter.from);to=openingMoment(filter.to);if(from>=to)throw new HandoffError('time','Mốc Từ phải trước mốc Đến; khoảng dùng [Từ, Đến).');}
    if(filter.mode==='period'||filter.mode==='periods'){
        const valid=(day:string)=>/^\d{4}-\d{2}-\d{2}$/.test(day)&&Number.isFinite(Date.parse(day+'T00:00:00+07:00'))&&new Date(Date.parse(day+'T00:00:00+07:00')+7*3600000).toISOString().slice(0,10)===day;
        if(!valid(filter.firstDay)||!valid(filter.lastDay)||filter.mode==='periods'&&filter.firstDay>filter.lastDay)throw new HandoffError('time','Chọn khoảng ngày ca hợp lệ.');
    }
    const dayMatches=(day:string|null)=>day!==null&&(filter.mode==='period'?day===filter.firstDay:day>=filter.firstDay&&day<=filter.lastDay);
    const timeMatches=(at:string,day:string|null)=>Date.parse(at)<=cutoff&&(filter.mode==='range'?Date.parse(at)>=from&&Date.parse(at)<to:filter.mode==='all'?true:dayMatches(day));
    const visible=rows.filter(row=>row.status!=='cancelled'&&actor.sites.includes(row.siteId)&&(filter.site==='all'||row.siteId===filter.site)&&Date.parse(row.createdAt)<=cutoff);
    const cohort=visible.filter(row=>timeMatches(row.createdAt,row.businessDate));
    const old=visible.filter(row=>!cohort.includes(row));
    const activities=old.flatMap(handoff=>handoff.events.filter(event=>timeMatches(event.at,event.businessDate)).map(event=>({handoff,event}))).sort((a,b)=>a.event.at.localeCompare(b.event.at));
    const sum=(kind:HandoffEvent['kind'])=>moneySum(activities.filter(row=>row.event.kind===kind).map(row=>row.event.amount));
    return {cohort,activities,cutoff,totals:{received:sum('receipt'),responsibility:sum('responsibility'),dispute:sum('dispute'),cohort:moneySum(cohort.map(row=>row.sent))}};
}
