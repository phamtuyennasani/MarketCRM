<script setup lang="ts">
import { onUnmounted, ref } from 'vue';
import CrmShell from './components/CrmShell.vue';
import UiDialog from './components/UiDialog.vue';
import Dashboard from './screens/Dashboard.vue';
import { dismissToast, toast } from './state';
import { screens } from './screens';
import { navigation, demoUser, demoNotifications, quickActions } from './navigation';

const functions = screens.map(screen => {
    const group = navigation.find(group => group.items.some(item => item.id === screen.id));
    const item = group?.items.find(item => item.id === screen.id);
    return { id: screen.id, label: item?.label ?? screen.label, icon: item?.icon ?? 'description', keywords: `${group?.label ?? 'CRM'} · ${screen.label}` };
});

const destination = ref('');
function openDestination(label: string) {
    if (label === 'Dashboard toàn chợ') { destination.value = ''; document.getElementById('crm-main')?.focus(); return; }
    destination.value = label;
}
onUnmounted(dismissToast);
function navigate(id: string) { openDestination(functions.find(item => item.id === id)?.label ?? id); }
</script>

<template>
    <div class="crm-ui">
        <a href="#crm-main" class="ui-skip">Đến nội dung chính</a>
        <CrmShell active-id="ST-001" :user="demoUser" :groups="navigation" :breadcrumbs="[{ label: 'Tổng quan' }, { label: 'Dashboard toàn chợ' }]" :functions="functions" :notifications="demoNotifications" :quick-actions="quickActions" @navigate="navigate"><Dashboard @destination="openDestination" /></CrmShell>
        <UiDialog :open="!!destination" :title="destination" @close="destination = ''">
            <p class="ui-dialog__message">Màn hình này đang được hoàn thiện theo thiết kế đã duyệt.</p>
            <button type="button" class="ui-button" @click="destination = ''">Quay lại tổng quan</button>
        </UiDialog>
        <div class="ui-toast-region" aria-live="polite" aria-atomic="true">
            <Transition name="ui-pop"><div v-if="toast" :key="toast.id" class="ui-toast" :class="`ui-toast--${toast.tone}`"><span class="material-symbols-outlined" aria-hidden="true">{{ toast.tone === 'error' ? 'error' : 'check_circle' }}</span><p>{{ toast.message }}</p><button type="button" class="ui-icon-button" aria-label="Đóng thông báo" @click="dismissToast"><span class="material-symbols-outlined" aria-hidden="true">close</span></button></div></Transition>
        </div>
    </div>
</template>
