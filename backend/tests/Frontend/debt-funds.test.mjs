import test, { after } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createSSRApp } from 'vue';
import { createMemoryHistory } from 'vue-router';
import { renderToString } from '@vue/server-renderer';
const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
after(() => vite.close());
const domain = await vite.ssrLoadModule('/resources/js/ui/debt-ledger.ts');
const { debtFixture, debtActor, fundFixture } = await vite.ssrLoadModule('/resources/js/ui/fixtures/debt-funds.ts');
const { moneyOf: M } = await vite.ssrLoadModule('/resources/js/ui/sales.ts');
const state = await vite.ssrLoadModule('/resources/js/ui/debt-fund-review.ts');
const input = changes => ({ kind:'opening',accountId:'chu-nam-1',code:'ND-DEMO-NEW',amount:'0',reason:'',evidence:'Đối chiếu sổ tay đã đóng băng.',...changes });
const adjustment = changes => input({ kind:'adjustment',accountId:'lan-1',code:'DCN-DEMO-NEW',amount:'-250.000',reason:'Sai lệch đối soát',...changes });
test('opening zero is initialized once, preserving source records, funds and other accounts', () => {
    const world = debtFixture(), original = JSON.stringify(world), funds = JSON.stringify(fundFixture);
    const review = domain.previewDebt(world,input(),debtActor);
    assert.equal(review.before,null);assert.equal(review.after,M(0));
    assert.equal(world.accounts.find(row=>row.id==='chu-nam-1').initialized,false);
    const posted = domain.postDebt(world,review,debtActor,'2026-12-08T06:00:00+07:00');
    assert.deepEqual(posted.accounts.find(row=>row.id==='chu-nam-1'),{...world.accounts.find(row=>row.id==='chu-nam-1'),initialized:true,opening:M(0),debt:M(0),version:2});
    assert.equal(posted.events.at(-1).source,'DB-0412-S1');
    assert.throws(()=>domain.postDebt(posted,review,debtActor),/khởi tạo/);
    assert.equal(JSON.stringify(world),original);assert.equal(JSON.stringify(fundFixture),funds);
    assert.deepEqual(posted.accounts.filter(row=>row.id!=='chu-nam-1'),world.accounts.filter(row=>row.id!=='chu-nam-1'));
});
test('opening blocks missing freeze, wrong scope, existing/unknown balance, duplicate and invalid evidence', () => {
    for (const change of [{amount:''},{amount:'-1'},{amount:'1.12345'},{code:'ND-0412-08'},{code:'bad code'},{evidence:''},{evidence:'x'.repeat(1001)},{accountId:'missing'},{accountId:'lan-1'}]) assert.throws(()=>domain.previewDebt(debtFixture(),input(change),debtActor));
    for (const mutation of [world=>{world.sites[0].frozen=null;},world=>{world.sites[0].basis=null;},world=>{world.sites[0].ready=false;},world=>{world.sites[0].finance=false;},world=>{world.accounts.find(row=>row.id==='chu-nam-1').debt=M(0);}]) { const world=debtFixture();mutation(world);assert.throws(()=>domain.previewDebt(world,input(),debtActor)); }
    assert.throws(()=>domain.previewDebt(debtFixture(),input(),{...debtActor,opening:false}));
    assert.throws(()=>domain.previewDebt(debtFixture(),input(),{...debtActor,sites:['2']}));
});
test('signed exact amounts keep decimal precision and enforce positive opening and nonzero adjustment', () => {
    assert.equal(domain.debtAmount('-250.000',true),M(-250000));
    assert.equal(domain.debtAmount('−12.000,1234',true),'-120001234000');
    assert.equal(domain.debtAmount('+12.000,1234',true),'120001234000');
    assert.equal(domain.debtAmount('0'),'0');
    for(const text of ['1e6','1,000,000','-+1','1.23','12.000,12345'])assert.throws(()=>domain.debtAmount(text,true));
    assert.throws(()=>domain.previewDebt(debtFixture(),adjustment({amount:'0'}),debtActor),/khác 0/);
    assert.throws(()=>domain.previewDebt(debtFixture(),adjustment({amount:'-4.250.001'}),debtActor),/nợ âm/);
});
test('adjustment creates a separate immutable event with debt before/after and never changes fund/source documents', () => {
    const world=debtFixture(),oldEvents=structuredClone(world.events),funds=structuredClone(fundFixture);
    const review=domain.previewDebt(world,adjustment(),debtActor);
    assert.equal(review.before,M(4250000));assert.equal(review.after,M(4000000));
    const posted=domain.postDebt(world,review,debtActor,'2026-12-08T06:00:00+07:00');
    assert.deepEqual(posted.events.slice(0,-1),oldEvents);
    assert.equal(posted.events.at(-1).amount,M(-250000));assert.equal(posted.events.at(-1).by,'Chú Tư');
    assert.equal(posted.accounts[0].debt,M(4000000));assert.equal(posted.accounts[0].opening,M(4450000));
    assert.deepEqual(fundFixture,funds);assert.throws(()=>domain.postDebt(posted,review,debtActor),/trùng/);
    for(const change of [{accountId:'chu-nam-1'},{reason:''},{evidence:''}])assert.throws(()=>domain.previewDebt(world,adjustment(change),debtActor));
    for(const actor of [{...debtActor,adjust:false},{...debtActor,sites:['2']}])assert.throws(()=>domain.previewDebt(world,adjustment(),actor));
    const closed=debtFixture();closed.sites[0].cashOpen=false;assert.throws(()=>domain.previewDebt(closed,adjustment(),debtActor),/đang mở/);
});
test('snapshot, permissions and all preview fields are checked again at confirmation', () => {
    const world=debtFixture(),review=domain.previewDebt(world,adjustment(),debtActor);
    for(const mutate of [w=>{w.accounts[0].debt=M(4200000);w.accounts[0].version++;},w=>{w.sites[0].cashOpen=false;},w=>{w.events.push({...w.events[0],code:'OTHER-DEMO'});}]) { const next=structuredClone(world);mutate(next);const before=JSON.stringify(next);assert.throws(()=>domain.postDebt(next,review,debtActor));assert.equal(JSON.stringify(next),before); }
    assert.throws(()=>domain.postDebt(world,{...review,after:M(1)},debtActor),/thay đổi/);
    assert.throws(()=>domain.postDebt(world,review,{...debtActor,adjust:false}));
});
test('source fund and debt fixtures reconcile at every known movement and distinguish unknown from zero', () => {
    const world=debtFixture();for(const row of world.events)assert.equal(BigInt(row.before)+BigInt(row.amount),BigInt(row.after));
    const entries=world.events.filter(row=>row.accountId==='lan-1');assert.equal(entries.at(-1).after,world.accounts[0].debt);
    const fund=fundFixture[0],chronological=[...fund.movements].reverse();let current=BigInt(fund.opening);for(const row of chronological){assert.equal(BigInt(row.before),current);current+=BigInt(row.amount);assert.equal(current,BigInt(row.after));}assert.equal(current,BigInt(fund.balance));
    const totals=state.fundTotals(fundFixture);assert.equal(totals.cash,M(46850000));assert.equal(totals.bank,M(28900000));assert.equal(totals.cashCount,6);assert.equal(totals.bankCount,2);
    assert.equal(state.fundTotals([{...fund,balance:null}]).cash,null);assert.equal(state.fundTotals([{...fund,balance:M(0)}]).cash,M(0));
    const activeAndClosed=[fund,{...fund,id:'old-source',state:'closed',balance:M(3000000)}];assert.equal(state.fundTotals(activeAndClosed).cash,fund.balance);assert.equal(state.fundTotals(activeAndClosed).cashCount,1);
});
test('receipt contexts preserve independent snapshots and approved corrections appear in debt/fund views only in that context', async () => {
    const { receiptWorlds,prepareReceiptDraft,sendReceiptDraft,decideReceiptDraft }=await vite.ssrLoadModule('/resources/js/ui/receipt-review.ts');
    const base=JSON.stringify(state.debtWorld.value),other=JSON.stringify(receiptWorlds.value.refund);
    const before=state.viewDebtWorld('standard').accounts[0].debt;
    const draft=prepareReceiptDraft('standard','PT-0512-08',{kind:'amount',given:'1.800.000',change:'500.000',reason:'Sửa minh họa',evidence:'Đối chiếu chứng từ nguồn'});
    assert.equal(state.viewDebtWorld('standard').accounts[0].debt,before);
    sendReceiptDraft('standard',draft.id);const pending=receiptWorlds.value.standard.requests.find(row=>row.id===draft.id);
    decideReceiptDraft('standard',draft.id,pending.version,'approve','Đã kiểm tra căn cứ');
    assert.equal(state.viewDebtWorld('standard').accounts[0].debt,M(4450000));
    const event=state.viewDebtWorld('standard').events.find(row=>row.code===draft.id);assert.equal(event.amount,M(200000));
    const fund=state.viewFunds('standard').find(row=>row.id==='cash-1');assert.equal(fund.balance,M(9800000));assert.equal(fund.movements.find(row=>row.code===draft.id).after,M(9800000));
    assert.equal(fund.opening,null);assert.equal(JSON.stringify(state.debtWorld.value),base);assert.equal(JSON.stringify(receiptWorlds.value.refund),other);
    assert.equal(state.financeContext('bogus'),null);
});
test('all four routes render their own Stitch layouts, parent navigation and explicit missing-context states', async () => {
    const {createCrmRouter}=await vite.ssrLoadModule('/resources/js/ui/router.ts');const router=createCrmRouter(createMemoryHistory());
    const render=()=>renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));
    for(const [path,id,text] of [['/cash-funds','ST-026','46.850.000đ'],['/debt-ledger','ST-030','Sổ nợ chi tiết'],['/debt-ledger/opening','ST-079','Biểu mẫu khởi tạo nợ đầu'],['/debt-ledger/adjustments/create','ST-080','Drawer điều chỉnh công nợ']]){await router.push(path);assert.equal(router.currentRoute.value.meta.ready,true);assert.equal(router.currentRoute.value.name,id);assert.ok((await render()).includes(text));if(['ST-079','ST-080'].includes(id))assert.equal(router.currentRoute.value.meta.navigationId,'ST-030');}
    await router.push('/debt-ledger?customer=missing&site=1');assert.match(await render(),/Không tìm thấy khách/);
    await router.push('/debt-ledger?customer=receipt-co-ba&site=1');assert.match(await render(),/Công nợ chưa được khởi tạo/);assert.doesNotMatch(await render(),/Lập bút toán đối soát/);
    await router.push('/cash-funds?fund=cash-1&site=2');assert.match(await render(),/Không tìm thấy nguồn tiền/);
    await router.push('/debt-ledger?context=bogus');assert.match(await render(),/Ngữ cảnh đối chiếu không hợp lệ/);
    await router.push('/debt-ledger/adjustments/create?customer=customer-42&site=1&context=standard');assert.match(await render(),/Dữ liệu từ Phiếu thu chỉ dùng đối chiếu/);assert.match(await render(),/disabled/);
    await router.push('/cash-funds?context=standard&fund=cash-1&site=1');assert.match(await render(),/9.800.000đ/);assert.doesNotMatch(await render(),/14.230.000đ/);
});
test('receipt links carry source code, site, fund and independent context through the actual rendered routers', async () => {
    const {createCrmRouter}=await vite.ssrLoadModule('/resources/js/ui/router.ts');const router=createCrmRouter(createMemoryHistory());
    const render=()=>renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));
    await router.push('/receipts?context=refund&site=2&code=PT-0512-07');
    const html=await render();
    const fundHref=html.match(/href="(\/cash-funds\?[^\"]+)"/)[1].replaceAll('&amp;','&');
    const debtHref=html.match(/href="(\/debt-ledger\?[^\"]+)"/)[1].replaceAll('&amp;','&');
    for(const href of [fundHref,debtHref]){const params=new URL(href,'http://localhost').searchParams;assert.equal(params.get('context'),'refund');assert.equal(params.get('code'),'PT-0512-07');assert.equal(params.get('site'),'2');}
    assert.equal(new URL(fundHref,'http://localhost').searchParams.get('fund'),'bank-2');
    await router.push(fundHref);const funds=await render();assert.match(funds,/20.000.000đ/);assert.doesNotMatch(funds,/28.900.000đ/);
    await router.push(debtHref);const debt=await render();assert.match(debt,/5.200.000đ/);assert.doesNotMatch(debt,/12.800.000đ/);
});
