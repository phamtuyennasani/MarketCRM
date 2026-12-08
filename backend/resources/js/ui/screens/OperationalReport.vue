<script setup lang="ts">
import { computed, shallowRef, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import UiSelect from '../components/UiSelect.vue';
import UiDialog from '../components/UiDialog.vue';
import OpeningMomentField from '../components/OpeningMomentField.vue';
import ReportTimeFields from '../components/ReportTimeFields.vue';
import ReportDataTable from '../components/ReportDataTable.vue';
import ReportRecordView from '../components/ReportRecordView.vue';
import { reportProducts, reportSuppliers, reportPeople, reportCustomers, reportSites } from '../fixtures/reports';
import { reportNames, reportRoutes, operationalKinds, salesFilterKinds, stockFilterKinds, costFilterKinds, reportDayOptions, readReportFilter, reportQuery, reportMoment, type ReportKind, type ReportFilter } from '../report-time';
import { reportWorld, currentReportActor, rememberReport } from '../report-review';
import { captureReport, guardReportCapture } from '../report-engine';
import { rptMoney } from '../report-common';
import type { ReportCapture } from '../report-types';
const route=useRoute(),router=useRouter();
const kind=computed<ReportKind>(()=>operationalKinds.find(k=>reportRoutes[k]===route.name)??'overview');
const filter=computed(()=>readReportFilter(route.query,kind.value));
const query=computed(()=>reportQuery(filter.value,kind.value));
const capture=shallowRef<ReportCapture|null>(null),error=shallowRef('');
watch(()=>JSON.stringify([kind.value,query.value,route.query.refresh]),()=>{
    try{capture.value=captureReport(reportWorld.value,kind.value,filter.value,currentReportActor.value);rememberReport(capture.value);error.value='';}
    catch(e){capture.value=null;error.value=e instanceof Error?e.message:'Không thể đọc báo cáo vận hành.';}
},{immediate:true});
const result=computed(()=>capture.value?.result);
const hasSales=computed(()=>salesFilterKinds.includes(kind.value)),hasStock=computed(()=>stockFilterKinds.includes(kind.value));
const hasCosts=computed(()=>currentReportActor.value.costs&&costFilterKinds.includes(kind.value));
const sites=computed(()=>reportSites.filter(s=>s.id==='all'||currentReportActor.value.sites.includes(s.id)));
const products=[{id:'all',label:'Tất cả sản phẩm'},...reportProducts],suppliers=[{id:'all',label:'Tất cả NCC'},...reportSuppliers];
const people=[{id:'all',label:'Tất cả'},...reportPeople],customers=[{id:'all',label:'Tất cả'},...reportCustomers];
const conditions=[{id:'all',label:'Tất cả (SELLABLE/HOLD)'},{id:'SELLABLE',label:'SELLABLE · Bán được'},{id:'HOLD',label:'HOLD · Tạm giữ'}];
const lots=computed(()=>{
    const world=reportWorld.value,allowed=(site:string)=>currentReportActor.value.sites.includes(site)&&(filter.value.site==='all'||site===filter.value.site);
    const selected=[...world.stock.filter(r=>allowed(r.site)).map(r=>r.id),...world.trades.filter(r=>allowed(r.site)).map(r=>r.lot),...world.legacy.filter(r=>currentReportActor.value.sites.includes(r.site)&&currentReportActor.value.sites.includes(r.destination)&&(filter.value.site==='all'||r.site===filter.value.site||r.destination===filter.value.site)).map(r=>r.lot)];
    return [{id:'all',label:'Tất cả lô'},...Array.from(new Set(selected)).map(id=>({id,label:id}))];
});
const periods=[...reportDayOptions,{id:'periods',label:'Khoảng ngày ca…'},{id:'range',label:'Khoảng ngày-giờ [Từ, Đến)…'},{id:'all',label:'Tất cả đến mốc dữ liệu'}];
const periodChoice=computed(()=>filter.value.mode==='period'?filter.value.firstDay:filter.value.mode);
function update(patch:Partial<ReportFilter>){router.replace({name:reportRoutes[kind.value],query:reportQuery({...filter.value,...patch},kind.value)});}
function choosePeriod(value:string){update(value==='periods'?{mode:'periods',firstDay:'2026-12-03',lastDay:'2026-12-04'}:value==='all'||value==='range'?{mode:value}:{mode:'period',firstDay:value});}
const stale=computed(()=>{if(!capture.value)return '';try{guardReportCapture(capture.value,reportWorld.value,currentReportActor.value);return '';}catch(e){return e instanceof Error?e.message:'Cần làm mới báo cáo.';}});
const pages=computed(()=>Math.max(1,Math.ceil((result.value?.rows.length??0)/8)));
const page=computed(()=>Math.max(1,Math.min(pages.value,typeof route.query.page==='string'?Math.floor(Number(route.query.page))||1:1)));
const rows=computed(()=>result.value?.rows.slice((page.value-1)*8,page.value*8)??[]);
function movePage(n:number){router.replace({name:reportRoutes[kind.value],query:{...query.value,page:String(n),detail:route.query.detail}});}
const detail=computed(()=>route.query.detail===undefined?result.value?.inventoryDetails?.[0]:typeof route.query.detail==='string'?result.value?.inventoryDetails?.find(d=>d.id===route.query.detail):undefined);
const record=computed(()=>typeof route.query.record==='string'?result.value?.records.find(r=>r.id===route.query.record):undefined);
function closeRecord(){router.replace({name:reportRoutes[kind.value],query:{...query.value,detail:route.query.detail,page:route.query.page}});}
const chart=computed(()=>{
    const rows=result.value?.chart??[],total=rows.reduce((n,row)=>n+(BigInt(row.value)<0n?-BigInt(row.value):BigInt(row.value)),0n);
    return rows.map(row=>{const n=BigInt(row.value),percent=total?Number((n<0n?-n:n)*10000n/total)/100:0;return{...row,negative:n<0n,percent};});
});
</script>
<template><main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main rp-ui rp-operational" :class="'rp-operations-'+kind">
    <header class="rp-heading dash-reveal"><div><h1>Báo cáo Vận hành · {{ reportNames[kind] }}</h1><p>Báo cáo chỉ đọc theo phạm vi sạp được phân quyền. Giá vốn chưa nhập hiển thị “Chưa xác định” (khác 0đ).</p></div><div class="rp-actions"><RouterLink class="rp-button" :to="{name:'ST-052',query:reportQuery(filter,'revenue')}"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Sang Tài chính</RouterLink><RouterLink v-if="capture" class="rp-button rp-button--primary" :to="{name:'ST-062',query:{capture:capture.id}}"><span class="material-symbols-outlined" aria-hidden="true">download</span>Xuất CSV</RouterLink><button v-else type="button" class="rp-button" disabled>Xuất CSV</button></div></header>
    <section class="rp-card rp-filter-card dash-reveal dash-delay-1" aria-label="Bộ lọc báo cáo vận hành"><nav class="rp-tabs" aria-label="Nhóm báo cáo vận hành"><RouterLink v-for="item in operationalKinds" :key="item" :to="{name:reportRoutes[item],query:reportQuery({...filter,basis:'effective'},item)}" :class="{'is-active':kind===item}" :aria-current="kind===item?'page':undefined">{{ reportNames[item] }}</RouterLink></nav>
        <div class="rp-op-filter-group"><strong>Bộ lọc chung &amp; Mốc thời gian</strong><div class="rp-op-shared"><div class="rp-field"><label for="op-site">Sạp</label><UiSelect id="op-site" :model-value="filter.site" :options="sites" label="Sạp báo cáo" floating @update:model-value="update({site:$event,lot:'all'})" /></div><div class="rp-field"><label for="op-product">Sản phẩm</label><UiSelect id="op-product" :model-value="filter.product" :options="products" label="Sản phẩm báo cáo" floating @update:model-value="update({product:$event})" /></div><div class="rp-field"><label for="op-lot">Lô hàng</label><UiSelect id="op-lot" :model-value="filter.lot" :options="lots" label="Lô báo cáo" floating @update:model-value="update({lot:$event})" /></div><div class="rp-field"><label for="op-supplier">Nhà cung cấp</label><UiSelect id="op-supplier" :model-value="filter.supplier" :options="suppliers" label="Nhà cung cấp báo cáo" floating @update:model-value="update({supplier:$event})" /></div><div class="rp-field"><label for="op-cutoff">Mốc dữ liệu</label><OpeningMomentField id="op-cutoff" :model-value="filter.cutoff" label="Mốc dữ liệu" :invalid="!!error" @update:model-value="update({cutoff:$event})" /></div><div class="rp-field"><label for="op-cost-cutoff">Mốc giá vốn{{ hasCosts?'':' (không áp dụng)' }}</label><OpeningMomentField id="op-cost-cutoff" :model-value="filter.costCutoff" label="Mốc giá vốn" :disabled="!hasCosts" :invalid="!!error&&hasCosts" @update:model-value="update({costCutoff:$event})" /></div></div></div>
        <div class="rp-op-groups" :class="{'rp-op-groups--one':!hasSales||!hasStock}"><section v-if="hasSales" class="rp-op-filter-group" aria-label="Nhóm lọc Bán hàng"><strong>Nhóm lọc Bán hàng (chỉ ảnh hưởng phần bán &amp; giá vốn bán)</strong><div class="rp-filter-fields"><div class="rp-field rp-field--day"><label for="op-period">Ngày ca / Khoảng ngày ca</label><UiSelect id="op-period" :model-value="periodChoice" :options="periods" label="Ngày ca bán hàng" floating @update:model-value="choosePeriod" /></div><div class="rp-field"><label for="op-seller">Người bán</label><UiSelect id="op-seller" :model-value="filter.seller" :options="people" label="Người bán" floating @update:model-value="update({seller:$event})" /></div><div v-if="currentReportActor.customers" class="rp-field"><label for="op-customer">Khách hàng</label><UiSelect id="op-customer" :model-value="filter.customer" :options="customers" label="Khách hàng" floating @update:model-value="update({customer:$event})" /></div></div><ReportTimeFields v-if="filter.mode==='periods'||filter.mode==='range'" :filter="filter" :sites="sites" extra-only :invalid="!!error" @update="update" /></section>
        <section v-if="hasStock" class="rp-op-filter-group" aria-label="Nhóm lọc Tồn kho"><strong>Nhóm lọc Tồn kho (chỉ ảnh hưởng phần tồn &amp; chuyển động kho)</strong><div class="rp-op-stock-fields"><div v-if="kind!=='legacy'" class="rp-field"><label for="op-condition">Tình trạng tồn</label><UiSelect id="op-condition" :model-value="filter.condition" :options="conditions" label="Tình trạng tồn" floating @update:model-value="update({condition:$event})" /></div><div class="rp-field"><label for="op-stock-from">Từ thời điểm (chỉ chuyển động kho)</label><OpeningMomentField id="op-stock-from" :model-value="filter.stockFrom" label="Từ thời điểm chuyển động kho" :invalid="!!error" @update:model-value="update({stockFrom:$event})" /></div></div></section></div>
        <div class="rp-op-chips"><span>Đang áp dụng:</span><span class="rp-badge">Mốc: {{ reportMoment(filter.cutoff) }}</span><span v-if="hasCosts" class="rp-badge">Mốc giá vốn: {{ reportMoment(filter.costCutoff) }}</span><span v-if="hasSales" class="rp-badge">{{ filter.mode==='all'?'Toàn bộ lịch sử bán':filter.mode==='range'?'Khoảng ngày-giờ':filter.mode==='periods'?'Khoảng ngày ca':'Ca ngày '+filter.firstDay.split('-').reverse().join('/') }}</span><span v-if="hasStock" class="rp-badge">Từ: {{ reportMoment(filter.stockFrom) }}</span><span v-if="kind==='legacy'" class="rp-badge">Chỉ đọc lịch sử · Không lọc tình trạng</span></div>
    </section>
    <p v-if="error" class="rp-notice rp-notice--error" role="status">{{ error }}</p>
    <section v-if="result" class="rp-card rp-op-data dash-reveal dash-delay-2" aria-label="Số liệu báo cáo vận hành"><p v-if="stale" class="rp-notice rp-notice--error" role="status">{{ stale }} <RouterLink class="rp-text-link" :to="{name:reportRoutes[kind],query:{...query,refresh:String(Date.now())}}">Làm mới →</RouterLink></p>
        <div class="rp-kpis" :style="{'--rp-kpis':result.kpis.length}"><article v-for="kpi in result.kpis" :key="kpi.label"><small>{{ kpi.label }}</small><strong :class="kpi.tone?'rp-'+kpi.tone:''">{{ kpi.text }}</strong><p v-if="kpi.detail">{{ kpi.detail }}</p></article></div>
        <section v-if="result.chart" class="rp-op-chart" aria-label="Tỷ trọng doanh thu thuần theo sạp"><h2>Tỷ trọng doanh thu thuần theo Sạp · Ngày ca đang chọn</h2><div v-for="row in chart" :key="row.label" class="rp-op-chart-row"><span>{{ row.label }}</span><div class="rp-op-chart-track" aria-hidden="true"><div :style="{transform:'scaleX('+row.percent/100+')'}" :class="{'is-negative':row.negative}"></div></div><strong>{{ rptMoney(row.value) }} ({{ row.percent.toLocaleString('vi-VN',{maximumFractionDigits:0}) }}%)</strong></div><p v-if="!chart.length" class="rp-muted">Không có doanh thu trong phạm vi.</p><p v-if="chart.some(r=>r.negative)" class="rp-muted">Thanh dùng tỷ trọng giá trị tuyệt đối; số tiền giữ nguyên dấu, bao gồm trả/đảo trong khoảng.</p></section>
        <ReportDataTable :columns="result.columns" :rows="rows" :route-name="reportRoutes[kind]" :query="query" />
        <section v-if="kind==='stock'&&detail" class="rp-op-detail" aria-label="Chi tiết biến động lô"><header><h2>Chi tiết biến động lô · {{ detail.label }}</h2><p>Khớp các nhóm biến động chỉ đọc; từ {{ reportMoment(filter.stockFrom) }} đến mốc {{ reportMoment(filter.cutoff) }}.</p></header><ReportDataTable :columns="['Khoản mục','Khối lượng','Chứng từ nguồn']" :rows="detail.rows" :route-name="reportRoutes[kind]" :query="{...query,detail:detail.id}" /></section><p v-else-if="kind==='stock'&&route.query.detail!==undefined" class="rp-notice" role="status">Lô chi tiết không thuộc phạm vi. Không tự mở lô khác.</p>
        <footer class="rp-pagination"><span>Hiển thị {{ result.rows.length?(page-1)*8+1:0 }}–{{ Math.min(page*8,result.rows.length) }} / {{ result.rows.length }} dòng</span><nav class="rp-actions" aria-label="Phân trang báo cáo vận hành"><button type="button" class="rp-button rp-button--small" :disabled="page===1" @click="movePage(page-1)">Trước</button><span>Trang {{ page }} / {{ pages }}</span><button type="button" class="rp-button rp-button--small" :disabled="page===pages" @click="movePage(page+1)">Sau</button></nav></footer><p v-for="note in result.notes" :key="note" class="rp-notice">{{ note }}</p>
    </section><p class="rp-demo">Dữ liệu minh họa trong phiên · Báo cáo chỉ đọc · Chưa nối backend.</p>
    <UiDialog :open="route.query.record!==undefined" title="Chứng từ nguồn tại mốc báo cáo" id="report-record-dialog" @close="closeRecord"><ReportRecordView v-if="record" :record="record" /><p v-else class="rp-notice">Chứng từ không thuộc snapshot đang xem. Không tự mở chứng từ khác.</p></UiDialog>
</main></template>
