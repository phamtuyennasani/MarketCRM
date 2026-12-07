<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import UiSelect from './UiSelect.vue';
import { receiptWorlds, prepareReceiptDraft, type ReceiptContext } from '../receipt-review';
import { receiptActor } from '../fixtures/receipts';
import { receiptCorrectionBlock, receiptAmount, receiptMoney, receiptMoneyInput, ReceiptError, type ReceiptCorrectionInput } from '../receipt-corrections';
import { moneyDifference } from '../sales';
import { notify } from '../state';

const props = defineProps<{ mode: 'amount' | 'customer' }>();
const route = useRoute(), router = useRouter();
const context = computed(() => String(route.query.context ?? 'standard'));
const world = computed(() => context.value === 'standard' || context.value === 'refund' ? receiptWorlds.value[context.value] : undefined);
const code = computed(() => String(route.query.code ?? 'PT-0512-08'));
const row = computed(() => world.value?.receipts.find(row => row.code === code.value));
const fund = computed(() => world.value?.funds.find(fund => fund.id === row.value?.fundId));
const given = ref(''), change = ref(''), allocation = ref(''), target = ref(''), reason = ref(''), evidence = ref(''), error = ref(''), field = ref('');
const allocations = computed(() => row.value?.effective.allocations.filter(line => line.kind === 'collection' && BigInt(line.amount) > 0n) ?? []);
const sourceAccount = computed(() => world.value?.accounts.find(account => account.id === allocations.value.find(line => line.id === allocation.value)?.accountId));
const targets = computed(() => receiptActor.viewCustomers ? (world.value?.accounts ?? []).filter(account => account.siteId === row.value?.siteId && account.initialized && account.debt !== null && account.id !== sourceAccount.value?.id).map(account => ({ id: account.id, label: `${account.name} (Đã khởi tạo · Sạp ${account.siteId} · Nợ ${receiptMoney(account.debt!)})` })) : []);
const allocationOptions = computed(() => allocations.value.map((line,index) => ({ id: line.id, label: `Phần thu nợ #${index+1} · ${receiptMoney(line.amount)} (${fund.value?.label ?? 'Nguồn đã ghi'})` })));
const reasons = [{ id: 'count', label: 'Đếm nhầm mệnh giá tiền khách đưa' }, { id: 'change', label: 'Nhập sai tiền thối thực trả' }];
const blocked = computed(() => !world.value || !row.value ? 'Không tìm thấy phiếu hoặc phạm vi đang yêu cầu.' : receiptCorrectionBlock(world.value,row.value,receiptActor) || (props.mode === 'customer' && !receiptActor.viewCustomers ? 'Bạn chưa có quyền xem khách hàng để lập yêu cầu đổi khách.' : ''));
const retained = computed(() => { try { const total = receiptAmount(given.value,'given'), back = receiptAmount(change.value,'change'); return BigInt(back) <= BigInt(total) ? moneyDifference(total,back) : null; } catch { return null; } });
watch(() => route.fullPath, () => {
    const draft = world.value?.requests.find(request => request.id === String(route.query.draft ?? '') && request.code === code.value && request.status === 'draft');
    const input = draft?.submitted.input;
    given.value = input?.kind === 'amount' ? input.given : row.value ? row.value.code === 'PT-0512-08' && row.value.version === 1 ? '1.800.000' : receiptMoneyInput(row.value.effective.given) : '';
    change.value = input?.kind === 'amount' ? input.change : row.value ? receiptMoneyInput(row.value.effective.change) : '';
    allocation.value = input?.kind === 'customer' ? input.allocationId : allocations.value[0]?.id ?? '';
    target.value = input?.kind === 'customer' ? input.targetAccountId : targets.value[0]?.id ?? '';
    reason.value = input?.reason ?? (props.mode === 'amount' ? reasons[0]!.label : 'Nhân viên chọn nhầm tên khách khi ghi nhận thu tiền mặt tại quầy');
    evidence.value = input?.evidence ?? (code.value === 'PT-0512-08' ? 'Biên bản đối chiếu với khách và thu ngân Sạp 1 ngày 05/12/2026' : '');
    error.value = ''; field.value = '';
}, { immediate: true });
async function review() {
    if (blocked.value || !world.value || !row.value) return;
    try {
        const input: ReceiptCorrectionInput = props.mode === 'amount' ? {kind:'amount',given:given.value,change:change.value,reason:reason.value,evidence:evidence.value} : {kind:'customer',allocationId:allocation.value,targetAccountId:target.value,reason:reason.value,evidence:evidence.value};
        const request = prepareReceiptDraft(context.value as ReceiptContext, code.value, input);
        await router.push({ name: props.mode === 'amount' ? 'ST-075' : BigInt(request.submitted.refund) > 0n ? 'ST-040' : 'ST-039', query: { context:context.value, code:code.value, request:request.id } });
    } catch (value) {
        error.value = value instanceof Error ? value.message : 'Không thể xem lại yêu cầu.';
        field.value = value instanceof ReceiptError ? value.field : 'evidence'; notify(error.value,'error');
        await nextTick(); document.getElementById('rc-'+field.value)?.focus();
    }
}
</script>
<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main sl-ui rc-ui">
        <div class="sl-heading dash-reveal"><div><h1>{{ mode==='amount'?'Sửa số tiền phiếu thu':'Sửa khách hàng của phần thu' }} {{ code }}</h1><p>{{ mode==='amount'?'Điều chỉnh tiền khách thực đưa và tiền thối thực trả tại sạp đang bật Tài chính và có ca tiền/quỹ đang mở. Không sửa trực tiếp số đã ghi sổ.':`Chuyển phần phân bổ hoặc tiền chuyển dương sang đúng khách hàng đã khởi tạo tại cùng Sạp ${row?.siteId??'gốc'}. Không chuyển nợ chéo sạp.` }}</p></div><RouterLink class="pw-button" :to="{name:'ST-025',query:{code,context}}"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Về Phiếu thu &amp; Chi hoàn</RouterLink></div>
        <form v-if="row&&world" class="sl-card rc-form dash-reveal dash-delay-1" novalidate @submit.prevent="review">
            <p v-if="blocked" class="sl-alert sl-red" role="status">{{ blocked }}</p><p v-if="error" id="rc-form-error" class="ui-sr-only">{{ error }}</p>
            <template v-if="mode==='amount'">
                <dl class="rc-facts rc-facts--four"><div><dt>Nguồn tiền (chỉ đọc)</dt><dd>{{ fund?.label??'Chưa xác minh' }}</dd></div><div><dt>Khách hàng</dt><dd>{{ row.customer }} (Sỉ)</dd></div><div><dt>Sạp &amp; Tài chính</dt><dd class="sl-green">Sạp {{ row.siteId }} · {{ world.sites.find(site=>site.id===row?.siteId)?.finance?'Đang hoạt động':'Chưa bật Tài chính' }}</dd></div><div><dt>Ca tiền / Quỹ xử lý</dt><dd>{{ world.funds.find(fund=>fund.id===row?.processingFundId)?.state==='open'?'Ca đang mở':'Ca chưa mở' }} ({{ row.by }})</dd></div></dl>
                <div class="rc-three sl-panel"><div class="sl-field"><label for="rc-given">Tiền khách thực đưa (cũ: {{ receiptMoney(row.effective.given) }}) *</label><input id="rc-given" v-model="given" class="sl-input sl-right" inputmode="decimal" maxlength="23" :disabled="!!blocked" :aria-invalid="field==='given'||undefined" :aria-describedby="error?'rc-form-error':undefined"/></div><div class="sl-field"><label for="rc-change">Tiền thối thực trả (cũ: {{ receiptMoney(row.effective.change) }}) *</label><input id="rc-change" v-model="change" class="sl-input sl-right" inputmode="decimal" maxlength="23" :disabled="!!blocked" :aria-invalid="field==='change'||undefined" :aria-describedby="error?'rc-form-error':undefined"/></div><div class="sl-field"><span class="sl-label">Thực giữ mới (cũ: {{ receiptMoney(row.effective.retained) }})</span><output class="rc-output sl-green">{{ retained===null?'—':receiptMoney(retained) }}</output></div></div>
            </template>
            <template v-else>
                <div class="sl-two"><div class="sl-field"><label for="rc-allocation">Chọn phần phân bổ / tiền chuyển dương *</label><UiSelect id="rc-allocation" v-model="allocation" :options="allocationOptions" label="Phần thu nợ độc lập" :disabled="!!blocked" :invalid="field==='allocation'" floating/></div><dl class="rc-facts"><div><dt>Sạp khóa theo chứng từ gốc</dt><dd>Sạp {{ row.siteId }} (Không đổi sạp)</dd></div></dl></div>
                <div class="sl-two sl-panel"><div class="sl-field"><span class="sl-label">Khách hàng trước khi sửa</span><div class="rc-customer"><strong>{{ sourceAccount?.name??'Chưa xác minh khách' }} (Sỉ · Sạp {{ row.siteId }})</strong><p>Nợ hiện tại: {{ sourceAccount?.debt===null||sourceAccount?.debt===undefined?'Chưa có dữ liệu':receiptMoney(sourceAccount.debt) }}</p></div></div><div class="sl-field"><label for="rc-target">Khách hàng đúng tại cùng Sạp {{ row.siteId }} *</label><UiSelect id="rc-target" v-model="target" :options="targets" label="Khách hàng đúng" search-placeholder="Tìm tên khách hàng…" :disabled="!!blocked" :invalid="field==='target'" floating/><p class="sl-muted">Chỉ hiển thị khách đã khởi tạo nợ tại Sạp {{ row.siteId }}.</p></div></div>
            </template>
            <div class="sl-two"><div class="sl-field"><label for="rc-reason">{{ mode==='amount'?'Lý do sửa số tiền':'Lý do sửa khách' }} *</label><UiSelect v-if="mode==='amount'" id="rc-reason" v-model="reason" :options="reasons.map(item=>({id:item.label,label:item.label}))" label="Lý do sửa số tiền" :disabled="!!blocked" :invalid="field==='reason'" floating/><input v-else id="rc-reason" v-model="reason" class="sl-input" maxlength="1000" :disabled="!!blocked" :aria-invalid="field==='reason'||undefined" :aria-describedby="error?'rc-form-error':undefined"/></div><div class="sl-field"><label for="rc-evidence">Căn cứ văn bản (bắt buộc) *</label><input id="rc-evidence" v-model="evidence" class="sl-input" maxlength="1000" :disabled="!!blocked" :aria-invalid="field==='evidence'||undefined" :aria-describedby="error?'rc-form-error':undefined"/></div></div>
            <p v-if="mode==='amount'" class="sl-alert rc-info"><span class="material-symbols-outlined" aria-hidden="true">info</span><span>Chỉ sử dụng căn cứ văn bản (không đính kèm tệp). Sạp phải có ca tiền/quỹ đang mở, không mở ca hộ từ CRM.</span></p>
            <footer class="sl-document-footer"><p v-if="mode==='customer'">Quyền xem khách hàng và quyền lập yêu cầu sửa phiếu thu được tách riêng.</p><span v-else></span><div class="rc-actions"><RouterLink v-if="mode==='amount'" class="pw-button" :to="{name:'ST-025',query:{code,context}}"><span class="material-symbols-outlined" aria-hidden="true">close</span>Hủy</RouterLink><button class="pw-button pw-button--primary" type="submit" :disabled="!!blocked">{{ mode==='amount'?'Xem lại tác động':'Xem lại & Gửi yêu cầu' }}<span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></button></div></footer>
        </form><section v-else class="sl-card sl-empty" role="status">Không tìm thấy phiếu hoặc phạm vi đang yêu cầu.</section><p class="sl-demo">Phiên giao diện minh họa · Xem lại chưa gửi yêu cầu hoặc thay đổi số dư.</p>
    </main>
</template>
