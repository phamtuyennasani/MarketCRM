<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import CrmShell from './components/CrmShell.vue';
import UiDialog from './components/UiDialog.vue';
import Dashboard from './screens/Dashboard.vue';
import PurchasePlans from './screens/PurchasePlans.vue';
import { dismissToast, toast } from './state';
import { screens } from './screens';
import { navigation, demoUser, demoNotifications, quickActions } from './navigation';

const functions = screens.map(screen => {
    const group = navigation.find(group => group.items.some(item => item.id === screen.id));
    const item = group?.items.find(item => item.id === screen.id);
    return { id: screen.id, label: item?.label ?? screen.label, icon: item?.icon ?? 'description', keywords: `${group?.label ?? 'CRM'} · ${screen.label}` };
});

const destination = ref('');
const activeId = ref(window.location.hash === '#ST-002' ? 'ST-002' : 'ST-001');
const breadcrumbs = computed(() => activeId.value === 'ST-002' ? [{ label: 'Kho & Nhập hàng' }, { label: 'Kế hoạch & Phiếu nhập' }] : [{ label: 'Tổng quan' }, { label: 'Dashboard toàn chợ' }]);
function openDestination(label: string) {
    if (label === 'Dashboard toàn chợ') { navigate('ST-001'); return; }
    destination.value = label;
}
onUnmounted(dismissToast);
async function selectScreen(id: string) {
    activeId.value = id; destination.value = '';
    await nextTick(); window.scrollTo({ top: 0, behavior: 'instant' }); document.getElementById('crm-main')?.focus({ preventScroll: true });
}
function navigate(id: string) {
    if (id === 'ST-001' || id === 'ST-002') { if (window.location.hash !== `#${id}`) window.location.hash = id; else selectScreen(id); return; }
    openDestination(functions.find(item => item.id === id)?.label ?? id);
}
function hashChanged() { const id = window.location.hash.slice(1); if (id === 'ST-001' || id === 'ST-002') selectScreen(id); }
onMounted(() => window.addEventListener('hashchange', hashChanged));
onUnmounted(() => window.removeEventListener('hashchange', hashChanged));
</script>

<template>
    <div class="crm-ui">
        <a href="#crm-main" class="ui-skip">Đến nội dung chính</a>
        <CrmShell :active-id="activeId" :user="demoUser" :groups="navigation" :breadcrumbs="breadcrumbs" :functions="functions" :notifications="demoNotifications" :quick-actions="quickActions" @navigate="navigate"><Dashboard v-if="activeId === 'ST-001'" @destination="openDestination" /><PurchasePlans v-else @destination="openDestination" /></CrmShell>
        <UiDialog :open="!!destination" :title="destination" @close="destination = ''">
            <p class="ui-dialog__message">Màn hình này đang được hoàn thiện theo thiết kế đã duyệt.</p>
            <button type="button" class="ui-button" @click="destination = ''">Quay lại tổng quan</button>
        </UiDialog>
        <div class="ui-toast-region" aria-live="polite" aria-atomic="true">
            <Transition name="ui-pop"><div v-if="toast" :key="toast.id" class="ui-toast" :class="`ui-toast--${toast.tone}`"><span class="material-symbols-outlined" aria-hidden="true">{{ toast.tone === 'error' ? 'error' : 'check_circle' }}</span><p>{{ toast.message }}</p><button type="button" class="ui-icon-button" aria-label="Đóng thông báo" @click="dismissToast"><span class="material-symbols-outlined" aria-hidden="true">close</span></button></div></Transition>
        </div>
    </div>
</template>
