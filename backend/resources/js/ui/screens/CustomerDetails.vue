<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import UiSelect from '../components/UiSelect.vue';
import { customerRecords, createCustomerReview, saveCustomerReview } from '../customer-review';
import { customerAccounts, customerMovements } from '../fixtures/customers';
import { accountBalance, blankCustomer, customerDebt, customerDraft, customerDuplicateKey, customerDuplicates, CustomerFieldError, customerMoney, customerSites, normalizedCustomerPhone, type CustomerKind } from '../customers';
import { notify } from '../state';
const route = useRoute(), router = useRouter();
const selectedId = computed(() => String(route.params.id ?? ''));
const selected = computed(() => customerRecords.value.find(row => row.id === selectedId.value));
const creating = computed(() => !selectedId.value);
const site = computed(() => String(route.query.site ?? 'all'));
const validSite = computed(() => site.value === 'all' || customerSites.some(row => row.id === site.value));
const debt = computed(() => selected.value ? customerDebt(customerAccounts, selected.value.id, site.value) : null);
const visibleSites = computed(() => customerSites.filter(row => site.value === 'all' || row.id === site.value));
const movements = computed(() => selected.value ? customerMovements.filter(row => row.customerId === selected.value!.id && (site.value === 'all' || row.siteId === site.value)) : []);
const draft = ref(blankCustomer()), version = ref(0), saved = ref(''), error = ref(''), field = ref(''), duplicateAck = ref('');
const kinds = [{ id: 'wholesale', label: 'Khách sỉ' }, { id: 'retail', label: 'Khách lẻ' }];
const statuses = [{ id: 'active', label: 'Hoạt động' }, { id: 'inactive', label: 'Ngừng hoạt động' }];
const duplicates = computed(() => customerDuplicates(customerRecords.value, draft.value.phone, selectedId.value));
const duplicateKey = computed(() => customerDuplicateKey(customerRecords.value, draft.value.phone, selectedId.value));
const acknowledged = computed(() => !!duplicateKey.value && (duplicateAck.value === duplicateKey.value || !!selected.value && normalizedCustomerPhone(selected.value.phone) === normalizedCustomerPhone(draft.value.phone)));
const stale = computed(() => !!selected.value && selected.value.version !== version.value);
const dirty = computed(() => JSON.stringify(draft.value) !== saved.value);
function load() { draft.value = selected.value ? customerDraft(selected.value) : blankCustomer(); version.value = selected.value?.version ?? 0; saved.value = JSON.stringify(draft.value); error.value = ''; field.value = ''; duplicateAck.value = ''; }
watch(selectedId, load, { immediate: true });
watch(() => [draft.value.phone, draft.value.name, draft.value.code, duplicateKey.value], () => { duplicateAck.value = ''; });
async function save() {
    if (!creating.value && !selected.value) return;
    try {
        if (creating.value) {
            const row = createCustomerReview(draft.value, duplicateAck.value);
            await router.replace({ name: 'ST-019', params: { id: row.id } });
            load(); notify('Đã tạo hồ sơ khách hàng trong phiên minh họa.');
        } else { saveCustomerReview(selectedId.value, version.value, draft.value, duplicateAck.value); load(); notify('Đã lưu hồ sơ khách hàng trong phiên minh họa.'); }
    } catch (value) {
        error.value = value instanceof Error ? value.message : 'Không thể lưu hồ sơ.';
        field.value = value instanceof CustomerFieldError ? value.field : 'name'; notify(error.value, 'error');
        await nextTick(); document.getElementById(field.value === 'version' ? 'customer-reload' : `customer-edit-${field.value}`)?.focus();
    }
}
async function createNew() { await router.push({ name: 'ST-019', query: { mode: 'create' } }); load(); await nextTick(); document.getElementById('customer-edit-code')?.focus(); }
function account(siteId: string) { return debt.value?.accounts.find(row => row.siteId === siteId); }
</script>
<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main customer-ui">
        <div class="cu-heading dash-reveal"><div><h1>Quản lý Khách hàng &amp; Hồ sơ nợ</h1><p>Quản lý hồ sơ khách hàng sỉ và lẻ. Số dư nợ chỉ đọc theo phân quyền sạp; không sửa nợ trực tiếp từ hồ sơ. Trạng thái Chưa khởi tạo khác 0đ.</p></div><div class="cu-actions"><RouterLink class="pw-button" :to="{ name: 'ST-006', query: selected ? { customer: selected.id, ...(site !== 'all' && validSite ? { site } : {}) } : {} }"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Khách sỉ &amp; Công nợ</RouterLink><button class="pw-button pw-button--primary" type="button" @click="createNew"><span class="material-symbols-outlined" aria-hidden="true">add</span>Tạo khách hàng</button></div></div>
        <section v-if="selectedId && !selected" class="cu-card cu-empty" role="status"><h2>Không tìm thấy khách hàng</h2><p>Hồ sơ trong URL không có trong dữ liệu phiên hiện tại. Chọn khách từ danh sách hoặc tạo hồ sơ mới.</p></section>
        <div v-else class="cu-split dash-reveal dash-delay-1">
            <form class="cu-card cu-form" novalidate @submit.prevent="save"><h2>Thông tin Khách hàng</h2><p v-if="error" id="customer-edit-error" class="ui-sr-only">{{ error }}</p>
                <div v-if="stale" class="cu-notice" role="status"><p>Hồ sơ đã thay đổi. Tải lại dữ liệu mới nhất trước khi lưu.</p><button id="customer-reload" type="button" class="pw-button" @click="load">Tải lại dữ liệu</button></div>
                <div class="cu-form-grid"><div class="cu-field"><label for="customer-edit-code">Mã khách hàng *</label><input id="customer-edit-code" v-model="draft.code" class="cu-input" maxlength="80" required autocomplete="off" :aria-invalid="field === 'code' || undefined" :aria-describedby="error ? 'customer-edit-error' : undefined" /></div><div class="cu-field"><label for="customer-edit-name">Tên khách hàng *</label><input id="customer-edit-name" v-model="draft.name" class="cu-input" maxlength="160" required autocomplete="off" :aria-invalid="field === 'name' || undefined" :aria-describedby="error ? 'customer-edit-error' : undefined" /></div><div class="cu-field"><label for="customer-edit-phone">Số điện thoại (tùy chọn)</label><input id="customer-edit-phone" v-model="draft.phone" class="cu-input" type="tel" maxlength="30" autocomplete="off" :aria-invalid="field === 'phone' || duplicates.length > 0 && !acknowledged || undefined" :aria-describedby="duplicates.length ? 'customer-duplicate-message' : error ? 'customer-edit-error' : undefined" /></div><div class="cu-field"><label for="customer-edit-kind">Loại khách *</label><UiSelect id="customer-edit-kind" :model-value="draft.kind" @update:model-value="draft.kind = $event as CustomerKind" :options="kinds" label="Loại khách" :invalid="field === 'kind'" :described-by="error ? 'customer-edit-error' : undefined" floating /></div><div class="cu-field"><label for="customer-edit-address">Địa chỉ</label><input id="customer-edit-address" v-model="draft.address" class="cu-input" maxlength="300" :aria-invalid="field === 'address' || undefined" :aria-describedby="error ? 'customer-edit-error' : undefined" /></div><div class="cu-field"><label for="customer-edit-active">Trạng thái *</label><UiSelect id="customer-edit-active" :model-value="draft.active ? 'active' : 'inactive'" :options="statuses" label="Trạng thái khách hàng" :invalid="field === 'active'" floating @update:model-value="draft.active = $event === 'active'" /></div></div>
                <div class="cu-field"><label for="customer-edit-notes">Ghi chú</label><input id="customer-edit-notes" v-model="draft.notes" class="cu-input" maxlength="1000" :aria-invalid="field === 'notes' || undefined" :aria-describedby="error ? 'customer-edit-error' : undefined" /></div>
                <div v-if="duplicates.length" id="customer-duplicate-message" class="cu-duplicate" :class="{ 'cu-duplicate--confirmed': acknowledged }" role="status"><h3>Cảnh báo trùng số điện thoại {{ draft.phone }}</h3><p>Đã có hồ sơ <strong>{{ duplicates.map(row => row.name + ' · ' + row.code).join('; ') }}</strong> dùng số này. Hệ thống không tự gộp khách.</p><div class="cu-actions"><RouterLink v-for="duplicate in duplicates" :key="duplicate.id" class="pw-button pw-button--small" :to="{ name: 'ST-019', params: { id: duplicate.id } }"><span class="material-symbols-outlined" aria-hidden="true">person_check</span>Chọn khách đã có ({{ duplicate.code }})</RouterLink><button type="button" class="pw-button pw-button--primary pw-button--small" :disabled="acknowledged" @click="duplicateAck = duplicateKey"><span class="material-symbols-outlined" aria-hidden="true">person_add</span>{{ acknowledged ? 'Đã xác nhận khác người' : 'Xác nhận khác người để ' + (creating ? 'tạo mới' : 'lưu') }}</button></div></div>
                <footer class="cu-form-footer"><button type="button" class="pw-button" @click="load">Hủy thay đổi</button><button type="submit" class="pw-button pw-button--primary" :disabled="stale || !creating && !dirty"><span class="material-symbols-outlined" aria-hidden="true">save</span>{{ creating ? 'Tạo khách hàng' : 'Lưu hồ sơ' }}</button></footer>
            </form>
            <section class="cu-card cu-ledger" aria-label="Công nợ theo sạp và sổ biến động chỉ đọc"><header><h2>Công nợ theo sạp &amp; Sổ biến động (Chỉ đọc)</h2><strong v-if="debt && validSite" class="cu-red">Tổng nợ: {{ debt.balance === null ? 'Chưa khởi tạo' : customerMoney(debt.balance) }}</strong></header>
                <template v-if="selected && debt && validSite"><div class="cu-debt-sites"><article v-for="row in visibleSites" :key="row.id"><h3>Sạp {{ row.id }}</h3><strong v-if="account(row.id)?.initialized">{{ customerMoney(accountBalance(account(row.id)!)!) }}</strong><span v-else class="cu-badge cu-badge--uninitialized">Chưa khởi tạo</span></article></div><div class="cu-table-wrap cu-movement-wrap" role="region" aria-label="Sổ biến động chỉ đọc, có thể cuộn ngang" tabindex="0"><table class="cu-table cu-movement-table"><thead><tr><th scope="col">Chứng từ</th><th scope="col">Loại</th><th scope="col" class="cu-number">Biến động</th></tr></thead><tbody><tr v-for="movement in movements" :key="movement.id"><th scope="row">{{ movement.document }}</th><td>{{ movement.label }} · Sạp {{ movement.siteId }}</td><td class="cu-number" :class="movement.amount > 0 ? 'cu-red' : 'cu-green'">{{ movement.amount > 0 ? '+' : '−' }}{{ customerMoney(Math.abs(movement.amount)) }}</td></tr><tr v-if="!movements.length"><td colspan="3" class="cu-empty">Chưa có biến động trong dữ liệu minh họa của hồ sơ này.</td></tr></tbody></table></div><p class="cu-muted">Số dư được đối soát từ nợ đầu và phát sinh theo sạp; không phải tổng riêng các dòng chứng từ đang minh họa.</p></template>
                <div v-else class="cu-empty" role="status"><span class="material-symbols-outlined" aria-hidden="true">account_balance_wallet</span><p>{{ validSite ? 'Hồ sơ mới chưa có công nợ hoặc sổ biến động. Tạo khách hàng không tự khởi tạo nợ tại các sạp.' : 'Sạp trong URL không có trong phạm vi đang xem.' }}</p></div>
            </section>
        </div><p class="cu-demo">Phiên giao diện minh họa · Chỉ thay đổi thông tin hồ sơ, không ghi sổ công nợ hoặc thu nợ.</p>
    </main>
</template>
