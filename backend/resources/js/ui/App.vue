<script setup lang="ts">
import { computed, nextTick, onUnmounted, watch } from 'vue';
import { RouterView, useRoute } from 'vue-router';
import CrmShell from './components/CrmShell.vue';
import { dismissToast, toast } from './state';
import { screens } from './screens';
import { navigation, demoUser, demoNotifications, quickActions } from './navigation';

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
watch(() => route.fullPath, async () => {
    dismissToast();
    document.title = `${String(route.meta.title ?? 'CRM')} · Chợ Đầu Mối CRM`;
    await nextTick();
    document.getElementById('crm-main')?.focus({ preventScroll: true });
}, { immediate: true });
onUnmounted(dismissToast);
function skipToMain() { document.getElementById('crm-main')?.focus(); }
</script>

<template>
    <div class="crm-ui">
        <a href="#crm-main" class="ui-skip" @click.prevent="skipToMain">Đến nội dung chính</a>
        <CrmShell :active-id="activeId" :user="demoUser" :groups="navigation" :breadcrumbs="breadcrumbs" :functions="functions" :notifications="demoNotifications" :quick-actions="quickActions"><RouterView /></CrmShell>
        <div class="ui-toast-region" aria-live="polite" aria-atomic="true">
            <Transition name="ui-pop"><div v-if="toast" :key="toast.id" class="ui-toast" :class="`ui-toast--${toast.tone}`"><span class="material-symbols-outlined" aria-hidden="true">{{ toast.tone === 'error' ? 'error' : 'check_circle' }}</span><p>{{ toast.message }}</p><button type="button" class="ui-icon-button" aria-label="Đóng thông báo" @click="dismissToast"><span class="material-symbols-outlined" aria-hidden="true">close</span></button></div></Transition>
        </div>
    </div>
</template>
