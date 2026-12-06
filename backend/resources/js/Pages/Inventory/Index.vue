<script setup lang="ts">
import { Head, router, Link } from '@inertiajs/vue3';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import { PhPackage, PhArrowsClockwise, PhCheckCircle, PhPauseCircle, PhCaretLeft, PhCaretRight, PhWarningCircle, PhFunnel, PhArrowRight } from '@phosphor-icons/vue';
import OfficeLayout from '../../Layouts/OfficeLayout.vue';
import SitePicker, { type SiteOption } from '../../Components/SitePicker.vue';
import { quantity, timestamp } from '../../lib/format';
defineOptions({ layout: OfficeLayout });
type Filters = { site_id: string; condition: string; page: number };
type Row = { site_id: string; site: SiteOption | null; product: { id: string; code: string; name: string }; qty: string; sellable_qty: string; hold_qty: string; updated_at: string | null };
type Result = { data: Row[]; summary: { qty: string; sellable_qty: string; hold_qty: string }; as_of: string; pagination: { page: number; per_page: number; total: number; last_page: number } };
const props = defineProps<{ filters: Filters; selectedSite: SiteOption | null }>();
const result = ref<Result | null>(null), loading = ref(true), failure = ref(''), errorStatus = ref(0), navigation = ref(false);
const heading = ref<HTMLHeadingElement>();
let request: AbortController | undefined;
let generation = 0;
const filtered = computed(() => Boolean(props.filters.site_id || props.filters.condition));
const conditions = [{ value: '', label: 'Tất cả hàng' }, { value: 'SELLABLE', label: 'Bán được' }, { value: 'HOLD', label: 'Tạm giữ' }];
async function load() {
    request?.abort(); const current = ++generation; request = new AbortController();
    loading.value = true; failure.value = ''; result.value = null; errorStatus.value = 0;
    try {
        const query = new URLSearchParams({ page: String(props.filters.page), per_page: '25' });
        if (props.filters.site_id) query.set('site_id', props.filters.site_id);
        if (props.filters.condition) query.set('condition', props.filters.condition);
        const response = await fetch(`/crm/inventory/data?${query}`, { headers: { Accept: 'application/json' }, signal: request.signal, cache: 'no-store' });
        if (current !== generation) return;
        if (!response.ok || response.redirected) {
            errorStatus.value = response.redirected ? 401 : response.status;
            throw new Error(errorStatus.value === 401 || errorStatus.value === 419 ? 'Phiên làm việc đã hết hạn. Vui lòng đăng nhập lại.' : errorStatus.value === 403 ? 'Quyền xem kho đã thay đổi. Liên hệ quản trị viên để kiểm tra quyền truy cập.' : 'Không tải được dữ liệu kho. Kiểm tra kết nối rồi thử lại.');
        }
        const payload = await response.json() as Result;
        if (current === generation) result.value = payload;
    } catch (error) {
        if (current === generation && !(error instanceof DOMException && error.name === 'AbortError')) failure.value = error instanceof Error ? error.message : 'Không tải được dữ liệu kho.';
    } finally { if (current === generation) loading.value = false; }
}
function visit(changes: Partial<Filters>) {
    const filters = { ...props.filters, page: 1, ...changes };
    const query: Record<string, string | number> = { page: filters.page };
    if (filters.site_id) query.site_id = filters.site_id;
    if (filters.condition) query.condition = filters.condition;
    navigation.value = true;
    router.get('/crm/inventory', query, { preserveState: true, preserveScroll: true, onFinish: () => { navigation.value = false; }, onSuccess: () => nextTick(() => heading.value?.focus()) });
}
watch(() => [props.filters.site_id, props.filters.condition, props.filters.page], load, { immediate: true });
onUnmounted(() => { request?.abort(); generation++; });
</script>

<template>
    <Head title="Tồn kho" />
    <div class="office-heading-row"><div class="office-page-heading"><p class="office-eyebrow">KHO HÀNG</p><h1 ref="heading" tabindex="-1">Tồn kho</h1><p>Toàn cảnh lượng hàng tại các sạp trong quyền của bạn.</p></div><button type="button" class="button button--secondary office-refresh" :disabled="loading || navigation" @click="load"><PhArrowsClockwise :size="18" :class="{ 'office-spinning': loading }" aria-hidden="true" />Làm mới</button></div>
    <div class="office-toolbar" :aria-busy="navigation"><SitePicker :selected="selectedSite" @select="visit({ site_id: $event?.id ?? '' })" /><fieldset class="office-condition"><legend>Trạng thái hàng</legend><div class="office-segmented"><button v-for="condition in conditions" :key="condition.value" type="button" :aria-pressed="filters.condition === condition.value" :disabled="navigation" @click="visit({ condition: condition.value })">{{ condition.label }}</button></div></fieldset><button v-if="filtered" type="button" class="text-link office-reset" :disabled="navigation" @click="visit({ site_id: '', condition: '' })">Xóa bộ lọc</button></div>
    <div v-if="failure" class="office-data-state office-data-state--error" role="alert"><PhWarningCircle :size="38" aria-hidden="true" /><h2>{{ errorStatus === 403 ? 'Chưa thể xem dữ liệu' : 'Kết nối bị gián đoạn' }}</h2><p>{{ failure }}</p><Link v-if="errorStatus === 401 || errorStatus === 419" href="/login" class="button button--primary">Đăng nhập lại<PhArrowRight :size="18" aria-hidden="true" /></Link><button v-else type="button" class="button button--secondary" @click="load">Thử lại</button></div>
    <div v-else :aria-busy="loading" class="office-data">
        <div class="office-metrics"><section class="office-metric office-metric--total"><div><span>Tổng tồn</span><PhPackage :size="21" aria-hidden="true" /></div><p v-if="loading" class="office-skeleton office-skeleton--number"></p><p v-else>{{ quantity(result?.summary.qty) }}<span>kg</span></p><small>Toàn bộ hàng trong phạm vi lọc</small></section><section class="office-metric"><div><span>Bán được</span><PhCheckCircle :size="21" aria-hidden="true" /></div><p v-if="loading" class="office-skeleton office-skeleton--number"></p><p v-else>{{ quantity(result?.summary.sellable_qty) }}<span>kg</span></p><small>Hàng ở trạng thái bán được</small></section><section class="office-metric"><div><span>Tạm giữ</span><PhPauseCircle :size="21" aria-hidden="true" /></div><p v-if="loading" class="office-skeleton office-skeleton--number"></p><p v-else>{{ quantity(result?.summary.hold_qty) }}<span>kg</span></p><small>Hàng ở trạng thái tạm giữ</small></section></div>
        <section class="office-stock-panel" aria-labelledby="stock-table-title"><div class="office-panel-heading"><div><h2 id="stock-table-title">Tồn theo sản phẩm</h2><p>Mỗi dòng là một sản phẩm tại một sạp.</p></div><span v-if="result" class="office-record-count">{{ result.pagination.total }} dòng</span></div>
            <p v-if="loading" class="office-loading-text" role="status">Đang tải dữ liệu tồn kho…</p>
            <div v-if="loading" class="office-table-skeleton" aria-hidden="true"><div v-for="line in 5" :key="line" class="office-skeleton"></div></div>
            <div v-else-if="result && !result.data.length" class="office-data-state"><PhFunnel v-if="filtered" :size="38" aria-hidden="true" /><PhPackage v-else :size="38" aria-hidden="true" /><h2>{{ filters.page > 1 ? 'Trang này không có dữ liệu' : filtered ? 'Không có hàng phù hợp' : 'Chưa có dữ liệu tồn kho' }}</h2><p>{{ filters.page > 1 ? 'Số dòng có thể đã thay đổi. Quay về trang đầu để xem dữ liệu mới.' : filtered ? 'Thử chọn sạp hoặc trạng thái hàng khác.' : 'Hàng tồn sẽ xuất hiện khi có chứng từ kho được ghi nhận.' }}</p><button v-if="filtered || filters.page > 1" type="button" class="button button--secondary" @click="visit({ site_id: '', condition: '', page: 1 })">{{ filters.page > 1 ? 'Về trang đầu' : 'Xóa bộ lọc' }}</button></div>
            <div v-else class="office-table-scroll" tabindex="0" role="region" aria-label="Bảng tồn kho, cuộn ngang để xem đủ cột"><table class="office-table"><caption class="sr-only">Tồn kho theo sản phẩm và sạp. Đơn vị kilogram.</caption><thead><tr><th scope="col">Sản phẩm</th><th scope="col">Sạp</th><th scope="col" class="office-number">Tổng tồn (kg)</th><th scope="col" class="office-number">Bán được (kg)</th><th scope="col" class="office-number">Tạm giữ (kg)</th><th scope="col">Cập nhật</th></tr></thead><tbody><tr v-for="row in result?.data" :key="`${row.site_id}:${row.product.id}`"><th scope="row"><strong>{{ row.product.name }}</strong><span class="office-cell-secondary">{{ row.product.code }}</span></th><td><strong>{{ row.site?.name ?? 'Sạp trong quyền' }}</strong><span class="office-cell-secondary">{{ row.site?.code }}</span></td><td class="office-number office-number--strong">{{ quantity(row.qty) }}</td><td class="office-number">{{ quantity(row.sellable_qty) }}</td><td class="office-number">{{ quantity(row.hold_qty) }}</td><td class="office-cell-time">{{ timestamp(row.updated_at) }}</td></tr></tbody></table></div>
            <div v-if="result" class="office-pagination"><p>{{ result.pagination.total ? `${(result.pagination.page - 1) * result.pagination.per_page + 1}–${Math.min(result.pagination.page * result.pagination.per_page, result.pagination.total)} / ${result.pagination.total} dòng` : '0 dòng' }}</p><nav aria-label="Phân trang tồn kho"><button type="button" class="office-icon-button" aria-label="Trang trước" :disabled="result.pagination.page <= 1 || navigation" @click="visit({ page: result.pagination.page - 1 })"><PhCaretLeft :size="18" aria-hidden="true" /></button><span>Trang {{ result.pagination.page }} / {{ result.pagination.last_page }}</span><button type="button" class="office-icon-button" aria-label="Trang tiếp" :disabled="result.pagination.page >= result.pagination.last_page || navigation" @click="visit({ page: result.pagination.page + 1 })"><PhCaretRight :size="18" aria-hidden="true" /></button></nav></div>
        </section>
        <p v-if="result" class="office-data-note">Mốc dữ liệu: {{ timestamp(result.as_of) }} · Giờ Việt Nam. Tổng tính trên toàn bộ kết quả lọc, trước phân trang.</p>
    </div>
</template>
