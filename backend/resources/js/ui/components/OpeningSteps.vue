<script setup lang="ts">
import { RouterLink } from 'vue-router';
defineProps<{ stage: 1 | 2 | 3; code?: string; posted?: boolean }>();
defineEmits<{ review: [] }>();
</script>
<template><nav class="os-steps" aria-label="Các bước tồn đầu"><RouterLink :to="{ name: 'ST-085', query: code ? { code } : {} }" :aria-current="stage === 1 ? 'step' : undefined">1. Danh sách &amp; Form Nháp nhiều dòng</RouterLink><span aria-hidden="true">›</span><button v-if="stage === 1 && !posted" type="button" @click="$emit('review')">2. Xem lại &amp; Xác nhận kiểm đếm</button><RouterLink v-else :to="{ name: 'ST-043', query: code ? { code } : {} }" :aria-current="stage === 2 ? 'step' : undefined">2. Xem lại &amp; Xác nhận kiểm đếm</RouterLink><span aria-hidden="true">›</span><RouterLink v-if="posted" :to="{ name: 'ST-044', query: code ? { code } : {} }" :aria-current="stage === 3 ? 'step' : undefined">3. Kết quả Đã ghi sổ</RouterLink><button v-else type="button" disabled>3. Kết quả Đã ghi sổ</button></nav></template>
