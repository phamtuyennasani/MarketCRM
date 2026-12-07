import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createMemoryHistory } from 'vue-router';
import { createSSRApp, createRenderer, nextTick, ssrContextKey } from 'vue';
import { renderToString } from '@vue/server-renderer';

test('six Stitch receipt frames keep source facts, financial previews and approval stages separate', async t => {
    const vite = await createServer({configFile:fileURLToPath(new URL('../../vite.ui.config.ts',import.meta.url)),server:{middlewareMode:true,hmr:false},logLevel:'error'});
    try {
        const d = await vite.ssrLoadModule('/resources/js/ui/receipt-corrections.ts'), f = await vite.ssrLoadModule('/resources/js/ui/fixtures/receipts.ts'), state = await vite.ssrLoadModule('/resources/js/ui/receipt-review.ts');
        const {moneyOf:M} = await vite.ssrLoadModule('/resources/js/ui/sales.ts'), {dismissToast} = await vite.ssrLoadModule('/resources/js/ui/state.ts');
        const actor = f.receiptActor, code = 'PT-0512-08', date = '2026-12-08T05:00:00Z';
        const amount = {kind:'amount',given:'1.800.000',change:'500.000',reason:'Đếm nhầm mệnh giá',evidence:'Biên bản đối chiếu tại Sạp 1'};
        const customer = {kind:'customer',allocationId:code+'-collection-1',targetAccountId:'co-ba-1',reason:'Chọn nhầm khách',evidence:'Xác nhận của hai khách tại sạp'};
        const makePending = (world,input=amount,source=code) => {const preview=d.previewReceiptCorrection(world,source,input,actor);const draft=d.createReceiptDraft(world,preview,actor,date);return d.sendReceiptCorrection(draft,draft.requests.at(-1).id,actor);};
        const approve = world => {const row=world.requests.at(-1);return d.decideReceiptCorrection(world,row.id,row.version,'approve','Đã đối chiếu',actor,date);};
        await t.test('17 actual receipt fixtures reconcile the four source KPIs across all rows, with liabilities excluded',()=>{
            const world=f.receiptFixture(),rows=world.receipts.filter(row=>row.businessDate==='2026-12-04');
            assert.deepEqual(d.receiptSummary(rows),{collected:M(18400000),paid:M(620000),difference:M(17780000),collections:14,refunds:3,pendingProof:1});
            assert.deepEqual(rows.slice(0,3).map(row=>row.code),[code,'PC-0512-01','PT-0512-07']);
            assert.equal(d.receiptSummary(rows.filter(row=>row.kind==='return-refund')).collections,0);
            const after=approve(makePending(f.receiptFixture(1300000),customer));
            assert.equal(d.receiptSummary(after.receipts.filter(row=>row.businessDate==='2026-12-04')).paid,M(620000),'new refund obligation is not a cash payout');
        });
        await t.test('amount correction previews 1.5m to 1.3m; sending changes no debt, funds or original source',()=>{
            const world=f.receiptFixture(),before=JSON.stringify(world),p=d.previewReceiptCorrection(world,code,amount,actor);
            assert.equal(p.retainedAfter,M(1300000));assert.equal(p.effects[0].after,M(4450000));assert.equal(p.cashDelta,M(-200000));assert.equal(p.refund,M(0));
            const pending=makePending(world);assert.equal(JSON.stringify(pending.receipts),JSON.stringify(world.receipts));assert.equal(JSON.stringify(pending.accounts),JSON.stringify(world.accounts));assert.equal(JSON.stringify(pending.funds),JSON.stringify(world.funds));assert.equal(JSON.stringify(world),before);
            const after=approve(pending),receipt=after.receipts.find(row=>row.code===code);
            assert.deepEqual(receipt.original,world.receipts[0].original);assert.equal(receipt.effective.retained,M(1300000));assert.equal(after.accounts[0].debt,M(4450000));assert.equal(after.funds[0].balance,M(9800000));
            assert.throws(()=>d.decideReceiptCorrection(after,after.requests[0].id,after.requests[0].version,'approve','Lặp',actor,date),/đã có quyết định/);
        });
        await t.test('closed original cash stays unchanged while an open processing session is still required',()=>{
            const world=f.receiptFixture(),input={...amount,given:'400.000',change:'0'};
            const p=d.previewReceiptCorrection(world,'PT-0312-02',input,actor);assert.equal(p.cashIfOpen,M(-100000));assert.equal(p.cashDelta,M(0));assert.equal(p.fundDelta,M(0));
            const after=approve(makePending(world,input,'PT-0312-02'));assert.deepEqual(after.funds,world.funds);assert.equal(after.accounts[0].debt,M(4350000));
            const closed=d.cloneReceiptState(world);closed.funds[0].state='closed';assert.throws(()=>d.previewReceiptCorrection(closed,'PT-0312-02',input,actor),/đang mở/);
        });
        await t.test('bank-source correction preserves its channel and never changes cash funds',()=>{
            const world=f.receiptFixture(),p=d.previewReceiptCorrection(world,'PT-0512-07',{...amount,given:'4.000.000',change:'0'},actor);
            assert.equal(p.cashDelta,M(0));assert.equal(p.fundDelta,M(-200000));
            const after=approve(makePending(world,{...amount,given:'4.000.000',change:'0'},'PT-0512-07'));
            assert.equal(after.funds.find(row=>row.id==='bank-2').balance,M(19800000));assert.equal(after.funds[0].balance,world.funds[0].balance);assert.equal(after.receipts[2].fundId,'bank-2');
        });
        await t.test('customer reassignment restores wrong debt and applies at most the right customer debt at the same site',()=>{
            const enough=f.receiptFixture(),p=d.previewReceiptCorrection(enough,code,customer,actor);
            assert.deepEqual(p.effects.map(row=>row.after),[M(5750000),M(1600000)]);assert.equal(p.collection,M(1500000));assert.equal(p.refund,M(0));assert.equal(p.cashDelta,M(0));
            const partial=f.receiptFixture(1300000),after=approve(makePending(partial,customer)),request=after.requests[0];
            assert.deepEqual(request.decision.preview.effects.map(row=>row.after),[M(5750000),M(0)]);assert.equal(request.result.remaining,M(200000));assert.equal(request.result.paid,M(0));assert.ok(request.result.obligation);assert.deepEqual(after.funds,partial.funds);assert.equal(after.receipts[0].original.retained,M(1500000));
        });
        await t.test('no manual split, same-customer, cross-site, uninitialized or sale-payment customer changes',()=>{
            const world=f.receiptFixture();
            for(const target of ['lan-1','bep-2','unknown-1','missing'])assert.throws(()=>d.previewReceiptCorrection(world,code,{...customer,targetAccountId:target},actor),/khác khách|đúng sạp/);
            assert.throws(()=>d.previewReceiptCorrection(world,code,{...customer,given:'1.000.000'},actor),/chỉ sửa/);
            assert.throws(()=>d.previewReceiptCorrection(world,'PT-SALE-DEMO',customer,actor),/chỉ xem/);
            assert.throws(()=>d.previewReceiptCorrection(world,code,customer,{...actor,viewCustomers:false}),/quyền xem/);
        });
        await t.test('exact amounts distinguish zero, blank and invalid change; amount correction can create an unpaid refund',()=>{
            const world=f.receiptFixture();assert.equal(d.receiptAmount('0','given'),M(0));assert.equal(d.receiptMoney(d.receiptAmount('1.000,0001','given')),'1.000,0001đ');
            for(const given of ['', '-1','NaN','1e6','1,00000'])assert.throws(()=>d.previewReceiptCorrection(world,code,{...amount,given},actor),/không âm/);
            assert.throws(()=>d.previewReceiptCorrection(world,code,{...amount,change:'2.000.000'},actor),/không được vượt/);
            assert.throws(()=>d.previewReceiptCorrection(world,code,{...amount,given:'2.000.000'},actor),/chưa thay đổi/);
            const p=d.previewReceiptCorrection(world,code,{...amount,given:'6.500.000',change:'500.000'},actor);assert.equal(p.collection,M(5750000));assert.equal(p.refund,M(250000));assert.equal(p.effects[0].after,M(0));
            const zero=d.previewReceiptCorrection(world,code,{...amount,given:'0',change:'0'},actor);assert.equal(zero.retainedAfter,M(0));assert.equal(zero.effects[0].after,M(5750000));
        });
        await t.test('unknown or insufficient funds, locked/counting sessions, finance readiness and permission block before mutation',()=>{
            for(const alter of [w=>w.funds[0].balance=null,w=>w.funds[0].balance=M(100000),w=>w.funds[0].reserved=M(9900000),w=>w.funds[0].state='counting',w=>w.sites[0].finance=false,w=>w.sites[0].ready=false]){const world=f.receiptFixture();alter(world);const before=JSON.stringify(world);assert.throws(()=>d.previewReceiptCorrection(world,code,amount,actor));assert.equal(JSON.stringify(world),before);}
            assert.throws(()=>d.previewReceiptCorrection(f.receiptFixture(),code,amount,{...actor,request:false}),/quyền/);
            const pending=makePending(f.receiptFixture()),request=pending.requests[0];assert.throws(()=>d.decideReceiptCorrection(pending,request.id,request.version,'approve','Lý do',{...actor,approve:false},date),/quyền/);
        });
        await t.test('relevant source drift and tampered previews block approval; refreshed preview preserves submitted facts',()=>{
            let world=makePending(f.receiptFixture(),customer),request=world.requests[0];world.accounts.find(row=>row.id==='co-ba-1').debt=M(1300000);world.accounts.find(row=>row.id==='co-ba-1').version++;
            assert.equal(d.receiptPreviewStale(world,request.submitted,actor),true);const before=JSON.stringify(world);
            assert.throws(()=>approve(world),/đã thay đổi/);assert.equal(JSON.stringify(world),before);
            world=d.refreshReceiptCorrection(world,request.id,actor,date);request=world.requests[0];assert.equal(request.submitted.refund,M(0));assert.equal(request.latest.refund,M(200000));
            const changed=d.cloneReceiptState(world);changed.requests[0].latest.effects[0].after=M(0);assert.throws(()=>approve(changed),/đã thay đổi/);
            const after=approve(world);assert.equal(after.requests[0].result.remaining,M(200000));
        });
        await t.test('rejection requires a reason and preserves every financial fact; version and duplicate guards hold',()=>{
            const pending=makePending(f.receiptFixture()),request=pending.requests[0];
            assert.throws(()=>d.decideReceiptCorrection(pending,request.id,request.version,'reject','',actor,date),/Nhập lý do/);
            assert.throws(()=>d.decideReceiptCorrection(pending,request.id,request.version-1,'approve','Xác nhận',actor,date),/thay đổi/);
            const after=d.decideReceiptCorrection(pending,request.id,request.version,'reject','Căn cứ chưa đủ',actor,date);assert.equal(after.requests[0].status,'rejected');assert.deepEqual(after.receipts,pending.receipts);assert.deepEqual(after.accounts,pending.accounts);assert.deepEqual(after.funds,pending.funds);
            assert.throws(()=>d.sendReceiptCorrection(pending,request.id,actor),/chưa gửi/);
        });
        const {createCrmRouter}=await vite.ssrLoadModule('/resources/js/ui/router.ts'),router=createCrmRouter(createMemoryHistory());
        const render=async path=>{await router.push(path);const route=router.currentRoute.value;const html=await renderToString(createSSRApp(route.matched.at(-1).components.default).use(router));return {html,route};};
        await t.test('six real routes render their distinct forms and source layouts without premature approved results',async()=>{
            const list=await render('/receipts');assert.ok(list.html.includes('18.400.000đ'));assert.ok(list.html.includes('620.000đ'));assert.ok(list.html.includes('17.780.000đ'));assert.ok(list.html.includes('/receipts/corrections/amount?'));assert.ok(list.html.includes('Số tiền thu gốc'));
            for(const [path,text] of [['/receipts/corrections/amount','Thực giữ mới'],['/receipts/corrections/customer/edit','Khách hàng đúng tại cùng Sạp'],['/receipts/corrections/review','1.300.000đ'],['/receipts/corrections/customer','1.600.000đ'],['/receipts/corrections/customer-refund','200.000đ']]){const result=await render(path);assert.ok(result.html.includes(text),path);assert.equal(result.route.meta.navigationId,'ST-025');assert.equal(result.route.meta.ready,true);if(!path.endsWith('/amount')&&!path.endsWith('/edit'))assert.ok(result.html.includes('Kết quả chỉ xuất hiện sau'));}
            for(const path of ['/receipts?code=UNKNOWN','/receipts/corrections/amount?code=UNKNOWN','/receipts/corrections/customer/edit?code=UNKNOWN','/receipts/corrections/review?request=UNKNOWN','/receipts/corrections/review?code=UNKNOWN'])assert.ok((await render(path)).html.includes('Không tìm thấy'));
            assert.ok((await render('/receipts?from=2026-02-30')).html.includes('không hợp lệ'));
        });
        await t.test('a bank receipt review shows its own fund delta without presenting it as a cash change',async()=>{
            const before=JSON.stringify(state.receiptWorlds.value.standard.funds);
            const request=state.prepareReceiptDraft('standard','PT-0512-07',{...amount,given:'4.000.000',change:'0'});
            const result=await render('/receipts/corrections/review?context=standard&code=PT-0512-07&request='+request.id);
            assert.ok(result.html.includes('Ảnh hưởng nguồn chuyển khoản'));
            assert.ok(result.html.includes('−200.000đ'));
            assert.ok(result.html.includes('Không thay đổi quỹ tiền mặt.'));
            assert.equal(JSON.stringify(state.receiptWorlds.value.standard.funds),before);
        });
        await t.test('isolated Stitch example C never rewrites standard example B account balances',()=>{
            assert.equal(state.receiptWorlds.value.standard.accounts.find(row=>row.id==='co-ba-1').debt,M(3100000));assert.equal(state.receiptWorlds.value.refund.accounts.find(row=>row.id==='co-ba-1').debt,M(1300000));
        });
        await t.test('review component freezes approval reason, applies once and discards confirmation on route changes',async()=>{
            const {default:Screen}=await vite.ssrLoadModule('/resources/js/ui/screens/ReceiptCorrectionReview.vue');await router.push('/receipts/corrections/review');
            const previousDocument=globalThis.document;globalThis.document={getElementById:()=>null};let ctx;const renderer=createRenderer({createElement:()=>({}),createText:()=>({}),createComment:()=>({}),setText(){},setElementText(){},insert(){},remove(){},patchProp(){},parentNode:()=>null,nextSibling:()=>null});
            const app=renderer.createApp({setup(){ctx=Screen.setup({}, {expose(){}});return()=>null;}}).use(router).provide(ssrContextKey,{modules:new Set()});app.mount({});
            try{const before=JSON.stringify(state.receiptWorlds.value.standard.accounts);await ctx.send();assert.equal(JSON.stringify(state.receiptWorlds.value.standard.accounts),before);ctx.decisionNote.value='';await ctx.reviewDecision('approve');assert.equal(ctx.field.value,'decision');ctx.decisionNote.value='Lý do đã xem';await ctx.reviewDecision('approve');assert.equal(ctx.field.value,'');assert.equal(ctx.error.value,'');assert.ok(ctx.confirmation.value);ctx.decisionNote.value='Không dùng';await ctx.saveDecision();assert.equal(ctx.request.value.decision.note,'Lý do đã xem');assert.equal(ctx.decisionDisplay.value,'Lý do đã xem');assert.equal(ctx.request.value.result.paid,M(0));const version=ctx.request.value.version;await ctx.saveDecision();assert.equal(ctx.request.value.version,version);await router.push('/receipts/corrections/customer?request=UNKNOWN');await nextTick();assert.equal(ctx.confirmation.value,null);assert.equal(ctx.request.value,undefined);}finally{app.unmount();globalThis.document=previousDocument;dismissToast();}
        });
    } finally { await vite.close(); }
});
