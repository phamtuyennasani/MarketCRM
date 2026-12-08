<script setup lang="ts">
import { computed, nextTick, onUnmounted, watch } from 'vue';
import { RouterView, useRoute } from 'vue-router';
import CrmShell from './components/CrmShell.vue';
import UiToastRegion from './components/UiToastRegion.vue';
import { dismissToast } from './state';
import { screens } from './screens';
import { headerNotices } from './notification-review';
import { navigation, demoUser, quickActions } from './navigation';

const route = useRoute();
const activeId = computed(() => String(route.meta.navigationId ?? ''));
const breadcrumbs = computed(() => {
    const group = navigation.find(group => group.items.some(item => item.id === activeId.value));
    return [{ label: group?.label ?? 'CRM' }, { label: String(route.meta.title ?? 'Màn hình CRM') }];
});
const functions = screens.map(screen => {
    const group = navigation.find(group => group.items.some(item => item.id === screen.id));
    const item = group?.items.find(item => item.id === screen.id);
    return { id: screen.id, label: item?.label ?? screen.label, icon: item?.icon ?? 'description', keywords: `${group?.label ?? 'CRM'} · ${screen.label}` };
});
watch(() => route.fullPath, () => {
    dismissToast();
    document.title = `${String(route.meta.title ?? 'CRM')} · Chợ Đầu Mối CRM`;
}, { immediate: true });
// Query changes update filters and tabs within the current page. Keep their focus.
watch(() => route.path, async () => {
    await nextTick();
    document.getElementById('crm-main')?.focus({ preventScroll: true });
}, { immediate: true });
onUnmounted(dismissToast);
function skipToMain() { document.getElementById('crm-main')?.focus(); }
</script>

<template>
    <div class="crm-ui">
        <a href="#crm-main" class="ui-skip" @click.prevent="skipToMain">Đến nội dung chính</a>
        <CrmShell :active-id="activeId" :user="demoUser" :groups="navigation" :breadcrumbs="breadcrumbs" :functions="functions" :notifications="headerNotices" :quick-actions="quickActions"><RouterView /></CrmShell>
        <UiToastRegion />
    </div>
</template>
