import test, { after } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createMemoryHistory } from 'vue-router';
import { createSSRApp, createRenderer, ssrContextKey, nextTick } from 'vue';
import { renderToString } from '@vue/server-renderer';
const vite=await createServer({configFile:fileURLToPath(new URL('../../vite.ui.config.ts',import.meta.url)),server:{middlewareMode:true,hmr:false},logLevel:'error'});
after(()=>vite.close());
const domain=await vite.ssrLoadModule('/resources/js/ui/handoffs.ts');
const {handoffFixture,handoffActor}=await vite.ssrLoadModule('/resources/js/ui/fixtures/handoffs.ts');
const state=await vite.ssrLoadModule('/resources/js/ui/handoff-review.ts');
const {moneyOf:M}=await vite.ssrLoadModule('/resources/js/ui/sales.ts');
const clone=value=>JSON.parse(JSON.stringify(value));
const pending=rows=>rows.find(row=>row.code==='BG-0512-03');
const input=changes=>({amount:'250.000',personId:'hoang-nam',note:'Đối chiếu tiền kiểm đếm và biên bản ký nhận.',...changes});
const filter=changes=>({mode:'range',site:'all',cutoff:'2026-12-04T20:00',from:'2026-12-04T00:00',to:'2026-12-05T00:00',firstDay:'2026-12-04',lastDay:'2026-12-04',basis:'effective',...changes});
const report=(changes={},rows=handoffFixture,actor=handoffActor)=>domain.filterHandoffReport(rows,filter(changes),actor);

test('Stitch handoff cash reconciles and receipts remain separate from obligations',()=>{
    const row=handoffFixture[0],cash=row.cash;
    assert.equal(BigInt(cash.opening)+BigInt(cash.incoming)-BigInt(cash.refunds)-BigInt(cash.remitted),BigInt(row.sent));
    assert.equal(row.sent,M(14230000));
    assert.deepEqual(domain.handoffTotals(pending(handoffFixture)),{received:M(8500000),responsibility:M(0),dispute:M(0),remaining:M(500000)});
    assert.equal(domain.handoffStatus(row),'Đã nhận bàn giao');
});
test('partial then full responsibility appends obligations without receiving cash, changing holders or rewriting the source',()=>{
    const rows=clone(handoffFixture),before=clone(rows);
    const preview=domain.previewResponsibility(rows,'BG-0512-03',input(),handoffActor);
    assert.equal(preview.before,M(500000));assert.equal(preview.after,M(250000));assert.deepEqual(rows,before);
    const first=domain.applyResponsibility(rows,preview,handoffActor,'2026-12-08T08:00:00+07:00');
    const row=pending(first.rows),original=pending(rows);
    assert.deepEqual(row.holder,original.holder);assert.equal(row.status,'sent');assert.deepEqual(row.cash,original.cash);
    assert.equal(domain.handoffTotals(row).received,M(8500000));assert.equal(domain.handoffStatus(row),'Đã gửi · Còn treo');
    assert.deepEqual(row.events.slice(0,-1),original.events);assert.deepEqual(rows,before);
    const last=domain.applyResponsibility(first.rows,domain.previewResponsibility(first.rows,row.code,input(),handoffActor),handoffActor,'2026-12-08T08:01:00+07:00');
    assert.equal(domain.handoffTotals(pending(last.rows)).remaining,M(0));
    assert.equal(domain.handoffStatus(pending(last.rows)),'Đã giải quyết trách nhiệm');
    assert.equal(pending(last.rows).status,'sent');
    assert.equal(domain.handoffTotals(pending(last.rows)).received,M(8500000));
    assert.equal(last.event.businessDate,null,'a new management decision cannot inherit the historical business day');
});
test('responsibility requires permission, a remaining sent handoff, exact positive amount, a party and evidence',()=>{
    for(const changes of [{amount:''},{amount:'0'},{amount:'-1'},{amount:'500.001'},{amount:'1.23'},{amount:'1,12345'},{personId:'co-sau'},{note:' '},{note:'x'.repeat(1001)}])assert.throws(()=>domain.previewResponsibility(handoffFixture,'BG-0512-03',input(changes),handoffActor));
    for(const actor of [{...handoffActor,resolve:false},{...handoffActor,sites:['1']}])assert.throws(()=>domain.previewResponsibility(handoffFixture,'BG-0512-03',input(),actor));
    for(const code of ['missing','BG-0512-02','BG-0412-02'])assert.throws(()=>domain.previewResponsibility(handoffFixture,code,input(),handoffActor));
    const precision=domain.previewResponsibility(handoffFixture,'BG-0512-03',input({amount:'0,0001'}),handoffActor);
    assert.equal(precision.amount,'1000');assert.equal(precision.after,(BigInt(M(500000))-1000n).toString());
});
test('stale, tampered, repeated, unauthorized and backward-dated confirmation cannot mutate data',()=>{
    const review=domain.previewResponsibility(handoffFixture,'BG-0512-03',input(),handoffActor);
    for(const alter of [rows=>pending(rows).version++,rows=>pending(rows).events[0].amount=M(8600000),rows=>pending(rows).receiver.name='Đã đổi người nhận']){
        const rows=clone(handoffFixture);alter(rows);const before=clone(rows);
        assert.throws(()=>domain.applyResponsibility(rows,review,handoffActor,'2026-12-08T08:00:00+07:00'));assert.deepEqual(rows,before);
    }
    for(const changed of [{...review,after:M(0)},{...review,person:{id:'someone',name:'Khác'}},{...review,input:input({amount:'100.000'})}])assert.throws(()=>domain.applyResponsibility(handoffFixture,changed,handoffActor,'2026-12-08T08:00:00+07:00'));
    for(const at of ['invalid','2026-12-05T08:15:00+07:00'])assert.throws(()=>domain.applyResponsibility(handoffFixture,review,handoffActor,at));
    assert.throws(()=>domain.applyResponsibility(handoffFixture,review,{...handoffActor,resolve:false},'2026-12-08T08:00:00+07:00'));
    const first=domain.applyResponsibility(handoffFixture,review,handoffActor,'2026-12-08T08:00:00+07:00');
    assert.throws(()=>domain.applyResponsibility(first.rows,review,handoffActor,'2026-12-08T08:00:01+07:00'));
    const second=domain.applyResponsibility(first.rows,domain.previewResponsibility(first.rows,'BG-0512-03',input(),handoffActor),handoffActor,'2026-12-08T08:01:00+07:00');
    assert.notEqual(first.event.code,second.event.code);
});
test('old handoff activity matches the source cutoff without re-counting its root as new',()=>{
    const value=report();assert.equal(value.cohort.length,0);assert.deepEqual(value.activities.map(row=>row.event.code),['BN-0412-01','QD-0412-01']);
    assert.deepEqual(value.totals,{received:M(200000),responsibility:M(50000),dispute:M(0),cohort:M(0)});
    const root=value.activities[0].handoff;assert.deepEqual(domain.handoffTotals(root,value.cutoff),{received:M(200000),responsibility:M(50000),dispute:M(0),remaining:M(250000)});
});
test('datetime ranges include from, exclude to and cap activities inclusively at cutoff',()=>{
    assert.deepEqual(report({from:'2026-12-04T09:00',to:'2026-12-04T10:00'}).activities.map(row=>row.event.kind),['receipt']);
    assert.deepEqual(report({from:'2026-12-04T10:00',to:'2026-12-04T10:01'}).activities.map(row=>row.event.kind),['responsibility']);
    assert.equal(report({cutoff:'2026-12-04T09:59'}).activities.length,1);
    assert.equal(report({cutoff:'2026-12-04T10:00'}).activities.length,2);
    assert.equal(report({cutoff:'2026-12-04T08:59'}).activities.length,0);
});
test('cohort and activity are disjoint, scopes are enforced and overnight days come from metadata',()=>{
    const range=report({cutoff:'2026-12-05T20:00'});
    assert.deepEqual(range.cohort.map(row=>row.code),['BG-0412-02']);
    assert.ok(range.activities.every(row=>!range.cohort.some(root=>root.code===row.handoff.code)));
    assert.equal(report({site:'2'}).activities.length,0);assert.equal(report({},handoffFixture,{...handoffActor,sites:['2']}).activities.length,0);
    const overnight=report({mode:'period',firstDay:'2026-12-04',cutoff:'2026-12-05T20:00'});
    assert.ok(overnight.cohort.some(row=>row.createdAt.startsWith('2026-12-05')&&row.businessDate==='2026-12-04'));
    const all=report({mode:'all',cutoff:'2026-12-05T20:00'});assert.equal(all.cohort.length,handoffFixture.length);assert.equal(all.activities.length,0);
    const cancelled=clone(handoffFixture);cancelled.find(row=>row.code==='BG-0312-01').status='cancelled';assert.equal(report({},cancelled).activities.length,0);
});
test('disputes are neither received cash nor responsibility; new management events use actual timestamps',()=>{
    const rows=clone(handoffFixture),old=rows.find(row=>row.code==='BG-0312-01');
    old.events.push({...clone(old.events[0]),code:'TC-DEMO',kind:'dispute',amount:M(10000)});
    const value=report({},rows);assert.equal(value.totals.dispute,M(10000));assert.equal(value.totals.received,M(200000));assert.equal(value.totals.responsibility,M(50000));assert.equal(domain.handoffTotals(old).remaining,M(250000));
    const next=domain.applyResponsibility(rows,domain.previewResponsibility(rows,'BG-0512-03',input(),handoffActor),handoffActor,'2026-12-08T08:00:00+07:00');
    assert.equal(report({from:'2026-12-08T00:00',to:'2026-12-09T00:00',cutoff:'2026-12-08T09:00'},next.rows).totals.responsibility,M(250000));
    assert.equal(report({mode:'period',firstDay:'2026-12-08',cutoff:'2026-12-08T09:00'},next.rows).totals.responsibility,M(0));
});
test('invalid dates, modes, bases and reversed ranges fail explicitly',()=>{
    for(const change of [{cutoff:'bad'},{cutoff:'2026-02-31T09:00'},{mode:'bad'},{basis:'bad'},{from:'2026-12-05T00:00'},{to:'2026-12-04T00:00'},{mode:'period',firstDay:'2026-02-31'},{mode:'periods',firstDay:'2026-12-05',lastDay:'2026-12-04'}])assert.throws(()=>report(change));
});
test('three router screens render their own layouts, historical states and strict document links',async()=>{
    const {createCrmRouter}=await vite.ssrLoadModule('/resources/js/ui/router.ts');const router=createCrmRouter(createMemoryHistory());
    const render=()=>renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));
    for(const [path,id,text,parent] of [['/handoffs','ST-028','14.230.000đ','ST-028'],['/handoffs/activity','ST-064','200.000đ','ST-033'],['/handoffs/resolution','ST-084','Giải quyết phần tiền còn treo','ST-028']]){await router.push(path);assert.equal(router.currentRoute.value.name,id);assert.equal(router.currentRoute.value.meta.ready,true);assert.equal(router.currentRoute.value.meta.navigationId,parent);assert.match(await render(),new RegExp(text));}
    await router.push('/handoffs?code=BG-0512-02&asof=2026-12-05T07:31');assert.match(await render(),/Chưa có biên nhận/);assert.doesNotMatch(await render(),/Khớp 100%/);
    await router.push('/handoffs?code=BG-0312-01&site=2');assert.match(await render(),/Không tìm thấy biên bản/);
    await router.push('/handoffs?code=BG-0312-01&event=BN-0512-02');assert.match(await render(),/Không tìm thấy chứng từ thuộc biên bản/);
    await router.push('/handoffs/activity?cutoff=bad');assert.match(await render(),/Ngày giờ không hợp lệ/);
    await router.push('/handoffs/activity?code=missing');assert.match(await render(),/Không tự thay bằng biên bản khác/);
    await router.push('/handoffs/activity');const html=await render();assert.match(html,/\/handoffs\?code=BG-0312-01/);assert.match(html,/event=BN-0412-01/);assert.match(html,/asof=2026-12-04T20/);assert.match(html,/href="\/reports\/finance\/handoffs/);
    await router.push('/handoffs/resolution?code=BG-0512-03&asof=2026-12-05T08:15');assert.match(await render(),/Mốc lịch sử chỉ đọc/);assert.match(await render(),/9.000.000đ/);assert.doesNotMatch(await render(),/8.500.000đ/);
});
test('resolution setup freezes review, rejects route reuse and never changes fund/debt state',async()=>{
    const {createCrmRouter}=await vite.ssrLoadModule('/resources/js/ui/router.ts');const router=createCrmRouter(createMemoryHistory());await router.push('/handoffs/resolution');
    const {default:Screen}=await vite.ssrLoadModule('/resources/js/ui/screens/HandoffResolution.vue');
    const finance=await vite.ssrLoadModule('/resources/js/ui/debt-fund-review.ts');const funds=JSON.stringify(finance.viewFunds('ledger')),debt=JSON.stringify(finance.debtWorld.value);
    const {dismissToast}=await vite.ssrLoadModule('/resources/js/ui/state.ts');const originalDocument=globalThis.document;globalThis.document={getElementById:()=>null};
    const renderer=createRenderer({createElement:()=>({}),createText:()=>({}),createComment:()=>({}),setText(){},setElementText(){},insert(){},remove(){},patchProp(){},parentNode:()=>null,nextSibling:()=>null});let context;
    const app=renderer.createApp({setup(){context=Screen.setup({}, {expose(){}});return()=>null;}}).use(router).provide(ssrContextKey,{modules:new Set()});
    try{
        app.mount({});context.amount.value='250.000';await context.prepare();assert.equal(context.review.value.amount,M(250000));context.amount.value='1';await context.confirm();
        assert.equal(context.posted.value.preview.amount,M(250000));assert.equal(context.totals.value.remaining,M(250000));assert.equal(context.totals.value.received,M(8500000));
        await context.confirm();assert.equal(pending(state.handoffRecords.value).events.length,2);
        context.continueDecision();await nextTick();assert.equal(context.amount.value,'250.000');assert.equal(context.note.value,'');assert.equal(context.locked.value,false);
        context.note.value='Căn cứ bổ sung';await context.prepare();assert.ok(context.review.value);
        await router.push('/handoffs/resolution?code=BG-0412-02');assert.equal(context.review.value,null);assert.equal(context.posted.value,null);assert.equal(context.locked.value,true);
        await context.confirm();assert.equal(pending(state.handoffRecords.value).events.length,2);
        assert.equal(JSON.stringify(finance.viewFunds('ledger')),funds);assert.equal(JSON.stringify(finance.debtWorld.value),debt);
    }finally{dismissToast();app.unmount();globalThis.document=originalDocument;state.handoffRecords.value=clone(handoffFixture);}
});
