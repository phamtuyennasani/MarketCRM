<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import StitchLayout from '../../Layouts/StitchLayout.vue';
import { ApiError, api, clearToast, message, notify, queryString } from '../../crm/api';
import { timestamp } from '../../crm/dashboard';
import { object } from '../../crm/types';
import { closeShortChoices, closeShortErrors, closeShortOperation, closeShortReason, detailCostHref, detailQuantity, detailUuid, positiveDetailQuantity, restoreCloseShortCommand, validCloseShortAck, validCloseShortCommand, type CloseShortChoice, type CloseShortCommand, type PlanDetailData, type PlanDetailKind, type PlanDetailLot, type PlanDetailReceipt } from '../../crm/plan-detail';
import '../../../css/stitch-plan-detail.css';

const props = defineProps<{ user: { id: string; name: string; username?: string | null }; navigationKeys?: string[]; kind: PlanDetailKind; documentId: string; dataUrl: string; listUrl: string | null }>();
const owner = props.user.id, openedId = props.documentId, openedKind = props.kind, openedUrl = props.dataUrl;
const storageKey = 'crm:plan-detail:close:v1:' + encodeURIComponent(owner) + ':' + openedKind + ':' + encodeURIComponent(openedId);
const data = ref<PlanDetailData | null>(null), loading = ref(true), failure = ref(''), pending = ref<CloseShortCommand | null>(null), saving = ref(false), checking = ref(false);
const choice = ref<CloseShortChoice | ''>(''), evidence = ref(''), errors = ref<Record<string, string>>({}), storageWarning = ref(''), recoveryBlocked = ref(false);
const main = ref<HTMLElement>(), retryButton = ref<HTMLButtonElement>(), recoveryHeading = ref<HTMLElement>(), storageError = ref<HTMLElement>(), identityNotice = ref<HTMLElement>();
let request: AbortController | undefined, generation = 0, lookupRequest: AbortController | undefined, lookupGeneration = 0, mounted = false, storageWorks = true;
const identityMismatch = computed(() => props.user.id !== owner || props.documentId !== openedId || props.kind !== openedKind || props.dataUrl !== openedUrl);
const busy = computed(() => saving.value || checking.value);
const currentPageUrl = computed(() => (props.kind === 'PLAN' ? '/crm/purchase-plans/' : '/crm/goods-receipts/') + props.documentId);
const hasRemaining = computed(() => !!data.value?.progress.remaining_available && positiveDetailQuantity(data.value.progress.remaining_qty));
const canClose = computed(() => !identityMismatch.value && data.value?.kind === 'PLAN' && data.value.permissions.close_short && hasRemaining.value);
const formRemaining = computed(() => pending.value?.remaining_qty ?? data.value?.progress.remaining_qty ?? null);
const reasonOptions = computed(() => closeShortChoices(formRemaining.value));
const formLocked = computed(() => identityMismatch.value || loading.value || !!failure.value || busy.value || !!pending.value || recoveryBlocked.value || !canClose.value);
const history = computed(() => data.value?.receipts.rows ?? []);
const lots = computed(() => { const unique = new Map<string, PlanDetailLot>(); for (const receipt of history.value) for (const line of receipt.lines) if (line.lot) unique.set(line.lot.id, line.lot); return [...unique.values()]; });
const pendingLot = computed(() => lots.value.find(lot => lot.cost_available && lot.cost_status === 'PENDING') ?? null);
const costHref = computed(() => data.value?.permissions.enter_costs ? detailCostHref(data.value.cost_url, data.value.document.site.id) : '');
const actionsLocked = computed(() => identityMismatch.value || loading.value || !!failure.value || busy.value || !!pending.value);
const headerCode = computed(() => data.value?.document.code ?? '');
const status = computed(() => {
    const current = data.value; if (!current) return '';
    if (current.kind === 'RECEIPT') return 'Đã ghi nhận thực nhận';
    if (current.document.status === 'CLOSED_SHORT') return 'Đã đóng thiếu';
    if (current.document.status === 'DRAFT') return 'Kế hoạch nháp';
    if (current.document.status === 'CANCELLED') return 'Đã hủy';
    if (hasRemaining.value) return 'Nhận thiếu ' + qty(current.progress.remaining_qty);
    return current.document.status === 'RECEIVED' ? 'Đã nhận đủ' : 'Chờ sạp kiểm nhận';
});
const description = computed(() => {
    const current = data.value; if (!current) return loading.value ? 'Đang tải chứng từ nhập hàng…' : 'Tra cứu chứng từ trong phạm vi được phân quyền.';
    const supplier = current.scope.supplier_available ? current.supplier ? 'NCC ' + current.supplier.name : 'Chưa ghi nhà cung cấp' : 'Nhà cung cấp chưa được phép hiển thị';
    let delivery = current.receipts.available ? current.receipts.total === 1 ? history.value[0]?.delivery_ref ? `Mã lần giao ${history.value[0].delivery_ref} (đã ghi nhận, chống xác nhận trùng)` : `Phiếu thực nhận ${history.value[0]?.code ?? current.document.code}` : current.receipts.total ? `${current.receipts.total} lần kiểm nhận đã ghi nhận` : 'Chưa có lần kiểm nhận' : 'Lịch sử kiểm nhận chưa khả dụng trong phạm vi quyền';
    const ending = current.kind === 'RECEIPT' ? 'Phiếu chỉ phản ánh lượng đã kiểm nhận thực tế.' : current.progress.remaining_available ? hasRemaining.value ? `Phần thiếu ${qty(current.progress.remaining_qty)} không trừ vào hao hụt sạp.` : 'Không còn phần thiếu đối soát.' : 'Phần còn thiếu chưa có số liệu đầy đủ được phép hiển thị.';
    return `${supplier} · ${current.document.site.name} · ${delivery}. ${ending}`;
});
const kpis = computed(() => {
    const current = data.value, progress = current?.progress;
    return [
        { label: 'Kg dự kiến', value: qty(progress?.planned_qty, progress?.planned_available ?? false), caption: current?.kind === 'RECEIPT' ? 'Phiếu thực nhận không có lượng dự kiến' : current ? `${current.lines.length} mặt hàng${current.lines.length === 1 ? ' · ' + current.lines[0].product.name : ''}` : unavailable(), tone: '' },
        { label: 'Thực nhận lũy kế', value: qty(progress?.received_qty, progress?.received_available ?? false), caption: receivedCaption(), tone: 'received' },
        { label: 'Còn thiếu đối soát', value: qty(progress?.remaining_qty, progress?.remaining_available ?? false), caption: current?.kind === 'RECEIPT' ? 'Không áp dụng cho phiếu thực nhận' : current?.document.status === 'CLOSED_SHORT' ? 'Đã đóng thiếu · Không ghi hao hụt' : current?.document.status === 'CANCELLED' ? 'Kế hoạch đã hủy' : 'Chờ đóng thiếu hoặc giao bù', tone: 'remaining' },
        { label: 'Lô FIFO đã tạo', value: current?.receipts.available ? lots.value.length === 1 ? lots.value[0].lot_code : `${lots.value.length} lô FIFO` : '—', caption: lotCaption(), tone: '' },
    ];
});
const closeTitle = computed(() => pending.value ? 'Yêu cầu đóng thiếu đã lưu' : data.value?.kind === 'RECEIPT' ? 'Thông tin phiếu thực nhận' : hasRemaining.value ? `Xử lý phần thiếu (${qty(data.value!.progress.remaining_qty)})` : 'Đối soát phần thiếu');
const closeStatus = computed(() => pending.value ? saving.value ? 'Đang xử lý' : 'Chưa rõ kết quả' : data.value?.document.status === 'CLOSED_SHORT' ? 'Đã đóng thiếu' : canClose.value ? 'Chờ duyệt' : 'Chỉ đọc');
const nextDeliveryLabel = computed(() => data.value?.receipts.available && data.value.receipts.total !== null ? `Giữ trạng thái chờ giao bù đợt ${data.value.receipts.total + 1}` : 'Giữ trạng thái chờ giao bù');
function qty(value: string | null | undefined, available = true) { const text = available ? detailQuantity(value) : '—'; return text === '—' ? text : text + ' kg'; }
function unavailable() { return loading.value ? 'Đang tải số liệu…' : failure.value ? 'Chưa tải được số liệu' : 'Chưa có số liệu được phép hiển thị'; }
function failed(error: unknown) { return error instanceof TypeError ? 'Không thể kết nối. Vui lòng thử lại.' : message(error); }
function date(value: string | null) { return value && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value.split('-').reverse().join('/') : '—'; }
function receivedCaption() {
    const current = data.value; if (!current) return unavailable();
    const progress = current.progress;
    if (!progress.received_available) return 'Chưa có số liệu thực nhận đầy đủ';
    if (progress.condition_breakdown_available) {
        const conditions = [positiveDetailQuantity(progress.sellable_qty) ? 'SELLABLE' : '', positiveDetailQuantity(progress.hold_qty) ? 'HOLD' : ''].filter(Boolean);
        if (conditions.length) return `Đã cộng tồn ${conditions.join(' / ')} ${current.document.site.name}`;
    }
    return 'Thực nhận theo chứng từ được xác minh';
}
function lotCaption() {
    const current = data.value; if (!current) return unavailable();
    if (!current.receipts.available) return 'Chưa có lịch sử lô được phép hiển thị';
    if (!lots.value.length) return 'Chưa ghi nhận lô thực nhập';
    if (!current.permissions.view_costs || lots.value.some(lot => !lot.cost_available)) return 'Chưa có thông tin giá vốn được phép hiển thị';
    const selected = pendingLot.value; if (selected) return 'Chờ giá vốn' + (selected.cost_due_date ? ` (Hạn ${date(selected.cost_due_date)})` : ' · Chưa có ngày hẹn');
    return 'Các lô đã có giá vốn được ghi nhận';
}
function receiptLots(receipt: PlanDetailReceipt) { return [...new Set(receipt.lines.map(line => line.lot?.lot_code).filter(Boolean))].join(', '); }
function receiptReference(receipt: PlanDetailReceipt) { const codes = receiptLots(receipt); return receipt.code + (codes ? ' · Lô ' + codes : ''); }
function receiptSentence(receipt: PlanDetailReceipt) { const staff = receipt.received_by?.name; const role = receipt.receipt_channel === 'FIELD' || receipt.source_kind === 'FIELD' ? 'Thủ kho ' : receipt.receipt_channel === 'OFFICE' || receipt.source_kind.startsWith('OFFICE_') ? 'Admin ' : ''; return `${staff ? role + staff : 'Người kiểm nhận'} xác nhận thực nhận ${qty(receipt.total_qty)} tại ${data.value?.document.site.name ?? 'sạp trên chứng từ'}.`; }
function receiptNotes(receipt: PlanDetailReceipt) { const notes = [receipt.notes, ...receipt.lines.map(line => line.discrepancy_note)].filter((value): value is string => !!value?.trim()); return [...new Set(notes)].join(' · '); }
function receiptNoteLabel(receipt: PlanDetailReceipt) { return receipt.receipt_channel === 'FIELD' || receipt.source_kind === 'FIELD' ? 'Ghi chú sạp: ' : 'Ghi chú kiểm nhận: '; }
async function load() {
    if (identityMismatch.value) return;
    request?.abort(); clearToast(); const current = ++generation, controller = new AbortController(); request = controller; loading.value = true; failure.value = ''; data.value = null;
    try {
        const payload = await api(openedUrl, { signal: controller.signal }); if (current !== generation || controller.signal.aborted) return;
        const result = object(payload.data ?? payload) as unknown as PlanDetailData;
        if (result.kind !== openedKind || result.document?.id !== openedId || result.basis !== 'CURRENT_PLAN_AND_POSTED_RECEIPTS' || !result.progress || !result.scope || result.scope.site_id !== result.document.site?.id || !Array.isArray(result.lines) || !Array.isArray(result.receipts?.rows) || !result.permissions || !result.semantics) throw new Error('Chứng từ hoặc dữ liệu chi tiết chưa khớp. Vui lòng tải lại.');
        data.value = result;
    } catch (error) { if (current === generation && !controller.signal.aborted) failure.value = failed(error); }
    finally { if (current === generation) { loading.value = false; request = undefined; } }
}
async function retry() { const work = load(), current = generation; await work; if (current !== generation || !mounted || identityMismatch.value) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus(); }
function warnStorage() { storageWorks = false; storageWarning.value = 'Trình duyệt chưa lưu được yêu cầu tạm. Giữ trang này mở; đừng tải lại hoặc rời trang khi chưa rõ kết quả.'; }
function persist() { if (recoveryBlocked.value) return; try { if (pending.value) sessionStorage.setItem(storageKey, JSON.stringify({ schema: 1, owner, document_id: openedId, command: pending.value })); else sessionStorage.removeItem(storageKey); } catch { warnStorage(); } }
function restore() {
    if (openedKind !== 'PLAN') return;
    let raw: string | null; try { raw = sessionStorage.getItem(storageKey); } catch { warnStorage(); return; } if (!raw) return;
    try {
        const stored = object(JSON.parse(raw)); if (Object.keys(stored).length !== 4 || !['schema', 'owner', 'document_id', 'command'].every(key => Object.hasOwn(stored, key)) || stored.schema !== 1 || stored.owner !== owner || stored.document_id !== openedId) throw new Error('Invalid journal');
        const command = restoreCloseShortCommand(stored.command, owner, openedId); if (!command) throw new Error('Invalid journal'); pending.value = command; choice.value = command.choice; evidence.value = command.evidence; persist();
    } catch { recoveryBlocked.value = true; storageWarning.value = 'Không đọc được yêu cầu đóng thiếu đã lưu. Đã khóa quyết định mới và giữ nguyên yêu cầu cũ. Cần kiểm tra yêu cầu này; không tạo mã yêu cầu thay thế.'; nextTick(() => storageError.value?.focus()); }
}
function unknown(text: string) { if (!pending.value) return; pending.value.state = 'unknown'; pending.value.lookup_checked = false; pending.value.failure = text; persist(); }
function focusRecovery() { nextTick(() => { if (mounted && !identityMismatch.value) recoveryHeading.value?.focus(); }); }
async function completed() { pending.value = null; persist(); if (!mounted || identityMismatch.value) return; choice.value = ''; evidence.value = ''; errors.value = {}; await load(); if (!mounted || identityMismatch.value) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus(); notify('Đã đóng phần thiếu của phiếu. Không ghi hao hụt hoặc tăng tồn kho.', 'success'); }
async function post() {
    const command = pending.value; if (identityMismatch.value || !command || busy.value || recoveryBlocked.value || command.state === 'unknown' && !command.lookup_checked) return;
    const wasUnknown = command.state === 'unknown'; saving.value = true; command.state = 'saving'; command.failure = ''; persist();
    try {
        const result = await api(`/api/office/v1/purchase-plans/${command.document_id}/close-short`, { method: 'POST', headers: { 'Idempotency-Key': command.request_key }, body: JSON.stringify(command.body) });
        if (validCloseShortAck(result, command)) await completed(); else unknown('Chưa rõ quyết định đóng thiếu đã hoàn tất hay chưa. Giữ nguyên yêu cầu và tra cứu kết quả.');
    } catch (error) {
        const uncertain = wasUnknown || !(error instanceof ApiError) || error.status >= 500 || [401, 403, 404, 408, 419, 429].includes(error.status) || ['REQUEST_IN_PROGRESS', 'REQUEST_KEY_CONFLICT', 'REQUEST_RESULT_NOT_FOUND'].includes(String(error.body.code));
        if (uncertain) unknown(failed(error));
        else { pending.value = null; persist(); if (mounted && !identityMismatch.value) { const text = failed(error); await load(); if (mounted && !identityMismatch.value) { notify(text); await nextTick(); if (failure.value) retryButton.value?.focus(); else document.getElementById('st-detail-close-title')?.focus(); } } }
    } finally { saving.value = false; if (pending.value) focusRecovery(); }
}
function focusField(field: string) { nextTick(() => document.getElementById('st-detail-' + field)?.focus()); }
async function submitClose() {
    const current = data.value; if (formLocked.value || !current || current.kind !== 'PLAN' || !detailUuid(owner)) return;
    const remaining = current.progress.remaining_qty, next = closeShortErrors(choice.value, evidence.value, remaining); errors.value = next; const first = Object.keys(next)[0]; if (first) { notify(next[first]!); focusField(first); return; }
    const reason = closeShortReason(choice.value, evidence.value, remaining!)!;
    const command: CloseShortCommand = { operation: closeShortOperation, request_key: crypto.randomUUID(), actor_id: owner, document_id: openedId, document_code: current.document.code, site_id: current.document.site.id, site_label: current.document.site.name, remaining_qty: remaining!, choice: choice.value as CloseShortChoice, evidence: evidence.value.trim(), body: Object.freeze({ site_id: current.document.site.id, version: current.document.version, reason }), state: 'ready', lookup_checked: false, failure: '' };
    if (!validCloseShortCommand(command, owner, openedId)) { notify('Chứng từ chưa đủ dữ liệu hợp lệ để đóng thiếu. Tải lại trước khi quyết định.'); return; }
    pending.value = command; persist(); await post();
}
async function lookup() {
    const command = pending.value; if (identityMismatch.value || command?.state !== 'unknown' || busy.value) return;
    lookupRequest?.abort(); const current = ++lookupGeneration, controller = new AbortController(); lookupRequest = controller; checking.value = true;
    try {
        const result = await api('/api/office/v1/request-results?' + queryString({ operation: command.operation, request_key: command.request_key, site_id: command.site_id }), { signal: controller.signal });
        if (current !== lookupGeneration || controller.signal.aborted) return;
        if (validCloseShortAck(result, command)) await completed(); else unknown('Yêu cầu đang xử lý hoặc chưa có kết quả hợp lệ. Giữ nguyên nội dung và tra cứu lại.');
    } catch (error) { if (current === lookupGeneration && !controller.signal.aborted) { command.lookup_checked = error instanceof ApiError && error.status === 404 && error.body.code === 'REQUEST_RESULT_NOT_FOUND'; command.failure = command.lookup_checked ? 'Chưa tìm thấy kết quả đã hoàn tất. Có thể tra cứu lại hoặc gửi lại đúng yêu cầu đã lưu.' : failed(error); persist(); } }
    finally { if (current === lookupGeneration) { checking.value = false; lookupRequest = undefined; if (pending.value) focusRecovery(); } }
}
function retryCommand() { if (!identityMismatch.value && pending.value?.state === 'unknown' && pending.value.lookup_checked) post(); }
function receivePlanned() { if (!actionsLocked.value && data.value?.permissions.receive) notify('Màn Nhận hàng theo kế hoạch đang được hoàn thiện theo thiết kế Stitch.', 'success'); }
function costClick(event: MouseEvent) { if (actionsLocked.value || !costHref.value) event.preventDefault(); }
function deferDelivery() { if (!formLocked.value) notify('Chưa gửi quyết định đóng thiếu. Bạn có thể tiếp tục đối soát khi có thông tin giao bù.', 'success'); }
function beforeUnload(event: BeforeUnloadEvent) { if (saving.value || pending.value && !storageWorks) { event.preventDefault(); event.returnValue = ''; } }
const stopNavigation = router.on('before', () => { if (identityMismatch.value) { notify('Tài khoản hoặc chứng từ trên trang đã thay đổi. Tải lại trang để tiếp tục; yêu cầu cũ được giữ nguyên.'); return false; } if (saving.value || pending.value && !storageWorks) { notify(saving.value ? 'Đang xử lý yêu cầu. Vui lòng chờ trước khi rời trang.' : storageWarning.value); return false; } });
watch(() => [props.user.id, props.documentId, props.kind, props.dataUrl], () => { if (!identityMismatch.value) return; request?.abort(); generation++; lookupRequest?.abort(); lookupGeneration++; data.value = null; loading.value = false; checking.value = false; failure.value = ''; clearToast(); persist(); nextTick(() => identityNotice.value?.focus()); }, { flush: 'sync' });
onMounted(() => { mounted = true; restore(); load(); window.addEventListener('beforeunload', beforeUnload); });
onUnmounted(() => { mounted = false; request?.abort(); generation++; lookupRequest?.abort(); lookupGeneration++; persist(); stopNavigation(); window.removeEventListener('beforeunload', beforeUnload); });
</script>

<template>
    <Head :title="headerCode ? 'Phiếu nhập ' + headerCode : 'Chi tiết phiếu nhập'" />
    <StitchLayout class="st-plan-detail" :user="user" :navigation-keys="navigationKeys ?? []" active-key="purchase-plans" :active-href="listUrl ?? currentPageUrl" :loading="loading" :failure="failure" :exporting="false" :export-disabled="true" main-id="st-detail-main">
        <template #topbar-action><Link v-if="listUrl" :href="listUrl" class="st-btn"><span class="st-icon" aria-hidden="true">arrow_back</span>Danh sách phiếu nhập</Link><button v-else type="button" class="st-btn" disabled title="Bạn chưa có quyền xem danh sách phiếu nhập"><span class="st-icon" aria-hidden="true">arrow_back</span>Danh sách phiếu nhập</button></template>
        <main id="st-detail-main" ref="main" class="st-main" tabindex="-1" :aria-busy="loading || saving" data-plan-region="main">
            <p v-if="identityMismatch" ref="identityNotice" class="st-notice" role="alert" tabindex="-1">Tài khoản hoặc chứng từ trên trang đã thay đổi. Tải lại trang để tiếp tục; yêu cầu cũ được giữ nguyên.</p>
            <div v-if="!identityMismatch" class="st-detail-heading" data-plan-region="heading"><div class="st-detail-heading-main" data-plan-region="heading_text"><div class="st-detail-title-row" data-plan-region="heading_title"><h1 data-plan-region="h1">{{ headerCode ? 'Phiếu nhập ' + headerCode : 'Phiếu nhập' }}</h1><span v-if="data" class="st-detail-badge" :class="{ 'st-detail-badge--short': hasRemaining && data.document.status !== 'DRAFT' || data.document.status === 'CLOSED_SHORT' }" data-plan-region="status">{{ status }}</span></div><p class="st-detail-description" data-plan-region="description">{{ description }}</p></div><div class="st-detail-heading-actions" data-plan-region="actions"><button v-if="data?.permissions.receive" type="button" class="st-btn st-btn--primary" data-plan-region="receive" :disabled="actionsLocked" @click="receivePlanned"><span class="st-icon" aria-hidden="true">inventory</span><span>Nhận hàng theo kế hoạch</span></button><Link v-if="costHref" :href="costHref" class="st-btn" data-plan-region="cost_action" :aria-disabled="actionsLocked || undefined" @click="costClick"><span class="st-icon" aria-hidden="true">price_change</span><span>Nhập giá vốn lô {{ pendingLot?.lot_code }}</span></Link></div></div>
            <section v-if="!identityMismatch" class="st-detail-kpis" aria-label="Đối soát kế hoạch và thực nhận" :title="data ? data.scope.label + '. ' + data.semantics.quantities : undefined" data-plan-region="kpis"><article v-for="(item, index) in kpis" :key="item.label" class="st-detail-kpi" :data-plan-region="'kpi' + (index + 1)"><span class="st-detail-kpi-label" :data-plan-region="'kpi' + (index + 1) + '_label'">{{ item.label }}</span><strong class="st-detail-kpi-value" :class="item.tone ? 'st-detail-kpi-value--' + item.tone : undefined" :data-plan-region="'kpi' + (index + 1) + '_value'">{{ item.value }}</strong><span class="st-detail-kpi-caption" :title="index === 3 ? data?.semantics.prices : undefined" :data-plan-region="'kpi' + (index + 1) + '_caption'">{{ item.caption }}</span></article></section>
            <div v-if="failure && !identityMismatch" class="st-notice" role="alert">{{ failure }} <button ref="retryButton" type="button" class="st-inline-link" @click="retry">Thử lại</button></div>
            <p v-if="storageWarning && !pending" ref="storageError" class="st-notice" role="alert" tabindex="-1">{{ storageWarning }}</p>
            <section v-if="pending && !identityMismatch" class="st-detail-recovery" aria-labelledby="st-detail-recovery-title"><div><h2 id="st-detail-recovery-title" ref="recoveryHeading" tabindex="-1">{{ saving ? 'Đang đóng thiếu…' : checking ? 'Đang tra cứu kết quả…' : 'Yêu cầu đóng thiếu chưa rõ kết quả' }}</h2><p>{{ pending.document_code }} · {{ pending.site_label }} · Phần thiếu lúc gửi: {{ qty(pending.remaining_qty) }}</p><p class="st-detail-recovery-reason">{{ pending.body.reason }}</p><p v-if="pending.failure" role="status">{{ pending.failure }}</p><p v-if="storageWarning" role="alert">{{ storageWarning }}</p></div><div v-if="pending.state === 'unknown'" class="st-detail-recovery-actions"><button type="button" class="st-btn" :disabled="busy" @click="lookup">Tra cứu kết quả</button><button type="button" class="st-btn st-btn--primary" :disabled="busy || !pending.lookup_checked" @click="retryCommand">Gửi lại cùng yêu cầu</button></div></section>
            <div v-if="!identityMismatch" class="st-detail-grid" data-plan-region="grid"><div class="st-detail-left" data-plan-region="left">
                <section class="st-detail-card" data-plan-region="detail_card"><h2 data-plan-region="detail_h2">Chi tiết mặt hàng trên phiếu</h2><div class="st-detail-table-wrap" data-plan-region="table_wrap"><div class="st-detail-table-scroll" tabindex="0" role="region" aria-label="Các dòng dự kiến và thực nhận, có thể cuộn ngang"><table class="st-detail-lines-table" data-plan-region="table"><thead data-plan-region="thead"><tr><th scope="col">Sản phẩm</th><th scope="col">Dự kiến</th><th scope="col">Đã nhận</th><th scope="col">Còn thiếu</th></tr></thead><tbody><tr v-for="(line, index) in data?.lines ?? []" :key="line.id" :data-plan-region="index === 0 ? 'row' : undefined"><td><span class="st-detail-product-name">{{ line.product.name }}</span><span class="st-detail-product-code">{{ line.product.code }}</span></td><td><span class="st-detail-qty">{{ qty(line.planned_qty, data?.progress.planned_available) }}</span></td><td><span class="st-detail-qty st-detail-qty--received">{{ qty(line.received_qty, data?.progress.received_available) }}</span></td><td><span class="st-detail-qty st-detail-qty--remaining">{{ qty(line.remaining_qty, data?.progress.remaining_available) }}</span></td></tr><tr v-if="!data?.lines.length"><td colspan="4" class="st-detail-empty" role="status">{{ loading ? 'Đang tải dòng hàng…' : failure ? 'Chưa tải được dòng hàng.' : 'Chưa có dòng hàng được phép hiển thị.' }}</td></tr></tbody></table></div></div></section>
                <section class="st-detail-card" data-plan-region="history_card"><header class="st-detail-history-heading" data-plan-region="history_header"><h2 data-plan-region="history_h2">Lịch sử phiếu thực nhận</h2><span data-plan-region="history_count">{{ data?.receipts.available && data.receipts.total !== null ? data.receipts.total + ' lần kiểm nhận' : 'Chưa khả dụng' }}</span></header><article v-for="(receipt, index) in history" :key="receipt.id" class="st-detail-receipt" :data-plan-region="index === 0 ? 'history_entry' : undefined"><header class="st-detail-receipt-heading" :data-plan-region="index === 0 ? 'history_entry_header' : undefined"><span class="st-detail-receipt-code" :data-plan-region="index === 0 ? 'history_receipt' : undefined">{{ receiptReference(receipt) }}</span><span class="st-detail-receipt-time" :data-plan-region="index === 0 ? 'history_date' : undefined">{{ timestamp(receipt.received_at) }}</span></header><p :data-plan-region="index === 0 ? 'history_actual' : undefined">{{ receiptSentence(receipt) }}</p><p v-if="receiptNotes(receipt)" class="st-detail-receipt-note" :data-plan-region="index === 0 ? 'history_notes' : undefined">{{ receiptNoteLabel(receipt) }}{{ receiptNotes(receipt) }}</p></article><p v-if="!history.length" class="st-detail-empty" role="status">{{ loading ? 'Đang tải các lần kiểm nhận…' : failure ? 'Chưa tải được lịch sử kiểm nhận.' : data?.receipts.available ? 'Chưa có lần kiểm nhận thực tế.' : 'Chưa có quyền xem các lần kiểm nhận trong phạm vi này.' }}</p></section>
            </div><section class="st-detail-card st-detail-close" data-plan-region="right"><header class="st-detail-close-heading" data-plan-region="close_header"><div><h2 id="st-detail-close-title" tabindex="-1" data-plan-region="close_h2">{{ closeTitle }}</h2><p data-plan-region="close_help">{{ pending ? 'Giữ nguyên yêu cầu trong khi tra cứu kết quả' : data?.kind === 'RECEIPT' ? 'Không áp dụng đóng thiếu trên phiếu thực nhận' : 'Không trừ vào hao hụt của ' + (data?.document.site.name ?? 'sạp') }}</p></div><span class="st-detail-badge" :class="{ 'st-detail-badge--waiting': canClose && !pending }" data-plan-region="close_status">{{ closeStatus }}</span></header>
                <form v-if="canClose || pending" class="st-detail-close-form" novalidate data-plan-region="form" @submit.prevent="submitClose"><div class="st-detail-field" data-plan-region="reason_field"><label for="st-detail-choice">Lý do đóng thiếu *</label><select id="st-detail-choice" v-model="choice" class="st-detail-select" data-plan-region="reason" required :disabled="formLocked" :aria-invalid="!!errors.choice || undefined" :aria-describedby="errors.choice ? 'st-detail-choice-error' : undefined" @change="delete errors.choice"><option value="">Chọn lý do đóng thiếu</option><option v-for="option in reasonOptions" :key="option.value" :value="option.value">{{ option.label }}</option></select><span v-if="errors.choice" id="st-detail-choice-error" class="st-sr-only">{{ errors.choice }}</span></div><div class="st-detail-field" data-plan-region="evidence_field"><label for="st-detail-evidence">Căn cứ đối soát (lưu sổ chứng từ) *</label><textarea id="st-detail-evidence" v-model="evidence" class="st-detail-evidence" rows="3" data-plan-region="evidence" required :disabled="formLocked" :aria-invalid="!!errors.evidence || undefined" :aria-describedby="errors.evidence ? 'st-detail-evidence-error' : undefined" @input="delete errors.evidence" /><span v-if="errors.evidence" id="st-detail-evidence-error" class="st-sr-only">{{ errors.evidence }}</span></div><footer class="st-detail-close-footer" data-plan-region="footer"><button type="submit" class="st-btn st-btn--primary st-detail-close-confirm" data-plan-region="confirm" :disabled="formLocked"><span class="st-icon" aria-hidden="true">task_alt</span><span>Xác nhận đóng thiếu phiếu</span></button><button type="button" class="st-btn st-detail-defer" data-plan-region="wait" :disabled="formLocked" @click="deferDelivery">{{ nextDeliveryLabel }}</button></footer></form>
                <div v-else class="st-detail-close-readonly"><p>{{ loading ? 'Đang tải quyền và phần thiếu…' : failure ? 'Tải lại chứng từ trước khi quyết định.' : data?.kind === 'RECEIPT' ? 'Phiếu thực nhận chỉ để tra cứu lượng đã nhập và các lô thực tế; không có lượng dự kiến hoặc phần thiếu để đóng.' : data?.document.status === 'CLOSED_SHORT' ? 'Phần thiếu đã được đóng theo quyết định lưu trên chứng từ.' : hasRemaining ? 'Bạn chưa có quyền đóng phần thiếu trên phiếu này.' : 'Chưa có phần thiếu được xác minh cần đóng.' }}</p><p v-if="data?.document.close_reason" class="st-detail-close-reason">Lý do đã lưu: {{ data.document.close_reason }}</p></div>
            </section></div>
        </main>
    </StitchLayout>
</template>
