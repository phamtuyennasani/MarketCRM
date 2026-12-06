<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { PhPlus, PhArrowLeft, PhPencilSimple, PhArrowsClockwise, PhMagnifyingGlass, PhCaretLeft, PhCaretRight, PhWarningCircle, PhFolderOpen } from '@phosphor-icons/vue';
import OfficeLayout from '../../Layouts/OfficeLayout.vue';
import ValidatedForm from '../../Components/ValidatedForm.vue';
import Fields from '../../Components/Office/Fields.vue';
import LookupSelect from '../../Components/Office/LookupSelect.vue';
import RecordView from '../../Components/Office/RecordView.vue';
import { api, ApiError, message, notify, queryString } from '../../crm/api';
import { at, object, type Data, type Option } from '../../crm/types';
import { display } from '../../crm/labels';
import { screens } from '../../crm/screens';
defineOptions({ layout: OfficeLayout });
const props = defineProps<{ screen: string; recordId: string | null; query: Data }>();
const config = computed(() => screens[props.screen]!);
const create = computed(() => props.recordId === 'create');
const detail = computed(() => Boolean(props.recordId) && !create.value);
const result = ref<Data | null>(null), record = ref<Data>({}), loading = ref(false), failure = ref(''), edit = ref(false), saving = ref(false), permissions = ref<string[]>([]), errors = ref<Record<string,string>>({}), stale = ref(false), uncertain = ref(false), duplicates = ref<Data[]>([]);
const filters = reactive<Data>({}), form = reactive<Data>({}), initials = ref<Record<string,Option[]>>({});
const searchInput = ref<HTMLInputElement>();
const roleChoices = ref<Option[]>([]);
const singleSite = computed(() => props.screen === 'users' && roleChoices.value.some(option => /^(staff|leader) ·/.test(option.label)));
const baseUrl = computed(() => `/crm/${props.screen}`);
const rows = computed(() => Array.isArray(result.value?.data) ? result.value!.data as Data[] : []);
const pagination = computed(() => object(result.value?.pagination));
const canManage = computed(() => Boolean(config.value.manage && permissions.value.includes(config.value.manage)));
const fields = computed(() => (config.value.fields ?? []).map(field => props.screen === 'users' && field.key === 'password' ? { ...field, required: create.value } : props.screen === 'users' && field.key === 'site_ids' && singleSite.value ? { ...field, maxChoices: 1, required: true, label: 'Sạp hiện hành (chọn một)' } : field));
let controller: AbortController | undefined, generation = 0;
let pending: { path: string; method: string; key: string; body: Data } | undefined;
let savedForm = '';
function hydrate(value: Data) {
    Object.keys(form).forEach(key => delete form[key]);
    for (const field of fields.value) form[field.key] = value[field.key] ?? field.default ?? (field.multiple ? [] : field.type === 'boolean' ? false : '');
    initials.value = {};
    for (const field of fields.value.filter(field => field.multiple)) {
        const source = field.key.replace(/_ids$/, 's');
        if (Array.isArray(value[source])) { const values = value[source] as Data[]; form[field.key] = values.map(row => row.id); initials.value[field.key] = values.map(row => ({ id: String(row.id), label: String(row.name ?? row.code) })); }
    }
    if (value.version != null) form.version = value.version;
    roleChoices.value = Array.isArray(value.roles) ? (value.roles as Data[]).map(role => ({ id: String(role.id), label: `${role.code} · ${role.name}` })) : [];
    savedForm = JSON.stringify(form);
}
async function load() {
    controller?.abort(); const current = ++generation; controller = new AbortController(); loading.value = true; failure.value = ''; result.value = null; record.value = {}; stale.value = false; edit.value = create.value;
    Object.keys(filters).forEach(key => delete filters[key]); Object.assign(filters, props.query);
    try {
        const signal = controller.signal;
        const caps = await api(`/crm/capabilities?${queryString({ site_id: props.query.site_id })}`, { signal });
        if (current !== generation) return;
        permissions.value = Array.isArray(caps.data) ? caps.data as string[] : [];
        if (create.value) hydrate({});
        else {
            const path = `/api/office/v1${config.value.endpoint}${detail.value ? '/' + props.recordId : ''}?${queryString(props.query)}`;
            const payload = await api(path, { signal });
            if (current !== generation) return;
            result.value = payload;
            if (detail.value) { record.value = object(payload.data); hydrate(record.value); }
        }
    } catch (error) { if (current === generation && !(error instanceof DOMException && error.name === 'AbortError')) failure.value = message(error); }
    finally { if (current === generation) loading.value = false; }
}
function visit(changes: Data = {}) { router.visit(`${baseUrl.value}?${queryString({ ...props.query, page: 1, ...changes })}`, { preserveScroll: true }); }
async function submit() {
    if (saving.value || stale.value) return;
    if (singleSite.value && (!Array.isArray(form.site_ids) || form.site_ids.length !== 1)) { errors.value = { site_ids: 'Nhân viên phải có đúng một sạp hiện hành.' }; notify(errors.value.site_ids!); document.getElementById('field-site_ids')?.focus(); return; }
    errors.value = {};
    if (!pending) {
        const body = structuredClone(object(JSON.parse(JSON.stringify(form))));
        if (!create.value && !body.password) delete body.password;
        if (create.value) delete body.version;
        if (duplicates.value.length) body.confirm_duplicate_phone = true;
        pending = { path: `/api/office/v1${config.value.endpoint}${create.value ? '' : '/' + props.recordId}`, method: create.value ? 'POST' : 'PUT', key: crypto.randomUUID(), body };
    }
    saving.value = true;
    try {
        const response = await api(pending.path, { method: pending.method, headers: { 'Idempotency-Key': pending.key }, body: JSON.stringify(pending.body) });
        pending = undefined; uncertain.value = false; savedForm = JSON.stringify(form);
        notify('Đã lưu ' + config.value.singular + '.', 'success');
        router.visit(`${baseUrl.value}/${response.document_id ?? props.recordId}${props.query.site_id ? '?site_id=' + props.query.site_id : ''}`, { onSuccess: () => load() });
    } catch (error) {
        if (error instanceof ApiError && error.status < 500 && !['REQUEST_IN_PROGRESS','REQUEST_RESULT_UNKNOWN'].includes(String(error.body.code))) {
            pending = undefined; uncertain.value = false;
            const serverErrors = object(object(error.body.details).errors ?? error.body.errors);
            errors.value = Object.fromEntries(Object.entries(serverErrors).map(([key,value]) => [key, Array.isArray(value) ? String(value[0]) : String(value)]));
            if (error.body.code === 'CUSTOMER_PHONE_DUPLICATE') duplicates.value = Array.isArray(object(error.body.details).duplicates) ? object(error.body.details).duplicates as Data[] : [{ name: 'Đã có hồ sơ cùng số điện thoại' }];
            else stale.value = error.status === 409;
            notify(Object.values(errors.value)[0] ?? message(error));
            await nextTick(); const field = Object.keys(errors.value)[0]; if (field) document.getElementById(`field-${field.replaceAll('.', '-')}`)?.focus();
        } else { uncertain.value = true; notify('Chưa xác định kết quả lưu. Giữ nguyên biểu mẫu và gửi lại cùng yêu cầu để kiểm tra.'); }
    } finally { saving.value = false; }
}
function beforeUnload(event: BeforeUnloadEvent) { if (uncertain.value || (edit.value && JSON.stringify(form) !== savedForm)) { event.preventDefault(); event.returnValue = ''; } }
onMounted(() => window.addEventListener('beforeunload', beforeUnload));
const stopNavigationGuard = router.on('before', () => {
    if (uncertain.value) { notify('Yêu cầu chưa có kết quả. Kiểm tra bằng cách gửi lại cùng yêu cầu trước khi rời màn hình.'); return false; }
    if (edit.value && JSON.stringify(form) !== savedForm) return window.confirm('Bạn có thay đổi chưa lưu. Rời màn hình và bỏ thay đổi?');
});
watch(() => [props.screen, props.recordId, JSON.stringify(props.query)], load, { immediate: true });
onUnmounted(() => { controller?.abort(); generation++; stopNavigationGuard(); window.removeEventListener('beforeunload', beforeUnload); });
</script>
<template>
    <Head :title="(create ? 'Thêm ' : '') + config.title" />
    <Link v-if="recordId" :href="baseUrl" class="crm-back"><PhArrowLeft :size="17" aria-hidden="true" />{{ config.title }}</Link>
    <div class="office-heading-row"><div class="office-page-heading"><p class="office-eyebrow">{{ config.group }}</p><h1>{{ create ? 'Thêm ' + config.singular : detail ? display(record.name ?? record.code ?? config.title) : config.title }}</h1><p>{{ config.note ?? (detail ? 'Thông tin và lịch sử của hồ sơ.' : 'Tra cứu, quản lý và theo dõi thay đổi.') }}</p></div><div class="crm-heading-actions"><Link v-if="!recordId && config.fields && canManage" :href="baseUrl + '/create'" class="button button--primary"><PhPlus :size="18" aria-hidden="true" />Thêm {{ config.singular }}</Link><button v-if="detail && config.fields && canManage && !edit" type="button" class="button button--secondary" @click="edit = true"><PhPencilSimple :size="18" aria-hidden="true" />Chỉnh sửa</button><button v-if="!edit" type="button" class="office-icon-button" :disabled="loading" aria-label="Làm mới dữ liệu" @click="load"><PhArrowsClockwise :size="20" aria-hidden="true" /></button></div></div>
    <div v-if="!recordId" class="crm-filters"><form v-if="config.search" class="crm-search" @submit.prevent="visit({ search: filters.search ?? '' })"><PhMagnifyingGlass :size="19" aria-hidden="true" /><input ref="searchInput" v-model="filters.search" aria-label="Tìm theo tên hoặc mã" placeholder="Tìm tên hoặc mã…" maxlength="200" /><button type="submit">Tìm</button></form><fieldset v-if="config.active" class="office-condition"><legend class="sr-only">Hoạt động</legend><div class="office-segmented"><button v-for="option in [{id:'all',name:'Tất cả'},{id:'1',name:'Hoạt động'},{id:'0',name:'Ngừng'}]" :key="option.id" type="button" :aria-pressed="(query.active ?? 'all') === option.id" @click="visit({ active: option.id })">{{ option.name }}</button></div></fieldset></div>
    <div v-if="loading" class="office-data-state" role="status">Đang tải {{ config.singular }}…<div class="office-skeleton crm-wide-skeleton"></div></div>
    <div v-else-if="failure" class="office-data-state office-data-state--error" role="alert"><PhWarningCircle :size="34" aria-hidden="true" /><h2>Chưa thể tải dữ liệu</h2><p>{{ failure }}</p><button type="button" class="button button--secondary" @click="load">Thử lại</button></div>
    <ValidatedForm v-else-if="edit && config.fields" class="crm-editor" @submit="submit" @invalid="errors = $event" @validating="errors = {}"><div class="crm-section-heading"><h2>Thông tin {{ config.singular }}</h2><p>Trường có dấu * là bắt buộc.</p></div><Fields :fields="fields" :model="form" :errors="errors" :initial="initials" :disabled="saving || uncertain || stale" @chosen="(key, options) => { if (key === 'role_ids') roleChoices = options; }" /><div v-if="duplicates.length" class="crm-warning"><h3>Kiểm tra hồ sơ trùng số điện thoại</h3><p v-for="(row,index) in duplicates" :key="index">{{ row.code }} {{ row.name }} {{ row.phone }}</p><p>Nếu đây là khách khác, chọn xác nhận lưu bên dưới để tạo hồ sơ riêng.</p></div><div v-if="uncertain" class="crm-warning" role="status">Chưa xác định kết quả. Gửi lại sẽ dùng nguyên dữ liệu và mã yêu cầu cũ, không tạo một lệnh mới.</div><div v-if="stale" class="crm-warning" role="alert">Dữ liệu đã đổi. Tải lại và kiểm tra phiên bản mới trước khi lưu.<button type="button" class="text-link" @click="load">Tải lại hồ sơ</button></div><div class="crm-form-actions"><button type="submit" class="button button--primary" :disabled="saving || stale">{{ saving ? 'Đang lưu…' : uncertain ? 'Gửi lại cùng yêu cầu' : duplicates.length ? 'Xác nhận lưu hồ sơ riêng' : 'Lưu ' + config.singular }}</button><button v-if="!uncertain" type="button" class="button button--secondary" @click="create ? router.visit(baseUrl) : (edit = false)">Hủy</button></div></ValidatedForm>
    <RecordView v-else-if="detail" :value="record" />
    <section v-else class="office-stock-panel"><div class="office-panel-heading"><h2>Danh sách {{ config.singular }}</h2><span v-if="pagination.total != null" class="office-record-count">{{ pagination.total }} hồ sơ</span></div><div v-if="!rows.length" class="office-data-state"><PhFolderOpen :size="36" aria-hidden="true" /><h2>{{ query.search || query.active === '0' ? 'Không có kết quả phù hợp' : 'Chưa có hồ sơ' }}</h2><p>{{ query.search ? 'Thử tên hoặc mã khác.' : 'Các hồ sơ trong quyền của bạn sẽ xuất hiện tại đây.' }}</p></div><div v-else class="office-table-scroll" tabindex="0" role="region" :aria-label="config.title"><table class="office-table"><thead><tr><th v-for="column in config.columns" :key="column.key" scope="col" :class="{ 'office-number': column.type === 'number' }">{{ column.label }}</th><th scope="col"><span class="sr-only">Mở hồ sơ</span></th></tr></thead><tbody><tr v-for="(row,index) in rows" :key="String(row.id ?? index)"><td v-for="(column,columnIndex) in config.columns" :key="column.key" :class="{ 'office-number': column.type === 'number' }"><Link v-if="columnIndex === 0 && config.detail !== false" class="crm-record-link" :href="baseUrl + '/' + row.id">{{ display(at(row,column.key),column.type) }}</Link><span v-else :class="{ 'crm-badge': column.type === 'status' || column.type === 'boolean' }">{{ display(at(row,column.key),column.type) }}</span></td><td><Link v-if="config.detail !== false" :href="baseUrl + '/' + row.id" class="text-link" :aria-label="'Xem ' + display(row.name ?? row.code ?? row.id)">Chi tiết</Link></td></tr></tbody></table></div><div v-if="pagination.total != null" class="office-pagination"><p>{{ pagination.total }} hồ sơ</p><nav aria-label="Phân trang"><button type="button" class="office-icon-button" aria-label="Trang trước" :disabled="Number(pagination.page ?? 1) <= 1" @click="visit({ page: Number(pagination.page) - 1 })"><PhCaretLeft :size="18" aria-hidden="true" /></button><span>Trang {{ pagination.page }} / {{ pagination.last_page }}</span><button type="button" class="office-icon-button" aria-label="Trang tiếp" :disabled="Number(pagination.page) >= Number(pagination.last_page)" @click="visit({ page: Number(pagination.page) + 1 })"><PhCaretRight :size="18" aria-hidden="true" /></button></nav></div></section>
</template>
