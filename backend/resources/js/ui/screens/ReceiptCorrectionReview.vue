<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import UiDialog from '../components/UiDialog.vue';
import { receiptWorlds, prepareReceiptDraft, sendReceiptDraft, recheckReceiptDraft, decideReceiptDraft, type ReceiptContext } from '../receipt-review';
import { receiptActor } from '../fixtures/receipts';
import { latestReceiptPreview, receiptPreviewStale, receiptMoney, ReceiptError, cloneReceiptState, type ReceiptPreview } from '../receipt-corrections';
import { stockDate } from '../inventory';
import { moneyDifference } from '../sales';
import { notify } from '../state';

const route = useRoute(), router = useRouter();
const context = computed(() => String(route.query.context ?? (route.name === 'ST-040' ? 'refund' : 'standard')));
const world = computed(() => context.value === 'standard' || context.value === 'refund' ? receiptWorlds.value[context.value] : undefined);
const code = computed(() => String(route.query.code ?? 'PT-0512-08'));
const exampleId = ref(''), loadError = ref(''), error = ref(''), field = ref(''), decisionNote = ref('');
const confirmation = ref<{ id:string; version:number; decision:'approve'|'reject'; note:string; preview:ReceiptPreview } | null>(null);
const request = computed(() => world.value?.requests.find(row => row.id === String(route.query.request ?? exampleId.value) && row.code === code.value));
const decisionDisplay = computed({ get: () => request.value?.decision?.note ?? decisionNote.value, set: value => { decisionNote.value = value; } });
const preview = computed(() => request.value ? request.value.decision?.preview ?? latestReceiptPreview(request.value) : undefined);
const stale = computed(() => !!world.value && !!request.value && ['draft','pending'].includes(request.value.status) && receiptPreviewStale(world.value, latestReceiptPreview(request.value), receiptActor));
const amount = computed(() => preview.value?.kind === 'amount');
const hasRefund = computed(() => BigInt(preview.value?.refund ?? '0') > 0n);
const sourceFund = computed(() => world.value?.funds.find(fund => fund.id === world.value?.receipts.find(row=>row.code===code.value)?.fundId));
const sourceName = computed(() => preview.value?.sourceName ?? 'Khách hàng');
const targetName = computed(() => preview.value?.targetName.replace(/^Quán Ăn /,'') ?? 'Khách đúng');
const sourceEffect = computed(() => preview.value?.effects[0]);
const targetEffect = computed(() => preview.value?.effects.at(-1));
const resultEffects = computed(() => !amount.value && hasRefund.value ? [...(preview.value?.effects ?? [])].reverse() : preview.value?.effects ?? []);
const targetLatest = computed(() => world.value?.accounts.find(row => row.id === preview.value?.targetAccountId));
const editRoute = computed(() => ({ name: amount.value ? 'ST-073' : 'ST-074', query:{context:context.value,code:code.value,draft:request.value?.id} }));
const statusText = computed(() => request.value?.status === 'approved' ? 'ĐÃ DUYỆT' : request.value?.status === 'rejected' ? 'ĐÃ TỪ CHỐI' : request.value?.status === 'pending' ? 'CHỜ DUYỆT' : 'Chưa gửi yêu cầu');
watch(() => route.fullPath, () => {
    confirmation.value = null; error.value = ''; field.value = ''; loadError.value = '';
    decisionNote.value = 'Đã đối chiếu chứng từ và xác nhận với khách tại sạp.';
    if (route.query.request) return;
    exampleId.value = '';
    if (!world.value) { loadError.value = 'Không tìm thấy phạm vi dữ liệu.'; return; }
    if (!world.value.receipts.some(row => row.code === code.value)) { loadError.value = 'Không tìm thấy phiếu thu.'; return; }
    if (route.query.code && code.value !== 'PT-0512-08') { loadError.value = 'Chưa có bản xem lại. Hoàn tất form sửa phiếu trước khi gửi yêu cầu.'; return; }
    try {
        const input = route.name === 'ST-075' ? { kind:'amount' as const, given:'1.800.000', change:'500.000', reason:'Đếm nhầm mệnh giá tiền khách đưa', evidence:'Biên bản đối chiếu két Sạp 1 ngày 05/12/2026' } : { kind:'customer' as const, allocationId:code.value+'-collection-1', targetAccountId:'co-ba-1', reason:'Thu ngân chọn nhầm Chị Lan thay vì Cô Ba', evidence:'Đã xác nhận với Cô Ba và Chị Lan tại Sạp 1' };
        exampleId.value = prepareReceiptDraft(context.value as ReceiptContext,code.value,input).id;
    } catch(value) { loadError.value = value instanceof Error ? value.message : 'Chưa có bản xem lại.'; }
}, {immediate:true});
async function fail(value: unknown) {
    error.value = value instanceof Error ? value.message : 'Không thể xử lý yêu cầu.';
    field.value = value instanceof ReceiptError ? value.field : 'decision'; notify(error.value,'error');
    await nextTick(); document.getElementById(field.value === 'version' ? 'rc-refresh' : 'rc-decision')?.focus();
}
async function send() {
    if (!request.value) return;
    try { sendReceiptDraft(context.value as ReceiptContext, request.value.id); await router.replace({name:route.name!,query:{context:context.value,code:code.value,request:request.value.id}}); notify('Đã gửi yêu cầu trong phiên; công nợ và quỹ chưa thay đổi.'); }
    catch(value) { await fail(value); }
}
async function refresh() {
    if (!request.value) return;
    try { recheckReceiptDraft(context.value as ReceiptContext,request.value.id); confirmation.value = null; error.value = ''; notify('Đã tải lại tác động mới nhất. Kiểm tra trước khi duyệt.'); }
    catch(value) { await fail(value); }
}
async function reviewDecision(decision: 'approve'|'reject') {
    if (!request.value || !preview.value || request.value.status !== 'pending') return;
    if (!decisionNote.value.trim()) { await fail(new ReceiptError('decision','Nhập lý do duyệt hoặc từ chối.')); return; }
    if (decision === 'approve' && stale.value) { await fail(new ReceiptError('version','Nguồn đã thay đổi. Tải lại số mới nhất trước khi duyệt.')); return; }
    error.value = ''; field.value = '';
    confirmation.value = {id:request.value.id,version:request.value.version,decision,note:decisionNote.value.trim(),preview:cloneReceiptState(preview.value)};
}
async function saveDecision() {
    const current = confirmation.value; if (!current) return;
    try { decideReceiptDraft(context.value as ReceiptContext,current.id,current.version,current.decision,current.note); confirmation.value = null; error.value = ''; field.value = ''; notify(current.decision === 'approve' ? 'Đã mô phỏng áp dụng sửa phiếu. Nghĩa vụ hoàn chưa thực chi.' : 'Đã từ chối yêu cầu trong phiên; giữ nguyên nợ và quỹ.'); }
    catch(value) { confirmation.value = null; await fail(value); }
}
</script>
<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main sl-ui rc-ui rc-review">
        <div class="sl-heading dash-reveal"><div><div class="rc-badges"><span class="sl-badge sl-badge--secondary" :class="{'rc-refund-badge':hasRefund}">{{ amount?'Ví dụ A · Chỉ sửa SỐ TIỀN':hasRefund?'Ví dụ C · Đổi khách vượt nợ sinh hoàn tiền':'Ví dụ B · Chỉ sửa KHÁCH HÀNG (đủ nợ)' }}</span><span class="sl-badge">{{ amount?'Không đổi khách hàng':hasRefund?'CRM không chi hoàn trực tiếp':'Chỉ áp dụng phần thu nợ độc lập' }}</span></div><h1>{{ amount?'Sửa tiền giữ lại Phiếu thu '+code:'Đổi khách Phiếu thu '+code+': '+sourceName+' → '+targetName+(!amount&&hasRefund&&targetEffect?' (Nợ trước '+receiptMoney(targetEffect.before)+')':'') }}</h1><p>{{ amount?'Một yêu cầu chỉ sửa số tiền HOẶC sửa khách hàng (không gộp cả hai). Khi gửi yêu cầu, công nợ và quỹ tiền chưa thay đổi cho đến khi được người có quyền duyệt.':hasRefund?'Chỉ phân bổ trong số nợ đã xác minh của khách đúng. Phần dư là nghĩa vụ hoàn; quỹ tiền chưa giảm khi duyệt, chỉ giảm khi sạp thực chi.':'Sửa khách hàng chỉ áp dụng phần thu nợ độc lập, không đổi khách thanh toán đơn bán. Tiền giữ lại không đổi; không cấn nợ chéo sạp.' }}</p></div><RouterLink class="pw-button" :to="{name:'ST-025',query:{code,context}}"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Về Phiếu thu &amp; Chi hoàn</RouterLink></div>
        <section v-if="!request||!preview" class="sl-card sl-empty" role="status">{{ loadError||'Không tìm thấy bản xem lại hoặc yêu cầu của phiếu này.' }} <RouterLink class="sl-link" :to="{name:route.name==='ST-075'?'ST-073':'ST-074',query:{context,code}}">Mở form sửa phiếu →</RouterLink></section>
        <template v-else>
            <ol class="rc-steps" aria-label="Tiến trình sửa phiếu"><li :aria-current="request.status==='draft'?'step':undefined">1. Xem trước &amp; Gửi yêu cầu</li><li class="rc-step-arrow" aria-hidden="true">›</li><li :aria-current="request.status==='pending'?'step':undefined">2. Chờ duyệt (Số mới nhất)</li><li class="rc-step-arrow" aria-hidden="true">›</li><li :aria-current="['approved','rejected'].includes(request.status)?'step':undefined">3. Kết quả &amp; Chứng từ gốc</li></ol>
            <p v-if="error" id="rc-review-error" class="ui-sr-only">{{ error }}</p>
            <div class="sl-grid rc-grid--half dash-reveal dash-delay-1">
                <section class="sl-card"><header class="rc-card-heading"><h2>1. Đề xuất &amp; Xem trước khi gửi</h2><span class="sl-badge">{{ amount?(request.status==='draft'?'Chưa đổi nợ / quỹ':statusText):'Giữ lại: '+receiptMoney(preview.retainedAfter)+(hasRefund?'':' (không đổi)') }}</span></header>
                    <dl v-if="amount" class="rc-comparison sl-panel">
                        <div><dt>Khách hàng (Giữ nguyên)</dt><dd>{{ sourceName }} · Sạp {{ world?.receipts.find(row=>row.code===code)?.siteId }}</dd></div>
                        <div><dt>Tiền giữ lại</dt><dd><del>{{ receiptMoney(preview.retainedBefore) }}</del> → {{ receiptMoney(preview.retainedAfter) }}</dd></div>
                        <div v-if="sourceEffect"><dt>Nợ {{ sourceName }} (dự kiến)</dt><dd :class="BigInt(sourceEffect.after)>BigInt(sourceEffect.before)?'sl-red':'sl-green'">{{ receiptMoney(sourceEffect.before) }} → {{ receiptMoney(sourceEffect.after) }}</dd></div>
                        <div><dt>Phải hoàn</dt><dd :class="{'sl-red':hasRefund}">{{ receiptMoney(preview.refund) }}</dd></div>
                    </dl>
                    <dl v-else-if="hasRefund" class="rc-comparison sl-panel">
                        <div><dt>Phân bổ hợp lệ cho {{ targetName }}</dt><dd class="sl-green">{{ receiptMoney(preview.collection) }} / {{ receiptMoney(preview.retainedBefore) }}</dd></div>
                        <div v-if="sourceEffect"><dt>Nợ {{ sourceName }}</dt><dd class="sl-red">+{{ receiptMoney(moneyDifference(sourceEffect.after,sourceEffect.before)) }} ({{ receiptMoney(sourceEffect.before) }} → {{ receiptMoney(sourceEffect.after) }})</dd></div>
                        <div v-if="targetEffect"><dt>Nợ {{ targetName }}</dt><dd class="sl-green">{{ receiptMoney(targetEffect.before) }} → {{ receiptMoney(targetEffect.after) }}</dd></div>
                        <div><dt>Quỹ tiền mặt khi duyệt</dt><dd>Không đổi ({{ receiptMoney(preview.cashDelta) }})</dd></div>
                    </dl>
                    <dl v-else class="rc-comparison sl-panel">
                        <div><dt>Đổi khách hàng thu nợ</dt><dd>{{ sourceName }} → {{ targetName }}</dd></div>
                        <div><dt>Phân bổ hợp lệ</dt><dd>{{ receiptMoney(preview.collection) }} (đủ nợ)</dd></div>
                        <div v-for="effect in preview.effects" :key="effect.accountId"><dt>Nợ {{ effect.name }}</dt><dd :class="BigInt(effect.after)>BigInt(effect.before)?'sl-red':'sl-green'">{{ receiptMoney(effect.before) }} → {{ receiptMoney(effect.after) }}</dd></div>
                        <div><dt>Phải hoàn</dt><dd>{{ receiptMoney(preview.refund) }}</dd></div>
                        <div><dt>Quỹ tiền mặt</dt><dd>Không thay đổi</dd></div>
                    </dl>
                    <div v-if="amount" class="rc-cash-impact"><span class="sl-label">{{ sourceFund?.channel==='bank'?'Ảnh hưởng nguồn chuyển khoản':'Ảnh hưởng Quỹ tiền mặt theo trạng thái ca gốc' }}</span><div v-if="sourceFund?.channel==='bank'" class="sl-panel"><strong>{{ sourceFund.label }}</strong><p>Biến động quỹ nguồn: {{ receiptMoney(preview.fundDelta) }}</p><small>Không thay đổi quỹ tiền mặt.</small></div><div v-else class="sl-two rc-cash-scenarios"><div class="sl-panel"><strong>Nếu ca gốc đang MỞ</strong><p :class="BigInt(preview.cashIfOpen)<0n?'sl-red':'sl-green'">Quỹ tiền mặt: {{ receiptMoney(preview.cashIfOpen) }}</p><small>Điều chỉnh quỹ khi duyệt yêu cầu hợp lệ.</small></div><div class="sl-panel"><strong>Nếu ca gốc đã CHỐT</strong><p>Quỹ tiền mặt: 0đ (không đổi)</p><small>Không điều chỉnh quỹ ca đã chốt.</small></div></div></div>
                    <div v-if="hasRefund" class="rc-three sl-alert rc-refund-summary"><div>Nghĩa vụ hoàn tiền<strong>{{ receiptMoney(preview.refund) }}</strong></div><div>Đã chi hoàn<strong>0đ</strong></div><div>Còn phải hoàn<strong class="sl-red">{{ receiptMoney(preview.refund) }}</strong></div></div>
                    <footer class="rc-actions rc-actions--end"><RouterLink class="pw-button" :to="{name:'ST-025',query:{code,context}}">Hủy</RouterLink><RouterLink v-if="request.status==='draft'" class="pw-button" :to="editRoute">Sửa đề xuất</RouterLink><button type="button" class="pw-button pw-button--primary" :disabled="request.status!=='draft'||stale||!receiptActor.request" @click="send"><span class="material-symbols-outlined" aria-hidden="true">send</span>Gửi yêu cầu duyệt</button></footer>
                </section>
                <section class="sl-card"><header class="rc-card-heading"><h2>2. Người duyệt kiểm tra số liệu MỚI NHẤT</h2><span class="sl-badge" :class="request.status==='pending'?'rc-pending-badge':request.status==='approved'?'sl-badge--success':''">{{ statusText }} · {{ request.id }}</span></header><div class="sl-panel"><p>Người gửi: {{ request.by }} · {{ stockDate(request.at) }}</p><strong :class="stale?'sl-red':'sl-green'">{{ stale?'Nguồn đã thay đổi':request.status==='draft'?'Bản xem trước chưa gửi':'Đối chiếu theo snapshot đang hiển thị' }}</strong><p>Lý do: {{ request.submitted.input.reason }}</p><p>Căn cứ: {{ request.submitted.input.evidence }}</p><p v-if="!amount&&targetLatest">{{ targetLatest.name }} hiện còn nợ {{ targetLatest.debt===null?'chưa xác minh':receiptMoney(targetLatest.debt) }}.</p></div><p v-if="hasRefund" class="sl-alert">Nghĩa vụ hoàn {{ receiptMoney(preview.refund) }} khác tiền đã chi. CRM không có nút chi hoàn tiền mặt.</p><div class="sl-field"><label for="rc-decision">Ghi chú / Lý do duyệt hoặc từ chối *</label><input id="rc-decision" v-model="decisionDisplay" class="sl-input" maxlength="1000" :disabled="request.status!=='pending'||!receiptActor.approve" :aria-invalid="field==='decision'||undefined" :aria-describedby="error?'rc-review-error':undefined"/></div><footer class="rc-actions rc-actions--end"><button type="button" class="pw-button rc-reject" :disabled="request.status!=='pending'||!receiptActor.approve" @click="reviewDecision('reject')">Từ chối (kèm lý do)</button><button type="button" class="pw-button pw-button--primary" :disabled="request.status!=='pending'||stale||!receiptActor.approve" @click="reviewDecision('approve')">Duyệt &amp; Áp dụng</button></footer></section>
            </div>
            <div class="sl-grid sl-grid--seven-five dash-reveal dash-delay-2"><section class="sl-card"><header class="rc-card-heading"><h2>{{ !amount&&hasRefund?'3. Kết quả sau duyệt & Nghĩa vụ hoàn tiền':'3. Kết quả sau duyệt & Liên kết chứng từ' }}</h2><span class="sl-badge" :class="request.status==='approved'?'sl-badge--success':''">{{ request.status==='approved'?hasRefund?'ĐÃ DUYỆT · CHỜ CHI HOÀN TẠI SẠP':'ĐÃ DUYỆT':request.status==='rejected'?'ĐÃ TỪ CHỐI':'Chờ quyết định' }}</span></header><template v-if="request.status==='approved'"><dl class="rc-facts rc-facts--four"><div v-if="amount"><dt>Giữ lại mới</dt><dd>{{ receiptMoney(preview.retainedAfter) }}</dd></div><div v-for="effect in resultEffects" :key="effect.accountId"><dt>Nợ {{ effect.name }} mới</dt><dd>{{ receiptMoney(effect.after) }}</dd></div><div><dt>Còn phải hoàn</dt><dd :class="{'sl-red':hasRefund}">{{ receiptMoney(request.result?.remaining??'0') }}</dd></div><div><dt>{{ sourceFund?.channel==='bank'?'Quỹ chuyển khoản':'Quỹ tiền mặt' }}</dt><dd>{{ BigInt(preview.fundDelta)===0n?'Không đổi':receiptMoney(preview.fundDelta) }}</dd></div></dl><p v-if="request.result?.obligation" class="sl-alert">{{ request.result.obligation }} · Đã thực chi {{ receiptMoney(request.result.paid) }} · Nghĩa vụ chưa trả khách.</p></template><p v-else class="rc-result-empty">{{ request.status==='rejected'?'Yêu cầu bị từ chối; không đổi công nợ hoặc quỹ.':'Kết quả chỉ xuất hiện sau khi người có quyền xác nhận duyệt.' }}</p><p v-if="request.decision" class="sl-muted">{{ request.decision.by }} · {{ stockDate(request.decision.at) }} · {{ request.decision.note }}</p><div class="rc-actions"><RouterLink class="sl-link rc-source-link" :to="{name:'ST-025',query:{code,context}}"><span class="material-symbols-outlined" aria-hidden="true">receipt_long</span>Xem phiếu thu gốc {{ code }}</RouterLink><RouterLink class="sl-link rc-source-link" :to="{name:'ST-030',query:{customer:sourceEffect?.customerId,site:world?.receipts.find(row=>row.code===code)?.siteId,context,code}}"><span class="material-symbols-outlined" aria-hidden="true">history</span>Xem lịch sử điều chỉnh công nợ</RouterLink></div></section>
                <section class="sl-card rc-source-state" :class="{'is-stale':stale}" role="status"><header class="rc-card-heading"><h2>{{ stale?'Dữ liệu nguồn đã thay đổi':'Kiểm tra dữ liệu nguồn' }}</h2><span class="sl-badge" :class="stale?'sl-badge--error':'sl-badge--success'">{{ stale?'Chặn duyệt':'Không tự áp dụng' }}</span></header><p>{{ stale?'Phiếu thu, công nợ hoặc quỹ đã có phát sinh mới sau lúc xem trước. Tải lại tác động và kiểm tra trước khi duyệt.':'Mỗi lần duyệt kiểm lại nguồn, phiên bản, công nợ, sạp và quỹ. Chứng từ gốc được giữ nguyên.' }}</p><footer class="rc-actions rc-actions--end"><button v-if="stale" type="button" class="pw-button" disabled><span class="material-symbols-outlined" aria-hidden="true">lock</span>Duyệt (đã khóa)</button><button id="rc-refresh" type="button" class="pw-button" :class="{'pw-button--primary':stale}" :disabled="request.status!=='pending'||!receiptActor.approve" @click="refresh"><span class="material-symbols-outlined" aria-hidden="true">refresh</span>Xem lại số liệu mới nhất</button></footer></section>
            </div>
        </template>
        <p class="sl-demo">Phiên giao diện minh họa{{ context==='refund'?' · Ví dụ C dùng snapshot riêng nợ Cô Ba 1.300.000đ':'' }} · Không sửa chứng từ hoặc số dư thật.</p>
        <UiDialog :open="!!confirmation" :title="confirmation?.decision==='reject'?'Xem lại từ chối yêu cầu':'Xem lại duyệt sửa phiếu thu'" id="rc-confirm" @close="confirmation=null"><template v-if="confirmation"><p class="ui-dialog__message"><strong>{{ confirmation.id }} · {{ confirmation.preview.code }}</strong><br/>{{ confirmation.note }}</p><dl class="rc-facts rc-three"><div><dt>Giữ lại đề xuất</dt><dd>{{ receiptMoney(confirmation.preview.retainedAfter) }}</dd></div><div><dt>Phải hoàn đề xuất</dt><dd>{{ receiptMoney(confirmation.preview.refund) }}</dd></div><div><dt>Biến động quỹ nguồn</dt><dd>{{ receiptMoney(confirmation.preview.fundDelta) }}</dd></div></dl><ul class="sl-block-list"><li v-for="effect in confirmation.preview.effects" :key="effect.accountId">{{ effect.name }}: {{ receiptMoney(effect.before) }} → {{ receiptMoney(effect.after) }}</li></ul><p>{{ confirmation.decision==='reject'?'Từ chối giữ nguyên nợ và quỹ.':'Áp dụng đúng các tác động đã xem; nghĩa vụ hoàn chưa thực chi.' }}</p><div class="crm-purchase-dialog-actions"><button class="pw-button" type="button" @click="confirmation=null">Quay lại</button><button class="pw-button pw-button--primary" type="button" @click="saveDecision">{{ confirmation.decision==='reject'?'Xác nhận từ chối':'Xác nhận duyệt trong phiên' }}</button></div></template></UiDialog>
    </main>
</template>
