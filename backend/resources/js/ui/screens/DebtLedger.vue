<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import UiSelect from '../components/UiSelect.vue';
import { financeContext, viewDebtWorld } from '../debt-fund-review';
import { salesMoney } from '../sales';
const route = useRoute(), router = useRouter();
const context = computed(() => financeContext(route.query.context));
const world = computed(() => context.value ? viewDebtWorld(context.value) : null);
const site = computed(() => String(route.query.site ?? 'all'));
const choices = computed(() => (world.value?.accounts ?? []).filter(row => row.initialized && (site.value === 'all' || row.siteId === site.value)));
const selected = computed(() => route.query.customer ? world.value?.accounts.find(row => row.customerId === route.query.customer && (!route.query.site || row.siteId === route.query.site)) : choices.value[0]);
const events = computed(() => (world.value?.events ?? []).filter(row => row.accountId === selected.value?.id && row.kind !== 'opening').sort((a,b) => b.at.localeCompare(a.at)));
const sites = [{ id: 'all', label: 'Tất cả sạp' }, ...Array.from({ length: 6 }, (_,i) => ({ id: String(i+1), label: `Sạp ${i+1}` }))];
function select(customer: string, site: string) { router.replace({ name: 'ST-030', query: { ...route.query, customer, site } }); }
function filter(site: string) { router.replace({ name: 'ST-030', query: { ...route.query, site, customer: undefined } }); }
const money = (value: string | null) => value === null ? '—' : salesMoney(value);
const time = (value: string) => new Intl.DateTimeFormat('vi-VN', { timeZone: 'Asia/Bangkok', hour: '2-digit', minute: '2-digit' }).format(new Date(value));
</script>
<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main df-ui">
        <header class="df-heading dash-reveal"><div><h1>Sổ nợ &amp; Đối soát công nợ</h1><p>Chi tiết phát sinh tăng nợ, thu nợ, cấn nợ trả hàng theo từng khách sỉ tại từng sạp và lập bút toán đối soát khi cần xử lý sai lệch.</p></div><RouterLink class="df-button" :to="{ name: 'ST-006' }"><span class="material-symbols-outlined" aria-hidden="true">group</span>Danh sách Khách sỉ</RouterLink></header>
        <p v-if="context && context !== 'ledger'" class="df-notice">Đang đối chiếu số dư từ Phiếu thu · Lịch sử trước mốc chưa đầy đủ, không suy số dư đầu thành 0đ. <RouterLink :to="{ name: 'ST-025', query: { context, site, code: route.query.code } }">Về Phiếu thu →</RouterLink></p>
        <section v-if="!world" class="df-card" role="status">Ngữ cảnh đối chiếu không hợp lệ. <RouterLink :to="{ name: 'ST-030' }">Mở Sổ nợ</RouterLink></section>
        <div v-else class="df-ledger-grid dash-reveal dash-delay-1">
            <section class="df-card" aria-label="Khách có công nợ"><header class="df-section-heading"><h2>Khách có công nợ</h2><UiSelect id="debt-site" :model-value="site" :options="sites" label="Lọc sạp" @update:model-value="filter" /></header>
                <div class="df-choices"><button v-for="account in choices" :key="account.id" type="button" class="df-choice" :class="{ 'is-selected': account.id === selected?.id }" :aria-pressed="account.id === selected?.id" @click="select(account.customerId,account.siteId)"><span><strong>{{ account.name }} · Sạp {{ account.siteId }}</strong><small>{{ account.overdue ? 'Quá hạn ' + account.overdue + ' ngày' : account.limit ? 'Hạn mức ' + money(account.limit) : 'Công nợ đã khởi tạo' }}</small></span><b :class="account.overdue ? 'df-red' : 'df-orange'">{{ money(account.debt) }}</b></button></div>
                <p v-if="!choices.length" class="df-empty" role="status">Không có khách khớp bộ lọc.</p>

            </section>
            <section class="df-card" aria-label="Sổ nợ chi tiết"><template v-if="selected"><header class="df-section-heading df-divider"><div><h2>Sổ nợ chi tiết: {{ selected.name }} · Sạp {{ selected.siteId }}</h2><p>Dư nợ đầu kỳ: {{ money(selected.opening) }} · Dư nợ hiện tại: <strong>{{ money(selected.debt) }}</strong></p></div><RouterLink v-if="context === 'ledger' && selected.initialized && selected.debt !== null" class="df-button df-button--small" :to="{ name: 'ST-080', query: { customer: selected.customerId, site: selected.siteId } }"><span class="material-symbols-outlined" aria-hidden="true">receipt_long</span>Lập bút toán đối soát</RouterLink></header>
                <p v-if="!selected.initialized || selected.debt === null" class="df-notice" role="status">Công nợ chưa được khởi tạo hoặc xác minh tại sạp này, không coi là 0đ. <RouterLink v-if="context === 'ledger'" :to="{ name: 'ST-079', query: { customer: selected.customerId, site: selected.siteId } }">Khởi tạo nợ đầu →</RouterLink></p><div class="df-table-scroll" tabindex="0" role="region" aria-label="Sổ nợ, có thể cuộn ngang"><table class="df-table df-ledger-table"><thead><tr><th>Thời gian &amp; Chứng từ</th><th>Nghiệp vụ</th><th class="df-number">Phát sinh</th><th class="df-number">Dư nợ sau</th></tr></thead><tbody><tr v-for="event in events" :key="event.code + event.accountId"><th scope="row"><span>{{ time(event.at) }} · {{ event.code }}</span></th><td>{{ event.label }}<small v-if="event.note && ['adjustment','correction'].includes(event.kind)">{{ event.note }}</small></td><td class="df-number" :class="BigInt(event.amount) > 0n ? 'df-orange' : 'df-green'">{{ BigInt(event.amount) > 0n ? '+' : '' }}{{ money(event.amount) }}</td><td class="df-number">{{ money(event.after) }}</td></tr><tr v-if="!events.length"><td colspan="4" class="df-empty">{{ context === 'ledger' ? 'Chưa có phát sinh sau mốc nợ đầu trong phiên mẫu.' : 'Chưa có bút sửa phiếu thu đã duyệt trong ngữ cảnh này. Chưa đủ lịch sử sổ nợ trước mốc.' }}</td></tr></tbody></table></div>
            </template><p v-else class="df-empty" role="status">{{ route.query.customer ? 'Không tìm thấy khách tại đúng sạp trong phạm vi đang xem.' : 'Chọn khách hàng để xem sổ nợ.' }}</p></section>
        </div><p class="df-demo">Phiên giao diện minh họa · Chưa ghi dữ liệu vào hệ thống.</p>
    </main>
</template>
