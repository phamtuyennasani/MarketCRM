<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import DateField from '../components/DateField.vue';
import { createBusinessPeriod, nextPeriodDate, participantLabels, periodDateLabel, periodLabel, periodProgress, periodStatusLabels, type BusinessPeriod } from '../business-periods';
import { periodRecords } from '../business-period-review';
import { periodSites } from '../fixtures/business-periods';
import { notify } from '../state';
const route = useRoute(), router = useRouter();
const page = ref(1), pageSize = 5;
const selectedCode = computed(() => typeof route.query.period === 'string' ? route.query.period : periodRecords.value.find(period => period.status === 'active')?.code ?? periodRecords.value[0]?.code ?? '');
const selected = computed(() => periodRecords.value.find(period => period.code === selectedCode.value));
const selectedSite = computed(() => typeof route.query.site === 'string' ? selected.value?.participants.find(site => site.siteId === route.query.site) : undefined);
const rows = computed(() => periodRecords.value.slice((page.value - 1) * pageSize, page.value * pageSize));
const pages = computed(() => Math.max(1, Math.ceil(periodRecords.value.length / pageSize)));
const start = ref<Date | null>(new Date(2026, 11, 6)), end = ref<Date | null>(new Date(2026, 11, 7)), code = ref(''), errorField = ref(''), error = ref('');
const dateValue = (value: Date | null) => value ? `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, '0')}-${String(value.getDate()).padStart(2, '0')}` : '';
const automaticLabel = computed(() => start.value ? `Ca ngày ${periodDateLabel(dateValue(start.value))}` : 'Chọn ngày bắt đầu');
watch(start, value => { if (value) { const next = nextPeriodDate(dateValue(value)).split('-').map(Number); end.value = new Date(next[0]!, next[1]! - 1, next[2]!); } });
function progressText(period: BusinessPeriod) {
    if (period.status === 'draft') return 'Chưa kích hoạt';
    if (period.status === 'cancelled') return 'Hủy từ bản nháp';
    const progress = periodProgress(period);
    return `${progress.closed}/${progress.total} sạp ${period.status === 'closed' ? 'hoàn tất' : 'đã chốt ca'}`;
}
async function save() {
    try {
        const next = createBusinessPeriod(periodRecords.value, { start: dateValue(start.value), end: dateValue(end.value), code: code.value }, periodSites);
        periodRecords.value = next; error.value = ''; errorField.value = ''; code.value = ''; page.value = 1;
        notify('Đã lưu kỳ nháp trong phiên minh họa.');
        await router.push({ name: 'ST-087', query: { period: next[0]!.code } });
    } catch (value) {
        error.value = value instanceof Error ? value.message : 'Không thể tạo kỳ.';
        errorField.value = error.value.includes('Mã kỳ') ? 'period-code' : !start.value || error.value.includes('Ngày ca') ? 'period-start' : 'period-end';
        notify(error.value, 'error'); await nextTick(); document.getElementById(errorField.value)?.focus();
    }
}
const siteCaption = (status: string, reason?: string) => status === 'skipped' ? `Lý do: ${reason}` : status === 'not-operating' ? 'Sạp mới chưa sẵn sàng' : 'Chưa phát sinh ca';
</script>
<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main business-periods">
        <div class="bp-heading dash-reveal"><div><h1>Quản lý Kỳ vận hành</h1><p>Ca chiều đến sáng hôm sau tính theo ngày bắt đầu. Mỗi kỳ qua đêm kết thúc vào ngày kế tiếp; nhãn ngày ca tự sinh, chỉ đọc. CRM không mở/chốt ca nhân viên.</p></div><RouterLink :to="{ name: 'ST-045', query: selected ? { period: selected.code } : {} }" class="pw-button pw-button--primary"><span class="material-symbols-outlined" aria-hidden="true">tune</span>Thao tác kỳ (Kích hoạt / Hủy / Đóng)</RouterLink></div>
        <section class="bp-card dash-reveal dash-delay-1" aria-labelledby="period-list-title"><h2 id="period-list-title">Danh sách Kỳ vận hành</h2><div class="bp-scroll" role="region" aria-label="Danh sách kỳ, có thể cuộn ngang" tabindex="0"><table class="bp-table"><thead><tr><th scope="col">Ngày ca (Tự sinh, chỉ đọc)</th><th scope="col">Mã kỳ</th><th scope="col">Trạng thái</th><th scope="col">Tiến độ sạp</th><th scope="col" class="bp-right">Thao tác</th></tr></thead><tbody><tr v-for="period in rows" :key="period.code" :class="{ 'is-active': period.status === 'active', 'is-selected': period.code === selectedCode }"><th scope="row"><RouterLink :to="{ name: 'ST-087', query: { period: period.code } }" :title="`${periodDateLabel(period.start)} → ${periodDateLabel(period.end)}`" :aria-current="period.code === selectedCode ? 'true' : undefined">{{ periodLabel(period) }}</RouterLink></th><td>{{ period.code }}</td><td><span class="bp-badge" :class="`bp-status--${period.status}`">{{ periodStatusLabels[period.status] }}</span></td><td>{{ progressText(period) }}</td><td class="bp-right"><RouterLink v-if="['draft', 'active', 'closing'].includes(period.status)" :to="{ name: 'ST-045', query: { period: period.code } }">{{ period.status === 'draft' ? 'Kích hoạt / Hủy nháp' : period.status === 'closing' ? 'Đối soát / Đóng kỳ' : 'Đóng kỳ / Bỏ qua sạp' }}</RouterLink><span v-else>{{ period.status === 'closed' ? 'Chỉ đọc' : '—' }}</span></td></tr></tbody></table></div><nav v-if="pages > 1" class="bp-pagination" aria-label="Phân trang kỳ"><button type="button" class="pw-button" :disabled="page <= 1" @click="page--">Trước</button><span>{{ page }} / {{ pages }}</span><button type="button" class="pw-button" :disabled="page >= pages" @click="page++">Sau</button></nav></section>
        <div class="bp-main-grid dash-reveal dash-delay-2">
            <form class="bp-card bp-form" novalidate @submit.prevent="save"><h2>Tạo / Lưu kỳ Nháp mới (1 ngày qua đêm)</h2><p v-if="error" id="period-form-error" class="ui-sr-only">{{ error }}</p><div class="bp-form-grid"><div class="bp-field"><label for="period-start">Ngày bắt đầu *</label><DateField id="period-start" v-model="start" label="Ngày bắt đầu" :invalid="errorField === 'period-start'" :described-by="error ? 'period-form-error' : undefined" /></div><div class="bp-field"><label for="period-end">Ngày kết thúc (+1 ngày) *</label><DateField id="period-end" v-model="end" label="Ngày kết thúc" :invalid="errorField === 'period-end'" :described-by="error ? 'period-form-error' : undefined" /></div><div class="bp-field"><label for="period-label">Nhãn ngày ca (chỉ đọc)</label><input id="period-label" class="bp-input" :value="automaticLabel" readonly /></div><div class="bp-field"><label for="period-code">Mã kỳ (tùy chọn)</label><input id="period-code" v-model="code" class="bp-input" maxlength="80" placeholder="Tự sinh nếu để trống" autocomplete="off" :aria-invalid="errorField === 'period-code' || undefined" :aria-describedby="error ? 'period-form-error' : undefined" /></div></div><p class="bp-notice">Ngày kết thúc phải là ngày kế tiếp ngày bắt đầu. Ngày ca không trùng với kỳ chưa hủy.</p><footer><button type="submit" class="pw-button pw-button--primary"><span class="material-symbols-outlined" aria-hidden="true">save</span>Lưu bản nháp</button></footer></form>
            <section class="bp-card bp-participants" aria-labelledby="period-participants-title"><header><h2 id="period-participants-title">Chi tiết sạp tham gia<template v-if="selected"> · {{ periodLabel(selected) }}</template></h2><p>Sạp được ghi nhận theo từng kỳ</p></header><template v-if="selected"><ul><li v-for="site in selected.participants" :key="site.siteId"><strong>{{ site.label }}</strong><div><span class="bp-badge" :class="`bp-site--${site.status}`">{{ participantLabels[site.status] }}</span><RouterLink v-if="site.shiftCode" :to="{ name: 'ST-087', query: { period: selected.code, site: site.siteId } }">Xem ca (chỉ đọc)</RouterLink><small v-else>{{ siteCaption(site.status, site.reason) }}</small></div></li></ul><p class="bp-footnote">{{ periodProgress(selected).closed }}/{{ periodProgress(selected).total }} sạp đã chốt · Không tính sạp Đã bỏ qua / Chưa hoạt động vào mẫu số.</p></template><p v-else class="bp-empty" role="status">Không tìm thấy kỳ {{ selectedCode }}. Chọn một kỳ trong danh sách để xem sạp.</p>
                <article v-if="selectedSite" class="bp-shift" aria-label="Chi tiết ca chỉ đọc"><header><h3>{{ selectedSite.shiftCode || selectedSite.label }}</h3><RouterLink :to="{ name: 'ST-087', query: { period: selectedCode } }">Đóng chi tiết</RouterLink></header><p>{{ selectedSite.label }} · {{ participantLabels[selectedSite.status] }}</p><p>{{ selected ? periodLabel(selected) : '' }} · {{ selected ? `${periodDateLabel(selected.start)} → ${periodDateLabel(selected.end)}` : '' }}</p><p>Thông tin ca chỉ đọc. Các thao tác ca thực hiện tại ứng dụng sạp.</p></article><p v-else-if="route.query.site" class="bp-notice" role="status">Không tìm thấy sạp trong kỳ đang xem.</p>
            </section>
        </div><p class="bp-demo">Phiên giao diện minh họa · Chưa ghi dữ liệu vào hệ thống.</p>
    </main>
</template>
