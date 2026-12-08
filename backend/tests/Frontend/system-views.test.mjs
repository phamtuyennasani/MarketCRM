import test,{before,after} from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createSSRApp,createRenderer,ssrContextKey,nextTick } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createMemoryHistory } from 'vue-router';
let vite,password,summary,fixture,actor,createRouter,state,notifications;
before(async()=>{
    vite=await createServer({configFile:fileURLToPath(new URL('../../vite.ui.config.ts',import.meta.url)),server:{middlewareMode:true,hmr:false},logLevel:'error'});
    password=await vite.ssrLoadModule('/resources/js/ui/account-form.ts');summary=await vite.ssrLoadModule('/resources/js/ui/ui-summary.ts');
    ({reportFixture:fixture,reportActor:actor}=await vite.ssrLoadModule('/resources/js/ui/fixtures/reports.ts'));
    ({createCrmRouter:createRouter}=await vite.ssrLoadModule('/resources/js/ui/router.ts'));
    state=await vite.ssrLoadModule('/resources/js/ui/report-review.ts');notifications=await vite.ssrLoadModule('/resources/js/ui/notification-review.ts');
});
after(async()=>{const{dismissToast}=await vite.ssrLoadModule('/resources/js/ui/state.ts');dismissToast();await vite.close();});
test('password form validates required current value, exact confirmation and 12–255 Unicode characters without mutating the draft',()=>{
    const valid={current:'synthetic-test-current',password:'a'.repeat(12),confirmation:'a'.repeat(12)},before=JSON.stringify(valid);assert.doesNotThrow(()=>password.validatePasswordDraft(valid));assert.equal(JSON.stringify(valid),before);
    for(const patch of [{current:''},{password:'a'.repeat(11),confirmation:'a'.repeat(11)},{password:'a'.repeat(256),confirmation:'a'.repeat(256)},{confirmation:''},{confirmation:'different-input'}])assert.throws(()=>password.validatePasswordDraft({...valid,...patch}),password.PasswordFieldError);
    for(const value of ['a'.repeat(255),'😀'.repeat(12),'😀'.repeat(255),' '.repeat(12)])assert.doesNotThrow(()=>password.validatePasswordDraft({...valid,password:value,confirmation:value}));
    try{password.validatePasswordDraft({...valid,confirmation:'DO-NOT-ECHO'});}catch(e){assert.equal(e.field,'confirmation');assert.doesNotMatch(e.message,/DO-NOT-ECHO|synthetic-test/);}
});
test('summary reads the actual report cohort, keeps unknown original and debt totals, and uses the visible clocks',()=>{
    const filter=summary.defaultSummaryFilter(),result=summary.summaryBoard(fixture(),filter,actor);
    assert.equal(result.cards.length,6);assert.equal(result.cards[0].text,'Chưa có cơ sở / 4.550.000đ');assert.match(result.cards[1].text,/4.950.000đ/);assert.match(result.cards[1].text,/Chưa xác định/);
    assert.equal(result.cards[2].text,'200.000đ / 150.000đ / 50.000đ');assert.match(result.cards[4].text,/314 kg/);assert.match(result.cards[4].text,/2.940.000đ/);assert.equal(result.cards[5].text,'10 kg');
    assert.equal(result.query.costCutoff,filter.cutoff);assert.equal(result.query.stockFrom,'2026-12-04T06:00');
    const earlier=summary.summaryBoard(fixture(),{...filter,cutoff:'2026-12-04T10:00'},actor);assert.equal(earlier.cards[5].text,'0 kg');assert.match(earlier.cards[4].text,/400 kg/);assert.notEqual(earlier.fingerprint,result.fingerprint);
});
test('summary filters reject malformed mode, date window, future cutoff and foreign site instead of broadening scope',()=>{
    const f=summary.defaultSummaryFilter();for(const patch of [{mode:'bad'},{mode:'period',firstDay:'invalid'},{mode:'periods',firstDay:'2026-12-04',lastDay:'2026-12-03'},{mode:'range',from:'2026-12-04T12:00',to:'2026-12-04T12:00'},{mode:'range',from:'2026-12-05T12:00',to:'2026-12-06T12:00'},{cutoff:'2099-01-01T00:00'},{site:'outside'}])assert.throws(()=>summary.summaryBoard(fixture(),{...f,...patch},actor));
    const read=summary.readSummaryFilter({mode:['period','all'],site:'1',password:'must-not-be-retained',costCutoff:'invalid'});assert.equal(read.mode,'__invalid__');assert.ok(!('password'in read));assert.notEqual(read.costCutoff,'invalid');
});
test('summary redacts unavailable permissions and CSV is the six displayed cards, guarded by owner, scope and current source',()=>{
    const world=fixture(),filter=summary.defaultSummaryFilter(),snapshot=summary.captureSummary(world,filter,actor),csv=summary.summaryCsv(snapshot,world,filter,actor);
    assert.equal(csv.charCodeAt(0),0xfeff);assert.equal(csv.split('\r\n').length,8);assert.ok(csv.includes(snapshot.cards[4].text));
    assert.ok(csv.includes(snapshot.query.cutoff));
    const tampered=structuredClone(snapshot);tampered.cards[0].text='Changed after review';assert.throws(()=>summary.summaryCsv(tampered,world,filter,actor),/thay đổi/);
    const formulaWorld=fixture();formulaWorld.custody[0].giver='=FORMULA';const safe=summary.captureSummary(formulaWorld,filter,actor);assert.match(summary.summaryCsv(safe,formulaWorld,filter,actor),/"'=FORMULA/);
    const redacted=summary.summaryBoard(world,filter,{...actor,costs:false});assert.doesNotMatch(redacted.cards[4].text,/2.940.000/);assert.match(redacted.cards[4].text,/trong quyền/);
    assert.throws(()=>summary.summaryCsv(snapshot,world,filter,{...actor,id:'another'}),/quyền/);assert.throws(()=>summary.summaryCsv(snapshot,world,filter,{...actor,export:false}),/quyền/);assert.throws(()=>summary.summaryCsv(snapshot,world,filter,{...actor,sites:['1']}),/thay đổi/);
    world.stock[0].prices.push({code:'COST-v99',at:'2026-12-04T19:50:00+07:00',version:99,unit:'130000000'});assert.throws(()=>summary.summaryCsv(snapshot,world,filter,actor),/thay đổi/);
});
test('all five routes render actual screens and the same account form has no credential embedded in HTML',async()=>{
    const router=createRouter(createMemoryHistory());
    for(const id of ['ST-023','ST-047','ST-038','ST-090','ST-091']){
        await router.push({name:id});const r=router.currentRoute.value;assert.equal(r.meta.ready,true,id);const html=await renderToString(createSSRApp(r.matched.at(-1).components.default).use(router));assert.doesNotMatch(html,/đang chờ triển khai/);
        if(id==='ST-023'||id==='ST-047'){assert.equal((html.match(/type="password"/g)??[]).length,3);assert.match(html,/chưa nối backend|Chưa nối backend/);assert.doesNotMatch(html,/synthetic-test/);assert.equal(r.meta.navigationId,'ST-023');}
        if(id==='ST-038'){assert.match(html,/15\. Kết nối lại/);assert.match(html,/13\. Chưa rõ kết quả/);assert.equal((html.match(/sy-summary-card/g)??[]).length,6);}
        if(id==='ST-091'){assert.match(html,/Minh họa tách biệt menu Tạo mới/);assert.match(html,/Theo thiết bị/);assert.match(html,/customers\/details/);assert.equal(r.meta.navigationId,'ST-001');}
    }
});
test('header routes use one real shell header with open search or notification panel, real URLs and current unread count',async()=>{
    const router=createRouter(createMemoryHistory()),{default:App}=await vite.ssrLoadModule('/resources/js/ui/App.vue');
    await router.push({name:'ST-090'});let html=await renderToString(createSSRApp(App).use(router));assert.match(html,/value="tồn"/);assert.match(html,/id="crm-function-results"/);assert.match(html,/href="\/inventory"/);assert.match(html,/Thông báo chưa đọc \(3\)/);
    assert.equal((html.match(/class="crm-header"/g)??[]).length,1);assert.doesNotMatch(html,/sy-header-samples/);
    await router.push({name:'ST-091'});html=await renderToString(createSSRApp(App).use(router));assert.match(html,/id="crm-notification-panel"/);assert.match(html,/href="\/notifications\/details\?id=/);assert.match(html,/sy-header-samples/);assert.equal((html.match(/id="crm-main"/g)??[]).length,1);
    await router.push({name:'ST-001'});html=await renderToString(createSSRApp(App).use(router));assert.doesNotMatch(html,/id="crm-notification-panel"|sy-header-samples/);
});
test('validating account form clears every input without changing a session, credential store or URL',async()=>{
    const router=createRouter(createMemoryHistory());await router.push({name:'ST-047'});const{default:Screen}=await vite.ssrLoadModule('/resources/js/ui/screens/AccountPassword.vue');let screen;
    const renderer=createRenderer({createElement:()=>({}),createText:()=>({}),createComment:()=>({}),setText(){},setElementText(){},insert(){},remove(){},patchProp(){},parentNode:()=>null,nextSibling:()=>null});
    const app=renderer.createApp({setup(){screen=Screen.setup({},{expose(){}});return()=>null;}}).use(router).provide(ssrContextKey,{modules:new Set()});app.mount({});
    try{
        const world=JSON.stringify([state.reportWorld.value,notifications.notificationWorld.value]);screen.draft.value={current:'synthetic-current',password:'x'.repeat(12),confirmation:'x'.repeat(12)};await screen.submit();assert.deepEqual(screen.draft.value,{current:'',password:'',confirmation:''});assert.equal(screen.checked.value,true);assert.equal(router.currentRoute.value.fullPath,'/account/password');assert.equal(JSON.stringify([state.reportWorld.value,notifications.notificationWorld.value]),world);
        screen.draft.value.current='transient-test-input';await router.push({name:'ST-023'});await nextTick();assert.equal(screen.draft.value.current,'');
    }finally{app.unmount();}
});
