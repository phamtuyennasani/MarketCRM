<script setup lang="ts">
import { computed, shallowRef, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import UiSelect from '../components/UiSelect.vue';
import UiDialog from '../components/UiDialog.vue';
import ReportTimeFields from '../components/ReportTimeFields.vue';
import ReportDataTable from '../components/ReportDataTable.vue';
import ReportRecordView from '../components/ReportRecordView.vue';
import { reportSites, reportCustomers, reportPeople } from '../fixtures/reports';
import { reportNames, reportRoutes, financialKinds, readReportFilter, reportQuery, reportMoment, type ReportKind, type ReportFilter } from '../report-time';
import { captureReport, guardReportCapture } from '../report-engine';
import { reportWorld, currentReportActor, rememberReport } from '../report-review';
import type { ReportCapture } from '../report-types';

const route=useRoute(),router=useRouter();
const kind=computed<ReportKind>(()=>financialKinds.find(kind=>reportRoutes[kind]===route.name)??'revenue');
const filter=computed(()=>readReportFilter(route.query,kind.value));
const capture=shallowRef<ReportCapture|null>(null),error=shallowRef('');
const query=computed(()=>reportQuery(filter.value,kind.value));
const sites=computed(()=>reportSites.filter(site=>site.id==='all'||currentReportActor.value.sites.includes(site.id)));
const people=[{id:'all',label:'Tất cả'},...reportPeople],customers=[{id:'all',label:'Tất cả'},...reportCustomers];
watch(()=>JSON.stringify([kind.value,query.value,route.query.refresh]),()=>{
    try{capture.value=captureReport(reportWorld.value,kind.value,filter.value,currentReportActor.value);rememberReport(capture.value);error.value='';}
    catch(e){capture.value=null;error.value=e instanceof Error?e.message:'Không thể đọc báo cáo.';}
},{immediate:true});
const result=computed(()=>capture.value?.result);
const stale=computed(()=>{if(!capture.value)return '';try{guardReportCapture(capture.value,reportWorld.value,currentReportActor.value);return '';}catch(e){return e instanceof Error?e.message:'Cần mở lại báo cáo.';}});
const pages=computed(()=>Math.max(1,Math.ceil((result.value?.rows.length??0)/8)));
const page=computed(()=>Math.max(1,Math.min(pages.value,typeof route.query.page==='string'?Math.floor(Number(route.query.page))||1:1)));
const rows=computed(()=>result.value?.rows.slice((page.value-1)*8,page.value*8)??[]);
const record=computed(()=>typeof route.query.record==='string'?result.value?.records.find(item=>item.id===route.query.record):undefined);
const hasRecord=computed(()=>route.query.record!==undefined);
function update(patch:Partial<ReportFilter>){router.replace({name:reportRoutes[kind.value],query:reportQuery({...filter.value,...patch},kind.value)});}
function closeRecord(){router.replace({name:reportRoutes[kind.value],query:{...query.value,page:route.query.page}});}
function movePage(value:number){router.replace({name:reportRoutes[kind.value],query:{...query.value,page:String(value)}});}
</script>
<template><main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main rp-ui rp-financial">
    <header class="rp-heading dash-reveal"><div><h1>Báo cáo Tài chính · {{ reportNames[kind] }}</h1><p>Báo cáo chỉ đọc theo phạm vi sạp được phân quyền. Số liệu hiệu lực bao gồm điều chỉnh đã duyệt tính đến mốc dữ liệu.</p></div><div class="rp-actions"><RouterLink class="rp-button" :to="{name:'ST-057',query:reportQuery({...filter,basis:'effective'},'overview')}">Sang Vận hành<span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></RouterLink><RouterLink v-if="capture&&result?.columns.length&&!error" class="rp-button rp-button--primary" :to="{name:'ST-062',query:{capture:capture.id}}"><span class="material-symbols-outlined" aria-hidden="true">download</span>Xuất CSV</RouterLink><button v-else type="button" class="rp-button" disabled>Xuất CSV</button></div></header>
    <section class="rp-card rp-filter-card dash-reveal dash-delay-1" aria-label="Bộ lọc báo cáo tài chính"><header class="rp-section-heading"><nav class="rp-tabs" aria-label="Nhóm báo cáo tài chính"><RouterLink v-for="item in financialKinds" :key="item" :to="{name:reportRoutes[item],query:reportQuery(filter,item)}" :class="{'is-active':kind===item}" :aria-current="kind===item?'page':undefined">{{ reportNames[item] }}</RouterLink></nav><div class="rp-basis" role="group" aria-label="Cơ sở số liệu"><button v-for="basis in (['original','effective'] as const)" :key="basis" type="button" :class="{'is-active':filter.basis===basis}" :aria-pressed="filter.basis===basis" @click="update({basis})">{{ basis==='original'?'Số gốc':'Hiệu lực' }}</button></div></header>
        <ReportTimeFields :filter="filter" :sites="sites" :invalid="!!error" @update="update"><div v-if="['revenue','collections'].includes(kind)" class="rp-field"><label for="report-seller">Người bán</label><UiSelect id="report-seller" :model-value="filter.seller" :options="people" label="Người bán" floating @update:model-value="update({seller:$event})" /></div><div v-if="kind==='collections'" class="rp-field"><label for="report-collector">Người thu</label><UiSelect id="report-collector" :model-value="filter.collector" :options="people" label="Người thu" floating @update:model-value="update({collector:$event})" /></div><div v-if="['revenue','collections','debt','refunds'].includes(kind)&&currentReportActor.customers" class="rp-field"><label for="report-customer">Khách hàng</label><UiSelect id="report-customer" :model-value="filter.customer" :options="customers" label="Khách hàng" floating @update:model-value="update({customer:$event})" /></div></ReportTimeFields>
    </section>
    <p v-if="error" class="rp-notice rp-notice--error" role="status">{{ error }}</p>
    <section v-if="result" class="rp-card rp-data dash-reveal dash-delay-2" aria-label="Số liệu báo cáo">
        <nav v-if="kind==='handoffs'" class="rp-tabs rp-subtabs" aria-label="Phạm vi bàn giao"><span class="is-active">Bàn giao phát sinh trong khoảng</span><RouterLink :to="{name:'ST-064',query}">Hoạt động trong khoảng (của bàn giao cũ)</RouterLink></nav>
        <p v-if="stale&&result.columns.length" class="rp-notice rp-notice--error" role="status">{{ stale }} <RouterLink class="rp-text-link" :to="{name:reportRoutes[kind],query:{...query,refresh:String(Date.now())}}">Làm mới báo cáo →</RouterLink></p>
        <template v-if="kind==='refunds'"><p v-for="note in result.notes" :key="note" class="rp-notice">{{ note }}</p></template>
        <div v-if="result.kpis.length" class="rp-kpis" :style="{'--rp-kpis':result.kpis.length}"><article v-for="kpi in result.kpis" :key="kpi.label"><small>{{ kpi.label }}</small><strong :class="kpi.tone?'rp-'+kpi.tone:''">{{ kpi.text }}</strong><p v-if="kpi.detail">{{ kpi.detail }}</p></article></div>
        <template v-if="kind!=='refunds'"><p v-for="note in result.notes" :key="note" class="rp-notice">{{ note }}</p></template>
        <ReportDataTable v-if="result.columns.length" :columns="result.columns" :rows="rows" :route-name="reportRoutes[kind]" :query="query" />
        <footer v-if="result.columns.length" class="rp-pagination"><span>Hiển thị {{ result.rows.length?(page-1)*8+1:0 }}–{{ Math.min(page*8,result.rows.length) }} / {{ result.rows.length }} dòng</span><nav class="rp-actions" aria-label="Phân trang báo cáo"><button type="button" class="rp-button rp-button--small" :disabled="page===1" @click="movePage(page-1)"><span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>Trước</button><span>Trang {{ page }} / {{ pages }}</span><button type="button" class="rp-button rp-button--small" :disabled="page===pages" @click="movePage(page+1)">Sau<span class="material-symbols-outlined" aria-hidden="true">chevron_right</span></button></nav></footer>
    </section><p class="rp-demo">Dữ liệu minh họa · Mốc {{ reportMoment(filter.cutoff) }} · Chưa nối backend.</p>
    <UiDialog :open="hasRecord" title="Chứng từ nguồn tại mốc báo cáo" id="report-record-dialog" @close="closeRecord"><ReportRecordView v-if="record" :record="record" /><p v-else class="rp-notice" role="status">Chứng từ không thuộc tập dữ liệu đang xem. Không tự mở chứng từ khác.</p><p class="rp-demo">Nguồn của snapshot báo cáo này · Chỉ xem, không ghi nhận lại.</p></UiDialog>
</main></template>
