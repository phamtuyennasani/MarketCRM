<script setup lang="ts">
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { reportRoutes, reportNames, readReportFilter, reportQuery } from '../report-time';
import { captureReport, guardReportCapture } from '../report-engine';
import { buildReportCsv, type ReportArtifact } from '../report-export';
import { reportWorld, currentReportActor, reportCaptures, rememberReport } from '../report-review';
import { reportMoment } from '../report-time';
import { notify } from '../state';
import type { ReportCapture } from '../report-types';
const route=useRoute(),capture=shallowRef<ReportCapture|null>(null),artifact=shallowRef<ReportArtifact|null>(null),busy=ref(false),error=ref('');
let generation=0,objectUrl='';
function revoke(){if(objectUrl){URL.revokeObjectURL(objectUrl);objectUrl='';}}
watch(()=>JSON.stringify([route.query.capture,route.query.report]),()=>{
    generation++;revoke();artifact.value=null;busy.value=false;error.value='';
    if(route.query.capture!==undefined){capture.value=typeof route.query.capture==='string'?reportCaptures.value.get(route.query.capture)??null:null;if(!capture.value)error.value='Bản báo cáo không còn trong phiên. Mở lại báo cáo để tạo bản mới.';}
    else {try{if(route.query.report!==undefined&&route.query.report!=='handoff-activity')throw new Error('Loại báo cáo xuất không hợp lệ.');capture.value=captureReport(reportWorld.value,route.query.report==='handoff-activity'?'handoffs':'refunds',readReportFilter(route.query,route.query.report==='handoff-activity'?'handoffs':'refunds'),currentReportActor.value,route.query.report==='handoff-activity'?'handoff-activity':undefined);rememberReport(capture.value);}catch(e){capture.value=null;error.value=e instanceof Error?e.message:'Không thể mở báo cáo.';}}
    if(capture.value)void run();
},{immediate:true});
const blocked=computed(()=>{if(!capture.value)return error.value||'Chưa có bản báo cáo để xuất.';try{guardReportCapture(capture.value,reportWorld.value,currentReportActor.value);return '';}catch(e){return e instanceof Error?e.message:'Không thể xác minh bản dữ liệu.';}});
const back=computed(()=>({name:capture.value?.source==='handoff-activity'?'ST-064':reportRoutes[capture.value?.kind??'refunds'],query:capture.value?{...reportQuery(capture.value.filter,capture.value.kind),refresh:String(generation)}:{}}));
async function run(){
    const selected=capture.value;if(!selected||busy.value)return;const version=++generation;busy.value=true;error.value='';artifact.value=null;
    try{guardReportCapture(selected,reportWorld.value,currentReportActor.value);const next=await buildReportCsv(selected);guardReportCapture(selected,reportWorld.value,currentReportActor.value);if(version===generation)artifact.value=next;}
    catch(e){if(version===generation)error.value=e instanceof Error?e.message:'Không thể xuất CSV.';}
    finally{if(version===generation)busy.value=false;}
}
function download(){
    if(!artifact.value||!capture.value||busy.value)return;
    try{guardReportCapture(capture.value,reportWorld.value,currentReportActor.value);if(artifact.value.captureId!==capture.value.id)throw new Error('Tệp không thuộc bản dữ liệu đang xem.');revoke();objectUrl=URL.createObjectURL(new Blob([new Uint8Array(artifact.value.bytes)],{type:artifact.value.mimeType}));const a=document.createElement('a');a.href=objectUrl;a.download=artifact.value.filename;a.click();notify('Đã tải CSV gồm toàn bộ '+artifact.value.rows+' dòng đã lọc.');}
    catch(e){error.value=e instanceof Error?e.message:'Không thể tải tệp.';notify(error.value,'error');}
}
onBeforeUnmount(()=>{generation++;revoke();});
</script>
<template><main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main rp-ui"><header class="rp-heading"><div><h1>Xuất CSV Báo cáo</h1><p>Xuất toàn bộ tập dữ liệu đã lọc theo quyền. Báo cáo cần làm mới nếu dữ liệu nguồn thay đổi sau khi mở.</p></div><RouterLink class="rp-button" :to="back"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Về Báo cáo {{ capture?.source==='handoff-activity'?'Hoạt động bàn giao':reportNames[capture?.kind??'refunds'] }}</RouterLink></header>
    <div class="rp-export-grid"><section class="rp-card"><header class="rp-section-heading"><h2>1. Trạng thái Đang xuất</h2><span class="rp-badge" :class="busy?'rp-warning':'rp-muted'">{{ busy?'Đang xử lý':'Đã xử lý' }}</span></header><p role="status">{{ busy?'Đang tổng hợp toàn bộ '+(capture?.result.rows.length??0)+' dòng theo bộ lọc hiện tại…':artifact?'Đã tổng hợp '+artifact.rows+' dòng trong bản dữ liệu đang xem.':'Chưa có tệp sẵn sàng.' }}</p><p v-if="capture" class="rp-muted">Mốc dữ liệu {{ reportMoment(capture.filter.cutoff) }} · {{ capture.filter.basis==='effective'?'Hiệu lực':'Số gốc' }}</p></section>
    <section class="rp-card rp-export-success"><header class="rp-section-heading"><h2>2. Trạng thái Thành công</h2><span class="rp-badge" :class="artifact&&!blocked?'rp-green':'rp-muted'">{{ artifact&&!blocked?'Sẵn sàng tải xuống':'Chưa sẵn sàng' }}</span></header><dl v-if="artifact" class="rp-file-meta"><div><dt>Tên file:</dt><dd>{{ artifact.filename }}</dd></div><div><dt>MIME:</dt><dd>{{ artifact.mimeType }}</dd></div><div><dt>Kích thước:</dt><dd>{{ (artifact.bytes.length/1024).toLocaleString('vi-VN',{maximumFractionDigits:2}) }} KB · {{ artifact.rows }} dòng</dd></div><div><dt>Mã kiểm tra (SHA-256):</dt><dd>{{ artifact.sha256 }}</dd></div></dl><p v-else class="rp-muted">Thông tin tệp xuất hiện khi tổng hợp thành công.</p><button type="button" class="rp-button rp-button--primary" :disabled="busy||!artifact||!!blocked" @click="download"><span class="material-symbols-outlined" aria-hidden="true">download</span>Tải xuống CSV</button></section>
    <section class="rp-card" :class="{'rp-export-error':error&&!blocked}"><header class="rp-section-heading"><h2>3. Trạng thái Lỗi xuất CSV</h2><span class="rp-badge" :class="error?'rp-red':'rp-muted'">{{ error?'Chưa thể xuất':'Không có lỗi' }}</span></header><p role="status">{{ error||'Nếu xuất tệp thất bại, có thể thử lại cùng bản dữ liệu khi vẫn còn hợp lệ.' }}</p><button type="button" class="rp-button" :disabled="busy||!!blocked||!capture" @click="run"><span class="material-symbols-outlined" aria-hidden="true">refresh</span>Thử xuất lại</button></section>
    <section class="rp-card" :class="{'rp-export-error':blocked}"><header class="rp-section-heading"><h2>4. Số liệu đã thay đổi</h2><span class="rp-badge" :class="blocked?'rp-red':'rp-green'">{{ blocked?'Chặn xuất bản cũ':'Bản dữ liệu còn khớp' }}</span></header><p role="status">{{ blocked||'Đã kiểm tra dữ liệu nguồn và quyền tại thời điểm xuất. Không tự thay bằng bản dữ liệu mới.' }}</p><button v-if="blocked" type="button" class="rp-button" disabled><span class="material-symbols-outlined" aria-hidden="true">lock</span>Xuất CSV (đã khóa)</button><RouterLink class="rp-button" :to="back"><span class="material-symbols-outlined" aria-hidden="true">refresh</span>Làm mới &amp; Xem báo cáo mới</RouterLink></section></div><p class="rp-demo">CSV UTF-8 BOM · Toàn bộ kết quả lọc, không chỉ trang đang xem · Tối đa20.000 dòng / 5MiB · Dữ liệu minh họa trong phiên.</p>
</main></template>
