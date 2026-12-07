<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import UiSelect from './UiSelect.vue';
import { masterRecords, saveMasterReview, startSiteOpening } from '../admin-review';
import { openingRecords, openingSiteRecords } from '../opening-review';
import { AdminError, adminSnapshot, type AdminKind, type MasterDraft } from '../admin';
import { searchText, notify } from '../state';
const props = defineProps<{ kind: AdminKind }>();
const route = useRoute(), router = useRouter();
const settings = computed(() => ({ sites: { title: 'Quản trị Sạp', noun: 'Sạp', add: 'Tạo sạp mới', save: 'Lưu sạp', route: 'ST-015', first: '4', description: 'Sạp chỉ chuyển sang Sẵn sàng sau khi hoàn tất Ghi sổ tồn đầu (không có công tắc bật thủ công). Trạng thái vận hành dùng Hoạt động / Ngừng hoạt động.' }, suppliers: { title: 'Nhà cung cấp', noun: 'Nhà cung cấp', add: 'Thêm nhà cung cấp', save: 'Lưu NCC', route: 'ST-018', first: 'supplier-2', description: 'Quản lý hồ sơ nhà cung cấp nông sản (số điện thoại tùy chọn; địa chỉ và ghi chú là 2 trường riêng). Hệ thống không theo dõi công nợ hay thanh toán NCC.' }, reasons: { title: 'Danh mục Lý do', noun: 'Lý do', add: 'Thêm lý do', save: 'Lưu lý do', route: 'ST-021', first: 'reason-1', description: 'Chỉ hỗ trợ 2 loại lý do: Hao hụt (WASTE) và Điều chỉnh (ADJUSTMENT). Không có loại Trả hàng hoặc HOLD.' } }[props.kind]));
const records = computed(() => masterRecords.value[props.kind]);
const creating = computed(() => route.query.new === '1');
const selected = computed(() => creating.value ? undefined : records.value.find(row => row.id === String(route.query.id ?? settings.value.first)));
const draft = ref<MasterDraft>({ code: '', name: '', notes: '', active: true });
const snapshot = ref(''), error = ref(''), field = ref(''), query = ref(''), status = ref('all'), page = ref(1);
const statuses = [{ id: 'all', label: props.kind === 'suppliers' ? 'Tất cả' : 'Tất cả trạng thái' }, { id: 'active', label: 'Hoạt động' }, { id: 'inactive', label: 'Ngừng hoạt động' }];
const activeOptions = statuses.slice(1);
const typeOptions = [{ id: 'WASTE', label: 'Hao hụt (WASTE)' }, { id: 'ADJUSTMENT', label: 'Điều chỉnh (ADJUSTMENT)' }];
const active = computed({ get: () => draft.value.active ? 'active' : 'inactive', set: value => { draft.value.active = value === 'active'; } });
function load() { const row = selected.value; draft.value = row ? { ...row } : { code: '', name: '', notes: '', active: true, contact: '', phone: '', address: '', type: 'WASTE' }; snapshot.value = row ? adminSnapshot(row) : ''; field.value = ''; error.value = ''; }
watch(() => [props.kind, route.query.id, route.query.new], load, { immediate: true });
const stale = computed(() => !!selected.value && adminSnapshot(selected.value) !== snapshot.value);
const filtered = computed(() => records.value.filter(row => (status.value === 'all' || row.active === (status.value === 'active')) && searchText([row.code, row.name, row.contact, row.phone].join(' ')).includes(searchText(query.value))));
const size = computed(() => props.kind === 'sites' ? 3 : 5);
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / size.value)));
const rows = computed(() => filtered.value.slice((page.value - 1) * size.value, page.value * size.value));
watch([query,status], () => { page.value = 1; });
watch(pages, value => { page.value = Math.min(page.value, value); });
async function choose(id: string) { await router.replace({ name: settings.value.route, query: { id } }); }
async function create() { await router.replace({ name: settings.value.route, query: { new: '1' } }); await nextTick(); document.getElementById('admin-master-code')?.focus(); }
async function cancel() { if (creating.value || !selected.value) await router.replace({ name: settings.value.route }); else load(); }
async function save() {
    if (!creating.value && !selected.value) return;
    try { const row = saveMasterReview(props.kind, selected.value?.id ?? null, snapshot.value, draft.value); await choose(row.id); load(); notify('Đã lưu ' + settings.value.noun.toLowerCase() + ' trong phiên minh họa.'); }
    catch (value) { error.value = value instanceof Error ? value.message : 'Không thể lưu danh mục.'; field.value = value instanceof AdminError ? value.field : 'code'; notify(error.value,'error'); await nextTick(); document.getElementById(field.value === 'version' ? 'admin-master-reload' : 'admin-master-' + field.value)?.focus(); }
}
function ready(id: string) { return openingSiteRecords.value.find(site => site.id === id)?.ready === true; }
function opening(id: string) { return openingRecords.value.find(row => row.siteId === id && row.status === 'draft'); }
function readiness(id: string) { return ready(id) ? 'Sẵn sàng' : opening(id)?.lines.length ? 'Đang khởi tạo tồn đầu' : 'Chưa sẵn sàng'; }
async function openStock(id: string) { try { const code = startSiteOpening(id); await router.push({ name: 'ST-085', query: { code } }); } catch (value) { notify(value instanceof Error ? value.message : 'Không thể mở tồn đầu.','error'); } }
</script>

<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main admin-ui">
        <div class="ad-heading dash-reveal"><div><h1>{{ settings.title }}</h1><p>{{ settings.description }}</p></div><button type="button" class="pw-button pw-button--primary" @click="create"><span class="material-symbols-outlined" aria-hidden="true">add</span>{{ settings.add }}</button></div>
        <div class="ad-notice dash-reveal dash-delay-1" :class="{ 'ad-notice--error': stale }"><p><strong>{{ stale ? 'Dữ liệu đã thay đổi:' : 'Kiểm soát thay đổi:' }}</strong> {{ stale ? 'Tải lại dữ liệu mới nhất trước khi lưu.' : 'Khi có cập nhật mới, hệ thống chặn ghi đè và yêu cầu tải lại bản ghi.' }}</p><span class="ad-badge">Không xóa cứng · Lưu trữ bằng Trạng thái</span></div>
        <div class="ad-grid dash-reveal dash-delay-2" :class="kind === 'suppliers' ? 'ad-grid--equal' : 'ad-grid--seven-five'">
            <section class="ad-card" :aria-label="'Danh sách ' + settings.noun">
                <div v-if="kind !== 'reasons'" class="ad-filters"><input v-model="query" class="pw-input" type="search" maxlength="120" :aria-label="'Tìm ' + settings.noun" :placeholder="kind === 'sites' ? 'Tìm theo mã hoặc tên sạp…' : 'Tìm mã, tên NCC, người liên hệ…'" /><UiSelect id="admin-master-filter" v-model="status" label="Lọc trạng thái" :options="statuses" floating /></div>
                <div class="ad-table-wrap" role="region" tabindex="0" :aria-label="'Bảng ' + settings.noun + ', có thể cuộn ngang'"><table class="ad-table"><thead><tr><th scope="col">{{ kind === 'sites' ? 'Mã & Tên sạp' : kind === 'suppliers' ? 'Mã & Tên NCC' : 'Mã' }}</th><th v-if="kind === 'reasons'" scope="col">Tên lý do</th><th scope="col">{{ kind === 'sites' ? 'Vận hành' : kind === 'suppliers' ? 'Người liên hệ' : 'Loại' }}</th><th scope="col">{{ kind === 'sites' ? 'Tồn đầu (chỉ đọc)' : 'Trạng thái' }}</th><th v-if="kind === 'sites'" scope="col" class="ad-right">Thao tác</th></tr></thead><tbody>
                    <tr v-for="row in rows" :key="row.id" :class="{ 'is-selected': row.id === selected?.id }"><th scope="row"><button type="button" class="ad-row-link" :aria-label="'Sửa ' + row.name" @click="choose(row.id)"><strong>{{ row.code }}</strong><template v-if="kind !== 'reasons'"> · {{ row.name }}</template></button></th><td v-if="kind === 'reasons'">{{ row.name }}</td><td v-if="kind === 'sites'"><span class="ad-badge" :class="{ 'ad-badge--success': row.active }">{{ row.active ? 'Hoạt động' : 'Ngừng hoạt động' }}</span></td><td v-else-if="kind === 'suppliers'">{{ row.contact || '—' }} · {{ row.phone || '(Chưa có SĐT)' }}</td><td v-else><span class="ad-badge" :class="row.type === 'WASTE' ? 'ad-badge--error' : 'ad-badge--secondary'">{{ row.type === 'WASTE' ? 'Hao hụt (WASTE)' : 'Điều chỉnh (ADJUSTMENT)' }}</span></td><td><span v-if="kind === 'sites'" class="ad-badge" :class="ready(row.id) ? 'ad-badge--secondary' : opening(row.id)?.lines.length ? 'ad-badge--warning' : 'ad-badge--error'">{{ readiness(row.id) }}</span><span v-else class="ad-badge" :class="{ 'ad-badge--success': row.active }">{{ row.active ? 'Hoạt động' : 'Ngừng hoạt động' }}</span></td><td v-if="kind === 'sites'" class="ad-right"><button v-if="ready(row.id)" type="button" class="ad-link" @click="choose(row.id)">Sửa</button><button v-else type="button" class="ad-link" @click="openStock(row.id)">{{ opening(row.id)?.lines.length ? 'Mở nháp tồn đầu →' : 'Tạo tồn đầu →' }}</button></td></tr>
                    <tr v-if="!rows.length"><td :colspan="kind === 'sites' ? 4 : kind === 'suppliers' ? 3 : 4" class="ad-empty">Không có bản ghi phù hợp.</td></tr>
                </tbody></table></div>
                <footer v-if="pages > 1" class="ad-pager"><span>{{ filtered.length ? (page - 1) * size + 1 : 0 }}–{{ Math.min(page * size,filtered.length) }} / {{ filtered.length }}</span><div><button type="button" class="pw-button pw-button--small" :disabled="page <= 1" @click="page--">‹ Trước</button><button type="button" class="pw-button pw-button--small" :disabled="page >= pages" @click="page++">Sau ›</button></div></footer>
            </section>
            <form v-if="selected || creating" class="ad-card" novalidate @submit.prevent="save">
                <h2>{{ kind === 'reasons' ? 'Tạo / Sửa Lý do' : creating ? 'Tạo ' + settings.noun.toLowerCase() : 'Chi tiết & Sửa ' + settings.noun }}<template v-if="kind === 'sites' && selected">: {{ selected.code }}</template></h2>
                <div v-if="stale" class="ad-notice ad-notice--error" role="status"><p>Dữ liệu đã thay đổi.</p><button id="admin-master-reload" type="button" class="ad-link" @click="load">Tải lại bản ghi</button></div><p v-if="error" id="admin-master-error" class="ui-sr-only">{{ error }}</p>
                <div :class="kind === 'suppliers' ? 'ad-two' : 'ad-fields'">
                    <div class="ad-field"><label for="admin-master-code">{{ kind === 'sites' ? 'Mã sạp' : kind === 'suppliers' ? 'Mã NCC' : 'Mã lý do' }} *</label><input id="admin-master-code" v-model="draft.code" class="pw-input" maxlength="64" aria-required="true" :aria-invalid="field === 'code' || undefined" :aria-describedby="error ? 'admin-master-error' : undefined" /></div>
                    <div class="ad-field"><label for="admin-master-name">{{ kind === 'sites' ? 'Tên sạp' : kind === 'suppliers' ? 'Tên NCC' : 'Tên lý do' }} *</label><input id="admin-master-name" v-model="draft.name" class="pw-input" maxlength="160" aria-required="true" :aria-invalid="field === 'name' || undefined" :aria-describedby="error ? 'admin-master-error' : undefined" /></div>
                    <template v-if="kind === 'suppliers'"><div class="ad-field"><label for="admin-master-phone">Số điện thoại (tùy chọn)</label><input id="admin-master-phone" v-model="draft.phone" class="pw-input" type="tel" maxlength="30" :aria-invalid="field === 'phone' || undefined" :aria-describedby="error ? 'admin-master-error' : undefined" /></div><div class="ad-field"><label for="admin-master-contact">Người liên hệ</label><input id="admin-master-contact" v-model="draft.contact" class="pw-input" maxlength="160" /></div></template>
                </div>
                <div v-if="kind === 'suppliers'" class="ad-field"><label for="admin-master-address">Địa chỉ (trường riêng)</label><input id="admin-master-address" v-model="draft.address" class="pw-input" maxlength="500" /></div>
                <div v-if="kind !== 'reasons'" class="ad-field"><label for="admin-master-notes">{{ kind === 'sites' ? 'Ghi chú vị trí (tùy chọn — không bắt buộc khu vực)' : 'Ghi chú (trường riêng)' }}</label><input id="admin-master-notes" v-model="draft.notes" class="pw-input" maxlength="1000" /></div>
                <div v-if="kind === 'reasons'" class="ad-field"><label for="admin-master-type">Loại lý do (chỉ 2 loại) *</label><UiSelect id="admin-master-type" :model-value="draft.type || ''" :options="typeOptions" label="Loại lý do" :invalid="field === 'type'" floating @update:model-value="draft.type = $event as 'WASTE' | 'ADJUSTMENT'" /></div>
                <div class="ad-field"><label for="admin-master-active">{{ kind === 'sites' ? 'Trạng thái vận hành' : 'Trạng thái' }} *</label><UiSelect id="admin-master-active" v-model="active" label="Trạng thái" :options="activeOptions" :invalid="field === 'active'" floating /></div>
                <div v-if="kind === 'sites'" class="ad-panel"><span class="ad-label">Trạng thái tồn đầu (chỉ đọc)</span><strong>{{ selected ? readiness(selected.id) : 'Chưa sẵn sàng' }} · Thời gian sẵn sàng: {{ selected && ready(selected.id) ? 'Theo chứng từ đã ghi' : 'Chưa có' }}</strong><button v-if="selected && !ready(selected.id)" type="button" class="ad-link" @click="openStock(selected.id)">Đi tới {{ opening(selected.id)?.code || 'phiếu nháp' }} để ghi sổ tồn đầu →</button><p v-else-if="creating" class="ad-muted">Lưu sạp trước khi tạo phiếu tồn đầu.</p><RouterLink v-else-if="selected && openingRecords.find(row => row.siteId === selected?.id && row.status === 'posted')" class="ad-link" :to="{ name: 'ST-044', query: { code: openingRecords.find(row => row.siteId === selected?.id && row.status === 'posted')?.code } }">Xem chứng từ đã ghi sổ →</RouterLink></div>
                <footer class="ad-actions"><button type="button" class="pw-button" @click="cancel"><span class="material-symbols-outlined" aria-hidden="true">close</span>Hủy</button><button type="submit" class="pw-button pw-button--primary" :disabled="stale"><span class="material-symbols-outlined" aria-hidden="true">save</span>{{ settings.save }}</button></footer>
            </form><section v-else class="ad-card ad-empty" role="status">Không tìm thấy bản ghi này.<button type="button" class="ad-link" @click="cancel">Về danh sách</button></section>
        </div><p class="ad-demo">Phiên giao diện minh họa · Chưa ghi dữ liệu vào hệ thống.</p>
    </main>
</template>
