import test,{before,after} from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createSSRApp,createRenderer,ssrContextKey,nextTick } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createMemoryHistory } from 'vue-router';
let vite,domain,fixture,actor,state,routerFactory;
const draft=(patch={})=>({title:'Nhắc kiểm kê kho',body:'Kiểm tra hồ sơ kiểm kê trước khi chốt ca.',scope:'sites',sites:['1','2'],people:[],hours:'24',...patch});
before(async()=>{
    vite=await createServer({configFile:fileURLToPath(new URL('../../vite.ui.config.ts',import.meta.url)),server:{middlewareMode:true,hmr:false},logLevel:'error'});
    domain=await vite.ssrLoadModule('/resources/js/ui/notifications.ts');
    ({notificationFixture:fixture,notificationActor:actor}=await vite.ssrLoadModule('/resources/js/ui/fixtures/notifications.ts'));
    state=await vite.ssrLoadModule('/resources/js/ui/notification-review.ts');
    ({createCrmRouter:routerFactory}=await vite.ssrLoadModule('/resources/js/ui/router.ts'));
});
after(async()=>{const{dismissToast}=await vite.ssrLoadModule('/resources/js/ui/state.ts');dismissToast();await vite.close();});
test('source fixture reconciles inbox, distinct readers, recipient snapshots and push attempts',()=>{
    const w=fixture();assert.equal(domain.visibleNotices(w,actor).length,12);assert.equal(w.notices.filter(n=>!n.readAt).length,3);
    assert.deepEqual(w.broadcasts.map(b=>[b.recipients.length,b.readBy.length]),[[48,31],[14,14],[5,5]]);
    assert.equal(w.attempts.length,86);assert.equal(w.attempts.filter(a=>a.status==='accepted').length,75);assert.equal(w.attempts.filter(a=>a.status==='queued').length,6);assert.equal(domain.eligibleRetries(w,actor).length,3);
    const first=w.attempts.filter(a=>a.broadcast==='TB-0512-03');assert.equal(first.length,60);assert.equal(first.filter(a=>a.status==='accepted').length,51);
    for(const b of w.broadcasts)for(const a of w.attempts.filter(a=>a.broadcast===b.code))assert.ok(b.recipients.includes(a.recipient));
});
test('mark-all uses the captured boundary, remains per-user and never changes delivery or source approvals',()=>{
    const w=fixture(),boundary=w.now,attempts=JSON.stringify(w.attempts);
    w.now='2026-12-05T08:26:00+07:00';w.notices.push({...w.notices[0],id:'NEW',at:w.now});w.notices.push({...w.notices[0],id:'OTHER',owner:'other'});
    domain.markNoticesRead(w,actor,boundary);assert.equal(w.notices.find(n=>n.id==='NEW').readAt,null);assert.equal(w.notices.find(n=>n.id==='OTHER').readAt,null);assert.equal(JSON.stringify(w.attempts),attempts);
    assert.equal(w.notices.find(n=>n.id==='cash').readAt,boundary);assert.throws(()=>domain.markNoticesRead(w,actor,'2099-01-01T00:00:00Z'),/Mốc/);
    assert.throws(()=>domain.markNoticesRead(w,{...actor,sites:['1']},w.now,'cash'),/Không tìm thấy/);
});
test('notification filters and unread badge enforce recipient, sites and valid query values',()=>{
    const w=fixture();assert.equal(domain.filterNotices(w,actor,{category:'finance',site:'3',read:'unread'}).length,1);
    assert.equal(domain.visibleNotices(w,{...actor,id:'other'}).length,0);
    assert.throws(()=>domain.filterNotices(w,actor,{category:'bad',site:'all',read:'all'}),/không hợp lệ/);
    assert.throws(()=>domain.visibleNotices(w,{...actor,inbox:false}),/quyền/);
    state.notificationWorld.value=w;state.currentNoticeActor.value=actor;
    assert.equal(state.headerNotices.value.filter(n=>n.unread).length,3);
    domain.markNoticesRead(state.notificationWorld.value,actor,w.now,'stock');assert.equal(state.headerNotices.value.filter(n=>n.unread).length,2);
    assert.deepEqual(state.headerNotices.value.find(n=>n.id==='cash').query,{id:'cash'});state.notificationWorld.value=fixture();
});
test('eight preferences are independent of inbox and web, reject stale saves and retain caller choices',()=>{
    const w=fixture(),before=JSON.stringify([w.notices,w.attempts]),snapshot=JSON.stringify(w.preferences[actor.id]),choice=Array(8).fill(false);
    domain.savePushPreferences(w,actor,choice,snapshot);assert.equal(JSON.stringify([w.notices,w.attempts]),before);choice[0]=true;assert.equal(w.preferences[actor.id][0],false);
    assert.throws(()=>domain.savePushPreferences(w,actor,choice,snapshot),/đã thay đổi/);assert.equal(choice[0],true);
    assert.throws(()=>domain.savePushPreferences(w,actor,[true],JSON.stringify(w.preferences[actor.id])),/8 tùy chọn/);
});
test('broadcast validation checks plain-text lengths, integer TTL, active targets and scoped permissions before mutation',()=>{
    for(const patch of [{title:'a'},{body:'b'},{hours:'0'},{hours:'169'},{hours:'1.5'},{sites:[]},{sites:['1','1']},{sites:['99']},{scope:'people',people:['inactive']},{scope:'people',people:['owner-1','owner-1']}]){
        const w=fixture(),before=JSON.stringify(w);assert.throws(()=>domain.beginBroadcast(w,actor,draft(patch)));assert.equal(JSON.stringify(w),before);
    }
    const w=fixture();assert.throws(()=>domain.beginBroadcast(w,{...actor,broadcast:false},draft()),/quyền/);
    assert.equal(domain.validateBroadcast(w,actor,draft({title:'😀'.repeat(160)})).draft.title.length,320);
    assert.throws(()=>domain.beginBroadcast(w,{...actor,sites:['1']},draft()),/quyền/);
    assert.deepEqual(domain.broadcastAudience(w,actor,draft()).map(p=>p.site).filter((v,i,a)=>a.indexOf(v)===i),['1','2']);
});
test('review detects changed targets, permission loss and tampered content without publishing a partial broadcast',()=>{
    const w=fixture(),r=domain.beginBroadcast(w,actor,draft()),snapshot=JSON.stringify(r),before=w.broadcasts.length;
    w.people.find(p=>p.id===r.recipients[0]).active=false;assert.throws(()=>domain.publishBroadcast(w,actor,r.id,snapshot),/thay đổi/);assert.equal(w.broadcasts.length,before);
    w.people.find(p=>p.id===r.recipients[0]).active=true;r.draft.title+=' sửa';assert.throws(()=>domain.publishBroadcast(w,actor,r.id,snapshot),/thay đổi/);
    assert.throws(()=>domain.publishBroadcast(w,{...actor,broadcast:false},r.id,snapshot),/quyền/);
});
test('unknown outcome keeps the same request, blocks a fresh send and resolves once without duplicate inboxes',()=>{
    const w=fixture(),r=domain.beginBroadcast(w,actor,draft()),snapshot=JSON.stringify(r);
    assert.throws(()=>domain.requestFor(w,{...actor,sites:['1']},r.id),/quyền/);
    const row=domain.publishBroadcast(w,actor,r.id,snapshot,true),count=w.notices.length,attempts=w.attempts.length;
    assert.equal(row.recipients.length,14);assert.equal(r.status,'unknown');assert.throws(()=>domain.publishBroadcast(w,actor,r.id,snapshot),/đã gửi/);
    assert.throws(()=>domain.beginBroadcast(w,actor,draft()),/chưa rõ/);
    assert.equal(domain.checkBroadcastResult(w,actor,r.id).code,row.code);assert.equal(domain.checkBroadcastResult(w,actor,r.id).code,row.code);
    assert.equal(w.notices.length,count);assert.equal(w.attempts.length,attempts);assert.equal(w.broadcasts.filter(b=>b.request===r.id).length,1);
    const before=JSON.stringify(w.broadcasts);domain.markNoticesRead(w,actor,w.now,row.code+':owner-1');assert.equal(w.broadcasts[0].readBy.length,1);assert.notEqual(JSON.stringify(w.broadcasts),before);
});
test('disabled broadcast push still creates the inbox; expiry does not remove any notice',()=>{
    const w=fixture();w.preferences['owner-1']=Array(8).fill(false);
    const r=domain.beginBroadcast(w,actor,draft({scope:'people',people:['owner-1'],hours:'1'}));const b=domain.publishBroadcast(w,actor,r.id,JSON.stringify(r));
    assert.ok(w.notices.some(n=>n.source?.code===b.code));assert.ok(!w.attempts.some(a=>a.broadcast===b.code));
    w.now='2026-12-08T08:25:00+07:00';assert.ok(domain.visibleNotices(w,actor).some(n=>n.source?.code===b.code));
});
test('retry queues only unexpired configuration errors in scope and rejects repeated or stale confirmation',()=>{
    const w=fixture(),read=JSON.stringify(w.broadcasts.map(b=>b.readBy)),rows=domain.eligibleRetries(w,actor),snapshot=JSON.stringify(rows);
    assert.equal(domain.retryConfiguration(w,actor,snapshot),3);assert.equal(w.attempts.filter(a=>a.status==='queued').length,9);assert.equal(w.attempts.filter(a=>a.status==='accepted').length,75);assert.equal(w.attempts.filter(a=>a.status==='network-error').length,2);assert.equal(JSON.stringify(w.broadcasts.map(b=>b.readBy)),read);
    assert.throws(()=>domain.retryConfiguration(w,actor,snapshot),/thay đổi|hết hạn/);
    const expired=fixture();expired.now='2026-12-08T08:25:00+07:00';assert.equal(domain.eligibleRetries(expired,actor).length,0);
    assert.throws(()=>domain.eligibleRetries(w,{...actor,status:false}),/quyền/);
});
test('eleven routes render dedicated Stitch layouts and unknown queries do not fall back to a different record',async()=>{
    const router=routerFactory(createMemoryHistory());
    for(const id of ['ST-034','ST-035','ST-036','ST-037','ST-066','ST-067','ST-068','ST-069','ST-070','ST-071','ST-072']){
        await router.push({name:id});const r=router.currentRoute.value;assert.equal(r.meta.ready,true,id);
        const html=await renderToString(createSSRApp(r.matched.at(-1).components.default).use(router));assert.doesNotMatch(html,/đang chờ triển khai/);assert.match(html,/nt-ui/);
        if(['ST-035','ST-071'].includes(id))assert.equal((html.match(/type="checkbox"/g)??[]).length,8);
    }
    await router.push({name:'ST-069',query:{code:'UNKNOWN'}});let html=await renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));assert.match(html,/Không tìm thấy thông báo đã phát hành/);assert.doesNotMatch(html,/48 người nhận/);
    await router.push({name:'ST-072',query:{id:['stock','cash']}});html=await renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));assert.match(html,/Không tìm thấy thông báo trong quyền/);
    await router.push({name:'ST-072',query:{id:'cash-approved'}});html=await renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));assert.match(html,/Hồ sơ đã được xử lý/);assert.match(html,/cash-counts\?code=KQ-0512-02/);
    await router.push({name:'ST-072',query:{id:'stock'}});html=await renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));assert.match(html,/chưa có trong fixture/);
    const text='<script>alert(1)</script>';state.notificationWorld.value.notices[0].body=text;
    await router.push({name:'ST-072',query:{id:'costs'}});html=await renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));assert.ok(!html.includes(text));assert.match(html,/&lt;script&gt;/);state.notificationWorld.value=fixture();
});
test('compose and review execute through reactive component state, retain drafts and resolve uncertain publish',async()=>{
    const router=routerFactory(createMemoryHistory());state.notificationWorld.value=fixture();state.notificationDraft.value=draft();
    const renderer=createRenderer({createElement:()=>({}),createText:()=>({}),createComment:()=>({}),setText(){},setElementText(){},insert(){},remove(){},patchProp(){},parentNode:()=>null,nextSibling:()=>null});
    async function setup(path){const{default:Screen}=await vite.ssrLoadModule(path);let screen;const app=renderer.createApp({setup(){screen=Screen.setup({},{expose(){}});return()=>null;}}).use(router).provide(ssrContextKey,{modules:new Set()});app.mount({});return{screen,app};}
    await router.push({name:'ST-067'});const compose=await setup('/resources/js/ui/screens/BroadcastCompose.vue');let requestId;
    try{await compose.screen.review();assert.equal(router.currentRoute.value.name,'ST-068');requestId=router.currentRoute.value.query.request;assert.equal(state.notificationDraft.value.title,draft().title);}finally{compose.app.unmount();}
    // Unmounting the last application resets Vue Router; restore the observed destination.
    await router.push({name:'ST-068',query:{request:requestId}});
    const review=await setup('/resources/js/ui/screens/BroadcastReview.vue');
    try{await review.screen.send();await nextTick();assert.equal(review.screen.request.value.status,'unknown');assert.equal(state.notificationWorld.value.broadcasts.length,4);await review.screen.check();assert.equal(router.currentRoute.value.name,'ST-069');assert.equal(state.notificationWorld.value.broadcasts.length,4);assert.equal(state.notificationDraft.value.title,'');}finally{review.app.unmount();state.notificationWorld.value=fixture();}
});
