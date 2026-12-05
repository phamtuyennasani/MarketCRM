<script setup lang="ts">
import { ref } from 'vue';
import { PhEye, PhEyeSlash, PhLockSimple } from '@phosphor-icons/vue';
defineProps<{ id: string; autocomplete: string; error?: string; placeholder?: string; describedby?: string; minlength?: number }>();
const model = defineModel<string>({ required: true });
const visible = ref(false);
const capsLock = ref(false);
function checkCaps(event: KeyboardEvent) { capsLock.value = event.getModifierState('CapsLock'); }
</script>

<template>
    <div class="input-wrap" :class="{ 'input-wrap--error': error }">
        <PhLockSimple :size="20" class="input-icon" aria-hidden="true" />
        <input :id="id" v-model="model" :name="id" :type="visible ? 'text' : 'password'"
            :autocomplete="autocomplete" :placeholder="placeholder || 'Nhập mật khẩu'" :minlength="minlength"
            :aria-invalid="!!error" :aria-describedby="[error ? `${id}-error` : describedby, capsLock ? `${id}-caps` : ''].filter(Boolean).join(' ') || undefined"
            required @keydown="checkCaps" @keyup="checkCaps" @blur="capsLock = false" />
        <button type="button" class="password-toggle" :aria-label="visible ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'" :aria-pressed="visible" @click="visible = !visible">
            <PhEyeSlash v-if="visible" :size="21" aria-hidden="true" />
            <PhEye v-else :size="21" aria-hidden="true" />
        </button>
    </div>
    <p v-if="capsLock" :id="`${id}-caps`" class="field-hint" role="status">Phím Caps Lock đang bật.</p>
</template>
