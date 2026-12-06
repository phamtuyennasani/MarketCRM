<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { PhWarningCircle, PhX } from '@phosphor-icons/vue';

const emit = defineEmits<{
    submit: [event: SubmitEvent];
    validating: [];
    invalid: [errors: Record<string, string>];
}>();
const notice = ref<{ message: string; sequence: number } | null>(null);
const toastRegion = ref<HTMLElement | null>(null);
const clientValidation = ref(false);
let sequence = 0;
let invalidField: HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement | undefined;

watch(notice, (value, _previous, onCleanup) => {
    if (!value) return;
    const timer = window.setTimeout(() => dismiss(), 5000);
    onCleanup(() => window.clearTimeout(timer));
}, { flush: 'sync' });

function dismiss(event?: MouseEvent) {
    const restoreFocus = event ? event.currentTarget === document.activeElement : toastRegion.value?.contains(document.activeElement);
    notice.value = null;
    if (restoreFocus && invalidField?.isConnected) focusField(invalidField);
}

function focusField(field: HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement) {
    const targetId = field.dataset.focusId;
    (targetId ? document.getElementById(targetId) : field)?.focus();
}

function validationMessage(field: HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement) {
    const label = (field.labels?.[0]?.textContent?.trim() || field.getAttribute('aria-label') || 'thông tin này').replace(/\s*\*$/, '');
    if (field.validity.valueMissing) return `Vui lòng nhập ${label.toLocaleLowerCase('vi')}.`;
    if (field instanceof HTMLInputElement && field.type === 'email' && field.validity.typeMismatch) return 'Vui lòng nhập địa chỉ email hợp lệ.';
    if (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) {
        if (field.validity.tooShort) return `${label} cần ít nhất ${field.minLength} ký tự.`;
        if (field.validity.tooLong) return `${label} chỉ được tối đa ${field.maxLength} ký tự.`;
    }
    return `Vui lòng kiểm tra ${label.toLocaleLowerCase('vi')}.`;
}

async function submit(event: SubmitEvent) {
    const element = event.currentTarget as HTMLFormElement;
    clientValidation.value = false;
    emit('validating');
    const errors: Record<string, string> = {};
    let firstInvalid: HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement | undefined;
    for (const field of element.elements) {
        if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement)) continue;
        if (!field.willValidate || field.validity.valid) continue;
        firstInvalid ??= field;
        if (field.name) errors[field.name] = validationMessage(field);
    }
    if (!firstInvalid) {
        invalidField = undefined;
        notice.value = null;
        emit('submit', event);
        return;
    }
    emit('invalid', errors);
    clientValidation.value = true;
    invalidField = firstInvalid;
    notice.value = { message: validationMessage(firstInvalid), sequence: ++sequence };
    await nextTick();
    focusField(firstInvalid);
}
</script>

<template>
    <form novalidate :data-client-validation="clientValidation || undefined" @submit.prevent="submit" @input="notice = null">
        <slot />
        <Teleport to="body">
            <div ref="toastRegion" class="toast-region" role="alert" aria-atomic="true">
                <Transition name="toast" mode="out-in">
                    <div v-if="notice" :key="notice.sequence" class="validation-toast">
                        <PhWarningCircle class="validation-toast__icon" :size="24" weight="fill" aria-hidden="true" />
                        <div class="validation-toast__content"><p class="validation-toast__title">Kiểm tra thông tin</p><p>{{ notice.message }}</p></div>
                        <button type="button" class="validation-toast__close" aria-label="Đóng thông báo" @click="dismiss"><PhX :size="18" weight="bold" aria-hidden="true" /></button>
                    </div>
                </Transition>
            </div>
        </Teleport>
    </form>
</template>
