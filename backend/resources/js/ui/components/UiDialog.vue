<script setup lang="ts">
import { nextTick, onUnmounted, ref, watch } from 'vue';

const props = defineProps<{ open: boolean; title: string }>();
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement>();
let previous: HTMLElement | null = null;
watch(() => props.open, async value => {
    await nextTick();
    if (value && !dialog.value?.open) { previous = document.activeElement as HTMLElement; dialog.value?.showModal(); }
    else if (!value && dialog.value?.open) { dialog.value.close(); previous?.focus(); }
}, { immediate: true });
onUnmounted(() => { if (dialog.value?.open) dialog.value.close(); previous?.focus(); });
</script>

<template>
    <dialog ref="dialog" class="ui-dialog" aria-labelledby="ui-dialog-title" @cancel.prevent="emit('close')" @click="event => { if (event.target === dialog) emit('close'); }">
        <div class="ui-dialog__content">
            <header><h2 id="ui-dialog-title">{{ title }}</h2><button type="button" class="ui-icon-button" aria-label="Đóng hộp thoại" @click="emit('close')"><span class="material-symbols-outlined" aria-hidden="true">close</span></button></header>
            <slot />
        </div>
    </dialog>
</template>
