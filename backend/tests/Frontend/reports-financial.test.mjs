import test, { before, after } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createMemoryHistory } from 'vue-router';
import { createHash } from 'node:crypto';
let vite,fixture,actor,time,engine,M,csv;
before(async()=>{
    vite=await createServer({configFile:fileURLToPath(new URL('../../vite.ui.config.ts',import.meta.url)),server:{middlewareMode:true,hmr:false},logLevel:'error'});
    ({reportFixture:fixture,reportActor:actor}=await vite.ssrLoadModule('/resources/js/ui/fixtures/reports.ts'));
    time=await vite.ssrLoadModule('/resources/js/ui/report-time.ts');engine=await vite.ssrLoadModule('/resources/js/ui/report-engine.ts');
    ({moneyOf:M}=await vite.ssrLoadModule('/resources/js/ui/sales.ts'));({buildReportCsv:csv}=await vite.ssrLoadModule('/resources/js/ui/report-export.ts'));
});
after(async()=>{await vite.close();});
const run=(kind,patch={},world=fixture(),who=actor)=>engine.queryReport(world,kind,{...time.defaultReportFilter(kind),...patch},who);
test('financial fixtures reconcile the distinct order count, revenue and public totals',()=>{
    const revenue=run('revenue');assert.equal(revenue.kpis[0].text,'18 đơn');assert.equal(revenue.kpis[1].text,'245 kg');assert.equal(revenue.kpis.at(-1).text,'4.550.000đ');assert.equal(revenue.rows.reduce((n,r)=>n+Number(r.cells[1].raw),0),21);
    const receipt=run('collections');assert.deepEqual(receipt.kpis.map(k=>k.text),['2.500.000đ','2.300.000đ','150.000đ','4.950.000đ','−200.000đ']);
    assert.equal(receipt.rows.length,5);assert.equal(receipt.rows.filter(r=>r.id.startsWith('DC-')).length,1);
    const refund=run('refunds');assert.deepEqual(refund.kpis.map(k=>k.text),['0đ','200.000đ','150.000đ','50.000đ','50.000đ','20.000đ','30.000đ']);
    assert.match(refund.notes.join(' '),/60.000đ/);
    const debt=run('debt');assert.equal(debt.complete,false);assert.equal(debt.kpis[3].text,'Chưa xác định');assert.match(debt.kpis[3].detail,/7.850.000đ/);
    const cash=run('cash');assert.equal(cash.rows[0].cells[4].raw,'8250000');assert.equal(cash.rows[0].cells[8].raw,'8230000');assert.equal(cash.kpis[4].text,'−50.000đ');
    const handoff=run('handoffs');assert.deepEqual(handoff.kpis.slice(0,4).map(k=>k.text),['15.000.000đ','14.500.000đ','200.000đ','300.000đ']);
});
test('customer allocations and seller/collector intersections never assign the whole receipt to one customer',()=>{
    const ba=run('collections',{customer:'co-ba'});assert.deepEqual(ba.kpis.slice(0,4).map(k=>k.text),['0đ','500.000đ','120.000đ','620.000đ']);assert.equal(ba.rows.length,1);
    const seller=run('collections',{seller:'be-hai',collector:'anh-ba'});assert.equal(seller.rows.length,0);
    const limited=run('collections',{},fixture(),{...actor,customers:false});assert.doesNotMatch(JSON.stringify(limited.records),/Chị Lan|Cô Ba|Anh Tư/);
    const noSales=run('collections',{},fixture(),{...actor,sales:false});assert.equal(noSales.kpis[3].text,'4.950.000đ');
});
test('correction activity is selected independently of the original receipt date and never counted twice',()=>{
    const result=run('collections',{from:'2026-12-04T11:00',to:'2026-12-04T11:10'});
    assert.equal(result.rows.length,1);assert.match(result.rows[0].id,/DC-/);assert.equal(result.kpis[3].text,'0đ');assert.equal(result.kpis[4].text,'−200.000đ');
    assert.deepEqual(result.records.map(r=>r.id),['PT-0412-05']);
    const world=fixture();const row=world.receipts.find(r=>r.code==='PT-0412-05');row.day='2026-12-03';row.at='2026-12-03T10:15:00+07:00';row.versions[0].at=row.at;row.versions[1].day='2026-12-04';
    const day=run('collections',{mode:'period'},world);assert.ok(day.rows.some(r=>r.id.startsWith('DC-PT-0412-05')));assert.ok(!day.rows.some(r=>r.id==='PT-0412-05'));
});
test('debt readiness uses the end of the requested window, while overnight days use recorded boundaries',()=>{
    const world=fixture();world.debts[0].knownAt='2026-12-04T12:00:00+07:00';
    const early=run('debt',{mode:'range',from:'2026-12-04T06:00',to:'2026-12-04T11:00',site:'1'},world);
    assert.equal(early.rows[0].cells[2].raw,'Chưa xác định');assert.equal(early.rows[0].cells[5].raw,'Chưa xác định');
    const overnight=fixture();overnight.debts[0].entries.push({code:'NIGHT',day:'2026-12-04',at:'2026-12-05T07:00:00+07:00',amount:M(1000),label:'Trong ca qua đêm'});
    const day=run('debt',{site:'1',cutoff:'2026-12-05T08:00'},overnight);assert.equal(day.rows[0].cells[5].raw,'4451000');
    const before=run('debt',{site:'1',mode:'range',from:'2026-12-04T06:00',to:'2026-12-05T07:00',cutoff:'2026-12-05T08:00'},overnight);assert.equal(before.rows[0].cells[5].raw,'4450000');
});
test('refund obligations, reservations and payouts use historical prefixes without rewriting money received',()=>{
    const early=run('refunds',{cutoff:'2026-12-04T09:30'});assert.equal(early.kpis[4].text,'120.000đ');assert.equal(early.kpis[2].text,'0đ');assert.equal(early.kpis[5].text,'0đ');
    const partial=run('refunds',{cutoff:'2026-12-04T11:00'});assert.equal(partial.kpis[4].text,'20.000đ');assert.equal(partial.kpis[5].text,'20.000đ');
    const receipts=run('collections',{customer:'co-ba'});assert.equal(receipts.kpis[2].text,'120.000đ');assert.equal(receipts.kpis[3].text,'620.000đ');
});
test('cash date windows include old sessions with activity and do not sum ending balances',()=>{
    const result=run('cash',{mode:'range',from:'2026-12-04T12:00',to:'2026-12-04T13:00'});
    assert.equal(result.rows.length,1);assert.equal(result.kpis[1].text,'150.000đ');assert.equal(result.kpis[2].text,'0đ');assert.equal(result.rows[0].cells[4].raw,'8250000');
    assert.ok(!result.kpis.some(k=>k.label.includes('Số dư cuối')));
});
test('original mode reads exact frozen source sets and does not absorb a same-clock post-close source',()=>{
    const world=fixture(),filter={...time.defaultReportFilter('cash'),mode:'period',site:'1',firstDay:'2026-12-03',basis:'original'};
    const first=engine.captureReport(world,'cash',filter,actor);assert.equal(first.result.rows[0].cells[4].raw,'4250000');
    world.cash.find(row=>row.code==='PQ-0312-S1').opening=M(9999999);
    world.receipts.push({...structuredClone(world.receipts[0]),code:'LATE-SAME-CLOCK',day:'2026-12-03',at:'2026-12-04T06:00:00+07:00'});
    assert.doesNotThrow(()=>engine.guardReportCapture(first,world,actor));assert.equal(run('collections',filter,world).rows.length,0);
    const unavailable=run('cash',{basis:'original'});assert.equal(unavailable.complete,false);assert.equal(unavailable.columns.length,0);
    const tooEarly=run('cash',{...filter,cutoff:'2026-12-03T20:00'});assert.equal(tooEarly.columns.length,0);
});
test('strict time modes omit hidden controls, reject malformed/future ranges and enforce report permissions',()=>{
    const f={...time.defaultReportFilter('cash'),mode:'all',from:'invalid',firstDay:'invalid'};const q=time.reportQuery(f,'cash');assert.ok(!('from'in q));assert.ok(!('firstDay'in q));assert.equal(run('cash',f).rows.length,4);
    for(const patch of [{cutoff:'2026-02-31T12:00'},{mode:'range',from:'2026-12-05T01:00',to:'2026-12-04T01:00'},{mode:'range',from:'2026-12-06T01:00',to:'2026-12-07T01:00'},{mode:'period',firstDay:'2026-02-31'},{site:['1','2']}])assert.throws(()=>run('cash',patch));
    assert.throws(()=>run('cash',{site:'2'},fixture(),{...actor,sites:['1']}));assert.throws(()=>run('debt',{},fixture(),{...actor,customers:false}));
    assert.throws(()=>run('revenue',{},fixture(),{...actor,sales:false}));
});
test('export captures all filtered rows, escapes formulas, preserves numeric signs/precision and hashes actual UTF-8 bytes',async()=>{
    const capture=engine.captureReport(fixture(),'collections',time.defaultReportFilter('collections'),actor);
    capture.result.rows[0].cells[0]={text:'formula',raw:' \t=HYPERLINK("bad")'};
    capture.result.rows[1].cells[0]={text:'quote',raw:'a,"b"\nc'};
    const artifact=await csv(capture);assert.equal(artifact.rows,5);assert.deepEqual([...artifact.bytes.slice(0,3)],[239,187,191]);
    const body=new TextDecoder().decode(artifact.bytes);assert.match(body,/' \t=HYPERLINK\(""bad""\)/);assert.match(body,/a,""b""\nc/);assert.match(body,/"-200000"/);assert.doesNotMatch(body,/'-200000/);
    assert.equal(artifact.sha256,createHash('sha256').update(artifact.bytes).digest('hex'));
    capture.result.rows=Array.from({length:20001},(_,i)=>({id:String(i),cells:[]}));await assert.rejects(()=>csv(capture),/20.000/);
});
test('frozen export detects relevant changes and permission loss, but ignores unrelated scopes',()=>{
    const world=fixture(),filter={...time.defaultReportFilter('revenue'),site:'1'},capture=engine.captureReport(world,'revenue',filter,actor);
    const frozen=JSON.stringify(capture);world.trades[2].gross=M(999999);assert.doesNotThrow(()=>engine.guardReportCapture(capture,world,actor));
    world.trades[0].gross=M(3000000);assert.throws(()=>engine.guardReportCapture(capture,world,actor),/Số liệu đã thay đổi/);assert.equal(JSON.stringify(capture),frozen);
    assert.throws(()=>engine.guardReportCapture(capture,world,{...actor,export:false}),/quyền/);assert.throws(()=>engine.guardReportCapture(capture,world,{...actor,id:'another'}),/quyền/);
});
test('handoff activity export uses the actual ST-064 source instead of the report-cohort fixture',()=>{
    const f={...time.defaultReportFilter('handoffs'),mode:'range'};
    const capture=engine.captureReport(fixture(),'handoffs',f,actor,'handoff-activity');assert.deepEqual(capture.result.rows.map(r=>r.id),['BN-0412-01','QD-0412-01']);
    assert.equal(capture.result.rows[0].cells[8].raw,'200000');assert.doesNotMatch(JSON.stringify(capture.result),/8\.500\.000|BG-0412-02/);
});
test('all nine home/financial/time/export routes render dedicated screens and preserve query navigation',async()=>{
    const {createCrmRouter}=await vite.ssrLoadModule('/resources/js/ui/router.ts');const router=createCrmRouter(createMemoryHistory());
    for(const id of ['ST-033','ST-052','ST-053','ST-054','ST-055','ST-056','ST-089','ST-062','ST-063']){
        await router.push({name:id});const r=router.currentRoute.value;assert.equal(r.meta.ready,true);assert.equal(r.meta.navigationId,'ST-033');
        const html=await renderToString(createSSRApp(r.matched.at(-1).components.default).use(router));assert.doesNotMatch(html,/Màn hình đang chờ triển khai/);
        assert.match(html,id==='ST-033'?/Báo cáo &amp; Tổng hợp toàn chợ/:id==='ST-062'?/Xuất CSV Báo cáo/:id==='ST-063'?/Bộ chọn thời gian 4 chế độ/:/Báo cáo Tài chính/);
    }
    await router.push({name:'ST-053',query:{customer:'co-ba',mode:'all'}});const first=router.currentRoute.value.fullPath;await router.push({name:'ST-054',query:{site:'1'}});router.back();await new Promise(r=>setTimeout(r,0));assert.equal(router.currentRoute.value.fullPath,first);
});
