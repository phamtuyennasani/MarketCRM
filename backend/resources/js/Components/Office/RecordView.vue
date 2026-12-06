<script setup lang="ts">
import { computed } from 'vue';
import { display, fieldLabel } from '../../crm/labels';
import { object, type Data } from '../../crm/types';
defineOptions({ name: 'RecordView' });
const props = defineProps<{ value: unknown; title?: string; depth?: number }>();
const hidden = /(?:token|password|secret|fingerprint|sha256|_hash|^permission_ids$|^role_ids$|^site_ids$|^from_site_ids$|^to_site_ids$|image_attachment_id)/;
const entries = computed(() => Object.entries(object(props.value)).filter(([key]) => !hidden.test(key)));
const scalars = computed(() => entries.value.filter(([,value]) => value == null || typeof value !== 'object'));
const groups = computed(() => entries.value.filter(([,value]) => value != null && typeof value === 'object'));
function format(key: string, value: unknown): string { return display(value, /(_at|as_of)$/.test(key) ? 'date' : /(_qty|_amount|_price|_cost|_debt|_balance)$/.test(key) ? 'number' : undefined); }
function columns(rows: unknown[]): string[] { const keys = new Set<string>(); rows.forEach(row => Object.keys(object(row)).forEach(key => { if (!hidden.test(key)) keys.add(key); })); return [...keys].filter(key => key !== 'id').slice(0, 10); }
</script>
<template>
    <section class="crm-record-section"><h2 v-if="title">{{ title }}</h2><dl v-if="scalars.length" class="crm-record-grid"><div v-for="[key,value] in scalars" :key="key"><dt>{{ fieldLabel(key) }}</dt><dd><a v-if="typeof value === 'string' && /(?:image|download|attachment)_url$/.test(key) && value.startsWith('/')" :href="value" target="_blank" rel="noopener">Xem tệp đính kèm</a><span v-else :class="{ 'crm-badge': key === 'status' || key === 'is_active' }">{{ format(key,value) }}</span></dd></div></dl>
        <template v-for="[key,value] in groups" :key="key"><div v-if="Array.isArray(value)" class="crm-record-array"><h3>{{ fieldLabel(key) }} <span>({{ value.length }})</span></h3><p v-if="!value.length" class="crm-muted">Chưa có dữ liệu.</p><div v-else-if="typeof value[0] === 'object'" class="office-table-scroll" tabindex="0" role="region" :aria-label="fieldLabel(key)"><table class="office-table"><thead><tr><th v-for="column in columns(value)" :key="column" scope="col">{{ fieldLabel(column) }}</th></tr></thead><tbody><tr v-for="(row,index) in value" :key="String(object(row).id ?? index)"><td v-for="column in columns(value)" :key="column">{{ format(column,object(row)[column]) }}</td></tr></tbody></table></div><p v-else>{{ display(value) }}</p></div><RecordView v-else-if="(depth ?? 0) < 4" :value="value as Data" :title="fieldLabel(key)" :depth="(depth ?? 0) + 1" /></template>
    </section>
</template>
