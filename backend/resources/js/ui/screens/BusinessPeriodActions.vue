<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import UiSelect from '../components/UiSelect.vue';
import { activateBusinessPeriod, cancelBusinessPeriod, closeBusinessPeriod, skipBusinessParticipant, periodLabel, periodProgress, participantLabels, periodStatusLabels, type BusinessPeriod } from '../business-periods';
import { periodRecords } from '../business-period-review';
import { notify } from '../state';
const route = useRoute();
const requestedCode = computed(() => typeof route.query.period === 'string' ? route.query.period : '');
const requested = computed(() => periodRecords.value.find(period => period.code === requestedCode.value));
const invalid = computed(() => !!requestedCode.value && !requested.value);
const draft = computed(() => requestedCode.value ? requested.value : periodRecords.value.find(period => period.status === 'draft'));
const working = computed(() => requestedCode.value ? requested.value : periodRecords.value.find(period => period.status === 'active'));
const closing = computed(() => requestedCode.value ? requested.value : periodRecords.value.find(period => period.status === 'closing') ?? working.value);
const active = computed(() => periodRecords.value.find(period => period.status === 'active'));
const skipSite = ref(''), reason = ref(''), reasonError = ref(false);
const eligibleSites = computed(() => working.value && ['active', 'closing'].includes(working.value.status) ? working.value.participants.filter(site => site.status === 'not-open').map(site => ({ id: site.siteId, label: site.label })) : []);
const blockers = computed(() => closing.value ? periodProgress(closing.value).blockers : []);
const canClose = computed(() => !!closing.value && ['active', 'closing'].includes(closing.value.status) && !blockers.value.length);
const alreadyClosed = computed(() => closing.value?.status === 'closed');
const closeTitle = computed(() => canClose.value ? 'Đóng kỳ · Đủ điều kiện' : alreadyClosed.value ? 'Đã đóng kỳ' : closing.value?.status === 'draft' ? 'Kỳ chưa kích hoạt' : closing.value?.status === 'cancelled' ? 'Kỳ đã hủy' : 'Chặn Đóng kỳ · Còn sạp chưa chốt ca');
const closeBadge = computed(() => canClose.value ? 'Sẵn sàng đóng' : alreadyClosed.value ? 'Đã đóng' : closing.value?.status === 'draft' ? 'Chưa kích hoạt' : closing.value?.status === 'cancelled' ? 'Đã hủy' : 'Chặn đóng kỳ');
const back = computed(() => ({ name: 'ST-004', query: requestedCode.value ? { period: requestedCode.value } : {} }));
function apply(action: 'activate' | 'cancel' | 'close', target?: BusinessPeriod) {
    if (!target) return;
    try {
        periodRecords.value = (action === 'activate' ? activateBusinessPeriod : action === 'cancel' ? cancelBusinessPeriod : closeBusinessPeriod)(periodRecords.value, target.code, target.version);
        notify(`${action === 'activate' ? 'Đã kích hoạt' : action === 'cancel' ? 'Đã hủy bản nháp' : 'Đã đóng'} ${target.code} trong phiên minh họa.`);
    } catch (value) { notify(value instanceof Error ? value.message : 'Không thể đổi trạng thái kỳ.', 'error'); }
}
async function skip() {
    if (!working.value) return;
    try {
        if (!skipSite.value) throw new Error('Vui lòng chọn sạp chưa mở ca để bỏ qua.');
        periodRecords.value = skipBusinessParticipant(periodRecords.value, working.value.code, working.value.version, skipSite.value, reason.value);
        reasonError.value = false; reason.value = ''; skipSite.value = ''; notify('Đã bỏ qua sạp trong phiên minh họa.');
    } catch (value) { reasonError.value = !reason.value.trim(); notify(value instanceof Error ? value.message : 'Không thể bỏ qua sạp.', 'error'); await nextTick(); document.getElementById(!skipSite.value ? 'period-skip-site' : 'period-skip-reason')?.focus(); }
}
</script>
<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main business-periods">
        <div class="bp-heading dash-reveal"><div><h1>Thao tác Kỳ vận hành · Kích hoạt / Hủy / Bỏ qua sạp / Đóng kỳ</h1><p>Hộp xác nhận và điều kiện chuyển trạng thái kỳ vận hành.<template v-if="requested"> Đang xem {{ requested.code }} · {{ periodLabel(requested) }}.</template></p></div><RouterLink :to="back" class="pw-button"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Về danh sách kỳ</RouterLink></div>
        <section v-if="invalid" class="bp-card" role="status"><h2>Không tìm thấy kỳ {{ requestedCode }}</h2><RouterLink :to="{ name: 'ST-004' }">Mở danh sách kỳ vận hành</RouterLink></section>
        <div v-else class="bp-actions-grid dash-reveal dash-delay-1">
            <section class="bp-card bp-action"><header><h2>1. Kích hoạt kỳ Nháp → Đang hoạt động</h2><span class="bp-badge bp-status--active">Kỳ trước → Đang đóng</span></header><p v-if="draft?.status === 'draft'">Kích hoạt <strong>{{ draft.code }} · {{ periodLabel(draft) }}</strong> sẽ chuyển kỳ đang hoạt động trước đó<template v-if="active"> <strong>{{ active.code }}</strong></template> sang trạng thái <strong>Đang đóng</strong> để các sạp hoàn tất chốt ca.</p><p v-else-if="draft"><strong>{{ draft.code }} · {{ periodLabel(draft) }}</strong> đang ở trạng thái {{ periodStatusLabels[draft.status] }}. Chỉ kích hoạt bản nháp.</p><p v-else>Chưa có kỳ nháp để kích hoạt.</p><footer><RouterLink :to="back" class="pw-button">Hủy</RouterLink><button type="button" class="pw-button pw-button--primary" :disabled="!draft || draft.status !== 'draft'" @click="apply('activate', draft)"><span class="material-symbols-outlined" aria-hidden="true">check_circle</span>Xác nhận Kích hoạt</button></footer></section>
            <section class="bp-card bp-action"><header><h2>2. Hủy bản nháp kỳ</h2><span class="bp-badge bp-status--cancelled">Nháp → Đã hủy</span></header><p v-if="draft?.status === 'draft'">Hủy bản nháp <strong>{{ draft.code }} · {{ periodLabel(draft) }}</strong>. Kỳ đã hủy không thể kích hoạt lại nhưng vẫn lưu trong danh sách để tra cứu.</p><p v-else-if="draft"><strong>{{ draft.code }} · {{ periodLabel(draft) }}</strong> đang ở trạng thái {{ periodStatusLabels[draft.status] }}. Chỉ hủy bản nháp; kỳ đã phát sinh được giữ lại để tra cứu.</p><p v-else>Chưa có bản nháp để hủy.</p><footer><RouterLink :to="back" class="pw-button">Giữ lại</RouterLink><button type="button" class="pw-button bp-button--danger" :disabled="!draft || draft.status !== 'draft'" @click="apply('cancel', draft)"><span class="material-symbols-outlined" aria-hidden="true">delete_forever</span>Xác nhận Hủy bản nháp</button></footer></section>
            <form class="bp-card bp-action" novalidate @submit.prevent="skip"><header><h2>3. Bỏ qua sạp trong kỳ (Bắt buộc lý do)</h2><span v-if="working" class="bp-badge bp-status--closing">{{ working.code }}</span></header><div class="bp-field"><label for="period-skip-site">Sạp chưa mở ca *</label><UiSelect id="period-skip-site" v-model="skipSite" :options="eligibleSites" label="Chọn sạp chưa mở ca" placeholder="Chọn sạp để bỏ qua" floating /></div><div class="bp-field"><label for="period-skip-reason">Lý do bỏ qua sạp *</label><input id="period-skip-reason" v-model="reason" class="bp-input" maxlength="1000" placeholder="VD: Sạp tạm ngưng để sửa chữa hệ thống điện" :aria-invalid="reasonError || undefined" /></div><p v-if="!eligibleSites.length" class="bp-footnote">Không có sạp chưa mở ca đủ điều kiện bỏ qua trong kỳ này.</p><footer><RouterLink :to="back" class="pw-button">Đóng</RouterLink><button type="submit" class="pw-button pw-button--primary" :disabled="!eligibleSites.length"><span class="material-symbols-outlined" aria-hidden="true">skip_next</span>Xác nhận Bỏ qua sạp</button></footer></form>
            <section class="bp-card bp-action bp-blocked" :class="{ 'is-ready': canClose || alreadyClosed }"><header><h2><span class="material-symbols-outlined" aria-hidden="true">{{ canClose || alreadyClosed ? 'task_alt' : 'block' }}</span>4. {{ closeTitle }}</h2><span class="bp-badge" :class="canClose || alreadyClosed ? 'bp-status--active' : 'bp-status--cancelled'">{{ closeBadge }}</span></header><template v-if="closing"><p><strong>{{ closing.code }} · {{ periodLabel(closing) }}</strong><template v-if="blockers.length"> chưa thể chuyển sang Đã đóng vì các sạp sau chưa chốt ca:</template><template v-else-if="canClose"> đã hoàn tất các sạp phải vận hành.</template><template v-else> đang ở trạng thái {{ periodStatusLabels[closing.status] }}.</template></p><ul class="bp-blockers"><li v-for="site in blockers" :key="site.siteId"><RouterLink :to="{ name: 'ST-087', query: { period: closing.code, site: site.siteId } }"><span class="material-symbols-outlined" aria-hidden="true">open_in_new</span>{{ site.label }}<template v-if="site.shiftCode"> · Ca {{ site.shiftCode }}</template> ({{ participantLabels[site.status] }})</RouterLink></li></ul></template><p v-else>Chưa có kỳ cần đóng.</p><footer><button type="button" class="pw-button" :class="{ 'pw-button--primary': canClose }" :disabled="!canClose" @click="apply('close', closing)"><span class="material-symbols-outlined" aria-hidden="true">{{ canClose ? 'task_alt' : 'lock' }}</span>{{ canClose ? 'Xác nhận Đóng kỳ' : alreadyClosed ? 'Kỳ đã đóng' : 'Đóng kỳ (đã khóa)' }}</button></footer></section>
        </div><p class="bp-demo">Phiên giao diện minh họa · Chưa ghi dữ liệu vào hệ thống.</p>
    </main>
</template>
