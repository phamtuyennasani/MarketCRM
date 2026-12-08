<script setup lang="ts">
import { rptDay, rptStamp } from '../report-common';
import type { ReportRecord } from '../report-types';
defineProps<{record:ReportRecord}>();
</script>
<template><section class="rp-record"><header><strong>{{ record.code }} · {{ record.title }}</strong><p>Sạp {{ record.site }} · {{ rptDay(record.day) }} · {{ rptStamp(record.at) }}</p></header><dl><div v-for="field in record.fields" :key="field.label"><dt>{{ field.label }}</dt><dd>{{ field.value }}</dd></div></dl><details v-for="child in record.children" :key="child.id"><summary>{{ child.code }} · {{ child.title }}</summary><ReportRecordView :record="child" /></details></section></template>
