<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { registerDialog, unregisterDialog } from '../state';

const props = defineProps<{ open: boolean; title: string; id?: string }>();
const titleId = computed(() => `${props.id ?? 'ui-dialog'}-title`);
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement>();
let previous: HTMLElement | null = null;
watch(() => props.open, async value => {
    if (typeof document === 'undefined') return;
    await nextTick();
    if (value && dialog.value && !dialog.value.open) { previous = document.activeElement as HTMLElement; dialog.value.showModal(); registerDialog(dialog.value); }
    else if (!value && dialog.value?.open) { dialog.value.close(); unregisterDialog(dialog.value); previous?.focus(); }
}, { immediate: true });
onBeforeUnmount(() => { if (dialog.value) { if (dialog.value.open) dialog.value.close(); unregisterDialog(dialog.value); } previous?.focus(); });
</script>

<template>
    <dialog :id="id" ref="dialog" class="ui-dialog" :aria-labelledby="titleId" @cancel.prevent="emit('close')" @click="event => { if (event.target === dialog) emit('close'); }">
        <div class="ui-dialog__content">
            <header><slot name="heading" :title-id="titleId"><h2 :id="titleId">{{ title }}</h2></slot><button type="button" class="ui-icon-button" aria-label="Đóng hộp thoại" @click="emit('close')"><span class="material-symbols-outlined" aria-hidden="true">close</span></button></header>
            <slot />
        </div>
    </dialog>
</template>
