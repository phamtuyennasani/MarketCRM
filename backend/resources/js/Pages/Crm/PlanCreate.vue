<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import StitchLayout from '../../Layouts/StitchLayout.vue';
import { ApiError, api, clearToast, message, notify, queryString } from '../../crm/api';
import { decimal } from '../../crm/dashboard';
import { object, type Data } from '../../crm/types';
import { deepFreezePlan, planAck, planCreateErrors, planCreatePayload, planNumberInput, planQuantityTotal, planSaveOperation, planSendOperation, planUuid, restorePlanWorkflow, validPlanAck, validPlanWorkflow, type PlanCreateContext, type PlanCreateDraft, type PlanCreateLine, type PlanCreateOptions, type PlanCreatePayload, type PlanCreateSite, type PlanCreateWorkflow } from '../../crm/plan-create';
import '../../../css/stitch-plan-create.css';

const props = defineProps<{ user: { id: string; name: string; username?: string | null }; navigationKeys?: string[]; sites: PlanCreateSite[]; initialSiteId: string; initialDate: string }>();
function emptyLine(): PlanCreateLine { return { key: crypto.randomUUID(), product_id: '', planned_qty: '', optional_expected_cost: '' }; }
function emptyDraft(): PlanCreateDraft { return { site_id: props.initialSiteId, supplier_id: '', expected_date: props.initialDate, code: '', notes: '', lines: [emptyLine()] }; }
const draft = ref<PlanCreateDraft>(emptyDraft()), options = ref<PlanCreateOptions | null>(null), workflow = ref<PlanCreateWorkflow | null>(null);
const loading = ref(true), failure = ref(''), saving = ref(false), checking = ref(false), errors = ref<Record<string, string>>({});
const storageWarning = ref(''), recoveryBlocked = ref(false), reviewMode = ref<'create' | 'send' | null>(null), reviewPayload = ref<Readonly<PlanCreatePayload> | null>(null), reviewContext = ref<Readonly<PlanCreateContext> | null>(null);
const main = ref<HTMLElement>(), retryButton = ref<HTMLButtonElement>(), recoveryHeading = ref<HTMLElement>(), storageError = ref<HTMLElement>(), resultHeading = ref<HTMLElement>(), dialogPanel = ref<HTMLElement>(), dialogPending = ref<HTMLElement>();
const page = usePage();
const directReceiptHref = computed(() => page.props.directReceiptCreateUrl === '/crm/goods-receipts/create' ? '/crm/goods-receipts/create' : null);
const owner = props.user.id, storageKey = 'crm:plan-create:v1:' + encodeURIComponent(owner);
const identityMismatch = computed(() => props.user.id !== owner), identityNotice = ref<HTMLElement>();
let mounted = false, storageWorks = true, optionsRequest: AbortController | undefined, optionsGeneration = 0, lookupRequest: AbortController | undefined, lookupGeneration = 0, reviewTrigger: HTMLElement | null = null;
const pending = computed(() => workflow.value?.pending ?? null), busy = computed(() => saving.value || checking.value);
const formLocked = computed(() => identityMismatch.value || loading.value || !!failure.value || busy.value || !!workflow.value || recoveryBlocked.value || !planUuid(owner));
const reviewLocked = computed(() => identityMismatch.value || loading.value || !!failure.value || busy.value || !!pending.value || recoveryBlocked.value || !!workflow.value?.sent || !!workflow.value?.blocked || !planUuid(owner));
const costVisible = computed(() => workflow.value?.context.can_manage_cost ?? options.value?.can_manage_cost ?? false);
const total = computed(() => { const value = planQuantityTotal(draft.value.lines); return value ? decimal(value, 3) + ' kg' : '—'; });
const itemCount = computed(() => new Set(draft.value.lines.map(line => line.product_id).filter(planUuid)).size);
const displayedCode = computed(() => workflow.value?.payload.code ?? (draft.value.code.trim() || '—'));
const siteChoices = computed(() => { const rows = props.sites.map(site => ({ id: site.id, label: site.name })); const active = workflow.value; if (active && !rows.some(row => row.id === active.payload.site_id)) rows.push({ id: active.payload.site_id, label: active.context.site_label }); return rows; });
const supplierChoices = computed(() => { const rows = (options.value?.suppliers ?? []).map(row => ({ id: row.id, label: row.name })); const active = workflow.value; if (active && !rows.some(row => row.id === active.payload.supplier_id)) rows.push({ id: active.payload.supplier_id, label: active.context.supplier_label }); return rows; });
const productChoices = computed(() => { const rows = (options.value?.products ?? []).map(row => ({ id: row.id, label: `${row.name} (${row.code})` })); for (const product of workflow.value?.context.products ?? []) if (!rows.some(row => row.id === product.id)) rows.push(product); return rows; });
const shownReviewPayload = computed(() => reviewMode.value === 'send' ? workflow.value?.payload ?? null : reviewPayload.value);
const shownReviewContext = computed(() => reviewMode.value === 'send' ? workflow.value?.context ?? null : reviewContext.value);
function failed(error: unknown) { return error instanceof TypeError ? 'Không thể kết nối. Vui lòng thử lại.' : message(error); }
function fieldId(field: string) { return 'st-plan-' + field.replaceAll('.', '-'); }
function focusField(field: string) { nextTick(() => document.getElementById(fieldId(field === 'lines' ? 'lines.0.product_id' : field))?.focus()); }
function described(field: string, numeric = false) { return [numeric ? 'st-plan-number-hint' : '', errors.value[field] ? fieldId(field) + '-error' : ''].filter(Boolean).join(' ') || undefined; }
function edited(field: string) { delete errors.value[field]; }
async function loadOptions() {
    if (identityMismatch.value) return;
    optionsRequest?.abort(); const current = ++optionsGeneration, controller = new AbortController(), site = draft.value.site_id; optionsRequest = controller;
    loading.value = true; failure.value = ''; options.value = null;
    try {
        const payload = await api('/crm/purchase-plans/create/options?' + queryString({ site_id: site }), { signal: controller.signal });
        if (current !== optionsGeneration || controller.signal.aborted || draft.value.site_id !== site) return;
        const result = object(payload.data ?? payload) as unknown as PlanCreateOptions;
        if (result.site?.id !== site || !Array.isArray(result.products) || !Array.isArray(result.suppliers) || typeof result.can_manage_cost !== 'boolean' || result.limits?.lines !== 200 || result.limits.qty_scale !== 3 || result.limits.cost_scale !== 4) throw new Error('Không đọc được các lựa chọn lập kế hoạch. Vui lòng thử lại.');
        options.value = result;
        if (!workflow.value && !result.can_manage_cost && draft.value.lines.some(line => line.optional_expected_cost.trim())) { draft.value.lines.forEach(line => { line.optional_expected_cost = ''; }); notify('Sạp đã chọn chưa có quyền ghi giá vốn dự kiến. Các ô giá chưa lưu đã được làm trống.'); }
    } catch (error) { if (current === optionsGeneration && !controller.signal.aborted) failure.value = failed(error); }
    finally { if (current === optionsGeneration) { loading.value = false; optionsRequest = undefined; } }
}
function siteChanged() { errors.value = {}; loadOptions(); }
async function retryOptions() { const work = loadOptions(), current = optionsGeneration; await work; if (current !== optionsGeneration || !mounted) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus(); }
async function addLine() { if (formLocked.value) return; if (draft.value.lines.length >= 200) { notify('Mỗi kế hoạch tối đa 200 dòng hàng.'); return; } draft.value.lines.push(emptyLine()); errors.value = {}; focusField(`lines.${draft.value.lines.length - 1}.product_id`); }
function removeLine(index: number) { if (formLocked.value) return; draft.value.lines.splice(index, 1); if (!draft.value.lines.length) draft.value.lines.push(emptyLine()); errors.value = {}; focusField(`lines.${Math.min(index, draft.value.lines.length - 1)}.product_id`); }
function validateDraft() {
    const next = planCreateErrors(draft.value, options.value?.can_manage_cost ?? false);
    if (!props.sites.some(site => site.id === draft.value.site_id)) next.site_id = 'Chọn sạp đang được phép lập kế hoạch.';
    if (!options.value?.suppliers.some(row => row.id === draft.value.supplier_id)) next.supplier_id = 'Chọn nhà cung cấp đang hoạt động trong danh sách.';
    draft.value.lines.forEach((line, index) => { if (!options.value?.products.some(row => row.id === line.product_id)) next[`lines.${index}.product_id`] = 'Chọn sản phẩm đang hoạt động trong danh sách.'; });
    errors.value = next; const first = Object.keys(next)[0]; if (first) { notify(next[first]!); focusField(first); return false; } clearToast(); return true;
}
function contextFor(payload: PlanCreatePayload): PlanCreateContext { return { site_label: props.sites.find(site => site.id === payload.site_id)?.name ?? options.value!.site.name, supplier_label: options.value!.suppliers.find(row => row.id === payload.supplier_id)!.name, products: payload.lines.map(line => { const product = options.value!.products.find(row => row.id === line.product_id)!; return { id: line.product_id, label: `${product.name} (${product.code})` }; }), can_manage_cost: options.value!.can_manage_cost }; }
function warnStorage() { storageWorks = false; storageWarning.value = 'Trình duyệt chưa lưu được tiến trình tạm. Giữ trang này mở; đừng tải lại hoặc rời trang khi chưa rõ kết quả.'; }
function persist() {
    if (recoveryBlocked.value) return;
    try { if (workflow.value && !workflow.value.sent) sessionStorage.setItem(storageKey, JSON.stringify({ schema: 1, owner, workflow: workflow.value })); else sessionStorage.removeItem(storageKey); } catch { warnStorage(); }
}
function showPayload(payload: Readonly<PlanCreatePayload>) { draft.value = { site_id: payload.site_id, supplier_id: payload.supplier_id, expected_date: payload.expected_date, code: payload.code, notes: payload.notes ?? '', lines: payload.lines.map(line => ({ key: crypto.randomUUID(), product_id: line.product_id, planned_qty: planNumberInput(line.planned_qty, 3), optional_expected_cost: line.optional_expected_cost ? planNumberInput(line.optional_expected_cost, 4) : '' })) }; }
function restore() {
    let raw: string | null; try { raw = sessionStorage.getItem(storageKey); } catch { warnStorage(); return; } if (!raw) return;
    try {
        const stored = object(JSON.parse(raw)); if (Object.keys(stored).length !== 3 || !['schema', 'owner', 'workflow'].every(key => Object.hasOwn(stored, key)) || stored.schema !== 1 || stored.owner !== owner) throw new Error('Invalid journal');
        const result = restorePlanWorkflow(stored.workflow, owner); if (!result) throw new Error('Invalid journal');
        workflow.value = result; showPayload(result.payload); persist();
    } catch { recoveryBlocked.value = true; storageWarning.value = 'Không đọc được tiến trình lập kế hoạch đã lưu. Đã khóa lưu và phát hành mới, giữ nguyên dữ liệu cũ. Cần kiểm tra yêu cầu đã lưu; không tạo mã yêu cầu thay thế.'; nextTick(() => storageError.value?.focus()); }
}
function unknown(text: string) { const command = pending.value; if (!command) return; command.state = 'unknown'; command.lookup_checked = false; command.failure = text; persist(); }
function focusRecovery() { nextTick(() => { if (mounted) (reviewMode.value ? dialogPending.value : recoveryHeading.value)?.focus(); }); }
async function complete(result: Data) {
    const active = workflow.value, command = pending.value; if (!active || !command) return;
    const save = command.operation === planSaveOperation;
    if (save) active.saved = deepFreezePlan(planAck(result)); else active.sent = deepFreezePlan(planAck(result));
    active.pending = null; active.blocked = false; persist(); if (!mounted || identityMismatch.value) return;
    showPayload(active.payload); await closeReview(true); await nextTick(); resultHeading.value?.focus();
    notify(save ? 'Đã lưu kế hoạch nháp. Chưa phát hành và không ghi tăng tồn kho.' : 'Đã phát hành chờ sạp nhận. Kế hoạch không ghi tăng tồn kho.', 'success');
}
async function post() {
    const active = workflow.value, command = pending.value; if (identityMismatch.value || !active || !command || busy.value || recoveryBlocked.value || command.state === 'unknown' && !command.lookup_checked) return;
    const wasUnknown = command.state === 'unknown'; saving.value = true; command.state = 'saving'; command.failure = ''; persist();
    try {
        const path = command.operation === planSaveOperation ? '/api/office/v1/purchase-plans' : `/api/office/v1/purchase-plans/${command.document_id}/send`;
        const result = await api(path, { method: 'POST', headers: { 'Idempotency-Key': command.request_key }, body: JSON.stringify(command.body) });
        if (validPlanAck(result, command.operation, command.request_key, active.payload.site_id, command.document_id, command.operation === planSaveOperation ? 1 : active.saved!.version + 1)) await complete(result);
        else unknown('Chưa rõ thao tác đã hoàn tất hay chưa. Giữ nguyên yêu cầu và tra cứu kết quả.');
    } catch (error) {
        const uncertain = wasUnknown || !(error instanceof ApiError) || error.status >= 500 || [401, 403, 404, 408, 419, 429].includes(error.status) || ['REQUEST_IN_PROGRESS', 'REQUEST_KEY_CONFLICT', 'REQUEST_RESULT_NOT_FOUND'].includes(String(error.body.code));
        if (uncertain) unknown(failed(error));
        else {
            const fields = object(object(error.body.details).errors ?? error.body.errors); errors.value = Object.fromEntries(Object.entries(fields).map(([key, value]) => [key, Array.isArray(value) ? String(value[0]) : String(value)]));
            if (command.operation === planSaveOperation) workflow.value = null; else { active.pending = null; active.blocked = true; }
            persist(); if (mounted && !identityMismatch.value) { await closeReview(true); const first = Object.keys(errors.value)[0]; notify(first ? errors.value[first]! : failed(error)); if (first && !workflow.value) focusField(first); else nextTick(() => (resultHeading.value ?? main.value)?.focus()); }
        }
    } finally { saving.value = false; if (mounted && pending.value) focusRecovery(); }
}
async function startSave(intent: 'save' | 'publish', payload: Readonly<PlanCreatePayload>, context: Readonly<PlanCreateContext>) {
    if (identityMismatch.value || workflow.value || busy.value || recoveryBlocked.value) return;
    const body = deepFreezePlan(JSON.parse(JSON.stringify(payload)) as PlanCreatePayload), labels = deepFreezePlan(JSON.parse(JSON.stringify(context)) as PlanCreateContext);
    const active: PlanCreateWorkflow = { actor_id: owner, intent, payload: body, context: labels, saved: null, sent: null, blocked: false, pending: { operation: planSaveOperation, request_key: crypto.randomUUID(), document_id: null, body, state: 'ready', lookup_checked: false, failure: '' } };
    if (!validPlanWorkflow(active, owner)) { notify('Kiểm tra lại thông tin kế hoạch trước khi lưu.'); return; }
    workflow.value = active; persist(); await post();
}
async function saveDraft() { if (formLocked.value || !validateDraft()) return; const payload = planCreatePayload(draft.value, options.value!.can_manage_cost); await startSave('save', payload, contextFor(payload)); }
async function openReview(event: Event) {
    if (reviewLocked.value) return; const trigger = event instanceof SubmitEvent ? event.submitter : event.currentTarget; reviewTrigger = trigger instanceof HTMLButtonElement ? trigger : document.querySelector<HTMLElement>('[data-plan-region="review"]') ?? main.value ?? null;
    if (workflow.value?.saved) reviewMode.value = 'send';
    else { if (!validateDraft()) return; const payload = planCreatePayload(draft.value, options.value!.can_manage_cost); reviewPayload.value = deepFreezePlan(payload); reviewContext.value = deepFreezePlan(contextFor(payload)); reviewMode.value = 'create'; }
    await nextTick(); document.getElementById('st-plan-review-title')?.focus();
}
async function closeReview(force = false) { if (!force && (saving.value || pending.value)) return; reviewMode.value = null; reviewPayload.value = null; reviewContext.value = null; await nextTick(); if (mounted) (reviewTrigger?.isConnected ? reviewTrigger : main.value)?.focus(); }
async function confirmReview() {
    if (identityMismatch.value || busy.value || pending.value || recoveryBlocked.value) return;
    if (reviewMode.value === 'create' && reviewPayload.value && reviewContext.value) await startSave('publish', reviewPayload.value, reviewContext.value);
    else if (reviewMode.value === 'send' && workflow.value?.saved && !workflow.value.sent && !workflow.value.blocked) {
        const active = workflow.value; active.intent = 'publish'; active.pending = { operation: planSendOperation, request_key: crypto.randomUUID(), document_id: active.saved!.document_id, body: deepFreezePlan({ site_id: active.payload.site_id, version: active.saved!.version }), state: 'ready', lookup_checked: false, failure: '' }; persist(); await post();
    }
}
async function lookup() {
    const active = workflow.value, command = pending.value; if (identityMismatch.value || !active || command?.state !== 'unknown' || busy.value) return;
    lookupRequest?.abort(); const current = ++lookupGeneration, controller = new AbortController(); lookupRequest = controller; checking.value = true;
    try {
        const result = await api('/api/office/v1/request-results?' + queryString({ operation: command.operation, request_key: command.request_key, site_id: active.payload.site_id }), { signal: controller.signal });
        if (current !== lookupGeneration || controller.signal.aborted) return;
        if (validPlanAck(result, command.operation, command.request_key, active.payload.site_id, command.document_id, command.operation === planSaveOperation ? 1 : active.saved!.version + 1)) await complete(result);
        else unknown('Yêu cầu đang xử lý hoặc chưa có kết quả hợp lệ. Giữ nguyên nội dung và tra cứu lại.');
    } catch (error) { if (current === lookupGeneration && !controller.signal.aborted) { command.lookup_checked = error instanceof ApiError && error.status === 404 && error.body.code === 'REQUEST_RESULT_NOT_FOUND'; command.failure = command.lookup_checked ? 'Chưa tìm thấy kết quả đã hoàn tất. Có thể tra cứu lại hoặc gửi lại đúng yêu cầu đã lưu.' : failed(error); persist(); } }
    finally { if (current === lookupGeneration) { checking.value = false; lookupRequest = undefined; if (mounted && pending.value) focusRecovery(); } }
}
function retryCommand() { if (!identityMismatch.value && pending.value?.state === 'unknown' && pending.value.lookup_checked) post(); }
function newPlan() { if (identityMismatch.value || !workflow.value?.saved || pending.value || busy.value || recoveryBlocked.value) return; workflow.value = null; persist(); draft.value = emptyDraft(); errors.value = {}; reviewMode.value = null; loadOptions(); nextTick(() => main.value?.focus()); }
function directReceipt() { if (directReceiptHref.value && !busy.value && !pending.value && !recoveryBlocked.value && !identityMismatch.value) router.visit(directReceiptHref.value); }
function reviewProduct(index: number) { return shownReviewContext.value?.products[index]?.label ?? 'Sản phẩm đã chọn'; }
function reviewTotal() { const value = shownReviewPayload.value; return value ? decimal(planQuantityTotal(value.lines.map(line => ({ planned_qty: planNumberInput(line.planned_qty, 3) }))), 3) : '—'; }
function reviewKey(event: KeyboardEvent) {
    if (event.key === 'Escape') { event.preventDefault(); closeReview(); return; } if (event.key !== 'Tab') return;
    const controls = [...(dialogPanel.value?.querySelectorAll<HTMLElement>('button:not(:disabled),a[href],[tabindex="0"]') ?? [])].filter(node => node.getClientRects().length), first = controls[0], last = controls.at(-1), outside = !controls.includes(document.activeElement as HTMLElement);
    if (event.shiftKey && (document.activeElement === first || outside)) { event.preventDefault(); last?.focus(); } else if (!event.shiftKey && (document.activeElement === last || outside)) { event.preventDefault(); first?.focus(); }
}
function beforeUnload(event: BeforeUnloadEvent) { if (saving.value || pending.value && !storageWorks) { event.preventDefault(); event.returnValue = ''; } }
const stopNavigation = router.on('before', () => { if (identityMismatch.value) { notify('Tài khoản trên trang đã thay đổi. Tải lại trang để tiếp tục; yêu cầu cũ được giữ nguyên.'); return false; } if (saving.value || pending.value && !storageWorks) { notify(saving.value ? 'Đang xử lý yêu cầu. Vui lòng chờ trước khi rời trang.' : storageWarning.value); return false; } });
watch(() => props.user.id, () => { if (!identityMismatch.value) return; optionsRequest?.abort(); optionsGeneration++; lookupRequest?.abort(); lookupGeneration++; checking.value = false; options.value = null; loading.value = false; failure.value = ''; reviewMode.value = null; clearToast(); persist(); nextTick(() => identityNotice.value?.focus()); }, { flush: 'sync' });
onMounted(() => { mounted = true; restore(); loadOptions(); window.addEventListener('beforeunload', beforeUnload); });
onUnmounted(() => { mounted = false; optionsRequest?.abort(); optionsGeneration++; lookupRequest?.abort(); lookupGeneration++; persist(); stopNavigation(); window.removeEventListener('beforeunload', beforeUnload); });
</script>

<template>
    <Head title="Lập kế hoạch nhập hàng mới" />
    <StitchLayout class="st-plan-create" :user="user" :navigation-keys="navigationKeys ?? []" active-key="purchase-plans" :loading="loading" :failure="failure" :exporting="false" :export-disabled="true" :dialog-open="reviewMode !== null" main-id="st-plan-main">
        <template #topbar-action><Link href="/crm/purchase-plans" class="st-btn"><span class="st-icon" aria-hidden="true">arrow_back</span>Danh sách phiếu nhập</Link></template>
        <main id="st-plan-main" ref="main" class="st-main" tabindex="-1" :aria-busy="loading || saving" :inert="reviewMode !== null" data-plan-region="main">
            <div class="st-page-heading" data-plan-region="heading"><div><h1 data-plan-region="h1">Lập kế hoạch nhập hàng mới</h1><p class="st-page-description" data-plan-region="description">Kế hoạch nháp chưa làm tăng tồn kho. Tồn kho chỉ tăng khi sạp kiểm nhận thực tế hoặc khi Admin xác nhận Nhập kho trực tiếp.</p></div><button type="button" class="st-btn st-plan-direct" data-plan-region="direct_receipt" :disabled="!directReceiptHref || busy || !!pending || recoveryBlocked || identityMismatch" @click="directReceipt"><span class="st-icon" aria-hidden="true">add_business</span>Chuyển sang Nhập kho trực tiếp</button></div>
            <p v-if="identityMismatch" ref="identityNotice" class="st-notice" role="alert" tabindex="-1">Tài khoản trên trang đã thay đổi. Tải lại trang để tiếp tục; yêu cầu cũ được giữ nguyên.</p><div v-if="failure && !identityMismatch" class="st-notice" role="alert">{{ failure }} <button ref="retryButton" type="button" class="st-inline-link" @click="retryOptions">Thử lại</button></div>
            <p v-if="storageWarning && !pending" ref="storageError" class="st-notice" role="alert" tabindex="-1">{{ storageWarning }}</p>
            <section v-if="pending && !reviewMode && !identityMismatch" class="st-plan-recovery" aria-labelledby="st-plan-recovery-title"><div><h2 id="st-plan-recovery-title" ref="recoveryHeading" tabindex="-1">{{ saving ? 'Đang xử lý yêu cầu…' : checking ? 'Đang tra cứu kết quả…' : 'Yêu cầu chưa rõ kết quả' }}</h2><p>{{ pending.operation === planSaveOperation ? 'Lưu kế hoạch nháp' : 'Phát hành chờ sạp nhận' }} · {{ workflow?.payload.code }} · {{ workflow?.context.site_label }}</p><p v-if="pending.failure" role="status">{{ pending.failure }}</p><p v-if="storageWarning" role="alert">{{ storageWarning }}</p></div><div v-if="pending.state === 'unknown'" class="st-plan-recovery-actions"><button type="button" class="st-btn" :disabled="busy" @click="lookup">Tra cứu kết quả</button><button type="button" class="st-btn st-btn--primary" :disabled="busy || !pending.lookup_checked" @click="retryCommand">Gửi lại cùng yêu cầu</button></div></section>
            <section v-if="!identityMismatch" class="st-plan-card" data-plan-region="card">
                <header class="st-plan-card-header" data-plan-region="card_header"><div><span class="st-plan-code" data-plan-region="code">{{ displayedCode }}</span><span class="st-plan-draft-badge" data-plan-region="draft_badge">{{ workflow?.sent ? 'Đã phát hành · Chờ sạp nhận' : 'Kế hoạch nháp · Chưa tăng tồn' }}</span></div><span class="st-plan-unique-badge" data-plan-region="unique_badge">Chống trùng mã lần giao</span></header>
                <form class="st-plan-form" data-plan-region="form" novalidate @submit.prevent="openReview">
                    <div class="st-plan-header-fields" data-plan-region="fields">
                        <div class="st-plan-field" data-plan-region="supplier_field"><label for="st-plan-supplier_id">Nhà cung cấp *</label><select id="st-plan-supplier_id" v-model="draft.supplier_id" class="st-plan-select" data-plan-region="supplier" required :disabled="formLocked" :aria-invalid="!!errors.supplier_id || undefined" :aria-describedby="described('supplier_id')" @change="edited('supplier_id')"><option value="">Chọn nhà cung cấp</option><option v-for="item in supplierChoices" :key="item.id" :value="item.id">{{ item.label }}</option></select><span v-if="errors.supplier_id" id="st-plan-supplier_id-error" class="st-sr-only">{{ errors.supplier_id }}</span></div>
                        <div class="st-plan-field" data-plan-region="site_field"><label for="st-plan-site_id">Sạp nhận (chọn cục bộ) *</label><select id="st-plan-site_id" v-model="draft.site_id" class="st-plan-select" data-plan-region="site" required :disabled="formLocked" :aria-invalid="!!errors.site_id || undefined" :aria-describedby="described('site_id')" @change="siteChanged"><option value="">Chọn sạp nhận</option><option v-for="item in siteChoices" :key="item.id" :value="item.id">{{ item.label }}</option></select><span v-if="errors.site_id" id="st-plan-site_id-error" class="st-sr-only">{{ errors.site_id }}</span></div>
                        <div class="st-plan-field" data-plan-region="date_field"><label for="st-plan-expected_date">Ngày nhận dự kiến *</label><input id="st-plan-expected_date" v-model="draft.expected_date" class="st-plan-input st-plan-mono" type="date" min="1000-01-01" max="9999-12-31" data-plan-region="date" required :disabled="formLocked" :aria-invalid="!!errors.expected_date || undefined" :aria-describedby="described('expected_date')" @input="edited('expected_date')" /><span v-if="errors.expected_date" id="st-plan-expected_date-error" class="st-sr-only">{{ errors.expected_date }}</span></div>
                        <div class="st-plan-field" data-plan-region="delivery_code_field"><label for="st-plan-code">Mã lần giao *</label><input id="st-plan-code" v-model="draft.code" class="st-plan-input st-plan-mono" type="text" maxlength="60" data-plan-region="delivery_code" required :disabled="formLocked" :aria-invalid="!!errors.code || undefined" :aria-describedby="described('code')" @input="edited('code')" /><span v-if="errors.code" id="st-plan-code-error" class="st-sr-only">{{ errors.code }}</span></div>
                    </div>
                    <section class="st-plan-lines" data-plan-region="lines" aria-labelledby="st-plan-lines-title"><header><h2 id="st-plan-lines-title">Danh sách mặt hàng dự kiến</h2><button type="button" class="st-btn st-plan-add" data-plan-region="add" :disabled="formLocked || draft.lines.length >= 200" @click="addLine"><span class="st-icon" aria-hidden="true">add</span>Thêm dòng hàng</button></header>
                        <div class="st-plan-table-wrap"><div class="st-plan-table-scroll" tabindex="0" role="region" aria-label="Các dòng hàng dự kiến, có thể cuộn ngang"><table class="st-plan-table" data-plan-region="table"><thead data-plan-region="thead"><tr><th scope="col" data-plan-region="product_th">Sản phẩm</th><th scope="col" data-plan-region="qty_th">Kg dự kiến</th><th scope="col" data-plan-region="cost_th">Giá vốn dự kiến (tùy chọn)</th><th scope="col" data-plan-region="delete_th">Xóa</th></tr></thead><tbody><tr v-for="(line, index) in draft.lines" :key="line.key" data-plan-region="row"><td data-plan-region="product_td"><select :id="fieldId(`lines.${index}.product_id`)" v-model="line.product_id" class="st-plan-select st-plan-product" data-plan-region="product" :aria-label="`Sản phẩm dòng ${index + 1}`" required :disabled="formLocked" :aria-invalid="!!errors[`lines.${index}.product_id`] || undefined" :aria-describedby="described(`lines.${index}.product_id`)" @change="edited(`lines.${index}.product_id`)"><option value="">Chọn sản phẩm</option><option v-for="item in productChoices" :key="item.id" :value="item.id">{{ item.label }}</option></select><span v-if="errors[`lines.${index}.product_id`]" :id="fieldId(`lines.${index}.product_id`) + '-error'" class="st-sr-only">{{ errors[`lines.${index}.product_id`] }}</span></td><td data-plan-region="qty_td"><input :id="fieldId(`lines.${index}.planned_qty`)" v-model="line.planned_qty" class="st-plan-input st-plan-qty st-plan-mono" type="text" inputmode="decimal" autocomplete="off" data-plan-region="qty" title="Dấu chấm phân cách hàng nghìn; dấu phẩy phân cách phần thập phân, tối đa 3 số lẻ." :aria-label="`Kg dự kiến dòng ${index + 1}`" required :disabled="formLocked" :aria-invalid="!!errors[`lines.${index}.planned_qty`] || undefined" :aria-describedby="described(`lines.${index}.planned_qty`, true)" @input="edited(`lines.${index}.planned_qty`)" /><span v-if="errors[`lines.${index}.planned_qty`]" :id="fieldId(`lines.${index}.planned_qty`) + '-error'" class="st-sr-only">{{ errors[`lines.${index}.planned_qty`] }}</span></td><td data-plan-region="cost_td"><input :id="fieldId(`lines.${index}.optional_expected_cost`)" v-model="line.optional_expected_cost" class="st-plan-input st-plan-cost" type="text" inputmode="decimal" autocomplete="off" data-plan-region="cost" title="Dấu chấm phân cách hàng nghìn; dấu phẩy phân cách phần thập phân, tối đa 4 số lẻ. Bỏ trống khác giá 0." :placeholder="costVisible ? 'Chưa có giá' : 'Chưa có quyền ghi'" :aria-label="`Giá vốn dự kiến dòng ${index + 1}`" :disabled="formLocked || !costVisible" :aria-invalid="!!errors[`lines.${index}.optional_expected_cost`] || undefined" :aria-describedby="described(`lines.${index}.optional_expected_cost`, true)" @input="edited(`lines.${index}.optional_expected_cost`)" /><span v-if="errors[`lines.${index}.optional_expected_cost`]" :id="fieldId(`lines.${index}.optional_expected_cost`) + '-error'" class="st-sr-only">{{ errors[`lines.${index}.optional_expected_cost`] }}</span></td><td data-plan-region="delete_td"><button type="button" class="st-plan-delete" data-plan-region="delete" :aria-label="`Xóa dòng hàng ${index + 1}`" :disabled="formLocked" @click="removeLine(index)"><span class="st-icon" aria-hidden="true">delete</span></button></td></tr></tbody></table></div></div><span v-if="errors.lines" id="st-plan-lines-error" class="st-sr-only">{{ errors.lines }}</span>
                    </section>
                    <div class="st-plan-field" data-plan-region="notes_field"><label for="st-plan-notes">Ghi chú cho thủ kho sạp</label><input id="st-plan-notes" v-model="draft.notes" class="st-plan-input" type="text" data-plan-region="notes" :disabled="formLocked" :aria-invalid="!!errors.notes || undefined" :aria-describedby="described('notes')" @input="edited('notes')" /><span v-if="errors.notes" id="st-plan-notes-error" class="st-sr-only">{{ errors.notes }}</span></div>
                    <p id="st-plan-number-hint" class="st-sr-only">Dấu chấm phân cách hàng nghìn, dấu phẩy phân cách phần thập phân. Số kg tối đa 3 số lẻ; giá vốn dự kiến tối đa 4 số lẻ. Bỏ trống giá là chưa có giá, khác với giá 0.</p>
                    <footer class="st-plan-footer" data-plan-region="footer"><span class="st-plan-total" data-plan-region="total">Tổng dự kiến: {{ total }} ({{ itemCount }} mặt hàng)</span><div><button type="button" class="st-btn st-plan-save" data-plan-region="save" :disabled="formLocked" @click="saveDraft">{{ saving && pending?.operation === planSaveOperation ? 'Đang lưu…' : 'Lưu kế hoạch nháp' }}</button><button type="submit" class="st-btn st-btn--primary st-plan-publish" data-plan-region="review" :disabled="reviewLocked"><span class="st-icon" aria-hidden="true">send</span><span>Xem lại &amp; Phát hành chờ sạp nhận</span></button></div></footer>
                </form>
            </section>
            <section v-if="workflow?.saved && !identityMismatch" class="st-plan-result" aria-labelledby="st-plan-result-title"><div><h2 id="st-plan-result-title" ref="resultHeading" tabindex="-1">{{ workflow.sent ? 'Đã phát hành chờ sạp nhận' : 'Đã lưu kế hoạch nháp' }} · {{ workflow.payload.code }}</h2><p>{{ workflow.sent ? 'Tác vụ phát hành không ghi tăng tồn kho. Sạp cần kiểm nhận thực tế.' : workflow.blocked ? 'Phiếu đã lưu nhưng chưa phát hành. Mở danh sách để đối chiếu trước khi tiếp tục.' : 'Thông tin đã lưu được giữ chỉ đọc. Chọn Xem lại & Phát hành để xác nhận riêng bước gửi; trang không tự phát hành.' }}</p></div><div class="st-page-actions"><Link v-if="!pending && !busy && !recoveryBlocked" :href="'/crm/purchase-plans/' + workflow.saved.document_id" class="st-btn">Xem chi tiết phiếu nhập</Link><button type="button" class="st-btn" :disabled="busy || !!pending || recoveryBlocked" @click="newPlan">Tạo kế hoạch khác</button></div></section>
        </main>
        <Teleport to="body"><div v-if="reviewMode" class="st-dashboard st-plan-create st-plan-review-backdrop" @click.self="closeReview()"><section ref="dialogPanel" class="st-plan-review-dialog" role="dialog" aria-modal="true" aria-labelledby="st-plan-review-title" @keydown="reviewKey"><header><h2 id="st-plan-review-title" tabindex="-1">{{ reviewMode === 'send' ? 'Xác nhận phát hành chờ sạp nhận' : 'Xem lại kế hoạch trước khi lưu nháp' }}</h2><button type="button" class="st-plan-delete" aria-label="Đóng xem lại" :disabled="saving || !!pending" @click="closeReview()"><span class="st-icon" aria-hidden="true">close</span></button></header><template v-if="shownReviewPayload && shownReviewContext"><p>{{ shownReviewPayload.code }} · {{ shownReviewContext.site_label }} · {{ shownReviewContext.supplier_label }}</p><p>Ngày nhận dự kiến: {{ shownReviewPayload.expected_date.split('-').reverse().join('/') }} · Tổng {{ reviewTotal() }} kg</p><div class="st-plan-table-wrap"><div class="st-plan-table-scroll" tabindex="0" role="region" aria-label="Xem lại các dòng kế hoạch, có thể cuộn ngang"><table class="st-plan-review-table"><thead><tr><th scope="col">Sản phẩm</th><th scope="col">Kg dự kiến</th><th v-if="shownReviewContext.can_manage_cost" scope="col">Giá vốn dự kiến</th></tr></thead><tbody><tr v-for="(line, index) in shownReviewPayload.lines" :key="line.product_id"><td>{{ reviewProduct(index) }}</td><td>{{ decimal(line.planned_qty, 3) }} kg</td><td v-if="shownReviewContext.can_manage_cost">{{ line.optional_expected_cost === undefined ? 'Chưa có giá' : decimal(line.optional_expected_cost) + 'đ/kg' }}</td></tr></tbody></table></div></div><p v-if="shownReviewPayload.notes">Ghi chú: {{ shownReviewPayload.notes }}</p><p class="st-plan-review-note">{{ reviewMode === 'send' ? 'Chỉ phát hành kế hoạch đã lưu; tồn kho chỉ tăng khi sạp kiểm nhận.' : 'Bước này chỉ lưu bản nháp. Sau khi lưu thành công, cần xem lại và xác nhận riêng bước phát hành.' }}</p></template><footer><button type="button" class="st-btn" :disabled="saving || !!pending" @click="closeReview()">Quay lại</button><button type="button" class="st-btn st-btn--primary" :disabled="busy || !!pending || recoveryBlocked" @click="confirmReview">{{ reviewMode === 'send' ? 'Phát hành chờ sạp nhận' : 'Lưu kế hoạch nháp' }}</button></footer><section v-if="pending" ref="dialogPending" class="st-plan-recovery" role="status" tabindex="-1"><p>{{ saving ? 'Đang xử lý yêu cầu…' : pending.failure }}</p><p v-if="storageWarning" role="alert">{{ storageWarning }}</p><div v-if="pending.state === 'unknown'" class="st-plan-recovery-actions"><button type="button" class="st-btn" :disabled="busy" @click="lookup">Tra cứu kết quả</button><button type="button" class="st-btn" :disabled="busy || !pending.lookup_checked" @click="retryCommand">Gửi lại cùng yêu cầu</button><button type="button" class="st-btn" :disabled="busy" @click="closeReview(true)">Về form, giữ yêu cầu</button></div></section></section></div></Teleport>
    </StitchLayout>
</template>
