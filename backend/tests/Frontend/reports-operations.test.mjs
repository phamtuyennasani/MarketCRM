import test, { before, after } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createSSRApp, createRenderer, nextTick, ssrContextKey } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createMemoryHistory } from 'vue-router';
let vite,fixture,actor,time,engine,csv;
before(async()=>{
    vite=await createServer({configFile:fileURLToPath(new URL('../../vite.ui.config.ts',import.meta.url)),server:{middlewareMode:true,hmr:false},logLevel:'error'});
    ({reportFixture:fixture,reportActor:actor}=await vite.ssrLoadModule('/resources/js/ui/fixtures/reports.ts'));
    time=await vite.ssrLoadModule('/resources/js/ui/report-time.ts');engine=await vite.ssrLoadModule('/resources/js/ui/report-engine.ts');({buildReportCsv:csv}=await vite.ssrLoadModule('/resources/js/ui/report-export.ts'));
});
after(async()=>{await vite.close();});
const run=(kind,patch={},world=fixture(),who=actor)=>engine.queryReport(world,kind,{...time.defaultReportFilter(kind),...patch},who);
test('six operation reports reconcile the approved source quantities, sales, known costs and independent legacy losses',()=>{
    const overview=run('overview');assert.equal(overview.kpis[0].text,'18 đơn');assert.equal(overview.kpis[1].text,'245 kg · 4.550.000đ');assert.equal(overview.kpis[2].text,'274 / 40 kg');assert.equal(overview.kpis[3].text,'3 / 5 sạp');assert.equal(overview.kpis[4].text,'2.940.000đ / 1.610.000đ');
    const stock=run('stock');assert.equal(stock.rows.length,3);assert.equal(stock.kpis[2].text,'314 kg');assert.deepEqual(stock.rows.map(r=>r.cells[8].raw),['114','160','40']);
    const sales=run('sales');assert.equal(sales.kpis.length,6);assert.equal(sales.kpis[0].text,'18 đơn');assert.equal(sales.kpis[5].text,'4.550.000đ');
    const costs=run('costs');assert.equal(costs.kpis[0].text,'2.940.000đ');assert.equal(costs.kpis[2].text,'Chưa xác định');assert.match(costs.kpis[2].detail,/3.288.000đ/);assert.match(costs.kpis[3].detail,/96.000đ/);assert.equal(costs.kpis[4].text,'87,3%');
    const losses=run('losses');assert.deepEqual(losses.kpis.map(k=>k.text),['10 kg','4 kg','120.000đ','4 kg']);assert.equal(losses.complete,false);
    const legacy=run('legacy');assert.deepEqual(legacy.kpis.map(k=>k.text),['3 phiếu','180 kg','165 kg','5 kg','0 kg','-10 kg / 0 kg']);assert.match(legacy.notes[0],/không tạo/);
});
test('sales and stock dimensions stay independent within overview and cost reports',()=>{
    const seller=run('overview',{seller:'be-hai'});assert.equal(seller.kpis[1].text,'165 kg · 3.150.000đ');assert.equal(seller.kpis[2].text,'274 / 40 kg');
    const hold=run('overview',{condition:'HOLD'});assert.equal(hold.kpis[1].text,'245 kg · 4.550.000đ');assert.equal(hold.kpis[2].text,'0 / 40 kg');assert.equal(hold.kpis[4].text,'2.940.000đ / 1.610.000đ');
    const day=run('overview',{firstDay:'2026-12-03'});assert.equal(day.kpis[0].text,'0 đơn');assert.equal(day.kpis[2].text,'274 / 40 kg');assert.equal(day.kpis[3].text,'Chưa xác định');
    const product=run('overview',{product:'ct'});assert.equal(product.kpis[1].text,'85 kg · 1.650.000đ');assert.equal(product.kpis[2].text,'114 / 0 kg');
    const supplier=run('overview',{supplier:'da-lat'});assert.equal(supplier.kpis[1].text,'80 kg · 1.400.000đ');assert.equal(supplier.kpis[2].text,'0 / 40 kg');
    const sold=run('overview',{lot:'LOT-KT-SOLD-02'});assert.equal(sold.kpis[1].text,'80 kg · 1.400.000đ');assert.equal(sold.kpis[2].text,'0 / 0 kg');
});
test('changing stock from only moves activity into opening, preserving the ending quantity',()=>{
    const original=run('stock'),later=run('stock',{stockFrom:'2026-12-04T13:30'});
    assert.deepEqual(later.rows.map(r=>r.cells[8].raw),original.rows.map(r=>r.cells[8].raw));
    assert.deepEqual(later.rows.map(r=>r.cells[2].raw),['112','160','48']);assert.equal(later.rows[0].cells[3].raw,'0');assert.equal(later.rows[0].cells[7].raw,'2');
    assert.equal(run('overview',{stockFrom:'2026-12-04T13:30'}).kpis[1].text,'245 kg · 4.550.000đ');
});
test('bootstrap and each movement class reconcile explicitly without adding legacy loss to inventory again',()=>{
    const world=fixture(),lot=world.stock[0],at='2026-12-04T15:00:00+07:00';
    for(const [kind,grams] of [['sale-reversal',1000],['count-compensation',-200],['condition',300],['condition',-500],['legacy',800],['legacy',-1000],['opening',2000]])lot.movements.push({code:'TEST-'+lot.movements.length,kind,grams,at});
    const stock=run('stock',{},world);assert.ok(stock.columns.includes('Tồn đầu ghi sổ'));assert.equal(stock.rows[0].cells[9].raw,'116.4');
    const detail=stock.inventoryDetails[0];assert.equal(detail.rows.find(r=>r.id==='sale-reversal').cells[1].raw,'1');assert.equal(detail.rows.find(r=>r.id==='count-compensation').cells[1].raw,'-0.2');assert.equal(detail.rows.find(r=>r.id==='net').cells[1].raw,'16.4');
    const wide=run('stock',{stockFrom:'2026-12-03T00:00'});assert.equal(wide.rows[0].cells[2].raw,'0');assert.equal(wide.rows[0].cells[3].raw,'100');assert.equal(wide.rows[0].cells[9].raw,'114');
    assert.equal(run('stock').kpis[2].text,'314 kg','shipping loss was already outside the site lot, not deducted twice');
});
test('data cutoff and cost cutoff are independent; version ties and explicit zero stay exact',()=>{
    const earlier=run('costs',{costCutoff:'2026-12-04T05:30'});assert.equal(earlier.kpis[0].text,'2.770.000đ');assert.equal(earlier.rows[0].cells[2].raw,'114');assert.equal(earlier.rows[0].cells[3].raw,'10000');
    const data=run('stock',{cutoff:'2026-12-04T10:00'});assert.equal(data.kpis[2].text,'400 kg');
    const world=fixture();world.stock[0].prices.push({code:'FREE-v3',at:'2026-12-04T06:15:00+07:00',unit:'0',version:3});
    const zero=run('costs',{},world);assert.equal(zero.rows[0].cells[3].raw,'0');assert.equal(zero.rows[0].cells[5].raw,'0');assert.match(zero.rows[0].cells[4].text,/v3/);
    world.stock[0].prices.push({code:'PRECISE-v4',at:'2026-12-04T06:15:00+07:00',unit:'123456789',version:4});
    const precise=run('overview',{},world);assert.equal(precise.rows[0].cells[4].raw,'1049382.7065');
});
test('a missing price for current stock does not erase a known price for a different sold lot',()=>{
    const world=fixture();assert.equal(run('costs',{},world).kpis[0].text,'2.940.000đ');
    world.trades[2].costs=[];const missing=run('overview',{},world);assert.match(missing.kpis[4].text,/Chưa xác định/);assert.equal(missing.rows[2].cells[4].raw,'Chưa xác định');
    world.trades[2].costs=[{at:'2026-12-04T05:00:00+07:00',code:'ZERO',unit:'0',version:1}];assert.equal(run('overview',{},world).rows[2].cells[4].raw,'0');
});
test('missing costs redact every cost column, KPI and version vector without blocking quantities or sales',()=>{
    const noCost={...actor,costs:false},overview=run('overview',{},fixture(),noCost);
    assert.equal(overview.columns.length,4);assert.equal(overview.kpis.length,4);assert.doesNotMatch(JSON.stringify(overview),/GV-CT|GV-KT|120000000|Phiên giá|Giá vốn bán|Lãi gộp/);
    const losses=run('losses',{},fixture(),noCost);assert.equal(losses.columns.length,5);assert.equal(losses.kpis.length,2);assert.doesNotMatch(JSON.stringify(losses),/Đơn giá vốn|Phiên giá|120000000/);
    assert.throws(()=>run('costs',{},fixture(),noCost),/quyền/);
    assert.equal(run('sales',{},fixture(),{...actor,stock:false}).rows.length,3);
    assert.equal(run('stock',{},fixture(),{...actor,sales:false,customers:false,costs:false}).kpis[2].text,'314 kg');
});
test('hidden filters and clocks do not influence other report families or their URLs',()=>{
    const stock=run('stock',{mode:'invalid',seller:'unknown',customer:'unknown',firstDay:'invalid',costCutoff:'invalid'},fixture(),{...actor,customers:false});assert.equal(stock.kpis[2].text,'314 kg');
    const sales=run('sales',{stockFrom:'invalid',condition:'invalid',costCutoff:'invalid'});assert.equal(sales.kpis[5].text,'4.550.000đ');
    const stockQuery=time.reportQuery({...time.defaultReportFilter('stock'),mode:'period',seller:'be-hai'},'stock');assert.ok(!('mode'in stockQuery));assert.ok(!('firstDay'in stockQuery));assert.ok(!('seller'in stockQuery));assert.ok(!('costCutoff'in stockQuery));
    const salesQuery=time.reportQuery(time.defaultReportFilter('sales'),'sales');assert.ok(!('stockFrom'in salesQuery));assert.ok(!('condition'in salesQuery));
    assert.throws(()=>run('stock',{stockFrom:'2026-12-05T00:00'}),/trước hoặc bằng/);assert.throws(()=>run('overview',{basis:'original'}),/không hợp lệ/);
});
test('legacy history is read-only, conserves quantity, requires both endpoints and never infers shipping loss',()=>{
    assert.equal(run('legacy',{supplier:'htx'}).rows.length,1);assert.equal(run('legacy',{condition:'HOLD'}).rows.length,3);
    assert.equal(run('legacy',{site:'1'}).rows.length,3,'both incoming and outgoing records relate to the selected site');
    assert.throws(()=>run('legacy',{},fixture(),{...actor,sites:['1']}),/hai sạp/);
    const source=fixture();source.legacy[0].missing=1000;assert.throws(()=>run('legacy',{},source),/không khớp|Đang/); // terminal record cannot silently hide inconsistent travel
});
test('period closing progress and loss prefixes are evaluated at the selected data cutoff',()=>{
    assert.equal(run('overview',{cutoff:'2026-12-04T12:00'}).kpis[3].text,'0 / 5 sạp');
    const early=run('losses',{cutoff:'2026-12-04T12:00'});assert.equal(early.kpis[0].text,'0 kg');assert.equal(early.kpis[1].text,'0 kg');
    const later=run('losses',{stockFrom:'2026-12-04T13:00'});assert.equal(later.kpis[0].text,'10 kg');assert.equal(later.kpis[1].text,'0 kg');
    const unknown=fixture();unknown.stock[0].legacyLosses=undefined;assert.throws(()=>run('losses',{},unknown),/Thiếu mốc/);assert.equal(run('stock',{},unknown).kpis[2].text,'314 kg');
});
test('operation export detects price/ledger changes at the selected clocks and keeps the old capture immutable',async()=>{
    const world=fixture(),filter=time.defaultReportFilter('costs'),capture=engine.captureReport(world,'costs',filter,actor),frozen=JSON.stringify(capture);
    world.stock[0].prices.push({at:'2026-12-05T10:00:00+07:00',unit:'9990000',version:3,code:'FUTURE'});assert.doesNotThrow(()=>engine.guardReportCapture(capture,world,actor));
    world.stock[0].prices.push({at:'2026-12-04T10:00:00+07:00',unit:'9990000',version:4,code:'NEW-RELEVANT'});assert.throws(()=>engine.guardReportCapture(capture,world,actor),/Số liệu đã thay đổi/);assert.equal(JSON.stringify(capture),frozen);
    assert.throws(()=>engine.guardReportCapture(capture,world,{...actor,costs:false}),/quyền/);
    const stockCapture=engine.captureReport(fixture(),'stock',time.defaultReportFilter('stock'),actor),artifact=await csv(stockCapture);assert.equal(artifact.rows,3);assert.match(new TextDecoder().decode(artifact.bytes),/"114"/);
});
test('six routes render distinct Stitch structures, scoped drilldowns and complete CSV beyond the visible page',async()=>{
    const {createCrmRouter}=await vite.ssrLoadModule('/resources/js/ui/router.ts'),state=await vite.ssrLoadModule('/resources/js/ui/report-review.ts'),router=createCrmRouter(createMemoryHistory());
    for(const id of ['ST-048','ST-057','ST-058','ST-059','ST-060','ST-061']){
        await router.push({name:id});const r=router.currentRoute.value;assert.equal(r.meta.ready,true);assert.equal(r.meta.navigationId,'ST-033');
        const html=await renderToString(createSSRApp(r.matched.at(-1).components.default).use(router));assert.match(html,/Báo cáo Vận hành/);assert.doesNotMatch(html,/đang chờ triển khai/);
        if(id==='ST-059')assert.match(html,/Tồn trước mốc từ/);if(id==='ST-061')assert.doesNotMatch(html,/Tạo điều chuyển|Xác nhận nhận hàng/);
    }
    await router.push({name:'ST-059',query:{detail:'UNKNOWN'}});let html=await renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));assert.match(html,/Lô chi tiết không thuộc phạm vi/);assert.doesNotMatch(html,/Chi tiết biến động lô · Sạp 1/);
    const world=fixture();world.stock=Array.from({length:23},(_,i)=>({...structuredClone(world.stock[0]),id:'LOT-TEST-'+i,movements:[]}));state.reportWorld.value=world;
    await router.push({name:'ST-059'});const {default:Screen}=await vite.ssrLoadModule('/resources/js/ui/screens/OperationalReport.vue');let screen;
    const renderer=createRenderer({createElement:()=>({}),createText:()=>({}),createComment:()=>({}),setText(){},setElementText(){},insert(){},remove(){},patchProp(){},parentNode:()=>null,nextSibling:()=>null});
    const app=renderer.createApp({setup(){screen=Screen.setup({},{expose(){}});return()=>null;}}).use(router).provide(ssrContextKey,{modules:new Set()});app.mount({});
    try{
        await router.push({name:'ST-061',query:{site:'1'}});await nextTick();assert.ok(screen.lots.value.some(lot=>lot.id==='LOT-CR-01'),'incoming historical lot is selectable at destination');await router.push({name:'ST-059'});await nextTick();
        assert.equal(screen.rows.value.length,8);assert.equal(screen.result.value.rows.length,23);const capture=screen.capture.value,artifact=await csv(capture);assert.equal(artifact.rows,23);
        const before=capture.id;await router.push({name:'ST-059',query:{page:'2',detail:'lot:1:LOT-TEST-10'}});await nextTick();assert.equal(screen.capture.value.id,before,'pagination and details keep the original capture');assert.equal(screen.detail.value.id,'lot:1:LOT-TEST-10');
    }finally{app.unmount();state.reportWorld.value=fixture();}
});
