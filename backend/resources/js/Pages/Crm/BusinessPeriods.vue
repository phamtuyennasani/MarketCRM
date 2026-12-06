<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import StitchLayout from '../../Layouts/StitchLayout.vue';
import { ApiError, api, clearToast, message, notify, queryString } from '../../crm/api';
import { localDate } from '../../crm/dashboard';
import { object, type Data } from '../../crm/types';
import { businessPeriodLabels, nextCalendarDate, participantStatusLabels, periodDraftErrors, periodDraftLabel, periodDraftPayload, type BusinessPeriodParticipant, type BusinessPeriodRow, type BusinessPeriodsData, type BusinessPeriodsFilters, type PeriodDraftCommand, type PeriodDraftInput } from '../../crm/business-periods';
import '../../../css/stitch-business-periods.css';

const props = defineProps<{
    user: { id?: string; name: string; username?: string | null };
    navigationKeys?: string[]; initialFilters?: Partial<BusinessPeriodsFilters>; siteCount?: number; canManagePeriods?: boolean;
}>();
const data = ref<BusinessPeriodsData | null>(null), loading = ref(true), failure = ref('');
const page = ref(props.initialFilters?.page ?? 1), periodId = ref(props.initialFilters?.period_id ?? ''), participantPage = ref(props.initialFilters?.participant_page ?? 1);
const today = localDate(new Date().toISOString());
const draft = ref<PeriodDraftInput>({ start_date: today, end_date: nextCalendarDate(today) ?? '', code: '' });
const errors = ref<Partial<Record<keyof PeriodDraftInput, string>>>({});
const pending = ref<PeriodDraftCommand | null>(null), saving = ref(false), checking = ref(false), storageWarning = ref(''), recoveryBlocked = ref(false);
const main = ref<HTMLElement>(), retryButton = ref<HTMLButtonElement>(), participantsHeading = ref<HTMLElement>(), recoveryHeading = ref<HTMLElement>(), storageError = ref<HTMLElement>();
let request: AbortController | undefined, generation = 0, lookupRequest: AbortController | undefined, lookupGeneration = 0, mounted = false, storageWorks = true;
const owner = props.user.id ?? props.user.username ?? '', storageKey = owner ? 'crm:business-periods:create:v1:' + encodeURIComponent(owner) : '';
const rows = computed(() => data.value?.periods.rows ?? []), participants = computed(() => data.value?.participants.rows ?? []);
const canManage = computed(() => data.value?.capabilities.manage ?? props.canManagePeriods ?? false);
const formLocked = computed(() => loading.value || !!failure.value || saving.value || checking.value || recoveryBlocked.value || pending.value !== null || !canManage.value);
const draftLabel = computed(() => periodDraftLabel(draft.value.start_date, draft.value.end_date));
const unknown = computed(() => pending.value?.state === 'unknown');
const emptyPagination = { page: 1, last_page: 1, total: 0, per_page: 5 };
const pagination = computed(() => data.value?.periods.pagination ?? emptyPagination);
const participantPagination = computed(() => data.value?.participants.pagination ?? { ...emptyPagination, per_page: 4 });
function failed(error: unknown) { return error instanceof TypeError ? 'Không thể kết nối. Vui lòng thử lại.' : message(error); }
function filters() { return { page: page.value, period_id: periodId.value, participant_page: participantPage.value }; }
async function load() {
    clearToast(); request?.abort(); const current = ++generation, controller = new AbortController(); request = controller;
    loading.value = true; failure.value = ''; data.value = null;
    try {
        const payload = await api('/crm/business-periods/data?' + queryString(filters()), { signal: controller.signal });
        if (current !== generation) return;
        const result = object(payload.data ?? payload) as unknown as BusinessPeriodsData;
        if (!result.capabilities || !Array.isArray(result.periods?.rows) || !Array.isArray(result.participants?.rows) || !result.scope) throw new Error('Không đọc được danh sách kỳ vận hành. Vui lòng tải lại.');
        data.value = result; page.value = result.periods.pagination.page; participantPage.value = result.participants.pagination.page; periodId.value = result.selected_period_id ?? '';
    } catch (error) { if (current === generation && !controller.signal.aborted) failure.value = failed(error); }
    finally { if (current === generation) loading.value = false; }
}
async function retry() { const work = load(), current = generation; await work; if (current !== generation) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus(); }
async function selectPeriod(row: BusinessPeriodRow) {
    if (loading.value || row.id === periodId.value) return;
    periodId.value = row.id; participantPage.value = 1; const work = load(), current = generation; await work;
    if (current !== generation) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else participantsHeading.value?.focus();
}
async function pageTo(value: number, participant = false) {
    if (loading.value) return;
    if (participant) participantPage.value = value; else page.value = value;
    const work = load(), current = generation; await work;
    if (current !== generation) return;
    await nextTick();
    if (failure.value) retryButton.value?.focus();
    else if (participant) participantsHeading.value?.focus();
    else main.value?.focus();
}
function progress(row: BusinessPeriodRow) {
    if (row.status === 'DRAFT') return 'Chưa kích hoạt';
    if (row.status === 'CANCELLED') return 'Hủy từ bản nháp';
    const value = row.progress;
    if (row.status === 'ACTIVE') return `${value.closed_count}/${value.participating_count} sạp đã chốt ca`;
    if (row.status === 'CLOSED') return `${value.closed_count}/${value.participating_count} sạp hoàn tất`;
    if (!value.waiting_count) return 'Không còn sạp chờ chốt ca';
    const names = value.waiting_site_labels.join(', '), more = value.waiting_more_count > 0 ? ` và ${value.waiting_more_count} sạp khác` : '';
    return names ? `Chờ ${names}${more} chốt ca` : `Chờ ${value.waiting_count} sạp chốt ca`;
}
function plannedPeriodAction() { notify('Màn Thao tác kỳ (Kích hoạt / Hủy / Đóng) đang được hoàn thiện theo thiết kế Stitch.', 'success'); }
function plannedShift() { notify('Màn Chi tiết ca chỉ đọc đang được hoàn thiện theo thiết kế Stitch.', 'success'); }
function participantCaption(row: BusinessPeriodParticipant) {
    if (row.status === 'NOT_OPEN') return 'Chưa phát sinh ca';
    if (row.status === 'NOT_OPERATING') return 'Sạp mới chưa sẵn sàng';
    if (row.status === 'SKIPPED') return row.skip_reason ? 'Lý do: ' + row.skip_reason : 'Chưa có lý do đã lưu';
    return !row.can_view_shift ? 'Chưa có quyền xem ca' : '';
}
function startChanged() {
    const next = nextCalendarDate(draft.value.start_date); if (next) draft.value.end_date = next;
    delete errors.value.start_date; delete errors.value.end_date;
}
function edited(field: keyof PeriodDraftInput) { delete errors.value[field]; }
function focusField(field: string) { nextTick(() => document.getElementById('st-period-' + field)?.focus()); }
function warnStorage() { storageWorks = false; storageWarning.value = 'Trình duyệt chưa lưu được yêu cầu tạm. Giữ trang này mở; đừng tải lại hoặc rời trang khi chưa rõ kết quả.'; }
function persist() {
    if (recoveryBlocked.value) return;
    if (!storageKey) { if (pending.value) warnStorage(); return; }
    try { if (pending.value) sessionStorage.setItem(storageKey, JSON.stringify({ version: 1, owner, command: pending.value })); else sessionStorage.removeItem(storageKey); }
    catch { warnStorage(); }
}
function restore() {
    if (!storageKey) return;
    let raw: string | null;
    try { raw = sessionStorage.getItem(storageKey); }
    catch { warnStorage(); return; }
    if (!raw) return;
    try {
        const stored = object(JSON.parse(raw)), command = object(stored.command), body = object(command.body);
        const input = { start_date: String(body.start_date ?? ''), end_date: String(body.end_date ?? ''), code: String(body.code ?? '') };
        if (stored.version !== 1 || stored.owner !== owner || command.operation !== 'shifts.period.create' || typeof command.request_key !== 'string' || !/^[\x21-\x7e]{1,128}$/.test(command.request_key) || !['ready', 'saving', 'unknown'].includes(String(command.state)) || typeof body.start_date !== 'string' || typeof body.end_date !== 'string' || body.code !== undefined && (typeof body.code !== 'string' || !body.code || body.code !== body.code.trim()) || Object.keys(periodDraftErrors(input)).length || Object.keys(body).some(key => !['start_date', 'end_date', 'code'].includes(key))) throw new Error('Invalid saved command');
        draft.value = input;
        pending.value = { operation: 'shifts.period.create', request_key: String(command.request_key), body: Object.freeze(periodDraftPayload(input)), state: 'unknown', lookup_checked: false, failure: 'Đã khôi phục yêu cầu trong phiên. Tra cứu kết quả trước khi gửi lại; hệ thống không tự gửi.' };
        persist();
    } catch {
        recoveryBlocked.value = true;
        storageWarning.value = 'Không đọc được yêu cầu tạo kỳ đã lưu trong phiên. Đã khóa lưu bản nháp mới và giữ nguyên bản yêu cầu cũ. Cần kiểm tra, xử lý yêu cầu đã lưu trước khi tải lại trang để tiếp tục; không tạo mã yêu cầu thay thế.';
        nextTick(() => storageError.value?.focus());
    }
}
function validResult(result: Data, command: PeriodDraftCommand) {
    return typeof result.document_id === 'string' && /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(result.document_id)
        && result.status === 'DRAFT' && result.version === 1
        && result.operation === command.operation && result.request_key === command.request_key && result.site_id === null;
}
async function created(result: Data) {
    pending.value = null; persist(); errors.value = {}; draft.value.code = '';
    if (!mounted) return;
    page.value = 1; periodId.value = String(result.document_id); participantPage.value = 1;
    await load(); if (!mounted) return;
    await nextTick(); if (failure.value) retryButton.value?.focus(); else { participantsHeading.value?.focus(); notify('Đã lưu kỳ nháp mới.', 'success'); }
}
function unknownResult(command: PeriodDraftCommand, text: string) { command.state = 'unknown'; command.failure = text; command.lookup_checked = false; persist(); }
function rejected(error: ApiError) {
    const body = error.body, fields = object(object(body.details).errors ?? body.errors), next: Partial<Record<keyof PeriodDraftInput, string>> = {};
    for (const field of ['start_date', 'end_date', 'code'] as const) { const value = fields[field]; if (value !== undefined) next[field] = Array.isArray(value) ? String(value[0]) : String(value); }
    if (body.code === 'PERIOD_DATE_EXISTS') next.start_date = 'Ngày bắt đầu đã có kỳ chưa hủy. Chọn ngày khác hoặc kiểm tra kỳ hiện có.';
    errors.value = next; pending.value = null; persist();
    const first = Object.keys(next)[0]; notify(first ? next[first as keyof PeriodDraftInput]! : failed(error));
    if (first) focusField(first); else nextTick(() => main.value?.focus());
}
async function post(command: PeriodDraftCommand) {
    if (saving.value || checking.value || command.state === 'unknown' && !command.lookup_checked) return;
    const previouslyUnknown = command.state === 'unknown'; saving.value = true; command.state = 'saving'; command.failure = ''; persist();
    try {
        const result = await api('/api/office/v1/business-periods', { method: 'POST', headers: { 'Idempotency-Key': command.request_key }, body: JSON.stringify(command.body) });
        if (validResult(result, command)) await created(result);
        else unknownResult(command, 'Chưa rõ kỳ đã được tạo hay chưa. Giữ nguyên yêu cầu và tra cứu kết quả trước khi gửi lại.');
    } catch (error) {
        const uncertain = !(error instanceof ApiError) || error.status >= 500 || error.status === 202 || ['REQUEST_IN_PROGRESS', 'REQUEST_KEY_CONFLICT', 'REQUEST_RESULT_NOT_FOUND', 'REQUEST_RESULT_UNKNOWN'].includes(String(error.body.code)) || previouslyUnknown && [401, 403, 404, 419].includes(error.status);
        if (uncertain) unknownResult(command, failed(error)); else { if (mounted) rejected(error); else { pending.value = null; persist(); } }
    } finally { saving.value = false; if (mounted && pending.value) { await nextTick(); recoveryHeading.value?.focus(); } }
}
async function saveDraft() {
    if (formLocked.value) return;
    const next = periodDraftErrors(draft.value);
    if (!next.start_date && rows.value.some(row => row.start_date === draft.value.start_date && row.status !== 'CANCELLED')) next.start_date = 'Ngày bắt đầu đã có kỳ chưa hủy. Chọn ngày khác hoặc kiểm tra kỳ hiện có.';
    errors.value = next; const first = Object.keys(next)[0];
    if (first) { notify(next[first as keyof PeriodDraftInput]!); focusField(first); return; }
    const command: PeriodDraftCommand = { operation: 'shifts.period.create', request_key: crypto.randomUUID(), body: Object.freeze(periodDraftPayload(draft.value)), state: 'ready', lookup_checked: false, failure: '' };
    pending.value = command; persist(); await post(pending.value);
}
async function lookup() {
    const command = pending.value; if (!command || !unknown.value || saving.value || checking.value) return;
    lookupRequest?.abort(); const current = ++lookupGeneration, controller = new AbortController(); lookupRequest = controller; checking.value = true;
    try {
        const result = await api('/api/office/v1/request-results?' + queryString({ operation: command.operation, request_key: command.request_key }), { signal: controller.signal });
        if (current !== lookupGeneration || controller.signal.aborted) return;
        command.lookup_checked = true;
        if (validResult(result, command)) await created(result);
        else { command.failure = 'Yêu cầu chưa có kết quả xác định. Có thể tra cứu hoặc gửi lại cùng yêu cầu.'; persist(); }
    } catch (error) {
        if (current !== lookupGeneration || controller.signal.aborted) return;
        command.lookup_checked = true; command.failure = error instanceof ApiError && ['REQUEST_RESULT_NOT_FOUND', 'REQUEST_RESULT_UNKNOWN', 'REQUEST_IN_PROGRESS'].includes(String(error.body.code)) ? 'Yêu cầu chưa có kết quả xác định. Có thể tra cứu hoặc gửi lại cùng yêu cầu.' : failed(error); persist();
    } finally { if (current === lookupGeneration) { checking.value = false; lookupRequest = undefined; if (mounted && pending.value) { await nextTick(); recoveryHeading.value?.focus(); } } }
}
function retryCommand() { const command = pending.value; if (command && unknown.value && command.lookup_checked) post(command); }
function beforeUnload(event: BeforeUnloadEvent) { if (saving.value || pending.value && !storageWorks) { event.preventDefault(); event.returnValue = ''; } }
const stopNavigation = router.on('before', () => {
    if (saving.value || pending.value && !storageWorks) { notify(saving.value ? 'Đang lưu kỳ nháp. Vui lòng chờ kết quả trước khi rời trang.' : storageWarning.value); return false; }
});
onMounted(() => { mounted = true; restore(); load(); window.addEventListener('beforeunload', beforeUnload); });
onUnmounted(() => { mounted = false; request?.abort(); generation++; lookupRequest?.abort(); lookupGeneration++; persist(); stopNavigation(); window.removeEventListener('beforeunload', beforeUnload); });
</script>

<template>
    <Head title="Quản lý Kỳ vận hành" />
    <StitchLayout class="st-business-periods" shell-variant="compact" :user="user" :navigation-keys="navigationKeys ?? []" active-key="business-periods" :loading="loading" :failure="failure" :exporting="false" :export-disabled="true" main-id="st-periods-main">
        <main id="st-periods-main" ref="main" class="st-main" tabindex="-1" :aria-busy="loading">
            <div class="st-periods-heading"><div><h1>Quản lý Kỳ vận hành (Kỳ qua đêm: Ngày kết thúc = Ngày bắt đầu + 1 ngày)</h1><p>Mỗi kỳ là 1 đêm vận hành liên tiếp (end_date = start_date + 1 ngày). Nhãn kỳ tự sinh đầy đủ hai ngày, chỉ đọc (không có ô Tên kỳ tự do). CRM không mở/chốt ca nhân viên.</p></div><button v-if="canManage" type="button" class="st-btn st-btn--primary st-periods-actions" :disabled="loading || !!failure" @click="plannedPeriodAction"><span class="st-icon" aria-hidden="true">tune</span>Thao tác kỳ (Kích hoạt / Hủy / Đóng)</button></div>
            <div v-if="failure" class="st-notice" role="alert">{{ failure }} <button ref="retryButton" type="button" class="st-inline-link" @click="retry">Thử lại</button></div>
            <p v-if="storageWarning && !pending" ref="storageError" class="st-notice" role="alert" tabindex="-1">{{ storageWarning }}</p>
            <section v-if="pending" class="st-period-recovery" aria-labelledby="st-period-recovery-title"><div><h2 id="st-period-recovery-title" ref="recoveryHeading" tabindex="-1">{{ saving ? 'Đang lưu kỳ nháp…' : checking ? 'Đang tra cứu kết quả…' : 'Yêu cầu tạo kỳ chưa rõ kết quả' }}</h2><p>{{ periodDraftLabel(pending.body.start_date, pending.body.end_date) }}<template v-if="pending.body.code"> · {{ pending.body.code }}</template></p><p v-if="pending.failure" role="status">{{ pending.failure }}</p><p v-if="storageWarning" role="alert">{{ storageWarning }}</p></div><div v-if="unknown" class="st-period-recovery-actions"><button type="button" class="st-btn" :disabled="saving || checking" @click="lookup">Tra cứu kết quả</button><button type="button" class="st-btn st-btn--primary st-period-save" :disabled="saving || checking || !pending.lookup_checked" @click="retryCommand">Gửi lại cùng yêu cầu</button></div></section>
            <section class="st-periods-panel st-periods-list" aria-labelledby="st-periods-list-title"><h2 id="st-periods-list-title">Danh sách Kỳ vận hành (đủ 5 trạng thái · Chuỗi kỳ qua đêm 1 ngày)</h2><div class="st-periods-table-wrap" tabindex="0" role="region" aria-label="Bảng kỳ vận hành, có thể cuộn ngang"><table class="st-periods-table"><colgroup><col style="width:246.25px" /><col style="width:96.9375px" /><col style="width:171.2083px" /><col style="width:241.5521px" /><col style="width:202.71875px" /></colgroup><thead><tr><th scope="col">Nhãn kỳ (Tự sinh, chỉ đọc)</th><th scope="col">Mã kỳ</th><th scope="col">Trạng thái</th><th scope="col" :title="data?.scope.progress_label">Tiến độ sạp</th><th scope="col">Thao tác</th></tr></thead><tbody><tr v-for="row in rows" :key="row.id" :class="{ 'is-selected': row.id === periodId }"><td><button type="button" class="st-period-date-button" :disabled="loading" :aria-current="row.id === periodId ? 'true' : undefined" :aria-label="'Xem sạp tham gia kỳ ' + row.label" @click="selectPeriod(row)">{{ row.label }}</button></td><td><span class="st-period-code">{{ row.code }}</span></td><td><span class="st-period-pill" :class="'st-period-pill--' + row.status">{{ businessPeriodLabels[row.status] }}</span></td><td class="st-period-progress" :class="{ 'st-period-progress--number': row.status === 'ACTIVE' || row.status === 'CLOSED' }" :title="data?.scope.progress_label">{{ progress(row) }}</td><td><button v-if="row.can_manage && (row.status === 'DRAFT' || row.status === 'ACTIVE')" type="button" class="st-period-row-action" @click="plannedPeriodAction">{{ row.status === 'DRAFT' ? 'Kích hoạt / Hủy nháp' : 'Đóng kỳ / Bỏ qua sạp' }}</button><span v-else class="st-period-muted">{{ row.status === 'CANCELLED' ? '—' : row.status === 'CLOSING' ? 'Đang đối soát' : 'Chỉ đọc' }}</span></td></tr><tr v-if="!rows.length"><td colspan="5" class="st-periods-empty" role="status">{{ loading ? 'Đang tải kỳ vận hành…' : failure ? 'Chưa tải được danh sách kỳ.' : 'Chưa có kỳ vận hành trong phạm vi quyền.' }}</td></tr></tbody></table></div><nav v-if="pagination.last_page > 1" class="st-periods-pagination" aria-label="Phân trang kỳ vận hành"><span>Trang {{ pagination.page }} / {{ pagination.last_page }}</span><button type="button" class="st-btn st-btn--small" :disabled="loading || pagination.page <= 1" @click="pageTo(pagination.page - 1)">Trước</button><button type="button" class="st-btn st-btn--small" :disabled="loading || pagination.page >= pagination.last_page" @click="pageTo(pagination.page + 1)">Sau</button></nav></section>
            <div class="st-periods-bottom">
                <form v-if="canManage" class="st-periods-panel st-periods-draft" novalidate aria-labelledby="st-periods-draft-title" @submit.prevent="saveDraft"><h2 id="st-periods-draft-title">Tạo / Lưu kỳ Nháp mới (1 ngày qua đêm)</h2><div class="st-periods-fields"><div class="st-period-field"><label for="st-period-start_date">Ngày bắt đầu *</label><input id="st-period-start_date" v-model="draft.start_date" class="st-period-input" type="date" min="1000-01-01" max="9999-12-30" required :disabled="formLocked" :aria-invalid="errors.start_date ? true : undefined" :aria-describedby="errors.start_date ? 'st-period-start-error' : undefined" @change="startChanged" /><span v-if="errors.start_date" id="st-period-start-error" class="st-sr-only">{{ errors.start_date }}</span></div><div class="st-period-field"><label for="st-period-end_date">Ngày kết thúc (+1 ngày) *</label><input id="st-period-end_date" v-model="draft.end_date" class="st-period-input" type="date" min="1000-01-02" max="9999-12-31" required :disabled="formLocked" :aria-invalid="errors.end_date ? true : undefined" :aria-describedby="errors.end_date ? 'st-period-end-error' : undefined" @input="edited('end_date')" /><span v-if="errors.end_date" id="st-period-end-error" class="st-sr-only">{{ errors.end_date }}</span></div><div class="st-period-field"><label for="st-period-label">Nhãn kỳ tự sinh (chỉ đọc)</label><input id="st-period-label" :value="draftLabel" class="st-period-input" type="text" readonly aria-readonly="true" :title="draftLabel" /></div><div class="st-period-field"><label for="st-period-code">Mã kỳ (tùy chọn)</label><input id="st-period-code" v-model="draft.code" class="st-period-input" type="text" maxlength="50" autocomplete="off" :disabled="formLocked" :aria-invalid="errors.code ? true : undefined" :aria-describedby="'st-period-code-format' + (errors.code ? ' st-period-code-error' : '')" @input="edited('code')" /><span id="st-period-code-format" class="st-sr-only">Tối đa 50 ký tự, chỉ gồm chữ in hoa, chữ số, dấu gạch ngang hoặc gạch dưới. Bỏ trống để hệ thống tự sinh mã.</span><span v-if="errors.code" id="st-period-code-error" class="st-sr-only">{{ errors.code }}</span></div></div><p class="st-period-rule">Kiểm tra hợp lệ: Bắt buộc Ngày kết thúc = Ngày bắt đầu + 1 ngày và không trùng ngày với kỳ chưa hủy (trừ kỳ Đã hủy).</p><div class="st-periods-draft-footer"><button type="submit" class="st-btn st-btn--primary st-period-save" :disabled="formLocked">{{ saving ? 'Đang lưu…' : 'Lưu bản nháp' }}</button></div></form>
                <section v-else class="st-periods-panel st-periods-draft" aria-label="Phạm vi xem kỳ vận hành"><h2>Kỳ vận hành trong phạm vi quyền</h2><p class="st-period-muted">Bạn có quyền xem kỳ và tiến độ tại các sạp được phân quyền. Tạo kỳ nháp và thao tác kỳ cần quyền quản lý kỳ vận hành.</p><p v-if="data?.scope.partial" class="st-period-muted">{{ data.scope.progress_label }}. Số liệu không đại diện cho các sạp ngoài phạm vi quyền.</p></section>
                <section class="st-periods-panel st-periods-participants" aria-labelledby="st-periods-participants-title"><div class="st-periods-participant-heading"><h2 id="st-periods-participants-title" ref="participantsHeading" tabindex="-1">Chi tiết sạp tham gia<template v-if="data?.participants.label"> · {{ data.participants.label }}</template></h2><p>Danh sách động theo sạp đang cấu hình</p></div><ul v-if="participants.length" class="st-period-participants"><li v-for="row in participants" :key="row.site_id" class="st-period-participant"><strong>{{ row.site_name }}</strong><div class="st-period-participant-state"><span class="st-period-pill" :class="'st-period-pill--' + (row.status === 'CLOSED' ? 'CLOSED-PARTICIPANT' : row.status)">{{ participantStatusLabels[row.status] }}</span><button v-if="row.can_view_shift && row.shift_id && ['CLOSED', 'OPEN', 'COUNTING'].includes(row.status)" type="button" class="st-period-row-action" @click="plannedShift">Xem ca (chỉ đọc)</button><span v-else class="st-period-participant-caption">{{ participantCaption(row) }}</span></div></li></ul><p v-else class="st-periods-empty" role="status">{{ loading ? 'Đang tải sạp tham gia…' : failure ? 'Chưa tải được chi tiết sạp.' : data?.selected_period_id ? 'Chưa có sạp tham gia trong phạm vi quyền.' : 'Chọn một kỳ để xem sạp tham gia.' }}</p><nav v-if="participantPagination.last_page > 1" class="st-periods-pagination" aria-label="Phân trang sạp tham gia"><span>Trang {{ participantPagination.page }} / {{ participantPagination.last_page }}</span><button type="button" class="st-btn st-btn--small" :disabled="loading || participantPagination.page <= 1" @click="pageTo(participantPagination.page - 1, true)">Trước</button><button type="button" class="st-btn st-btn--small" :disabled="loading || participantPagination.page >= participantPagination.last_page" @click="pageTo(participantPagination.page + 1, true)">Sau</button></nav></section>
            </div>
        </main>
    </StitchLayout>
</template>
