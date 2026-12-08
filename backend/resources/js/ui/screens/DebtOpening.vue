<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import UiSelect from '../components/UiSelect.vue';
import UiDialog from '../components/UiDialog.vue';
import { financeContext, viewDebtWorld, commitDebt } from '../debt-fund-review';
import { debtActor } from '../fixtures/debt-funds';
import { debtBlock, previewDebt, DebtError, type DebtPreview } from '../debt-ledger';
import { salesMoney } from '../sales';
import { notify } from '../state';
import { viewCutoverDebt, commitCutoverOpening } from '../cutover-review';
import { cutoverActor } from '../fixtures/cutover';
import { cutoverDebtActor } from '../cutover';
const route = useRoute(), context = computed(() => financeContext(route.query.context));
const isCutover = computed(() => route.query.cutover !== undefined);
const cutoverCode = computed(() => typeof route.query.cutover === 'string' ? route.query.cutover : '');
const actor = computed(() => isCutover.value ? cutoverDebtActor(cutoverActor) : debtActor);
const world = computed(() => {
    if (!isCutover.value) return context.value ? viewDebtWorld(context.value) : null;
    if (context.value !== 'ledger') return null;
    const projected = viewCutoverDebt(cutoverCode.value);
    return projected && (route.query.site === undefined || route.query.site === projected.sites[0]?.id) ? projected : null;
});
const accountId = ref(''), code = ref('ND-0512-01'), amount = ref('0'), evidence = ref('');
const review = shallowRef<DebtPreview | null>(null), error = ref(''), errorField = ref(''), posted = ref('');
const account = computed(() => world.value?.accounts.find(row => row.id === accountId.value));
const site = computed(() => world.value?.sites.find(row => row.id === account.value?.siteId));
const options = computed(() => (world.value?.accounts ?? []).filter(row => !route.query.site || row.siteId === route.query.site).map(row => ({ id: row.id, label: `${row.name} · Sạp ${row.siteId} (${row.initialized ? 'Đã khởi tạo' : 'Chưa khởi tạo'})`, disabled: row.initialized })));
const blocked = computed(() => isCutover.value && !world.value ? 'Đợt chuyển đổi chưa đóng băng, không tồn tại, sai sạp hoặc ngoài quyền xem. Không dùng dữ liệu công nợ của ngữ cảnh khác.' : !context.value ? 'Ngữ cảnh không hợp lệ.' : context.value !== 'ledger' ? 'Dữ liệu từ Phiếu thu chỉ dùng đối chiếu. Không khởi tạo vào một ngữ cảnh khác.' : account.value && world.value ? debtBlock(world.value, account.value, 'opening', actor.value) : 'Chọn khách hàng chưa khởi tạo tại đúng sạp.');
const history = computed(() => (world.value?.accounts ?? []).filter(row => row.siteId === account.value?.siteId && (row.initialized || row.id === accountId.value)));
const openingEvent = computed(() => [...(world.value?.events ?? [])].reverse().find(row => row.kind === 'opening' && row.accountId === accountId.value) ?? (!isCutover.value ? world.value?.events.find(row => row.kind === 'opening' && row.accountId === 'lan-1') : undefined));
const openingEventName = computed(() => world.value?.accounts.find(row => row.id === openingEvent.value?.accountId)?.name ?? '');
const money = (value: string | null) => value === null ? '—' : salesMoney(value);
const candidate = computed(() => { try { return !blocked.value && world.value ? previewDebt(world.value, { kind: 'opening', accountId: accountId.value, amount: amount.value, code: code.value, reason: '', evidence: evidence.value }, actor.value) : null; } catch { return null; } });
watch(() => [route.query.customer, route.query.site, context.value, route.query.cutover], () => {
    accountId.value = route.query.customer ? world.value?.accounts.find(row => row.customerId === route.query.customer && (!route.query.site || row.siteId === route.query.site))?.id ?? '' : world.value?.accounts.find(row => !row.initialized && (!route.query.site || row.siteId === route.query.site))?.id ?? '';
    review.value = null; posted.value = ''; error.value = ''; errorField.value = '';
}, { immediate: true });
watch(accountId, () => { review.value = null; posted.value = ''; error.value = ''; errorField.value = ''; code.value = isCutover.value ? '' : 'ND-0512-01'; amount.value = '0'; evidence.value = account.value?.id === 'chu-nam-1' ? 'Đối chiếu sổ tay Sạp 1 trước ngày chuyển sang quản lý tiền: Chú Năm không còn nợ cũ (0đ).' : ''; }, { immediate: true });
async function fail(value: unknown) { error.value = value instanceof Error ? value.message : 'Không thể khởi tạo nợ đầu.'; errorField.value = value instanceof DebtError ? value.field : 'review'; notify(error.value, 'error'); await nextTick(); document.getElementById(`opening-${errorField.value}`)?.focus(); }
async function prepare() { try { if (blocked.value || !world.value) throw new DebtError('account', blocked.value); review.value = previewDebt(world.value, { kind: 'opening', accountId: accountId.value, amount: amount.value, code: code.value, reason: '', evidence: evidence.value }, actor.value); error.value = ''; errorField.value = ''; } catch (value) { await fail(value); } }
async function confirm() { if (!review.value || context.value !== 'ledger') return; try { const code = review.value.input.code; if (isCutover.value) commitCutoverOpening(cutoverCode.value, review.value); else commitDebt(review.value); review.value = null; posted.value = code; error.value = ''; errorField.value = ''; notify('Đã khởi tạo nợ đầu trong phiên minh họa. Không thể khởi tạo lại.'); } catch (value) { review.value = null; await fail(value); } }
</script>
<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main df-ui">
        <header class="df-heading dash-reveal"><div><h1>Khởi tạo nợ đầu khách sỉ</h1><p>Ghi nhận số dư nợ đầu một lần duy nhất cho từng khách hàng theo sạp dựa trên đợt đóng băng cơ sở ca kho cũ. Không ghi đè sau khi đã khởi tạo.</p></div><RouterLink v-if="isCutover" class="df-button" :to="{ name: 'ST-081', query: { code: cutoverCode, site: route.query.site } }"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Về đợt chuyển đổi</RouterLink><RouterLink v-else class="df-button" :to="{ name: 'ST-030', query: { context: context === 'ledger' ? undefined : context, customer: account?.customerId, site: account?.siteId } }"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Về Sổ nợ &amp; Đối soát</RouterLink></header>
        <div class="df-form-grid dash-reveal dash-delay-1"><form class="df-card" novalidate @submit.prevent="prepare"><h2>Biểu mẫu khởi tạo nợ đầu (1 lần duy nhất)</h2><p v-if="error" id="debt-opening-error" class="ui-sr-only">{{ error }}</p><p v-if="blocked" class="df-notice" role="status">{{ blocked }}</p>
            <div class="df-fields"><div class="df-field"><label for="opening-account">Khách sỉ &amp; Sạp *</label><UiSelect id="opening-account" v-model="accountId" :options="options" label="Khách sỉ và sạp" :disabled="context !== 'ledger' || isCutover && !world" :invalid="errorField === 'account'" :described-by="error ? 'debt-opening-error' : undefined" search-placeholder="Tìm khách hàng hoặc sạp…" /></div><div class="df-stat"><small>Đợt đóng băng &amp; Cơ sở ca kho cũ (Khóa)</small><strong>{{ site?.frozen ?? 'Chưa có đợt đóng băng' }}<template v-if="site?.basis"> · {{ site.basis }}</template></strong></div></div>
            <div class="df-fields"><div class="df-field"><label for="opening-code">Mã chứng từ tham chiếu *</label><input id="opening-code" v-model="code" class="df-input" type="text" maxlength="80" :disabled="!!blocked" :aria-invalid="errorField === 'code' || undefined" :aria-describedby="error ? 'debt-opening-error' : undefined" /></div><div class="df-field"><label for="opening-amount">Số nợ đầu kỳ (≥ 0đ) *</label><input id="opening-amount" v-model="amount" class="df-input df-number" type="text" inputmode="decimal" maxlength="24" :disabled="!!blocked" :aria-invalid="errorField === 'amount' || undefined" :aria-describedby="error ? 'debt-opening-error opening-help' : 'opening-help'" /><small id="opening-help">Xác nhận 0đ là hợp lệ và khác với trạng thái Chưa khởi tạo. Dấu chấm tách nghìn, dấu phẩy tối đa 4 số lẻ.</small></div></div>
            <div class="df-field"><label for="opening-evidence">Ghi chú nguồn đối chiếu *</label><input id="opening-evidence" v-model="evidence" class="df-input" type="text" maxlength="1000" :disabled="!!blocked" :aria-invalid="errorField === 'evidence' || undefined" :aria-describedby="error ? 'debt-opening-error' : undefined" /></div>
            <div class="df-review-strip"><div><strong>Xem lại: {{ candidate ? 'Khởi tạo nợ đầu ' + money(candidate.amount) + ' cho ' + candidate.name + ' (Sạp ' + candidate.siteId + ')' : 'Kiểm tra thông tin khởi tạo' }}</strong><p>Sau khi xác nhận, khách chuyển sang trạng thái Đã khởi tạo và không thể khởi tạo lại.</p></div><button type="submit" class="df-button df-button--primary" :disabled="!!blocked"><span class="material-symbols-outlined" aria-hidden="true">check_circle</span>Xác nhận khởi tạo</button></div>
        </form>
        <section class="df-card" aria-label="Lịch sử khởi tạo và kết quả"><h2>Lịch sử đã khởi tạo<template v-if="account"> (Sạp {{ account.siteId }})</template></h2><div v-if="openingEvent" class="df-opening-result" :role="posted ? 'status' : undefined"><span class="material-symbols-outlined df-green" aria-hidden="true">check_circle</span><div><strong>{{ posted ? 'Đã ghi nhận thành công ' : 'Đã ghi nhận ' }}{{ openingEvent.code }}</strong><p>Khách: {{ openingEventName }} · Nợ đầu: {{ money(openingEvent.amount) }} · Nguồn: Đợt {{ openingEvent.source }} · Người lập: {{ openingEvent.by }}</p><p v-if="posted">{{ openingEvent.note }}</p></div></div>
            <div class="df-table-scroll" tabindex="0" role="region" aria-label="Lịch sử nợ đầu, có thể cuộn ngang"><table class="df-table df-opening-history"><thead><tr><th>Khách hàng</th><th class="df-number">Nợ đầu</th><th>Trạng thái</th></tr></thead><tbody><tr v-for="row in history" :key="row.id"><td>{{ row.name }} · Sạp {{ row.siteId }}</td><td class="df-number">{{ money(row.opening) }}</td><td><span class="df-badge" :class="row.initialized ? 'df-badge--success' : 'df-badge--warning'">{{ row.initialized ? 'Đã khởi tạo' : 'Chưa khởi tạo' }}</span></td></tr><tr v-if="!history.length"><td colspan="3" class="df-empty">Chọn khách để xem lịch sử đúng sạp.</td></tr></tbody></table></div>
        </section></div><p class="df-demo">Phiên giao diện minh họa · Không khởi tạo tài khoản hoặc ghi sổ thật.</p>
        <UiDialog :open="!!review" title="Xem lại khởi tạo nợ đầu" @close="review = null"><template v-if="review"><div class="df-dialog-summary"><strong>{{ review.name }} · Sạp {{ review.siteId }}</strong><p>{{ review.input.code }} · Nợ đầu <b>{{ money(review.amount) }}</b></p><p>{{ review.frozen }} · {{ review.basis }}</p><p>{{ review.input.evidence }}</p><p>Chỉ ghi một lần. 0đ là số nợ đầu đã xác minh.</p></div><footer class="df-dialog-actions"><button type="button" class="df-button" @click="review = null">Quay lại sửa</button><button type="button" class="df-button df-button--primary" @click="confirm">Xác nhận ghi nợ đầu</button></footer></template></UiDialog>
    </main>
</template>
