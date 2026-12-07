import test from 'node:test';
import assert from 'node:assert/strict';
import {createServer} from 'vite';
import {fileURLToPath} from 'node:url';
import {createMemoryHistory} from 'vue-router';
import {createSSRApp,createRenderer,ssrContextKey,nextTick} from 'vue';
import {renderToString} from '@vue/server-renderer';

test('five Stitch sales/returns frames preserve historical financial facts and guarded preview actions',async t=>{
    const vite=await createServer({configFile:fileURLToPath(new URL('../../vite.ui.config.ts',import.meta.url)),server:{middlewareMode:true,hmr:false},logLevel:'error'});
    try {
        const d=await vite.ssrLoadModule('/resources/js/ui/sales.ts'),f=await vite.ssrLoadModule('/resources/js/ui/fixtures/sales.ts'),state=await vite.ssrLoadModule('/resources/js/ui/sales-review.ts');
        const {createCrmRouter}=await vite.ssrLoadModule('/resources/js/ui/router.ts'),{dismissToast}=await vite.ssrLoadModule('/resources/js/ui/state.ts');
        const actor=f.salesActor,order=f.salesOrders.find(row=>row.code==='DH-0512-18'),old=f.salesOrders.find(row=>row.code==='DH-0112-04'),claim=f.refundCases.find(row=>row.code==='HD-0512-04');
        const date='2026-12-08T04:00:00Z',M=d.moneyOf;
        const base={site:'all',kind:'all',status:'all',from:'2026-12-04',to:'2026-12-04',query:''};
        await t.test('all 142 example orders reconcile the four Stitch KPIs from complete filtered data',()=>{
            const rows=d.filterSales(f.salesOrders,base),sum=d.salesSummary(rows);
            assert.equal(rows.length,142);assert.deepEqual(rows.slice(0,3).map(row=>row.code),['DH-0512-18','DH-0512-19','DH-0512-17']);
            assert.deepEqual(sum,{count:142,wholesale:98,retail:44,total:M(84650000),cash:M(52400000),debt:M(32250000),grams:4820500,cancelled:2});
            assert.ok(d.filterSales(f.salesOrders,{...base,query:'chi lan'}).every(row=>row.customer==='Chị Lan'));
            assert.ok(d.filterSales(f.salesOrders,{...base,site:'3',kind:'wholesale',status:'cancelled'}).every(row=>row.siteId==='3'&&row.kind==='wholesale'&&row.status==='cancelled'));
            assert.equal(d.filterSales(f.salesOrders,{...base,from:'2026-11-30',to:'2026-11-30'})[0].code,old.code);
            for(const text of ['2026-02-30','2026-13-01','invalid'])assert.equal(d.validSalesDate(text),false);
        });
        await t.test('money and prices keep exact decimal products, zero and Vietnamese separators without float drift',()=>{
            assert.equal(d.parseSalesPrice('16.500'),'165000000');assert.equal(d.parseSalesPrice('16.500,2500'),'165002500');assert.equal(d.parseSalesPrice('0'),'0');
            assert.equal(d.salesPriceInput('165002500'),'16.500,25');assert.equal(d.salesPrice('165000000'),'16.500đ');
            assert.equal(d.saleLineMoney({grams:1,returned:0,originalPrice:'1'}),'1');assert.equal(d.salesMoney('1'),'0,0000001đ');assert.equal(d.salesMoney('-1'),'−0,0000001đ');
            for(const price of ['', '-1','NaN','1e6','16.50','1,00000','00'])assert.throws(()=>d.parseSalesPrice(price),/Nhập giá/);
            assert.equal(d.salesMoney(M(0)),'0đ');
        });
        await t.test('automatic returns use frozen same-customer/site debt snapshots; legacy splits are never recalculated',()=>{
            for(const row of f.refundCases.filter(row=>row.type==='automatic')) {
                const source=f.salesOrders.find(order=>order.code===row.orderCode);assert.ok(source);assert.equal(source.siteId,row.siteId);assert.equal(source.customerId,row.customerId);
                assert.equal(d.moneySum(source.lines.map(line=>(BigInt(line.originalPrice)*BigInt(line.returned)).toString())),row.value);
                assert.equal(row.credit,(BigInt(row.value)<BigInt(row.debtBefore)?BigInt(row.value):BigInt(row.debtBefore)).toString());
                assert.equal(d.moneySum([row.credit,row.refund]),row.value);assert.equal(d.moneyDifference(row.debtBefore,row.credit),row.debtAfter);
                assert.ok(BigInt(d.refundRemaining(row))>=0n);
            }
            const first=f.refundCases[0];assert.equal(d.refundPaid(first),M(20000));assert.equal(d.refundRemaining(first),M(30000));
            const legacy=f.refundCases.find(row=>row.type==='legacy');assert.equal(legacy.debtBefore,null);assert.equal(legacy.credit,M(100000));assert.match(d.legacyApprovalBlock(legacy,actor),/chỉ xem/);
        });
        await t.test('reversing an eligible order keeps the original invoice and creates a pending unpaid refund obligation once',()=>{
            const before=d.salesSnapshot(f.salesOrders),result=d.reverseSale(f.salesOrders,f.refundCases,order.code,d.salesSnapshot(order),true,'Khách hủy chuyến nhận',actor,date);
            assert.equal(result.row.status,'cancelled');assert.deepEqual(result.row.lines,order.lines);assert.equal(result.debtCancelled,M(1450000));assert.deepEqual(result.restored,[{lot:'SS-041226-001',grams:100000},{lot:'CR-041226-001',grams:50000}]);
            assert.equal(result.claim.refund,M(1000000));assert.equal(result.claim.status,'pending');assert.equal(d.refundPaid(result.claim),M(0));assert.equal(d.refundRemaining(result.claim),M(1000000));assert.equal(d.salesSnapshot(f.salesOrders),before);
            assert.throws(()=>d.reverseSale(result.rows,result.cases,order.code,d.salesSnapshot(result.row),true,'Lặp',actor,date),/đã hủy/);
        });
        await t.test('closed source shifts, partial returns, stale snapshots, missing acknowledgement and revoked scope block reversal',()=>{
            const reverse=(row,ack=true,snapshot=d.salesSnapshot(row),who=actor)=>d.reverseSale([row],f.refundCases,row.code,snapshot,ack,'Lý do thử',who,date);
            assert.throws(()=>reverse({...order,originalShiftOpen:false}),/Ca bán gốc đã đóng/);
            assert.throws(()=>reverse({...order,lines:order.lines.map((line,i)=>({...line,returned:i?0:1000}))}),/trả hàng/);
            assert.throws(()=>reverse({...order,cashKnown:false}),/chưa được xác minh/);assert.throws(()=>reverse(order,false),/chưa giao/);assert.throws(()=>reverse(order,true,'stale'),/thay đổi/);assert.throws(()=>reverse(order,true,d.salesSnapshot(order),{...actor,sites:['2']}),/quyền/);
        });
        await t.test('old inventory-only order correction affects eligible kg and records history without overwriting original prices or returned value',()=>{
            const review=d.buildPriceCorrection(old,[{id:old.lines[0].id,value:'16.500'}],'Chốt giá sỉ',actor);
            assert.equal(review.before,M(2160000));assert.equal(review.after,M(1980000));assert.equal(review.difference,M(-180000));
            const result=d.applyPriceCorrection(f.salesOrders,review,actor,date),changed=result.rows.find(row=>row.code===old.code);
            assert.equal(changed.lines[0].originalPrice,old.lines[0].originalPrice);assert.equal(changed.lines[0].currentPrice,'165000000');assert.equal(changed.lines[0].grams,120000);assert.equal(result.history.reason,'Chốt giá sỉ');
            assert.throws(()=>d.applyPriceCorrection(result.rows,review,actor,date),/thay đổi/);
            const partial={...old,lines:old.lines.map(line=>({...line,returned:20000}))};const p=d.buildPriceCorrection(partial,[{id:partial.lines[0].id,value:'16.500'}],'Sửa kg còn lại',actor);assert.equal(p.lines[0].grams,100000);assert.equal(p.after,M(2010000));assert.equal(p.difference,M(-150000));
        });
        await t.test('cash-period orders, after-freeze sources, invalid prices and changed review content cannot correct prices',()=>{
            assert.throws(()=>d.buildPriceCorrection(order,[],'Lý do',actor),/ca quản lý kho/);
            assert.throws(()=>d.buildPriceCorrection({...old,beforeFreeze:false},[],'Lý do',actor),/đóng băng/);
            assert.throws(()=>d.buildPriceCorrection(old,[{id:old.lines[0].id,value:'-1'}],'Lý do',actor),error=>error.field==='price-'+old.lines[0].id);
            const review=d.buildPriceCorrection(old,[{id:old.lines[0].id,value:'0'}],'Giá 0 có căn cứ',actor);assert.equal(review.after,M(0));
            assert.throws(()=>d.applyPriceCorrection(f.salesOrders,{...review,after:M(1)},actor,date),/không còn hợp lệ/);
            assert.throws(()=>d.applyPriceCorrection(f.salesOrders,review,{...actor,correctPrice:false},date),/quyền/);
        });
        await t.test('legacy cancellation approval conserves verified money, never marks it paid and cannot approve automatic or missing facts',()=>{
            const input={credit:'0',refund:'180.000',note:'Căn cứ của sạp gốc'},before=d.salesSnapshot(f.refundCases);
            const rows=d.approveCancelledSale(f.refundCases,claim.code,d.salesSnapshot(claim),input,actor,date),updated=rows.find(row=>row.code===claim.code);
            assert.equal(updated.status,'approved');assert.equal(d.refundPaid(updated),M(0));assert.equal(d.refundRemaining(updated),M(180000));assert.equal(d.salesSnapshot(f.refundCases),before);
            assert.throws(()=>d.approveCancelledSale(rows,claim.code,d.salesSnapshot(updated),input,actor,date),/đã chốt/);
            assert.throws(()=>d.approveCancelledSale(f.refundCases,claim.code,d.salesSnapshot(claim),{...input,refund:'179.000'},actor,date),/bằng số tiền/);
            for(const row of f.refundCases.filter(row=>row.type!=='cancellation'||row.collected===null))assert.throws(()=>d.approveCancelledSale(f.refundCases,row.code,d.salesSnapshot(row),input,actor,date),/chỉ xem|Chưa xác minh/);
        });
        const router=createCrmRouter(createMemoryHistory()),render=async path=>{await router.push(path);return renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router));};
        await t.test('five routes render their actual Stitch layouts and preserve document/customer/site links and sidebar context',async()=>{
            const list=await render('/sales');assert.ok(list.includes('142 đơn'));assert.ok(list.includes('84.650.000đ'));assert.ok(list.includes('4.820,5 kg'));assert.ok(list.includes('/sales/reversal?code=DH-0512-18'));assert.ok(list.includes('/customers/details/customer-42?site=1'));
            const returns=await render('/returns');assert.ok(returns.includes('30.000đ'));assert.ok(returns.includes('PC-0512-01'));assert.ok(returns.includes('Snapshot')||returns.includes('snapshot'));assert.ok(returns.includes('Trả hàng &amp; Cấn nợ (4)'));assert.doesNotMatch(returns,/Xác nhận chi|Duyệt trả hàng/);
            assert.ok((await render('/returns?tab=legacy&code=TH-0112-09')).includes('LEGACY_MANUAL_SPLIT'));
            assert.ok((await render('/sales/reversal')).includes('Xác nhận toàn bộ hàng'));assert.equal(router.currentRoute.value.meta.navigationId,'ST-024');
            assert.ok((await render('/sales/price-correction')).includes('1.980.000đ'));assert.equal(router.currentRoute.value.meta.navigationId,'ST-024');
            assert.ok((await render('/sales/legacy-review')).includes('Duyệt tài chính'));assert.equal(router.currentRoute.value.meta.navigationId,'ST-014');
            for(const url of ['/sales?code=UNKNOWN','/returns?code=UNKNOWN','/sales/reversal?code=UNKNOWN','/sales/price-correction?code=UNKNOWN','/sales/legacy-review?code=UNKNOWN'])assert.ok((await render(url)).includes('Không tìm thấy'));
            assert.ok((await render('/sales?from=2026-02-30')).includes('Bộ lọc không hợp lệ'));
            for(const url of ['/returns?tab=bad&code=TH-0512-01','/returns?site=999&code=TH-0512-01']){const invalid=await render(url);assert.ok(invalid.includes('Bộ lọc không hợp lệ'));assert.ok(!invalid.includes('Phiếu trả TH-0512-01'));}
            assert.ok((await render('/returns?site=2&code=TH-0512-01')).includes('nằm ngoài nhóm hoặc sạp đang lọc'));
            const unknown=await render('/returns?tab=cancellation&code=HD-0512-05');assert.ok(unknown.includes('Chưa xác định'));assert.ok(unknown.includes('Chưa đối soát'));
            const missing=await render('/sales/legacy-review?code=HD-0512-05');assert.match(missing,/id="legacy-refund"[^>]*value=""/);assert.ok(missing.includes('Chưa xác minh'));
        });
        await t.test('shell focuses new pages while query filters, tabs and selected records retain their control focus',async()=>{
            const {default:Shell}=await vite.ssrLoadModule('/resources/js/ui/App.vue');
            await router.push('/returns');
            const previous=globalThis.document;let focusCount=0;
            globalThis.document={title:'',getElementById:id=>{assert.equal(id,'crm-main');return {focus(){focusCount++;}};}};
            const renderer=createRenderer({createElement:()=>({}),createText:()=>({}),createComment:()=>({}),setText(){},setElementText(){},insert(){},remove(){},patchProp(){},parentNode:()=>null,nextSibling:()=>null});
            const app=renderer.createApp({setup(){Shell.setup({}, {expose(){}});return()=>null;}}).use(router).provide(ssrContextKey,{modules:new Set()});
            try {
                app.mount({});await nextTick();assert.equal(focusCount,1);
                await router.replace('/returns?tab=legacy');await nextTick();assert.equal(focusCount,1,'changing a tab must not move focus to main');
                await router.push('/sales');await nextTick();assert.equal(focusCount,2);
                await router.replace('/sales?q=chi');await nextTick();assert.equal(focusCount,2,'typing search text must keep focus in the search field');
                await router.replace('/sales?q=chi&code=DH-0512-18');await nextTick();assert.equal(focusCount,2);
                await router.push('/purchase-plans/details/PN-0312-01');await nextTick();assert.equal(focusCount,3);
                await router.push('/purchase-plans/details/PN-0512-05');await nextTick();assert.equal(focusCount,4,'a different document path is a page change');
            }finally {app.unmount();globalThis.document=previous;dismissToast();}
        });
        const mount=async(file,path)=>{await router.push(path);const{default:Screen}=await vite.ssrLoadModule('/resources/js/ui/screens/'+file);let ctx;const renderer=createRenderer({createElement:()=>({}),createText:()=>({}),createComment:()=>({}),setText(){},setElementText(){},insert(){},remove(){},patchProp(){},parentNode:()=>null,nextSibling:()=>null});const app=renderer.createApp({setup(){ctx=Screen.setup({}, {expose(){}});return()=>null;}}).use(router).provide(ssrContextKey,{modules:new Set()});app.mount({});return {ctx,app};};
        await t.test('price form freezes reviewed values, saves once and clears another document review',async()=>{
            const{ctx,app}=await mount('SalePriceCorrection.vue','/sales/price-correction');try{await ctx.review();assert.ok(ctx.reviewed.value);ctx.prices.value[old.lines[0].id]='999.999';await ctx.save();assert.equal(state.salePriceHistory.value[0].after,M(1980000));assert.equal(ctx.totalAfter.value,M(1980000),'the saved total remains visible after clearing the review');const count=state.salePriceHistory.value.length;await ctx.save();assert.equal(state.salePriceHistory.value.length,count);ctx.prices.value[old.lines[0].id]='17.000';await ctx.review();assert.ok(ctx.reviewed.value);await router.push('/sales/price-correction?code=UNKNOWN');assert.equal(ctx.reviewed.value,null);}finally{app.unmount();dismissToast();}
        });
        await t.test('reversal form requires acknowledgement, freezes its reason and exposes an unpaid result only after confirm',async()=>{
            const previous=globalThis.document;let focused='';globalThis.document={getElementById:id=>({focus(){focused=id;}})};const{ctx,app}=await mount('SaleReversal.vue','/sales/reversal');try{await ctx.review();assert.equal(ctx.reviewed.value,null);assert.equal(focused,'reverse-confirmation');ctx.confirmed.value=true;ctx.reason.value='Lý do đã xem';await ctx.review();ctx.reason.value='Không dùng lý do sửa sau xem lại';await ctx.save();const saved=state.saleRecords.value.find(row=>row.code===order.code);assert.equal(saved.reversal.reason,'Lý do đã xem');const refund=state.refundRecords.value.find(row=>row.code===saved.reversal.claim);assert.equal(d.refundPaid(refund),M(0));const count=state.refundRecords.value.length;await ctx.save();assert.equal(state.refundRecords.value.length,count);await router.push('/sales/reversal?code=UNKNOWN');assert.equal(ctx.reviewed.value,null);}finally{app.unmount();globalThis.document=previous;dismissToast();}
        });
        await t.test('approval form confirms exactly its reviewed split and keeps paid funds unchanged',async()=>{
            const{ctx,app}=await mount('SaleLegacyReview.vue','/sales/legacy-review');try{await ctx.review();assert.ok(ctx.reviewed.value);ctx.refund.value='999.999';await ctx.save();const saved=state.refundRecords.value.find(row=>row.code===claim.code);assert.equal(saved.refund,M(180000));assert.equal(saved.payments.length,0);const version=saved.version;await ctx.save();assert.equal(state.refundRecords.value.find(row=>row.code===claim.code).version,version);await router.push('/sales/legacy-review?code=TH-0112-09');assert.equal(ctx.reviewed.value,null);}finally{app.unmount();dismissToast();}
        });
    }finally{await vite.close();}
});
