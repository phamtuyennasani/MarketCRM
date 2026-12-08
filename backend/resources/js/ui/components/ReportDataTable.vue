<script setup lang="ts">
import { RouterLink } from 'vue-router';
import type { ReportRow } from '../report-types';
defineProps<{columns:string[];rows:ReportRow[];routeName:string;query:Record<string,string>;empty?:string}>();
</script>
<template><div class="rp-table-scroll" role="region" aria-label="Dữ liệu báo cáo, có thể cuộn ngang" tabindex="0"><table class="rp-table"><thead><tr><th v-for="(column,i) in columns" :key="i" scope="col" :class="rows.some(row=>row.cells[i]?.numeric)?'rp-number':''">{{ column }}</th></tr></thead><tbody><tr v-for="row in rows" :key="row.id"><td v-for="(cell,i) in row.cells" :key="i" :class="[cell.numeric?'rp-number':'',cell.tone?'rp-'+cell.tone:'']"><RouterLink v-if="cell.record" class="rp-text-link" :to="{name:routeName,query:{...query,record:cell.record}}">{{ cell.text }}</RouterLink><span v-else :class="{'rp-badge':cell.badge}">{{ cell.text }}</span><small v-if="cell.secondary">{{ cell.secondary }}</small></td></tr><tr v-if="!rows.length"><td :colspan="columns.length||1" class="rp-empty">{{ empty??'Không có dữ liệu trong phạm vi đã chọn.' }}</td></tr></tbody></table></div></template>
