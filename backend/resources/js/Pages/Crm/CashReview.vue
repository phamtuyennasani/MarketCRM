<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import StitchLayout from '../../Layouts/StitchLayout.vue';
import SearchSelect from '../../Components/Stitch/SearchSelect.vue';
import { ApiError, api, clearToast, message, notify, queryString } from '../../crm/api';
import { decimal, localDate, money, timestamp } from '../../crm/dashboard';
import { object, type Data, type Option } from '../../crm/types';
import { cashCommandLabel, cashMoney, cashMoneyInput, cashReasonError, cashTokenRefreshRejected, cashUuid, refreshCashToken, validCashCommand, validCashResult, type CashCommand, type CashCountCard, type CashOperation, type CashRemittanceCard, type CashReviewData, type CashReviewFilters, type CashReviewReceipt, type RemittanceInput, type RemittancePreview } from '../../crm/cash-review';
import '../../../css/stitch-cash-review.css';

const props = defineProps<{ user: { id?: string; name: string; username?: string | null }; navigationKeys?: string[]; initialFilters?: Partial<CashReviewFilters>; initialSiteOption?: Option | null }>();
const data = ref<CashReviewData | null>(null), loading = ref(true), failure = ref(''), exporting = ref(false);
const siteId = ref(props.initialFilters?.site_id ?? ''), kind = ref<CashReviewFilters['kind']>(props.initialFilters?.kind ?? 'all'), page = ref(props.initialFilters?.page ?? 1), selectedSite = ref(props.initialSiteOption ?? null);
const main = ref<HTMLElement>(), retryButton = ref<HTMLButtonElement>(), recoveryHeading = ref<HTMLElement>(), storageError = ref<HTMLElement>(), dialogPending = ref<HTMLElement>();
const pending = ref<CashCommand | null>(null), saving = ref(false), checking = ref(false), storageWarning = ref(''), recoveryBlocked = ref(false), resultNotice = ref('');
const dialog = ref<'approve' | 'return' | 'remittance' | null>(null), count = ref<CashCountCard | null>(null), remittance = ref<CashRemittanceCard | null>(null);
const reason = ref(''), actualAmount = ref(''), remainderNotDelivered = ref(false), errors = ref<Record<string, string>>({});
const preview = ref<RemittancePreview | null>(null), previewInput = ref<Readonly<RemittanceInput> | null>(null), previewing = ref(false), dialogPanel = ref<HTMLElement>(), previewFailure = ref(''), clock = ref(Date.now());
const refreshedPreview = ref<Data | null>(null), refreshingToken = ref(false);
let mounted = false, request: AbortController | undefined, generation = 0, exportRequest: AbortController | undefined, exportGeneration = 0;
let lookupRequest: AbortController | undefined, lookupGeneration = 0, previewRequest: AbortController | undefined, previewGeneration = 0, storageWorks = true, dialogTrigger: HTMLElement | null = null;
let clockTimer: ReturnType<typeof setInterval> | undefined;
const owner = props.user.id ?? '', storageKey = owner ? 'crm:cash-review:command:v1:' + encodeURIComponent(owner) : '';
const busy = computed(() => saving.value || checking.value || previewing.value || refreshingToken.value);
const writeLocked = computed(() => loading.value || !!failure.value || busy.value || !!pending.value || recoveryBlocked.value || !cashUuid(owner));
const filtersLocked = computed(() => busy.value || !!dialog.value);
const rows = computed(() => data.value?.receipts.rows ?? []), oldestCount = computed(() => data.value?.queue.counts.oldest ?? null), oldestRemittance = computed(() => data.value?.queue.remittances.oldest ?? null);
const pagination = computed(() => data.value?.receipts.pagination ?? { page: page.value, last_page: 1, total: 0, per_page: 3 });
const range = computed(() => pagination.value.total ? `${(pagination.value.page - 1) * pagination.value.per_page + 1}–${Math.min(pagination.value.page * pagination.value.per_page, pagination.value.total)}` : '0');
const periodTitle = computed(() => data.value?.period.available ? `Kỳ phiếu thu/chi: ${[data.value.period.code, data.value.period.label].filter(Boolean).join(' · ')}.` : `Kỳ phiếu thu/chi chưa sẵn sàng: ${periodReason(data.value?.period.reason)}`);
const snapshotTitle = computed(() => data.value ? `${data.value.scope.payments_label}. ${periodTitle.value} Cập nhật ${timestamp(data.value.captured_at)}.` : 'Phiếu thu, chi theo phạm vi quyền.');
const previewExpired = computed(() => !preview.value || !Number.isFinite(Date.parse(preview.value.expires_at)) || Date.parse(preview.value.expires_at) <= clock.value);
const remittanceDifference = computed(() => { const value = cashMoneyInput(actualAmount.value), source = remittance.value?.amount; return value && cashMoney(source) && BigInt(value) <= BigInt(source) ? (BigInt(source) - BigInt(value)).toString() : null; });
const remittanceInvalid = computed(() => { const actual = cashMoneyInput(actualAmount.value), source = remittance.value?.amount; return !actual || actual === '0' || !cashMoney(source) || BigInt(actual) > BigInt(source) || remainderNotDelivered.value !== (BigInt(actual) < BigInt(source)) || !!cashReasonError(reason.value); });
const kpis = computed(() => {
    const summary = data.value?.summary, semantics = data.value?.semantics;
    const unavailable = loading.value ? 'Đang tải số liệu…' : failure.value ? 'Chưa tải được số liệu' : 'Chưa đủ dữ liệu được phép hiển thị';
    return [
        { label: 'Thực thu bán hàng', value: amount(summary?.current_sale.amount, summary?.current_sale.available ?? false), caption: summary?.current_sale.caption ?? unavailable, tone: '', title: periodTitle.value + ' ' + (semantics?.receipts ?? '') },
        { label: 'Thu nợ khách sỉ', value: amount(summary?.debt_collected.amount, summary?.debt_collected.available ?? false), caption: summary?.debt_collected.caption ?? unavailable, tone: 'secondary', title: periodTitle.value + ' ' + (semantics?.mixed ?? '') },
        { label: 'Đã thực chi hoàn trả hàng', value: amount(summary?.refund_paid.amount, summary?.refund_paid.available ?? false), caption: summary?.refund_paid ? summary.refund_paid.caption + (summary.refund_paid.remaining_available && summary.refund_paid.remaining_amount !== null && !summary.refund_paid.caption.includes("còn") ? ` (còn ${amount(summary.refund_paid.remaining_amount)})` : '') : unavailable, tone: 'tertiary', title: periodTitle.value + ' ' + (semantics?.refunds ?? '') },
        { label: 'Chờ duyệt quỹ / nộp tiền', value: summary?.pending.available && summary.pending.count !== null ? `${decimal(String(summary.pending.count))} phiếu` : '—', caption: summary?.pending.caption ?? unavailable, tone: 'warning', title: data.value ? data.value.scope.queue_label + '. ' + semantics?.queue : undefined },
    ];
});
function amount(value: string | null | undefined, available = true) { return available ? money(value) : '—'; }
function periodReason(reason: string | null | undefined) { return ({ PAYMENTS_SCOPE_UNAVAILABLE: 'Chưa có quyền xem phiếu thu trong phạm vi này.', NO_ACTIVE_PERIOD: 'Chưa có kỳ đang hoạt động.', AMBIGUOUS_ACTIVE_PERIOD: 'Có nhiều kỳ đang hoạt động; cần đối chiếu kỳ vận hành.', PERIOD_OUTSIDE_SCOPE: 'Kỳ đang hoạt động chưa bao phủ các sạp trong phạm vi phiếu thu.' } as Record<string, string>)[reason ?? ''] ?? 'Đang chờ dữ liệu kỳ vận hành được xác minh.'; }
function failed(error: unknown) { return error instanceof TypeError ? 'Không thể kết nối. Vui lòng thử lại.' : message(error); }
function filters() { return { site_id: siteId.value, kind: kind.value, page: page.value }; }
function cancelExport() { exportRequest?.abort(); exportRequest = undefined; exportGeneration++; exporting.value = false; }
async function load() {
    cancelExport(); request?.abort(); clearToast(); const current = ++generation, controller = new AbortController(); request = controller;
    loading.value = true; failure.value = ''; data.value = null;
    try {
        const payload = await api('/crm/payment-receipts/data?' + queryString(filters()), { signal: controller.signal });
        if (current !== generation) return;
        const result = object(payload.data ?? payload) as unknown as CashReviewData;
        if (!result.summary || !result.scope || !result.period || !result.queue?.counts || !result.queue.remittances || !Array.isArray(result.receipts?.rows) || !result.receipts.pagination || !result.semantics || typeof result.source_fingerprint !== 'string') throw new Error('Không đọc được dữ liệu đối soát quỹ. Vui lòng tải lại.');
        data.value = result; page.value = result.receipts.pagination.page; selectedSite.value = result.scope.selected_site; siteId.value = result.filters.site_id ?? ''; kind.value = result.filters.kind;
    } catch (error) { if (current === generation && !controller.signal.aborted) failure.value = failed(error); }
    finally { if (current === generation) loading.value = false; }
}
async function retry() { const work = load(), current = generation; await work; if (current !== generation || !mounted) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus(); }
function fromFirstPage() { page.value = 1; load(); }
function siteChosen(option: Option | null) { selectedSite.value = option; fromFirstPage(); }
async function pageTo(value: number) { if (loading.value || filtersLocked.value || value < 1 || value > pagination.value.last_page) return; page.value = value; await retry(); }
function plannedReturns() { notify('Màn Lịch sử trả hàng & Phiếu chi đang được hoàn thiện theo thiết kế Stitch.', 'success'); }
function receiptTime(value: string) { const full = timestamp(value); const match = /^(\d{2}\/\d{2})\/\d{4}\s+·\s+(\d{2}:\d{2})/.exec(full); return match ? `${match[2]} · ${match[1]}` : full; }
function signedAmount(row: CashReviewReceipt) { return row.signed_amount.startsWith('-') ? amount(row.signed_amount) : '+' + amount(row.signed_amount); }
function receiptDescription(row: CashReviewReceipt) { return row.kind === 'refund' && row.refund_details ? `Đợt ${row.refund_details.payout_number} (${compactCash(row.refund_details.paid_amount)} / ${compactCash(row.refund_details.obligation_amount)} phải hoàn)${row.creator ? ' · ' + row.creator.name : ''}` : row.creator ? `Lập bởi ${row.creator.name} (POS)` : 'Chưa có thông tin người lập'; }
function compactCash(value: string) { return cashMoney(value) && BigInt(value) >= 1000n && BigInt(value) % 1000n === 0n ? decimal((BigInt(value) / 1000n).toString()) + 'k' : amount(value); }
function countDescription(card: CashCountCard) { return `${card.staff?.name ?? 'Chưa rõ nhân viên'} · ${card.difference_amount === '0' ? 'Khớp sổ quỹ ' + amount(card.expected_amount) : 'Chênh lệch ' + amount(card.difference_amount)}`; }
function queueEmpty(type: 'counts' | 'remittances') { return loading.value ? 'Đang tải chứng từ…' : failure.value ? 'Chưa tải được chứng từ.' : !data.value?.queue[type].available ? 'Chưa có quyền hoặc chưa đủ dữ liệu được phép hiển thị.' : type === 'counts' ? 'Không có kiểm quỹ chờ duyệt trong phạm vi quyền.' : 'Không có phiếu nộp tiền chờ xác nhận trong phạm vi quyền.'; }
async function exportCsv() {
    if (!data.value || loading.value || failure.value || exporting.value || !data.value.receipts.available) return;
    const snapshot = data.value, current = ++exportGeneration, controller = new AbortController(); exportRequest = controller; exporting.value = true;
    try {
        const response = await fetch('/crm/payment-receipts/export?' + queryString({ ...snapshot.filters, expected_source_fingerprint: snapshot.source_fingerprint }), { signal: controller.signal, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (current !== exportGeneration) return;
        if (!response.ok || response.redirected || !(response.headers.get('Content-Type') ?? '').includes('text/csv')) {
            const body = object(await response.json().catch(() => ({}))); if (current !== exportGeneration) return;
            if (response.status === 409) { failure.value = 'Phiếu thu, chi hoặc quyền đã thay đổi. Tải lại trước khi xuất CSV hoặc quyết định chứng từ.'; clearToast(); await nextTick(); retryButton.value?.focus(); return; }
            if (!response.ok || response.redirected) throw new ApiError(response.redirected ? 401 : response.status, body);
            throw new Error('Chưa thể xuất CSV. Vui lòng thử lại.');
        }
        const blob = await response.blob(); if (current !== exportGeneration || controller.signal.aborted) return;
        const url = URL.createObjectURL(blob);
        try { const link = document.createElement('a'); link.href = url; link.download = 'doi-soat-quy-phieu-thu-' + localDate(snapshot.captured_at) + '.csv'; link.click(); } finally { URL.revokeObjectURL(url); }
        notify('Đã xuất CSV phiếu thu, chi trong phạm vi đang xem.', 'success');
    } catch (error) { if (current === exportGeneration && !controller.signal.aborted) notify(failed(error)); }
    finally { if (current === exportGeneration) { exporting.value = false; exportRequest = undefined; } }
}

function warnStorage() { storageWorks = false; storageWarning.value = 'Trình duyệt chưa lưu được yêu cầu tạm. Giữ trang này mở; đừng tải lại hoặc rời trang khi chưa rõ kết quả.'; }
function persist() {
    if (recoveryBlocked.value) return;
    if (!storageKey) { if (pending.value) warnStorage(); return; }
    try { if (pending.value) sessionStorage.setItem(storageKey, JSON.stringify({ version: 1, owner, command: pending.value })); else sessionStorage.removeItem(storageKey); } catch { warnStorage(); }
}
function restore() {
    if (!storageKey) return;
    let raw: string | null; try { raw = sessionStorage.getItem(storageKey); } catch { warnStorage(); return; }
    if (!raw) return;
    try {
        const stored = object(JSON.parse(raw));
        if (stored.version !== 1 || stored.owner !== owner || !validCashCommand(stored.command, owner)) throw new Error('Invalid saved command');
        const command = stored.command;
        pending.value = { ...command, body: Object.freeze({ ...command.body }), context: Object.freeze({ ...command.context }), state: 'unknown', lookup_checked: false, token_refresh_allowed: false, failure: 'Đã khôi phục yêu cầu trong phiên. Tra cứu kết quả trước khi gửi lại; hệ thống không tự gửi.' }; persist();
    } catch { recoveryBlocked.value = true; storageWarning.value = 'Không đọc được yêu cầu đối soát đã lưu trong phiên. Đã khóa quyết định mới và giữ nguyên bản yêu cầu cũ. Cần kiểm tra yêu cầu đã lưu; không tạo mã yêu cầu thay thế.'; nextTick(() => storageError.value?.focus()); }
}
function unknownResult(command: CashCommand, text: string, keepLookup = false) { command.state = 'unknown'; command.lookup_checked = keepLookup; command.failure = text; persist(); }
function frozenIntent(command: CashCommand) { return command.operation === 'cash.fund-movements.confirm' && 'actual_amount' in command.body ? `Số tiền phiếu: ${amount(command.context.amount)} · Thực nhận: ${amount(command.body.actual_amount)} · ${command.body.remainder_not_delivered ? 'Phần còn lại chưa giao' : 'Nhận đủ'}` : ''; }
function focusRecovery() { nextTick(() => { if (mounted) (dialog.value ? dialogPending.value : recoveryHeading.value)?.focus(); }); }
function commandPath(command: CashCommand) { return command.operation === 'cash.fund-movements.confirm' ? `/api/office/v1/cash-fund-movements/${command.document_id}/confirm` : `/api/office/v1/cash-counts/${command.document_id}/${command.operation === 'cash.counts.approve' ? 'approve' : 'return'}`; }
async function completed(command: CashCommand) {
    pending.value = null; persist();
    if (!mounted) return;
    resultNotice.value = command.operation === 'cash.counts.approve' ? 'Đã duyệt kiểm quỹ. Ca và tiền quỹ được xử lý theo nghiệp vụ tại sạp.' : command.operation === 'cash.counts.return' ? 'Đã trả sửa kiểm quỹ về bản nháp.' : 'Đã xác nhận số tiền thực nhận của phiếu nộp tiền.';
    await closeDialog(true); await load(); if (!mounted) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus(); notify(resultNotice.value, 'success');
}
async function post(command: CashCommand) {
    if (busy.value || recoveryBlocked.value || command.state === 'unknown' && !command.lookup_checked) return;
    refreshedPreview.value = null;
    const wasUnknown = command.state === 'unknown'; saving.value = true; command.state = 'saving'; command.failure = ''; persist();
    try {
        const result = await api(commandPath(command), { method: 'POST', headers: { 'Idempotency-Key': command.request_key }, body: JSON.stringify(command.body) });
        if (validCashResult(result, command)) await completed(command); else unknownResult(command, 'Chưa rõ thao tác đã hoàn tất hay chưa. Giữ nguyên yêu cầu và tra cứu kết quả.');
    } catch (error) {
        const code = error instanceof ApiError ? String(error.body.code) : '';
        const tokenRejected = error instanceof ApiError && cashTokenRefreshRejected(command, wasUnknown, error.status, code);
        if (tokenRejected) command.token_refresh_allowed = true;
        const uncertain = wasUnknown || !(error instanceof ApiError) || error.status >= 500 || [401, 403, 404, 408, 419, 429].includes(error.status) || ['REQUEST_IN_PROGRESS', 'REQUEST_KEY_CONFLICT', 'REQUEST_RESULT_NOT_FOUND'].includes(code);
        if (uncertain) unknownResult(command, failed(error), tokenRejected);
        else { pending.value = null; persist(); if (mounted) { const text = failed(error); preview.value = null; previewInput.value = null; await closeDialog(true); await load(); if (mounted) { await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus(); notify(text); } } }
    } finally { saving.value = false; if (mounted && pending.value) focusRecovery(); }
}
async function lookup() {
    const command = pending.value; if (!command || command.state !== 'unknown' || busy.value) return;
    refreshedPreview.value = null;
    lookupRequest?.abort(); const current = ++lookupGeneration, controller = new AbortController(); lookupRequest = controller; checking.value = true;
    try {
        const result = await api('/api/office/v1/request-results?' + queryString({ operation: command.operation, request_key: command.request_key, site_id: command.site_id }), { signal: controller.signal });
        if (current !== lookupGeneration || controller.signal.aborted) return;
        if (validCashResult(result, command)) await completed(command);
        else { command.lookup_checked = false; command.token_refresh_allowed = false; command.failure = 'Yêu cầu đang xử lý hoặc chưa trả kết quả hợp lệ. Giữ nguyên yêu cầu và tra cứu lại.'; persist(); }
    } catch (error) {
        if (current !== lookupGeneration || controller.signal.aborted) return;
        const missing = error instanceof ApiError && error.status === 404 && error.body.code === 'REQUEST_RESULT_NOT_FOUND';
        command.lookup_checked = missing; if (!missing) command.token_refresh_allowed = false; command.failure = missing ? 'Chưa tìm thấy kết quả đã hoàn tất. Có thể tra cứu lại hoặc gửi lại đúng yêu cầu đã lưu.' : failed(error); persist();
    } finally { if (current === lookupGeneration) { checking.value = false; lookupRequest = undefined; if (mounted && pending.value) focusRecovery(); } }
}
function retryCommand() { const command = pending.value; if (command?.state === 'unknown' && command.lookup_checked && !command.token_refresh_allowed) post(command); }
function makeCommand(operation: CashOperation, body: CashCommand['body'], card: CashCountCard | CashRemittanceCard): CashCommand {
    return { operation, request_key: crypto.randomUUID(), actor_id: owner, site_id: card.site.id, document_id: card.id, document_code: card.code, body: Object.freeze({ ...body }), context: Object.freeze(operation === 'cash.fund-movements.confirm' ? { shift_id: card.shift_id, amount: (card as CashRemittanceCard).amount, recipient_id: (card as CashRemittanceCard).recipient?.id } : { shift_id: card.shift_id }), state: 'ready', lookup_checked: false, token_refresh_allowed: false, failure: '' };
}
async function dispatch(command: CashCommand) { if (!validCashCommand(command, owner)) { notify('Chứng từ chưa đủ dữ liệu để xác nhận. Tải lại trước khi quyết định.'); return; } pending.value = command; persist(); await post(pending.value); }
async function openCount(action: 'approve' | 'return', card: CashCountCard, event: Event) {
    if (writeLocked.value || !card.permissions[action]) return;
    dialogTrigger = event.currentTarget as HTMLElement; count.value = JSON.parse(JSON.stringify(card)) as CashCountCard; remittance.value = null; reason.value = ''; errors.value = {}; previewFailure.value = ''; dialog.value = action; await focusDialog();
}
async function openRemittance(card: CashRemittanceCard, event: Event) {
    if (writeLocked.value || !card.permissions.confirm || !card.is_recipient || card.recipient?.id !== owner) return;
    dialogTrigger = event.currentTarget as HTMLElement; remittance.value = JSON.parse(JSON.stringify(card)) as CashRemittanceCard; count.value = null; reason.value = ''; actualAmount.value = ''; remainderNotDelivered.value = false; errors.value = {}; preview.value = null; previewInput.value = null; previewFailure.value = ''; dialog.value = 'remittance'; await focusDialog();
}
async function focusDialog() { await nextTick(); document.getElementById('st-cash-dialog-title')?.focus(); }
async function closeDialog(force = false) { if (!force && (saving.value || pending.value)) return; previewRequest?.abort(); previewGeneration++; previewing.value = false; preview.value = null; previewInput.value = null; dialog.value = null; await nextTick(); if (mounted) (dialogTrigger?.isConnected ? dialogTrigger : main.value)?.focus(); }
function focusField(field: string) { nextTick(() => document.getElementById('st-cash-' + field)?.focus()); }
async function submitCount() {
    const card = count.value, action = dialog.value; if (!card || !['approve', 'return'].includes(action ?? '') || writeLocked.value) return;
    if (action === 'return') { const error = cashReasonError(reason.value); if (error) { errors.value = { reason: error }; notify(error); focusField('reason'); return; } }
    const operation = action === 'approve' ? 'cash.counts.approve' : 'cash.counts.return';
    await dispatch(makeCommand(operation, action === 'approve' ? { expected_version: card.version } : { expected_version: card.version, reason: reason.value.trim() }, card));
}
function invalidatePreview() { previewRequest?.abort(); previewGeneration++; previewing.value = false; preview.value = null; previewInput.value = null; previewFailure.value = ''; errors.value = {}; }
function actualEdited() { remainderNotDelivered.value = false; invalidatePreview(); }
function remittancePayload(): RemittanceInput | null {
    const card = remittance.value; if (!card) return null;
    const amount = cashMoneyInput(actualAmount.value), next: Record<string, string> = {};
    if (!amount || amount === '0') next.actual = 'Nhập số tiền thực nhận dương, chỉ dùng dấu chấm phân cách hàng nghìn.';
    else if (!cashMoney(card.amount) || BigInt(amount) > BigInt(card.amount)) next.actual = 'Số tiền thực nhận không được lớn hơn số tiền trên phiếu.';
    if (amount && cashMoney(card.amount) && !next.actual && remainderNotDelivered.value !== (BigInt(amount) < BigInt(card.amount))) next.remainder = 'Đánh dấu phần còn chưa giao khi số tiền thực nhận ít hơn số phiếu.';
    const reasonError = cashReasonError(reason.value); if (reasonError) next.reason = reasonError;
    errors.value = next; const first = Object.keys(next)[0]; if (first) { notify(next[first]!); focusField(first); return null; }
    return { schema: 1, expected_version: card.version, expected_shift_id: card.shift_id, actual_amount: amount!, remainder_not_delivered: remainderNotDelivered.value, reason: reason.value.trim() };
}
function validPreview(result: Data, input: RemittanceInput, card: CashRemittanceCard): result is Data & RemittancePreview {
    return result.schema === 1 && result.operation === 'cash.fund-movements.confirm' && result.movement_id === card.id && result.site_id === card.site.id && result.expected_version === input.expected_version && result.expected_shift_id === input.expected_shift_id && result.giver_id === card.giver?.id && result.recipient_id === owner && result.recipient_id === card.recipient?.id && result.amount === card.amount && result.actual_amount === input.actual_amount && result.remainder_not_delivered === input.remainder_not_delivered && typeof result.preview_token === 'string' && result.preview_token.length > 0 && result.preview_token.length <= 16384 && typeof result.expires_at === 'string' && Date.parse(result.expires_at) > Date.now();
}
async function previewRemittance() {
    const card = remittance.value; if (writeLocked.value || !card || !card.permissions.confirm || !card.is_recipient) return;
    const input = remittancePayload(); if (!input) return;
    previewRequest?.abort(); const current = ++previewGeneration, controller = new AbortController(); previewRequest = controller; previewing.value = true; previewFailure.value = ''; preview.value = null; previewInput.value = null;
    try {
        const payload = await api(`/api/office/v1/cash-fund-movements/${card.id}/confirm-preview`, { method: 'POST', body: JSON.stringify(input), signal: controller.signal });
        if (current !== previewGeneration || controller.signal.aborted) return;
        const result = object(payload.data); if (!validPreview(result, input, card)) throw new Error('Bản xem trước chưa khớp chứng từ và người nhận. Tải lại trước khi xác nhận.');
        preview.value = result; previewInput.value = Object.freeze({ ...input }); clock.value = Date.now(); await nextTick(); document.getElementById('st-cash-preview-title')?.focus();
    } catch (error) { if (current === previewGeneration && !controller.signal.aborted) { previewFailure.value = failed(error); notify(previewFailure.value); } }
    finally { if (current === previewGeneration) { previewing.value = false; previewRequest = undefined; } }
}
async function confirmRemittance() {
    const card = remittance.value, snapshot = preview.value, input = previewInput.value;
    if (writeLocked.value || !card || !snapshot || !input || previewExpired.value) return;
    if (!validPreview(snapshot, input, card)) { invalidatePreview(); notify('Bản xem trước đã thay đổi. Vui lòng xem lại trước khi xác nhận.'); return; }
    await dispatch(makeCommand('cash.fund-movements.confirm', { ...input, preview_token: snapshot.preview_token }, card));
}
async function repreviewPending() {
    const command = pending.value;
    if (!command || command.state !== 'unknown' || !command.token_refresh_allowed || !command.lookup_checked || busy.value || !('actual_amount' in command.body)) return;
    const { preview_token: _token, ...body } = command.body;
    previewRequest?.abort(); const current = ++previewGeneration, controller = new AbortController(); previewRequest = controller; refreshingToken.value = true; refreshedPreview.value = null;
    try {
        const payload = await api(`/api/office/v1/cash-fund-movements/${command.document_id}/confirm-preview`, { method: 'POST', body: JSON.stringify(body), signal: controller.signal });
        if (current !== previewGeneration || controller.signal.aborted) return;
        const result = object(payload.data);
        if (!refreshCashToken(command, result)) throw new Error('Bản xem lại không khớp yêu cầu gốc. Đã giữ nguyên yêu cầu; tiếp tục tra cứu kết quả.');
        refreshedPreview.value = result; command.failure = 'Đã xem lại đúng nội dung gốc. Xác nhận để gửi cùng mã yêu cầu; chỉ token xem trước được làm mới.'; persist();
    } catch (error) { if (current === previewGeneration && !controller.signal.aborted) { command.failure = failed(error); persist(); } }
    finally { if (current === previewGeneration) { refreshingToken.value = false; previewRequest = undefined; focusRecovery(); } }
}
async function confirmRefreshed() {
    const command = pending.value, snapshot = refreshedPreview.value;
    if (!command || command.state !== 'unknown' || !command.lookup_checked || !snapshot || busy.value) return;
    const body = refreshCashToken(command, snapshot);
    if (!body) { refreshedPreview.value = null; command.failure = 'Bản xem lại đã hết hạn hoặc không còn khớp. Giữ nguyên yêu cầu và xem lại.'; persist(); focusRecovery(); return; }
    command.body = body; command.token_refresh_allowed = false; refreshedPreview.value = null; persist(); await post(command);
}
function dialogKey(event: KeyboardEvent) {
    if (event.key === 'Escape') { event.preventDefault(); closeDialog(); return; }
    if (event.key !== 'Tab') return;
    const controls = [...(dialogPanel.value?.querySelectorAll<HTMLElement>('button:not([disabled]),input:not([disabled]),textarea:not([disabled]),[tabindex="0"]') ?? [])].filter(element => element.getClientRects().length);
    const first = controls[0], last = controls.at(-1); if (!first) { event.preventDefault(); return; }
    if (event.shiftKey && (document.activeElement === first || !controls.includes(document.activeElement as HTMLElement))) { event.preventDefault(); last?.focus(); }
    else if (!event.shiftKey && (document.activeElement === last || !controls.includes(document.activeElement as HTMLElement))) { event.preventDefault(); first.focus(); }
}
function beforeUnload(event: BeforeUnloadEvent) { if (saving.value || pending.value && !storageWorks) { event.preventDefault(); event.returnValue = ''; } }
const stopNavigation = router.on('before', () => { if (saving.value || pending.value && !storageWorks) { notify(saving.value ? 'Đang xử lý yêu cầu. Vui lòng chờ kết quả trước khi rời trang.' : storageWarning.value); return false; } });
watch(dialog, value => { if (value) { clockTimer = setInterval(() => { clock.value = Date.now(); }, 1000); } else { clearInterval(clockTimer); clockTimer = undefined; } });
onMounted(() => { mounted = true; restore(); load(); window.addEventListener('beforeunload', beforeUnload); });
onUnmounted(() => { mounted = false; request?.abort(); generation++; cancelExport(); lookupRequest?.abort(); lookupGeneration++; previewRequest?.abort(); previewGeneration++; clearInterval(clockTimer); persist(); stopNavigation(); window.removeEventListener('beforeunload', beforeUnload); });
</script>

<template>
    <Head title="Đối soát quỹ & Phiếu thu" />
    <StitchLayout class="st-cash-review" :dialog-open="dialog !== null" :user="user" :navigation-keys="navigationKeys ?? []" active-key="payment-receipts" :loading="loading" :failure="failure" :exporting="exporting" :export-disabled="loading || !!failure || !data?.receipts.available || exporting" main-id="st-cash-main" @export="exportCsv">
        <main id="st-cash-main" ref="main" class="st-main" tabindex="-1" :aria-busy="loading" :inert="dialog !== null">
            <div class="st-page-heading"><div><h1>Đối soát quỹ &amp; Tra cứu phiếu thu</h1><p class="st-page-description">Tra cứu phiếu thu bán hàng, thu nợ từ POS sạp; duyệt hoặc trả sửa kiểm quỹ và xác nhận phiếu nộp tiền khi đúng người nhận quản lý.</p></div><button type="button" class="st-btn st-cash-history-link" @click="plannedReturns"><span class="st-icon" aria-hidden="true">assignment_return</span>Xem lịch sử trả hàng &amp; phiếu chi</button></div>
            <section class="st-cash-kpis" aria-label="Tổng hợp thu, chi và chứng từ chờ xử lý" :title="snapshotTitle" aria-describedby="st-cash-basis"><article v-for="item in kpis" :key="item.label" class="st-cash-kpi" :title="item.title"><span class="st-cash-kpi-label">{{ item.label }}</span><span class="st-cash-kpi-value" :class="item.tone ? 'st-cash-kpi-value--' + item.tone : undefined">{{ item.value }}</span><span class="st-cash-kpi-caption">{{ item.caption }}</span></article></section>
            <div v-if="failure" class="st-notice" role="alert">{{ failure }} <button ref="retryButton" type="button" class="st-inline-link" @click="retry">Thử lại</button></div>
            <p id="st-cash-basis" class="st-sr-only">{{ snapshotTitle }} {{ data?.semantics.receipts }} {{ data?.semantics.mixed }} {{ data?.semantics.refunds }} {{ data?.semantics.queue }}</p>
            <p v-if="storageWarning && !pending" ref="storageError" class="st-notice" role="alert" tabindex="-1">{{ storageWarning }}</p>
            <section v-if="pending && !dialog" class="st-cash-recovery" aria-labelledby="st-cash-recovery-title"><div><h2 id="st-cash-recovery-title" ref="recoveryHeading" tabindex="-1">{{ saving ? 'Đang xử lý yêu cầu…' : checking ? 'Đang tra cứu kết quả…' : refreshingToken ? 'Đang xem lại yêu cầu…' : 'Yêu cầu chưa rõ kết quả' }}</h2><p>{{ cashCommandLabel(pending.operation) }} · {{ pending.document_code }}</p><p v-if="frozenIntent(pending)">{{ frozenIntent(pending) }}</p><p v-if="pending.body.reason">Lý do: {{ pending.body.reason }}</p><p v-if="pending.failure" role="status">{{ pending.failure }}</p><p v-if="storageWarning" role="alert">{{ storageWarning }}</p><section v-if="refreshedPreview" class="st-cash-preview"><h3>Xác nhận lại đúng yêu cầu đã lưu</h3><p>{{ frozenIntent(pending) }}</p><p>Lý do: {{ pending.body.reason }}</p><button type="button" class="st-btn st-btn--primary" :disabled="busy" @click="confirmRefreshed">Xác nhận và gửi cùng yêu cầu</button></section></div><div v-if="pending.state === 'unknown'" class="st-cash-recovery-actions"><button type="button" class="st-btn" :disabled="busy" @click="lookup">Tra cứu kết quả</button><button v-if="!pending.token_refresh_allowed" type="button" class="st-btn st-btn--primary" :disabled="busy || !pending.lookup_checked" @click="retryCommand">Gửi lại cùng yêu cầu</button><button v-if="pending.token_refresh_allowed && !refreshedPreview" type="button" class="st-btn st-btn--primary" :disabled="busy" @click="repreviewPending">Xem lại cùng yêu cầu</button></div></section>
            <div class="st-cash-grid">
                <div class="st-cash-queue">
                    <section class="st-cash-card" aria-labelledby="st-cash-count-title" :title="data?.semantics.queue"><header class="st-cash-card-heading"><h2 id="st-cash-count-title">Duyệt kiểm quỹ sạp</h2><span v-if="oldestCount" class="st-cash-badge st-cash-badge--pending">Chờ duyệt</span></header><article v-if="oldestCount" class="st-cash-queue-item"><div class="st-cash-item-content"><div><h3>{{ oldestCount.code }} · {{ oldestCount.site.name }}</h3><p>{{ countDescription(oldestCount) }}</p></div><strong>{{ amount(oldestCount.counted_amount) }}</strong></div><footer class="st-cash-item-actions"><button v-if="oldestCount.permissions.return" type="button" class="st-btn" :disabled="writeLocked" @click="openCount('return', oldestCount, $event)">Trả sửa</button><button v-if="oldestCount.permissions.approve" type="button" class="st-btn st-btn--primary" :disabled="writeLocked" @click="openCount('approve', oldestCount, $event)"><span class="st-icon" aria-hidden="true">check</span>Duyệt kiểm quỹ</button><span v-if="!oldestCount.permissions.return && !oldestCount.permissions.approve" class="st-cash-muted">Chỉ đọc · Chưa có quyền duyệt kiểm quỹ</span></footer></article><p v-else class="st-cash-empty" role="status">{{ queueEmpty('counts') }}</p></section>
                    <section class="st-cash-card" aria-labelledby="st-cash-remit-title" :title="data?.semantics.queue"><header class="st-cash-card-heading"><h2 id="st-cash-remit-title">Xác nhận phiếu nộp tiền</h2><span v-if="oldestRemittance" class="st-cash-badge" :class="oldestRemittance.is_recipient ? 'st-cash-badge--recipient' : 'st-cash-badge--pending'">{{ oldestRemittance.is_recipient ? 'Đúng người nhận' : 'Chỉ đọc' }}</span></header><article v-if="oldestRemittance" class="st-cash-queue-item"><div class="st-cash-item-content"><div><h3>{{ oldestRemittance.code }} · {{ oldestRemittance.site.name }}</h3><p>Người nộp: {{ oldestRemittance.giver?.name ?? '—' }} → Người nhận: {{ oldestRemittance.recipient?.name ?? '—' }}</p></div><strong>{{ amount(oldestRemittance.amount) }}</strong></div><footer class="st-cash-item-actions st-cash-remit-actions"><span>{{ oldestRemittance.is_recipient ? 'Khớp người nhận quản lý (' + (oldestRemittance.recipient?.name ?? '—') + ')' : 'Chỉ người nhận trên phiếu được xác nhận' }}</span><button v-if="oldestRemittance.permissions.confirm" type="button" class="st-btn st-btn--primary" :disabled="writeLocked || !oldestRemittance.is_recipient" @click="openRemittance(oldestRemittance, $event)"><span class="st-icon" aria-hidden="true">verified</span>Xác nhận đã nhận tiền</button></footer></article><p v-else class="st-cash-empty" role="status">{{ queueEmpty('remittances') }}</p></section>
                </div>
                <section class="st-cash-card st-cash-receipts" aria-labelledby="st-cash-receipts-title"><header class="st-cash-receipt-heading"><h2 id="st-cash-receipts-title">Tra cứu phiếu thu &amp; chi tại sạp</h2><fieldset class="st-cash-filters" :disabled="filtersLocked"><label class="st-sr-only" for="st-cash-kind">Loại phiếu</label><select id="st-cash-kind" v-model="kind" class="st-cash-kind" @change="fromFirstPage"><option value="all">Tất cả loại phiếu</option><option value="sale">Thu bán hàng</option><option value="debt">Thu nợ khách sỉ</option><option value="refund">Chi hoàn trả hàng</option></select><SearchSelect id="st-cash-site" v-model="siteId" class="st-cash-site" label="sạp" endpoint="/crm/payment-receipts/sites" placeholder="Tất cả sạp" :initial="selectedSite" allow-clear @chosen="siteChosen" /></fieldset></header>
                    <div class="st-cash-table-wrap"><div class="st-cash-table-scroll" tabindex="0" role="region" aria-label="Bảng phiếu thu, chi tại sạp, có thể cuộn ngang" aria-describedby="st-cash-basis"><table class="st-cash-table"><colgroup><col style="width:108.15625px" /><col style="width:213.145844px" /><col style="width:98.291672px" /><col style="width:108.40625px" /></colgroup><thead><tr><th scope="col">Mã phiếu &amp; Giờ</th><th scope="col">Nội dung &amp; Người lập</th><th scope="col">Sạp</th><th scope="col">Số tiền</th></tr></thead><tbody><tr v-for="row in rows" :key="row.id"><td><span class="st-cash-document-code">{{ row.code }}</span><span class="st-cash-subline" :title="timestamp(row.occurred_at)">{{ receiptTime(row.occurred_at) }}</span></td><td><button v-if="row.kind === 'refund' && row.return_id" type="button" class="st-cash-content-link" @click="plannedReturns">{{ row.content }}</button><span v-else class="st-cash-content">{{ row.content }}</span><span class="st-cash-subline">{{ receiptDescription(row) }}</span></td><td class="st-cash-site-name">{{ row.site.name }}</td><td class="st-cash-receipt-amount" :class="row.kind === 'refund' ? 'is-refund' : 'is-receipt'" :title="data?.semantics.receipts">{{ signedAmount(row) }}</td></tr><tr v-if="!rows.length"><td colspan="4" class="st-cash-empty" role="status">{{ loading ? 'Đang tải phiếu thu, chi…' : failure ? 'Chưa tải được phiếu thu, chi.' : !data?.receipts.available ? periodTitle : 'Không có phiếu phù hợp trong kỳ và phạm vi quyền.' }}</td></tr></tbody></table></div></div>
                    <footer class="st-cash-list-footer"><span>{{ data?.receipts.available ? `Hiển thị ${range} / ${pagination.total} phiếu trong kỳ` : loading ? `Đang tải phiếu trong kỳ…` : `Chưa có dữ liệu phiếu trong kỳ` }}</span><nav class="st-cash-pagination" aria-label="Phân trang phiếu thu, chi"><button type="button" class="st-btn st-btn--small" :disabled="loading || filtersLocked || pagination.page <= 1" @click="pageTo(pagination.page - 1)">Trước</button><button type="button" class="st-btn st-btn--small" :disabled="loading || filtersLocked || pagination.page >= pagination.last_page" @click="pageTo(pagination.page + 1)">Sau</button></nav></footer>
                </section>
            </div>
        </main>
        <Teleport to="body">
            <div v-if="dialog" class="st-dashboard st-cash-review st-cash-modal-backdrop" @click.self="closeDialog()">
                <section ref="dialogPanel" class="st-cash-dialog" :class="{ 'st-cash-dialog--count': !!count }" role="dialog" aria-modal="true" aria-labelledby="st-cash-dialog-title" @keydown="dialogKey">
                    <header class="st-cash-dialog-heading">
                        <h2 id="st-cash-dialog-title" tabindex="-1">{{ count ? `Phiếu kiểm quỹ ${count.code} · ${count.site.name}` : `Xác nhận phiếu ${remittance?.code ?? ''}${remittanceDifference && remittanceDifference !== '0' ? ' (Thực nhận thiếu)' : ''}` }}</h2>
                        <span v-if="remittanceDifference && remittanceDifference !== '0' && !count" class="st-cash-badge st-cash-badge--shortage">Chưa giao: {{ amount(remittanceDifference) }}</span>
                        <button type="button" class="st-cash-dialog-close" aria-label="Đóng" :disabled="saving || !!pending" @click="closeDialog()"><span class="st-icon" aria-hidden="true">close</span></button>
                    </header>
                    <template v-if="count">
                        <p class="st-cash-dialog-meta">{{ count.staff?.name ?? 'Chưa rõ nhân viên' }}<template v-if="count.submitted_at"> · {{ timestamp(count.submitted_at) }}</template></p>
                        <dl class="st-cash-dialog-summary"><div><dt>Tiền theo sổ</dt><dd>{{ amount(count.expected_amount) }}</dd></div><div><dt>Tiền thực đếm</dt><dd>{{ amount(count.counted_amount) }}</dd></div><div><dt>Chênh lệch</dt><dd>{{ amount(count.difference_amount) }}</dd></div></dl>
                        <div v-if="count.denominations?.length" class="st-cash-table-wrap"><div class="st-cash-table-scroll" tabindex="0" role="region" aria-label="Mệnh giá kiểm quỹ đã lưu, có thể cuộn ngang"><table class="st-cash-denominations"><thead><tr><th scope="col">Mệnh giá</th><th scope="col">Số tờ</th><th scope="col">Thành tiền</th></tr></thead><tbody><tr v-for="entry in count.denominations" :key="entry.denomination"><td>{{ amount(entry.denomination) }}</td><td>{{ decimal(entry.quantity) }}</td><td>{{ amount(entry.amount) }}</td></tr></tbody></table></div></div>
                        <div v-if="count.explanation" class="st-cash-staff-explanation"><strong>Giải trình nhân viên</strong><p>{{ count.explanation }}</p></div>
                        <form novalidate @submit.prevent="submitCount">
                            <label v-if="dialog === 'return'" class="st-cash-field" for="st-cash-reason"><span>Ghi chú quyết định (bắt buộc nếu trả đếm lại hoặc hủy)</span><input id="st-cash-reason" v-model="reason" type="text" placeholder="Nhập lý do duyệt / yêu cầu đếm lại / hủy phiếu..." :disabled="busy || !!pending" :aria-invalid="!!errors.reason || undefined" :aria-describedby="errors.reason ? 'st-cash-reason-error st-cash-reason-hint' : 'st-cash-reason-hint'" @input="errors = {}" /><span id="st-cash-reason-hint" class="st-cash-field-hint">Tối đa 2.000 ký tự và 4.000 byte UTF-8. Thao tác này chỉ trả đếm lại kiểm quỹ.</span><span v-if="errors.reason" id="st-cash-reason-error" class="st-sr-only">{{ errors.reason }}</span></label>
                            <p v-else class="st-cash-dialog-note">Duyệt kiểm quỹ chuyển chứng từ sang Đã duyệt. Ca và tiền quỹ tiếp tục theo nghiệp vụ tại sạp.</p>
                            <footer class="st-cash-dialog-actions"><button type="button" class="st-btn" :disabled="saving || !!pending" @click="closeDialog()">Quay lại</button><button type="submit" class="st-btn st-btn--primary" :disabled="writeLocked">{{ dialog === 'return' ? 'Trả đếm lại' : 'Duyệt kiểm quỹ' }}</button></footer>
                        </form>
                    </template>
                    <template v-if="remittance">
                        <p class="st-cash-dialog-meta">{{ remittance.site.name }} · Người nộp: {{ remittance.giver?.name ?? '—' }} → Người nhận: {{ remittance.recipient?.name ?? '—' }}</p>
                        <form novalidate @submit.prevent="previewRemittance">
                            <div class="st-cash-receive-fields"><div><span>Tiền dự kiến nộp</span><strong>{{ amount(remittance.amount) }}</strong></div><label for="st-cash-actual"><span>Tiền thực nhận *</span><input id="st-cash-actual" v-model="actualAmount" type="text" inputmode="numeric" autocomplete="off" :disabled="busy || !!pending" :aria-invalid="!!errors.actual || undefined" :aria-describedby="errors.actual ? 'st-cash-actual-error st-cash-money-hint' : 'st-cash-money-hint'" @input="actualEdited" /></label><div><span>Chênh lệch chưa giao</span><strong class="st-cash-shortage-value">{{ amount(remittanceDifference) }}</strong></div></div>
                            <span id="st-cash-money-hint" class="st-cash-field-hint">Số tiền đồng nguyên; dấu chấm phân cách hàng nghìn.</span><span v-if="errors.actual" id="st-cash-actual-error" class="st-sr-only">{{ errors.actual }}</span>
                            <label v-if="remittanceDifference && remittanceDifference !== '0'" class="st-cash-checkbox" for="st-cash-remainder"><input id="st-cash-remainder" v-model="remainderNotDelivered" type="checkbox" :disabled="busy || !!pending" :aria-invalid="!!errors.remainder || undefined" :aria-describedby="errors.remainder ? 'st-cash-remainder-error' : undefined" @change="invalidatePreview" /><span>Tôi xác nhận {{ amount(remittanceDifference) }} còn lại thực sự chưa được giao *</span></label><span v-if="errors.remainder" id="st-cash-remainder-error" class="st-sr-only">{{ errors.remainder }}</span>
                            <label class="st-cash-field" for="st-cash-reason"><span>{{ remittanceDifference === '0' ? 'Ghi nhận thực nhận *' : 'Lý do chênh lệch chưa giao *' }}</span><input id="st-cash-reason" v-model="reason" type="text" :disabled="busy || !!pending" :aria-invalid="!!errors.reason || undefined" :aria-describedby="errors.reason ? 'st-cash-reason-error' : undefined" @input="invalidatePreview" /><span v-if="errors.reason" id="st-cash-reason-error" class="st-sr-only">{{ errors.reason }}</span></label>
                            <p v-if="previewFailure" class="st-sr-only" role="status">{{ previewFailure }}</p>
                            <section v-if="preview && previewInput" class="st-cash-preview" aria-labelledby="st-cash-preview-title"><h3 id="st-cash-preview-title" tabindex="-1">Xem lại số tiền thực nhận</h3><p>{{ amount(preview.actual_amount) }} · Người nhận: {{ remittance.recipient?.name }}</p><p>{{ preview.remainder_not_delivered ? 'Phần còn lại chưa giao.' : 'Đã nhận đủ số tiền trên phiếu.' }}</p><p>{{ previewInput.reason }}</p><p v-if="previewExpired" role="status">Bản xem trước đã hết hạn. Xem lại trước khi xác nhận.</p></section>
                            <footer class="st-cash-dialog-actions"><p>{{ remittanceDifference && remittanceDifference !== '0' ? 'Khi bỏ tick xác nhận hoặc thiếu lý do, nút Xác nhận sẽ bị khóa.' : 'Nhập số thực nhận và lý do thực tế, sau đó xem lại trước khi xác nhận.' }}</p><div><button type="button" class="st-btn" :disabled="saving || !!pending" @click="closeDialog()">Quay lại</button><button v-if="!preview || previewExpired" type="submit" class="st-btn st-btn--primary" :disabled="writeLocked || remittanceInvalid">{{ previewing ? 'Đang xem trước…' : 'Xem lại trước khi xác nhận' }}</button><button v-else type="button" class="st-btn st-btn--primary" :disabled="writeLocked || remittanceInvalid" @click="confirmRemittance">Xác nhận thực nhận</button></div></footer>
                        </form>
                    </template>
                    <div v-if="pending" ref="dialogPending" class="st-cash-dialog-pending" role="status" tabindex="-1"><p>{{ saving ? 'Đang xử lý yêu cầu…' : pending.failure }}</p><p v-if="storageWarning" role="alert">{{ storageWarning }}</p><div class="st-cash-recovery-actions"><button v-if="pending.state === 'unknown'" type="button" class="st-btn" :disabled="busy" @click="lookup">Tra cứu kết quả</button><button v-if="pending.state === 'unknown' && !pending.token_refresh_allowed" type="button" class="st-btn" :disabled="busy || !pending.lookup_checked" @click="retryCommand">Gửi lại cùng yêu cầu</button><button v-if="pending.state === 'unknown' && pending.token_refresh_allowed && !refreshedPreview" type="button" class="st-btn" :disabled="busy" @click="repreviewPending">Xem lại cùng yêu cầu</button><button v-if="pending.state === 'unknown' && storageWorks" type="button" class="st-btn" :disabled="busy" @click="closeDialog(true)">Về danh sách, giữ yêu cầu</button></div><section v-if="refreshedPreview" class="st-cash-preview"><h3>Xác nhận lại đúng yêu cầu đã lưu</h3><p>{{ frozenIntent(pending) }}</p><p>Lý do: {{ pending.body.reason }}</p><button type="button" class="st-btn st-btn--primary" :disabled="busy" @click="confirmRefreshed">Xác nhận và gửi cùng yêu cầu</button></section></div>
                </section>
            </div>
        </Teleport>

    </StitchLayout>
</template>
