<script setup lang="ts">
import { RouterLink, useRoute } from 'vue-router';
const route = useRoute();
</script>
<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main">
        <h1 class="font-headline text-headline-lg text-on-surface">{{ route.meta.title }}</h1>
        <section class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col gap-md">
            <p class="font-body text-body-md text-on-surface-variant">{{ route.name === 'not-found' ? 'Đường dẫn này chưa có trong CRM.' : 'Màn hình này đang được hoàn thiện theo thiết kế đã duyệt.' }}</p>
            <p v-if="route.params.code || route.query.code" class="font-body text-body-md text-on-surface">Mã phiếu: {{ route.params.code || route.query.code }}<template v-if="route.query.action === 'close-short'"> · Đóng thiếu</template></p>
            <RouterLink :to="{ name: 'ST-001' }" class="ui-button">Về Dashboard</RouterLink>
        </section>
    </main>
</template>
