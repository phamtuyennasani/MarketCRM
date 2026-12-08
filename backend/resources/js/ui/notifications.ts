import { searchText } from './state';

export type NoticeCategory = 'warehouse'|'finance'|'broadcast';
export type Notice = { id:string; owner:string; title:string; body:string; at:string; readAt:string|null; category:NoticeCategory; sites:string[]; icon:string; source?:{kind:'costs'|'count'|'stock'|'broadcast';code:string} };
export type NoticeActor = { id:string; name:string; sites:string[]; inbox:boolean; broadcast:boolean; status:boolean };
export type NoticePerson = { id:string; name:string; site:string; active:boolean };
export type BroadcastDraft = { title:string; body:string; scope:'all'|'sites'|'people'; sites:string[]; people:string[]; hours:string };
export type Broadcast = { code:string; title:string; body:string; scope:BroadcastDraft['scope']; sites:string[]; recipients:string[]; readBy:string[]; sender:string; at:string; hours:number; request:string };
export type PushAttempt = { id:string; broadcast:string; site:string; recipient:string; at:string; expires:string; status:'accepted'|'queued'|'config-error'|'network-error'; version:number };
export type BroadcastRequest = { id:string; owner:string; draft:BroadcastDraft; recipients:string[]; sites:string[]; status:'review'|'unknown'|'published'; code?:string };
export type NotificationWorld = { now:string; people:NoticePerson[]; notices:Notice[]; broadcasts:Broadcast[]; attempts:PushAttempt[]; requests:BroadcastRequest[]; preferences:Record<string,boolean[]>; version:number };
export const noticeSiteLabels=['Sạp 1 · Khu A','Sạp 2 · Khu A','Sạp 3 · Khu B','Sạp 4 · Khu C','Sạp 5 · Khu D','Sạp 6 · Khu D'];
export const pushLabels=['Nhập hàng','Điều chuyển lịch sử','Giá vốn','Kiểm kê','Ca','Đơn bán','Thông báo tổng','Tài chính'];
export const siteLabel=(id:string)=>noticeSiteLabels[Number(id)-1]??'Sạp không còn trong danh mục';
export function noticeStamp(at:string){return new Intl.DateTimeFormat('vi-VN',{timeZone:'Asia/Ho_Chi_Minh',day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'}).format(new Date(at));}
export function visibleNotices(world:NotificationWorld,actor:NoticeActor){
    if(!actor.inbox)throw new Error('Bạn không có quyền xem hộp thư.');
    return world.notices.filter(n=>n.owner===actor.id&&n.sites.every(s=>actor.sites.includes(s))&&Date.parse(n.at)<=Date.parse(world.now)).sort((a,b)=>Date.parse(b.at)-Date.parse(a.at)||b.id.localeCompare(a.id));
}
export function filterNotices(world:NotificationWorld,actor:NoticeActor,filter:{category:string;site:string;read:string}){
    if(!['all','warehouse','finance','broadcast'].includes(filter.category)||!['all','unread','read'].includes(filter.read)||filter.site!=='all'&&!actor.sites.includes(filter.site))throw new Error('Bộ lọc hộp thư không hợp lệ hoặc nằm ngoài quyền.');
    return visibleNotices(world,actor).filter(n=>(filter.category==='all'||n.category===filter.category)&&(filter.site==='all'||n.sites.includes(filter.site))&&(filter.read==='all'||(n.readAt===null)===(filter.read==='unread')));
}
export function markNoticesRead(world:NotificationWorld,actor:NoticeActor,boundary:string,id?:string){
    const time=Date.parse(boundary);if(!Number.isFinite(time)||time>Date.parse(world.now))throw new Error('Mốc đọc thông báo không hợp lệ.');
    const allowed=visibleNotices(world,actor).filter(n=>(!id||n.id===id)&&Date.parse(n.at)<=time);
    if(id&&!allowed.length)throw new Error('Không tìm thấy thông báo trong quyền.');
    const ids=new Set(allowed.map(n=>n.id));
    world.notices=world.notices.map(n=>ids.has(n.id)&&!n.readAt?{...n,readAt:boundary}:n);
    // Read receipts affect only the current person, never approval or push delivery.
    for(const n of allowed)if(n.source?.kind==='broadcast'){
        const b=world.broadcasts.find(b=>b.code===n.source!.code);
        if(b?.recipients.includes(actor.id)&&!b.readBy.includes(actor.id))b.readBy=[...b.readBy,actor.id];
    }
}
export function savePushPreferences(world:NotificationWorld,actor:NoticeActor,values:boolean[],expected:string){
    if(!actor.inbox)throw new Error('Bạn không có quyền cập nhật tùy chọn.');
    if(values.length!==8||values.some(v=>typeof v!=='boolean'))throw new Error('Cần đủ 8 tùy chọn push.');
    if(JSON.stringify(world.preferences[actor.id])!==expected)throw new Error('Tùy chọn đã thay đổi. Tải lại trước khi lưu.');
    world.preferences[actor.id]=[...values];
}
export function broadcastAudience(world:NotificationWorld,actor:NoticeActor,draft:BroadcastDraft){
    if(!actor.broadcast)throw new Error('Bạn không có quyền phát hành thông báo tổng.');
    if(!['all','sites','people'].includes(draft.scope))throw new Error('Phạm vi người nhận không hợp lệ.');
    const active=world.people.filter(p=>p.active&&actor.sites.includes(p.site));
    if(draft.scope==='sites'&&(!draft.sites.length||new Set(draft.sites).size!==draft.sites.length||draft.sites.some(s=>!actor.sites.includes(s))))throw new Error('Chọn ít nhất 1 sạp trong quyền, không chọn trùng.');
    if(draft.scope==='people'&&(!draft.people.length||new Set(draft.people).size!==draft.people.length||draft.people.some(id=>!active.some(p=>p.id===id))))throw new Error('Chọn ít nhất 1 người đang hoạt động trong quyền, không chọn trùng.');
    const recipients=active.filter(p=>draft.scope==='all'||draft.scope==='sites'&&draft.sites.includes(p.site)||draft.scope==='people'&&draft.people.includes(p.id));
    if(!recipients.length)throw new Error('Phạm vi không có người đang hoạt động.');
    return recipients;
}
export function validateBroadcast(world:NotificationWorld,actor:NoticeActor,input:BroadcastDraft){
    const title=input.title.trim(),body=input.body.trim();
    if([...title].length<3||[...title].length>160)throw new Error('Tiêu đề cần từ 3 đến 160 ký tự.');
    if([...body].length<3||[...body].length>4000)throw new Error('Nội dung cần từ 3 đến 4.000 ký tự.');
    if(!/^\d{1,3}$/.test(input.hours)||Number(input.hours)<1||Number(input.hours)>168)throw new Error('Hạn push từ 1 đến 168 giờ.');
    const draft={...input,title,body,sites:input.scope==='sites'?[...input.sites].sort():[],people:input.scope==='people'?[...input.people].sort():[]};
    const people=broadcastAudience(world,actor,draft);
    return {draft,recipients:people.map(p=>p.id).sort(),sites:[...new Set(people.map(p=>p.site))].sort()};
}
export function beginBroadcast(world:NotificationWorld,actor:NoticeActor,input:BroadcastDraft){
    if(world.requests.some(r=>r.owner===actor.id&&r.status==='unknown'))throw new Error('Có yêu cầu chưa rõ kết quả. Kiểm tra cùng yêu cầu trước khi soạn lại.');
    const value=validateBroadcast(world,actor,input);
    const request:BroadcastRequest={id:'REQ-DEMO-'+(++world.version),owner:actor.id,...structuredClone(value),status:'review'};
    world.requests.push(request);return request;
}
export function requestFor(world:NotificationWorld,actor:NoticeActor,id:string){
    if(!actor.broadcast)throw new Error('Bạn không có quyền xem yêu cầu phát hành.');
    const request=world.requests.find(r=>r.id===id&&r.owner===actor.id);if(!request)throw new Error('Không tìm thấy yêu cầu trong phiên. Quay lại soạn thông báo.');
    if(!request.sites.every(s=>actor.sites.includes(s)))throw new Error('Phạm vi yêu cầu không còn trong quyền.');
    return request;
}
export function publishBroadcast(world:NotificationWorld,actor:NoticeActor,id:string,expected:string,uncertain=false){
    const request=requestFor(world,actor,id);
    if(request.status!=='review')throw new Error('Yêu cầu đã gửi. Chỉ kiểm tra kết quả cùng yêu cầu, không gửi lại.');
    const valid=validateBroadcast(world,actor,request.draft);
    if(JSON.stringify(request)!==expected||JSON.stringify(valid.recipients)!==JSON.stringify(request.recipients)||JSON.stringify(valid.sites)!==JSON.stringify(request.sites))throw new Error('Nội dung hoặc người nhận đã thay đổi. Vui lòng xem lại.');
    const code='TB-DEMO-'+(++world.version),at=world.now;
    const row:Broadcast={code,...JSON.parse(JSON.stringify(request.draft)),hours:Number(request.draft.hours),sites:[...request.sites],recipients:[...request.recipients],readBy:[],sender:actor.name,at,request:id};
    world.broadcasts.unshift(row);
    for(const recipient of row.recipients){
        const person=world.people.find(p=>p.id===recipient)!;
        world.notices.unshift({id:code+':'+recipient,owner:recipient,title:row.title,body:row.body,at,readAt:null,category:'broadcast',sites:[person.site],icon:'campaign',source:{kind:'broadcast',code}});
        if((world.preferences[recipient]??[true,true,true,true,true,true,true,true])[6])world.attempts.push({id:code+':push:'+recipient,broadcast:code,site:person.site,recipient,at,expires:new Date(Date.parse(at)+row.hours*3600000).toISOString(),status:'queued',version:1});
    }
    request.code=code;request.status=uncertain?'unknown':'published';return row;
}
export function checkBroadcastResult(world:NotificationWorld,actor:NoticeActor,id:string){
    const request=requestFor(world,actor,id);if(request.status==='review'||!request.code)throw new Error('Yêu cầu chưa được gửi.');
    const row=world.broadcasts.find(b=>b.request===id&&b.code===request.code);if(!row)throw new Error('Chưa có kết quả xác định. Giữ nguyên yêu cầu để kiểm tra lại.');
    request.status='published';return row;
}
export function visibleBroadcasts(world:NotificationWorld,actor:NoticeActor){
    if(!actor.broadcast)throw new Error('Bạn không có quyền xem thông báo tổng.');
    return world.broadcasts.filter(b=>b.sites.every(s=>actor.sites.includes(s)));
}
export function filterBroadcasts(world:NotificationWorld,actor:NoticeActor,q:string,scope:string,site:string){
    if(!['all','sites','people','any'].includes(scope)||site!=='all'&&!actor.sites.includes(site))throw new Error('Bộ lọc thông báo tổng không hợp lệ.');
    return visibleBroadcasts(world,actor).filter(b=>(scope==='any'||b.scope===scope)&&(site==='all'||b.sites.includes(site))&&searchText(b.code+' '+b.title).includes(searchText(q)));
}
export function eligibleRetries(world:NotificationWorld,actor:NoticeActor){
    if(!actor.status)throw new Error('Bạn không có quyền xem cấu hình thông báo.');
    return world.attempts.filter(a=>actor.sites.includes(a.site)&&a.status==='config-error'&&Date.parse(a.expires)>Date.parse(world.now));
}
export function retryConfiguration(world:NotificationWorld,actor:NoticeActor,expected:string){
    const rows=eligibleRetries(world,actor);if(!rows.length||JSON.stringify(rows)!==expected)throw new Error('Danh sách lỗi cấu hình đã thay đổi hoặc hết hạn. Làm mới để kiểm tra lại.');
    const ids=new Set(rows.map(r=>r.id));world.attempts=world.attempts.map(a=>ids.has(a.id)?{...a,status:'queued',version:a.version+1}:a);return rows.length;
}
