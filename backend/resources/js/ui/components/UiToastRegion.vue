<script setup lang="ts">
import { nextTick, onUnmounted, ref, watch } from 'vue';
import { dialogHost, dismissToast, toast } from '../state';
const region = ref<HTMLElement>();
function hide() { const node = region.value; if (!toast.value && node && typeof node.hidePopover === 'function' && node.matches(':popover-open')) node.hidePopover(); }
watch([toast, dialogHost], async () => {
    if (typeof document === 'undefined') return;
    await nextTick();
    const node = region.value;
    // A popover in the active dialog remains accessible and paints above its backdrop.
    if (toast.value && node?.isConnected && typeof node.showPopover === 'function') {
        if (node.matches(':popover-open')) node.hidePopover();
        node.showPopover();
    }
}, { immediate: true, flush: 'post' });
onUnmounted(() => { const node = region.value; if (node && typeof node.hidePopover === 'function' && node.matches(':popover-open')) node.hidePopover(); });
</script>
<template>
    <Teleport :to="dialogHost ?? 'body'"><div class="crm-ui ui-toast-portal"><div ref="region" class="ui-toast-region" popover="manual" aria-live="polite" aria-atomic="true"><Transition name="ui-pop" mode="out-in" @after-leave="hide"><div v-if="toast" :key="toast.id" class="ui-toast" :class="`ui-toast--${toast.tone}`"><span class="material-symbols-outlined" aria-hidden="true">{{ toast.tone === 'error' ? 'error' : 'check_circle' }}</span><p>{{ toast.message }}</p><button type="button" class="ui-icon-button" aria-label="Đóng thông báo" @click="dismissToast"><span class="material-symbols-outlined" aria-hidden="true">close</span></button></div></Transition></div></div></Teleport>
</template>
