<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import StitchLayout from '../../Layouts/StitchLayout.vue';
import SearchSelect from '../../Components/Stitch/SearchSelect.vue';
import { ApiError, api, clearToast, message, notify, queryString } from '../../crm/api';
import { object, type Data } from '../../crm/types';
import { decimal, localDate, timestamp, type DashboardOption } from '../../crm/dashboard';
import { canonicalPrice, draftKey, makePriceDraft, parsePriceInput, priceChanged, priceInput, type LotPriceChange, type LotPricingData, type LotPricingDraft, type LotPricingFilters, type LotPricingHistory, type LotPricingRow, type LotPricingStatus } from '../../crm/lot-pricing';
import '../../../css/stitch-lot-pricing.css';

const props = defineProps<{
    user: { id?: string; name: string; username?: string | null };
    initialFilters?: Partial<LotPricingFilters>; initialSiteOption?: DashboardOption | null; initialSupplierOption?: DashboardOption | null;
    navigationKeys?: string[]; canFilterSuppliers?: boolean; canFilterSoldOut?: boolean;
}>();
const data = ref<LotPricingData | null>(null), loading = ref(true), failure = ref(''), exporting = ref(false);
const status = ref<LotPricingStatus>(props.initialFilters?.status ?? 'PENDING');
const siteId = ref(props.initialFilters?.site_id ?? ''), supplierId = ref(props.initialFilters?.supplier_id ?? '');
const includeSoldOut = ref(props.initialFilters?.include_sold_out ?? true), page = ref(props.initialFilters?.page ?? 1), historyPage = ref(props.initialFilters?.history_page ?? 1);
const selectedSite = ref(props.initialSiteOption ?? null), selectedSupplier = ref(props.initialSupplierOption ?? null);
const supplierFilterAvailable = ref(props.canFilterSuppliers ?? false), soldOutFilterAvailable = ref(props.canFilterSoldOut ?? false);
const drafts = ref<Record<string, LotPricingDraft>>({}), errors = ref<Record<string, string>>({});
const main = ref<HTMLElement>(), retryButton = ref<HTMLButtonElement>(), reviewButton = ref<HTMLButtonElement>();
const reviewDialog = ref<HTMLDialogElement>(), reviewHeading = ref<HTMLElement>(), resultsHeading = ref<HTMLElement>();
const reviewOpen = ref(false), saving = ref(false), changes = ref<LotPriceChange[]>([]), restored = ref(false), storageWarning = ref('');
const reviewValidation = ref('');
let request: AbortController | undefined, generation = 0, exportRequest: AbortController | undefined, exportGeneration = 0, mounted = false;
let requestedCostFocus: string | null = null;
let storageWorks = true;
const owner = props.user.id ?? props.user.username ?? '';
const storageKey = owner ? 'crm:lot-pricing:v1:' + encodeURIComponent(owner) : '';
const rows = computed(() => data.value?.rows.data ?? []);
const hasUnknown = computed(() => changes.value.some(item => item.state === 'unknown'));
const locked = computed(() => saving.value || hasUnknown.value);
const isDirty = (draft: LotPricingDraft) => priceChanged(draft.cost, draft.row.unit_cost) || priceChanged(draft.sale, draft.row.sale_price.current?.suggested_price ?? null) || draft.reason.trim() !== '';
const dirty = computed(() => Object.values(drafts.value).some(isDirty));
const canWrite = computed(() => rows.value.some(row => row.permissions.cost || row.permissions.sale) || dirty.value || changes.value.length > 0);
const mustLookup = computed(() => changes.value.some(item => item.state === 'unknown' && !item.lookup_checked));
const successCount = computed(() => changes.value.filter(item => item.state === 'success').length);
const retryable = computed(() => changes.value.some(item => item.state === 'ready' || item.state === 'unknown'));
const pendingCount = computed(() => data.value?.summary.available ? data.value.summary.pending_count : null);
const allCount = computed(() => data.value?.summary.available ? data.value.summary.all_count : null);
const filterSummary = computed(() => loading.value ? 'Đang tải số liệu…' : failure.value ? 'Chưa tải được số liệu' : !data.value?.summary.available ? 'Chưa đủ bằng chứng giá' : `${data.value.summary.pending_count} lô chưa đủ giá · ${data.value.summary.overdue_count} quá hạn`);
const emptyPagination = { page: 1, last_page: 1, total: 0, per_page: 4 };
const pagination = computed(() => data.value?.rows.pagination ?? emptyPagination), historyPagination = computed(() => data.value?.history.pagination ?? emptyPagination);
function failed(error: unknown) { return error instanceof TypeError ? 'Không thể kết nối. Vui lòng thử lại.' : message(error); }
function inputId(row: LotPricingRow, field: string) { return 'lot-' + row.id + '-' + field; }
function formValue(row: LotPricingRow, field: 'cost' | 'sale' | 'reason') { if (field === 'cost' && !row.cost_available || field === 'sale' && !row.sale_price.available) return ''; return drafts.value[draftKey(row)]?.[field] ?? ''; }
function edited(row: LotPricingRow, field: 'cost' | 'sale' | 'reason', event: Event) {
    if (locked.value || !(event.target instanceof HTMLInputElement)) return;
    const draft = drafts.value[draftKey(row)]; if (!draft) return;
    draft[field] = event.target.value;
    if (field === 'reason' ? draft.reason.trim().length >= 3 && draft.reason.trim().length <= 500 : parsePriceInput(draft[field]) !== null) delete errors.value[inputId(row, field)];
}
function changed(row: LotPricingRow, field: 'cost' | 'sale') { if (field === 'cost' ? !row.cost_available : !row.sale_price.available) return false; const draft = drafts.value[draftKey(row)]; return draft ? priceChanged(draft[field], field === 'cost' ? draft.row.unit_cost : draft.row.sale_price.current?.suggested_price ?? null) : false; }
function editable(row: LotPricingRow, field: 'cost' | 'sale') { return !loading.value && !failure.value && !locked.value && row.site !== null && !row.requires_site && row.permissions[field] && (field === 'cost' ? row.cost_available : row.sale_price.available); }
function unavailablePrice(row: LotPricingRow, field: 'cost' | 'sale') { return row.requires_site ? 'Chọn sạp để xem' : (field === 'cost' ? row.cost_available : row.sale_price.available) ? 'Chưa có giá' : 'Chưa đủ dữ liệu'; }
function supplierLabel(row: LotPricingRow) { return row.supplier_available ? row.supplier?.name ?? 'Chưa có thông tin NCC' : 'Chưa có quyền xem NCC'; }
function siteLabel(row: LotPricingRow) { const site = row.site?.name ?? (row.sites.length ? row.sites.map(site => site.name).join(' · ') + ' · Chọn một sạp' : 'Chưa có sạp trong quyền'); const date = row.cost_due_date?.slice(0, 10).split('-'); return site + (row.overdue && date?.length === 3 ? ` · Quá hạn ${date[2]}/${date[1]}` : ''); }
function valuation(row: LotPricingRow) {
    return row.valuation_status === 'PENDING' || row.valuation_status === 'RUNNING' ? 'Đang chờ tính giá vốn' : row.valuation_status === 'FAILED' ? 'Tính giá vốn cần kiểm tra' : '';
}
function filters() { return { status: status.value, site_id: siteId.value, supplier_id: supplierId.value, include_sold_out: includeSoldOut.value ? 1 : 0, page: page.value, history_page: historyPage.value }; }
function cancelExport() { exportRequest?.abort(); exportRequest = undefined; exportGeneration++; exporting.value = false; }
async function load() {
    cancelExport(); clearToast(); request?.abort(); const current = ++generation, controller = new AbortController(); request = controller;
    loading.value = true; failure.value = ''; data.value = null;
    try {
        const payload = await api('/crm/lot-costs/data?' + queryString(filters()), { signal: controller.signal });
        if (current !== generation) return;
        const result = object(payload.data ?? payload) as unknown as LotPricingData;
        if (!result.summary || !Array.isArray(result.rows?.data) || !Array.isArray(result.history?.data) || !result.scope) throw new Error('Không đọc được danh sách giá lô. Vui lòng tải lại.');
        for (const row of result.rows.data) {
            const key = draftKey(row), previous = drafts.value[key];
            if (!previous || !isDirty(previous)) drafts.value[key] = { ...makePriceDraft(row), context: { ...result.filters } };
            else { previous.row.permissions = row.permissions; previous.row.cost_available = row.cost_available; previous.row.sale_price.available = row.sale_price.available; previous.row.requires_site = row.requires_site; }
        }
        data.value = result; selectedSite.value = result.selected_site; selectedSupplier.value = result.selected_supplier;
        includeSoldOut.value = result.filters.include_sold_out; supplierFilterAvailable.value = result.scope.suppliers_available; soldOutFilterAvailable.value = result.scope.can_filter_sold_out;
        page.value = result.rows.pagination.page; historyPage.value = result.history.pagination.page;
    } catch (error) { if (current === generation && !controller.signal.aborted) failure.value = failed(error); }
    finally { if (current === generation) loading.value = false; }
    if (current !== generation || !mounted || failure.value || !requestedCostFocus) return;
    const targetId = requestedCostFocus; requestedCostFocus = null;
    await nextTick();
    if (current !== generation || !mounted || controller.signal.aborted || locked.value || reviewOpen.value) return;
    const input = document.getElementById(targetId);
    if (input instanceof HTMLInputElement && !input.disabled) { input.focus({ preventScroll: true }); input.scrollIntoView({ block: 'center', behavior: 'auto' }); }
    else notify('Danh sách hoặc quyền nhập giá đã thay đổi. Mở lại lô từ phiếu nhập để đối chiếu.');
}
function applyFilters() { if (locked.value) return; page.value = 1; historyPage.value = 1; load(); }
function siteChosen(option: DashboardOption | null) { selectedSite.value = option; supplierId.value = ''; selectedSupplier.value = null; applyFilters(); }
function supplierChosen(option: DashboardOption | null) { selectedSupplier.value = option; applyFilters(); }
function chooseTab(value: LotPricingStatus) { if (!locked.value && value !== status.value) { status.value = value; applyFilters(); } }
function tabKey(event: KeyboardEvent) {
    if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
    event.preventDefault(); const next = event.key === 'Home' ? 'PENDING' : event.key === 'End' ? 'ALL' : status.value === 'PENDING' ? 'ALL' : 'PENDING';
    chooseTab(next); nextTick(() => document.getElementById('lot-tab-' + status.value)?.focus());
}
function pageTo(value: number, history = false) { if (locked.value) return; if (history) historyPage.value = value; else page.value = value; load(); }
async function retry() { const pending = load(), current = generation; await pending; if (current !== generation) return; await nextTick(); if (failure.value) retryButton.value?.focus(); else main.value?.focus(); }
function historyChange(entry: LotPricingHistory) { return !entry.available ? 'Chưa đủ bằng chứng giá' : `${entry.kind === 'COST' ? 'Giá vốn' : 'Giá gợi ý'}: ${entry.before_available ? entry.before_price === null ? 'Chưa có' : decimal(entry.before_price) : 'Chưa rõ giá trước'} → ${decimal(entry.after_price)}đ/kg`; }
function historyTime(value: string) { const parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Ho_Chi_Minh', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date(value)); const part = (type: string) => parts.find(item => item.type === type)?.value ?? ''; return `${part('day')}/${part('month')} ${part('hour')}:${part('minute')}`; }
function warnStorage() { storageWorks = false; storageWarning.value = 'Trình duyệt chưa lưu được yêu cầu tạm. Giữ trang này mở; đừng tải lại hoặc rời trang khi chưa rõ kết quả.'; }
function persist() {
    const pending = changes.value.filter(item => ['ready', 'saving', 'unknown'].includes(item.state));
    if (!storageKey) { if (pending.length) warnStorage(); return; }
    try { if (pending.length) sessionStorage.setItem(storageKey, JSON.stringify({ owner, version: 1, changes: pending.map(item => ({ ...item, result: undefined })) })); else sessionStorage.removeItem(storageKey); }
    catch { warnStorage(); }
}
function restore() {
    if (!storageKey) return;
    try {
        const raw = sessionStorage.getItem(storageKey); if (!raw) return;
        const stored = object(JSON.parse(raw));
        if (stored.owner !== owner || stored.version !== 1 || !Array.isArray(stored.changes)) throw new Error('Invalid saved command');
        const restoredChanges: LotPriceChange[] = [];
        for (const value of stored.changes) {
            const item = object(value), body = object(item.body), kind = item.kind;
            const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
            if (!['COST', 'SALE'].includes(String(kind)) || !uuid.test(String(item.lot_id)) || !uuid.test(String(item.site_id)) || body.site_id !== item.site_id || !/^[\x21-\x7e]{1,128}$/.test(String(item.request_key)) || canonicalPrice(String(item.after)) === null || typeof item.reason !== 'string' || item.reason.trim().length < 3 || item.reason.length > 500 || body.reason !== item.reason || typeof item.id !== 'string' || typeof item.draft_key !== 'string' || typeof item.lot_code !== 'string' || typeof item.site_name !== 'string' || item.before !== null && (typeof item.before !== 'string' || canonicalPrice(item.before) === null)) throw new Error('Invalid saved command');
            if (kind === 'COST' ? canonicalPrice(String(body.unit_cost)) !== item.after || !Number.isInteger(body.version) || Number(body.version) < 1 : canonicalPrice(String(body.suggested_price)) !== item.after || !Number.isInteger(body.expected_version) || Number(body.expected_version) < 0) throw new Error('Invalid saved price');
            restoredChanges.push({ ...item, body: Object.freeze({ ...body }), kind, state: 'unknown', failure: 'Yêu cầu đã được giữ trong phiên. Tra cứu kết quả trước khi gửi lại.', lookup_checked: false } as unknown as LotPriceChange);
        }
        changes.value = restoredChanges; restored.value = restoredChanges.length > 0;
        if (restored.value) openReview();
    } catch { warnStorage(); }
}
watch(changes, persist, { deep: true });
async function openReview() { reviewOpen.value = true; await nextTick(); if (!reviewDialog.value?.open) reviewDialog.value?.showModal(); reviewHeading.value?.focus(); }
async function review() {
    if (loading.value || saving.value || failure.value) return;
    if (hasUnknown.value) { openReview(); return; }
    errors.value = {}; reviewValidation.value = ''; const prepared: LotPriceChange[] = [];
    for (const [key, draft] of Object.entries(drafts.value)) {
        const row = draft.row, costChanged = priceChanged(draft.cost, row.unit_cost), saleChanged = priceChanged(draft.sale, row.sale_price.current?.suggested_price ?? null);
        if (!costChanged && !saleChanged) continue;
        const reason = draft.reason.trim();
        if (reason.length < 3 || reason.length > 500) errors.value[inputId(row, 'reason')] = 'Lý do cập nhật cần từ 3 đến 500 ký tự.';
        for (const kind of ['COST', 'SALE'] as const) {
            if (kind === 'COST' ? !costChanged : !saleChanged) continue;
            const field = kind === 'COST' ? 'cost' : 'sale', after = parsePriceInput(draft[field]);
            if (!row.site || row.requires_site || !row.permissions[field] || !(kind === 'COST' ? row.cost_available : row.sale_price.available)) errors.value[inputId(row, field)] = 'Chọn đúng sạp và kiểm tra quyền cập nhật giá của lô.';
            else if (after === null) errors.value[inputId(row, field)] = 'Nhập giá không âm; dấu chấm phân cách hàng nghìn, dấu phẩy cho tối đa 4 số lẻ.';
            else prepared.push({ id: key + '|' + kind, draft_key: key, lot_id: row.id, lot_code: row.lot_code, site_id: row.site.id, site_name: row.site.name, kind,
                before: kind === 'COST' ? row.unit_cost : row.sale_price.current?.suggested_price ?? null, after, reason, request_key: crypto.randomUUID(),
                body: Object.freeze(kind === 'COST' ? { site_id: row.site.id, version: row.version, unit_cost: after, reason } : { site_id: row.site.id, expected_version: row.sale_price.current?.version ?? 0, suggested_price: after, reason }),
                state: 'ready', failure: '', code: '' });
        }
    }
    const first = Object.keys(errors.value)[0];
    if (first) {
        const invalid = Object.values(drafts.value).find(draft => ['cost', 'sale', 'reason'].some(field => inputId(draft.row, field) === first));
        if (!document.getElementById(first) && invalid?.context) {
            const context = invalid.context; status.value = context.status; siteId.value = context.site_id ?? ''; supplierId.value = context.supplier_id ?? ''; includeSoldOut.value = context.include_sold_out; page.value = context.page; historyPage.value = context.history_page;
            await load(); if (failure.value) { await nextTick(); retryButton.value?.focus(); return; }
        }
        await nextTick(); const field = document.getElementById(first);
        if (field instanceof HTMLInputElement && !field.disabled) { notify(errors.value[first]!); field.focus(); }
        else { changes.value = []; reviewValidation.value = errors.value[first]!; openReview(); }
        return;
    }
    if (!prepared.length && !dirty.value) { notify('Chưa có giá nào thay đổi để lưu.'); return; }
    changes.value = prepared; restored.value = false; persist(); openReview();
}
function closeReview() {
    if (saving.value) return;
    reviewDialog.value?.close(); reviewOpen.value = false;
    if (!hasUnknown.value) { changes.value = []; persist(); }
    nextTick(() => reviewButton.value?.focus());
}
function discard() { if (saving.value || hasUnknown.value) return; changes.value = []; drafts.value = {}; errors.value = {}; persist(); closeReview(); load(); }
function trapReview(event: KeyboardEvent) {
    if (event.key !== 'Tab') return;
    const controls = Array.from(reviewDialog.value?.querySelectorAll<HTMLElement>('button:not(:disabled),a[href],input:not(:disabled),[tabindex="0"]') ?? []);
    const first = controls[0], last = controls[controls.length - 1];
    if (event.shiftKey && (document.activeElement === first || document.activeElement === reviewHeading.value)) { event.preventDefault(); last?.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
}
function resultMessage(body: Data) { const fields = object(object(body.details).errors ?? body.errors); const value = Object.values(fields)[0]; return Array.isArray(value) ? String(value[0]) : value == null ? String(body.message ?? 'Chưa xác minh được kết quả. Giữ nguyên yêu cầu để kiểm tra lại.') : String(value); }
function validResult(change: LotPriceChange, result: Data) { return typeof result.document_id === 'string' && result.lot_id === change.lot_id && result.site_id === change.site_id && Number.isSafeInteger(result.version) && Number(result.version) > 0 && canonicalPrice(String(change.kind === 'COST' ? result.unit_cost : result.suggested_price)) === change.after; }
function success(change: LotPriceChange, result: Data) {
    change.state = 'success'; change.failure = ''; change.result = result;
    const draft = drafts.value[change.draft_key];
    if (draft) {
        if (change.kind === 'COST') { draft.row.unit_cost = change.after; draft.row.version = Number(result.version); draft.row.cost_status = 'KNOWN'; draft.row.missing_cost = false; draft.cost = priceInput(change.after); const valuationStatus = String(result.valuation_status); draft.row.valuation_status = ['PENDING', 'RUNNING', 'FAILED', 'COMPLETED'].includes(valuationStatus) ? valuationStatus as LotPricingRow['valuation_status'] : null; }
        else { draft.row.sale_price.current = { id: String(result.document_id), suggested_price: change.after, version: Number(result.version), effective_at: String(result.effective_at), source_kind: 'LOT_SALE_PRICE_SUGGESTION' }; draft.row.missing_sale_price = false; draft.sale = priceInput(change.after); }
        if (!priceChanged(draft.cost, draft.row.unit_cost) && !priceChanged(draft.sale, draft.row.sale_price.current?.suggested_price ?? null)) draft.reason = '';
    }
    persist();
}
function commandError(change: LotPriceChange, error: unknown, previouslyUnknown = false) {
    const body = error instanceof ApiError ? error.body : {}, code = String(body.code ?? '');
    const uncertain = !(error instanceof ApiError) || error.status >= 500 || error.status === 202 || ['REQUEST_IN_PROGRESS', 'REQUEST_RESULT_UNKNOWN'].includes(code) || previouslyUnknown && [401, 403, 419].includes(error.status);
    change.state = uncertain ? 'unknown' : 'error'; change.code = code;
    change.failure = error instanceof ApiError && Object.keys(object(object(body.details).errors ?? body.errors)).length ? resultMessage(body) : failed(error);
    persist();
}
async function submit() {
    if (saving.value || mustLookup.value || !retryable.value) return;
    const batch = changes.value.filter(item => hasUnknown.value ? item.state === 'unknown' : item.state === 'ready');
    const wasUnknown = new Set(batch.filter(item => item.state === 'unknown').map(item => item.id));
    saving.value = true; for (const item of batch) { item.state = 'saving'; item.failure = ''; } persist();
    try {
        const costs = batch.filter(item => item.kind === 'COST');
        for (const site of new Set(costs.map(item => item.site_id))) {
            const atSite = costs.filter(item => item.site_id === site);
            for (let offset = 0; offset < atSite.length; offset += 50) {
                const group = atSite.slice(offset, offset + 50);
                try {
                    const response = await api('/api/office/v1/lot-costs/bulk', { method: 'POST', body: JSON.stringify({ site_id: site, rows: group.map(item => ({ lot_id: item.lot_id, version: item.body.version, unit_cost: item.after, reason: item.reason, request_key: item.request_key })) }) });
                    const results = Array.isArray(response.data) ? response.data.map(object) : [];
                    for (const item of group) {
                        const matches = results.filter(result => result.request_key === item.request_key && result.lot_id === item.lot_id);
                        const entry = matches.length === 1 ? matches[0] : undefined, result = object(entry?.result);
                        if (entry?.status === 200 && validResult(item, result)) success(item, result);
                        else if (entry && Number(entry.status) >= 400) commandError(item, new ApiError(Number(entry.status), object(entry.error)), wasUnknown.has(item.id));
                        else { item.state = 'unknown'; item.failure = 'Chưa rõ kết quả của giá vốn. Giữ nguyên yêu cầu để kiểm tra lại.'; persist(); }
                    }
                } catch (error) { for (const item of group) commandError(item, error, wasUnknown.has(item.id)); }
            }
        }
        for (const item of batch.filter(value => value.kind === 'SALE')) {
            try { const result = await api('/api/office/v1/lots/' + encodeURIComponent(item.lot_id) + '/sale-prices', { method: 'POST', headers: { 'Idempotency-Key': item.request_key }, body: JSON.stringify(item.body) }); if (validResult(item, result)) success(item, result); else { item.state = 'unknown'; item.failure = 'Chưa rõ kết quả của giá bán dự kiến. Giữ nguyên yêu cầu để kiểm tra lại.'; persist(); } }
            catch (error) { commandError(item, error, wasUnknown.has(item.id)); }
        }
    } finally { saving.value = false; persist(); if (mounted) { await nextTick(); resultsHeading.value?.focus(); if (!hasUnknown.value) load(); } }
}
async function lookup() {
    if (saving.value) return;
    saving.value = true;
    try {
        for (const item of changes.value.filter(value => value.state === 'unknown')) {
            item.lookup_checked = true;
            try { const result = await api('/api/office/v1/request-results?' + queryString({ operation: item.kind === 'COST' ? 'inventory.lot-cost.post' : 'inventory.lot-sale-price.post', request_key: item.request_key, site_id: item.site_id })); if (validResult(item, result)) success(item, result); else { item.failure = 'Yêu cầu chưa có kết quả xác định. Có thể kiểm tra hoặc gửi lại cùng yêu cầu.'; persist(); } }
            catch (error) { item.state = 'unknown'; item.failure = error instanceof ApiError && ['REQUEST_RESULT_NOT_FOUND', 'REQUEST_RESULT_UNKNOWN', 'REQUEST_IN_PROGRESS'].includes(String(error.body.code)) ? 'Yêu cầu chưa có kết quả xác định. Có thể kiểm tra hoặc gửi lại cùng yêu cầu.' : failed(error); persist(); }
        }
    } finally { saving.value = false; persist(); if (mounted) { await nextTick(); resultsHeading.value?.focus(); if (!hasUnknown.value) load(); } }
}
function beforeUnload(event: BeforeUnloadEvent) { if (saving.value || dirty.value && !hasUnknown.value || hasUnknown.value && !storageWorks) { event.preventDefault(); event.returnValue = ''; } }
const stopNavigation = router.on('before', () => { if (saving.value || hasUnknown.value && !storageWorks || dirty.value && !hasUnknown.value) { notify(saving.value ? 'Đang lưu giá. Vui lòng chờ kết quả từng giá.' : hasUnknown.value ? storageWarning.value : 'Giá chưa lưu đang được giữ. Xem lại để lưu hoặc bỏ thay đổi trước khi rời trang.'); return false; } });
async function exportCsv() {
    if (!data.value || loading.value || failure.value || exporting.value || locked.value || dirty.value) return;
    const snapshot = data.value, current = ++exportGeneration, controller = new AbortController(); exportRequest = controller; exporting.value = true;
    try {
        const response = await fetch('/crm/lot-costs/export?' + queryString({ ...snapshot.filters, include_sold_out: snapshot.filters.include_sold_out ? 1 : 0, expected_source_fingerprint: snapshot.source_fingerprint }), { signal: controller.signal, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (current !== exportGeneration) return;
        if (!response.ok || response.redirected || !(response.headers.get('Content-Type') ?? '').includes('text/csv')) {
            const body = object(await response.json().catch(() => ({}))); if (current !== exportGeneration) return;
            if (response.status === 409) { failure.value = 'Danh sách giá đã thay đổi. Tải lại trước khi xuất CSV.'; clearToast(); await nextTick(); retryButton.value?.focus(); return; }
            if (!response.ok || response.redirected) throw new ApiError(response.redirected ? 401 : response.status, { ...body, message: 'Chưa thể xuất CSV. Vui lòng thử lại.' });
            throw new Error('Chưa thể xuất CSV. Vui lòng thử lại.');
        }
        const blob = await response.blob(); if (current !== exportGeneration || controller.signal.aborted) return;
        const url = URL.createObjectURL(blob); try { const link = document.createElement('a'); link.href = url; link.download = 'gia-lo-' + localDate(snapshot.captured_at) + '.csv'; link.click(); } finally { URL.revokeObjectURL(url); }
        notify('Đã xuất CSV theo bộ lọc đang xem.', 'success');
    } catch (error) { if (current === exportGeneration && !controller.signal.aborted) notify(failed(error)); }
    finally { if (current === exportGeneration) { exporting.value = false; exportRequest = undefined; } }
}
onMounted(() => { mounted = true; requestedCostFocus = /^#lot-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}-cost$/.test(window.location.hash) ? window.location.hash.slice(1) : null; restore(); load(); window.addEventListener('beforeunload', beforeUnload); });
onUnmounted(() => { mounted = false; request?.abort(); generation++; cancelExport(); persist(); stopNavigation(); window.removeEventListener('beforeunload', beforeUnload); });
</script>

<template>
    <Head title="Lô chờ giá & Tất cả lô nhập" />
    <StitchLayout class="st-lot-pricing" :user="user" active-key="lot-costs" :navigation-keys="navigationKeys ?? []" :loading="loading" :failure="failure" :exporting="exporting" :export-disabled="loading || !!failure || !data || exporting || locked || dirty" :pending-cost-count="pendingCount" main-id="lot-pricing-main" @export="exportCsv">
        <main id="lot-pricing-main" ref="main" class="st-main" tabindex="-1" :aria-busy="loading">
            <div class="st-page-heading"><div><h1>Lô chờ giá &amp; Tất cả lô nhập</h1><p class="st-page-description">Cập nhật giá vốn và giá bán dự kiến cho từng lô nhập (chưa có giá hiển thị tách riêng, không hiện 0). Sửa giá lô không làm đổi giá đơn bán đã chốt.</p></div><button ref="reviewButton" type="button" class="st-btn st-btn--primary st-lot-review-button" :disabled="loading || !!failure || saving || !canWrite" @click="review"><span class="st-icon" aria-hidden="true">check_circle</span>Xem lại &amp; Lưu giá lô</button></div>
            <div class="st-lot-tabs" role="tablist" aria-label="Danh sách lô theo tình trạng giá" @keydown="tabKey"><button id="lot-tab-PENDING" type="button" role="tab" class="st-lot-tab" :aria-selected="status === 'PENDING'" :tabindex="status === 'PENDING' ? 0 : -1" :disabled="locked" aria-controls="lot-pricing-table" @click="chooseTab('PENDING')">Lô chờ giá<span class="st-lot-tab-count">{{ pendingCount ?? '—' }}</span></button><button id="lot-tab-ALL" type="button" role="tab" class="st-lot-tab" :aria-selected="status === 'ALL'" :tabindex="status === 'ALL' ? 0 : -1" :disabled="locked" aria-controls="lot-pricing-table" @click="chooseTab('ALL')">Tất cả lô nhập<span class="st-lot-tab-count">{{ allCount ?? '—' }}</span></button></div>
            <section class="st-lot-filters" aria-label="Bộ lọc lô nhập"><div class="st-lot-filter-fields" :inert="locked"><SearchSelect id="lot-pricing-site" v-model="siteId" class="st-lot-site" label="sạp" endpoint="/crm/lot-costs/sites" placeholder="Tất cả sạp" :initial="selectedSite" allow-clear @chosen="siteChosen" /><fieldset class="st-lot-supplier-control" :disabled="!supplierFilterAvailable" :title="!supplierFilterAvailable ? 'Chưa có quyền lọc nhà cung cấp trong phạm vi này.' : undefined"><SearchSelect id="lot-pricing-supplier" v-model="supplierId" class="st-lot-supplier" label="nhà cung cấp" endpoint="/crm/lot-costs/suppliers" :params="{ site_id: siteId }" placeholder="Tất cả nhà cung cấp" :initial="selectedSupplier" allow-clear @chosen="supplierChosen" /></fieldset><label class="st-lot-check" :title="!soldOutFilterAvailable ? 'Chưa có quyền xem tồn kho để lọc lô đã bán hết.' : undefined"><input v-model="includeSoldOut" type="checkbox" :disabled="loading || locked || !soldOutFilterAvailable" @change="applyFilters" />Bao gồm lô đã bán hết</label></div><span class="st-lot-filter-summary" role="status">{{ filterSummary }}</span></section>
            <div v-if="failure" class="st-notice" role="alert">{{ failure }} <button ref="retryButton" type="button" class="st-inline-link" @click="retry">Thử lại</button></div>
            <div v-if="hasUnknown && !reviewOpen" class="st-notice" role="status">Có yêu cầu chưa rõ kết quả đang được giữ trong phiên. <button type="button" class="st-inline-link" @click="openReview">Kiểm tra yêu cầu</button></div>
            <p id="lot-price-format" class="st-sr-only">Dấu chấm phân cách hàng nghìn, dấu phẩy cho phần thập phân, tối đa 4 chữ số lẻ. Giá 0 là giá đã biết.</p>
            <div id="lot-pricing-table" class="st-lot-table-wrap" role="tabpanel" :aria-labelledby="'lot-tab-' + status" tabindex="0"><table class="st-lot-table"><colgroup><col style="width:172.979172px" /><col style="width:161.239594px" /><col style="width:123.343750px" /><col style="width:161.052094px" /><col style="width:161.052094px" /><col style="width:195px" /></colgroup><thead><tr><th scope="col">Mã lô &amp; Sạp</th><th scope="col">Sản phẩm &amp; NCC</th><th scope="col" class="st-lot-quantity">Nhập / Tồn</th><th scope="col">Giá vốn lô (đ/kg)</th><th scope="col">Giá bán dự kiến</th><th scope="col">Lý do cập nhật</th></tr></thead><tbody>
                <tr v-for="row in rows" :key="draftKey(row)"><td><strong class="st-lot-code">{{ row.lot_code }}</strong><span class="st-lot-subline">{{ siteLabel(row) }}</span></td><td><strong class="st-lot-product">{{ row.product.name }}</strong><span class="st-lot-subline">{{ supplierLabel(row) }}</span></td><td class="st-lot-quantity" :title="!row.stock_available ? 'Số lượng chưa được hiển thị trong phạm vi quyền.' : undefined" :aria-label="!row.stock_available ? 'Lượng nhập và tồn: chưa có dữ liệu được phép hiển thị' : undefined">{{ decimal(row.received_qty) }} / {{ decimal(row.stock_qty) }} kg</td><td><input :id="inputId(row, 'cost')" :value="formValue(row, 'cost')" type="text" inputmode="decimal" maxlength="24" class="st-lot-price" :class="{ 'is-missing': row.missing_cost, 'is-dirty': changed(row, 'cost') }" :placeholder="unavailablePrice(row, 'cost')" :disabled="!editable(row, 'cost')" :aria-label="'Giá vốn lô ' + row.lot_code" :aria-invalid="errors[inputId(row, 'cost')] ? true : undefined" :aria-describedby="'lot-price-format' + (errors[inputId(row, 'cost')] ? ' ' + inputId(row, 'cost') + '-error' : '')" @input="edited(row, 'cost', $event)" /><span v-if="errors[inputId(row, 'cost')]" :id="inputId(row, 'cost') + '-error'" class="st-sr-only">{{ errors[inputId(row, 'cost')] }}</span><small v-if="valuation(row)" class="st-lot-subline">{{ valuation(row) }}</small></td><td><input :id="inputId(row, 'sale')" :value="formValue(row, 'sale')" type="text" inputmode="decimal" maxlength="24" class="st-lot-price" :class="{ 'is-dirty': changed(row, 'sale') }" :placeholder="unavailablePrice(row, 'sale')" :disabled="!editable(row, 'sale')" :aria-label="'Giá bán dự kiến lô ' + row.lot_code" :aria-invalid="errors[inputId(row, 'sale')] ? true : undefined" :aria-describedby="'lot-price-format' + (errors[inputId(row, 'sale')] ? ' ' + inputId(row, 'sale') + '-error' : '')" @input="edited(row, 'sale', $event)" /><span v-if="errors[inputId(row, 'sale')]" :id="inputId(row, 'sale') + '-error'" class="st-sr-only">{{ errors[inputId(row, 'sale')] }}</span></td><td><input :id="inputId(row, 'reason')" :value="formValue(row, 'reason')" type="text" maxlength="500" class="st-lot-reason" placeholder="Lý do chốt giá..." :disabled="locked || !editable(row, 'cost') && !editable(row, 'sale')" :aria-label="'Lý do cập nhật lô ' + row.lot_code" :aria-invalid="errors[inputId(row, 'reason')] ? true : undefined" :aria-describedby="errors[inputId(row, 'reason')] ? inputId(row, 'reason') + '-error' : undefined" @input="edited(row, 'reason', $event)" /><span v-if="errors[inputId(row, 'reason')]" :id="inputId(row, 'reason') + '-error'" class="st-sr-only">{{ errors[inputId(row, 'reason')] }}</span></td></tr>
                <tr v-if="!rows.length"><td colspan="6" class="st-lot-empty" role="status">{{ loading ? 'Đang tải lô nhập…' : failure ? 'Chưa tải được danh sách lô.' : 'Không có lô phù hợp trong phạm vi quyền.' }}</td></tr>
            </tbody></table></div>
            <nav v-if="pagination.last_page > 1" class="st-lot-pagination" aria-label="Phân trang danh sách lô"><span>Trang {{ pagination.page }} / {{ pagination.last_page }}</span><button type="button" class="st-btn st-btn--small" :disabled="loading || locked || pagination.page <= 1" @click="pageTo(pagination.page - 1)">Trước</button><button type="button" class="st-btn st-btn--small" :disabled="loading || locked || pagination.page >= pagination.last_page" @click="pageTo(pagination.page + 1)">Sau</button></nav>
            <section class="st-lot-history" aria-label="Lịch sử cập nhật giá"><h2>Lịch sử cập nhật giá vốn &amp; giá gợi ý</h2><div class="st-lot-history-wrap" tabindex="0" role="region" aria-label="Bảng lịch sử cập nhật giá, có thể cuộn ngang"><table class="st-lot-history-table"><thead><tr><th scope="col">Thời điểm &amp; Người sửa</th><th scope="col">Mã lô</th><th scope="col">Thay đổi</th><th scope="col">Lý do</th></tr></thead><tbody><tr v-for="entry in data?.history.data ?? []" :key="entry.kind + entry.id"><td class="st-lot-history-when" :title="timestamp(entry.occurred_at)">{{ historyTime(entry.occurred_at) }} · {{ entry.actor?.name ?? 'Chưa rõ người cập nhật' }}</td><td class="st-lot-history-code">{{ entry.lot_code }}</td><td class="st-lot-history-change" :title="entry.site ? 'Giá gợi ý tại ' + entry.site.name : 'Giá vốn chung của lô'">{{ historyChange(entry) }}</td><td>{{ entry.reason ?? 'Không có lý do đã lưu' }}</td></tr><tr v-if="!data?.history.data.length"><td colspan="4" class="st-lot-empty" role="status">{{ loading ? 'Đang tải lịch sử giá…' : failure ? 'Chưa tải được lịch sử.' : 'Chưa có cập nhật giá trong bộ lọc này.' }}</td></tr></tbody></table></div><nav v-if="historyPagination.last_page > 1" class="st-lot-pagination" aria-label="Phân trang lịch sử giá"><span>Trang {{ historyPagination.page }} / {{ historyPagination.last_page }}</span><button type="button" class="st-btn st-btn--small" :disabled="loading || locked || historyPagination.page <= 1" @click="pageTo(historyPagination.page - 1, true)">Trước</button><button type="button" class="st-btn st-btn--small" :disabled="loading || locked || historyPagination.page >= historyPagination.last_page" @click="pageTo(historyPagination.page + 1, true)">Sau</button></nav></section>
            <dialog ref="reviewDialog" class="st-lot-review" aria-labelledby="lot-review-title" aria-describedby="lot-review-note" @cancel.prevent="closeReview" @keydown="trapReview">
                <div class="st-lot-review-heading"><h2 id="lot-review-title" ref="reviewHeading" tabindex="-1">Xem lại giá lô trước khi lưu</h2><button type="button" class="st-icon-button" :disabled="saving" aria-label="Đóng phần xem lại và giữ yêu cầu chưa rõ kết quả" @click="closeReview"><span class="st-icon" aria-hidden="true">close</span></button></div>
                <p id="lot-review-note" class="st-lot-review-note">Chỉ lưu các giá đã thay đổi. Giá vốn dùng chung cho lô; giá bán dự kiến theo từng sạp. Mỗi giá ghi nhận riêng, có thể thành công từng phần; không đổi đơn bán đã chốt.</p>
                <p v-if="storageWarning" class="st-notice" role="alert">{{ storageWarning }}</p>
                <p v-if="reviewValidation" class="st-notice" role="alert">{{ reviewValidation }}</p>
                <p v-if="restored && hasUnknown" class="st-notice" role="status">Đã khôi phục yêu cầu được giữ trong phiên. Tra cứu kết quả trước khi gửi lại; hệ thống không tự gửi.</p>
                <h3 ref="resultsHeading" tabindex="-1" aria-live="polite">{{ saving ? 'Đang kiểm tra từng giá…' : successCount ? `Đã ghi nhận ${successCount} / ${changes.length} giá` : hasUnknown ? 'Có giá chưa rõ kết quả' : `${changes.length} giá thay đổi` }}</h3>
                <div v-if="changes.length" class="st-lot-review-table-wrap" tabindex="0" role="region" aria-label="Giá thay đổi và kết quả từng giá"><table class="st-lot-review-table"><thead><tr><th scope="col">Lô &amp; Sạp</th><th scope="col">Giá thay đổi</th><th scope="col">Lý do</th><th scope="col">Kết quả</th></tr></thead><tbody><tr v-for="item in changes" :key="item.id"><td><strong>{{ item.lot_code }}</strong><span class="st-lot-subline">{{ item.site_name }}</span></td><td><span>{{ item.kind === 'COST' ? 'Giá vốn' : 'Giá bán dự kiến' }}</span><div class="st-lot-review-price">{{ item.before === null ? 'Chưa có giá' : decimal(item.before) }} → {{ decimal(item.after) }} đ/kg</div></td><td>{{ item.reason }}</td><td><p class="st-lot-result" :class="'st-lot-result--' + item.state" :role="item.state === 'error' || item.state === 'unknown' ? 'alert' : undefined">{{ item.state === 'success' ? item.kind === 'COST' ? 'Đã lưu giá vốn · Định giá được theo dõi riêng' : 'Đã lưu giá bán dự kiến' : item.state === 'saving' ? 'Đang xử lý…' : item.failure || 'Chưa gửi' }}</p></td></tr></tbody></table></div>
                <p v-else class="st-lot-review-note">Chưa có giá nào thay đổi. Có thể quay lại nhập giá hoặc bỏ các chỉnh sửa chưa lưu.</p>
                <div class="st-lot-review-actions"><button v-if="!hasUnknown" type="button" class="st-btn" :disabled="saving" @click="discard">Bỏ thay đổi &amp; Đọc lại</button><button type="button" class="st-btn" :disabled="saving" @click="closeReview">{{ hasUnknown ? 'Đóng & Giữ yêu cầu' : 'Quay lại' }}</button><button v-if="hasUnknown" type="button" class="st-btn" :disabled="saving" @click="lookup">Tra cứu kết quả</button><button v-if="retryable" type="button" class="st-btn st-btn--primary" :disabled="saving || mustLookup" @click="submit">{{ saving ? 'Đang xử lý…' : hasUnknown ? 'Gửi lại cùng yêu cầu' : 'Xác nhận lưu giá' }}</button></div>
            </dialog>
        </main>
    </StitchLayout>
</template>
