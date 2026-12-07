<script setup lang="ts">
import { salesMoney,refundPaid,refundRemaining,type RefundCase } from '../sales';
defineProps<{record:RefundCase;compact?:boolean}>();
</script>
<template>
    <dl class="sl-metrics" :class="compact?'sl-metrics--two':'sl-metrics--four'">
        <div><dt>Giá trị trả (R)</dt><dd>{{ salesMoney(record.value) }}</dd></div>
        <div><dt>Nợ trước{{ compact?'':' tại Sạp '+record.siteId }} (D)</dt><dd>{{ record.debtBefore===null?'Chưa có dữ liệu':salesMoney(record.debtBefore) }}</dd></div>
        <div class="sl-secondary"><dt>{{ record.type==='automatic'?'Cấn nợ C = min(R, D)':'Cấn nợ đã lưu' }}</dt><dd class="sl-green">{{ salesMoney(record.credit) }}</dd></div>
        <div><dt>{{ record.type==='automatic'?'Nợ sau = D − C':'Nợ sau đã lưu' }}</dt><dd class="sl-green">{{ record.debtAfter===null?'Chưa có dữ liệu':salesMoney(record.debtAfter) }}</dd></div>
        <div><dt>{{ record.type==='automatic'?'Phải hoàn F = R − C':'Phải hoàn đã lưu' }}</dt><dd>{{ salesMoney(record.refund) }}</dd></div>
        <div v-if="compact"><dt>Đã chi / Còn lại</dt><dd>{{ salesMoney(refundPaid(record)) }} / {{ salesMoney(refundRemaining(record)) }}</dd></div>
        <template v-else><div><dt>Đã thực chi</dt><dd class="sl-green">{{ salesMoney(refundPaid(record)) }}</dd></div><div class="sl-span-two sl-warning"><dt>Còn phải hoàn tiền mặt</dt><dd class="sl-red">{{ salesMoney(refundRemaining(record)) }}</dd></div></template>
    </dl>
</template>
