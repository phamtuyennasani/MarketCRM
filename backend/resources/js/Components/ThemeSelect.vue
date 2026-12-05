<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { PhCaretDown, PhMoon, PhSun, PhDesktop } from '@phosphor-icons/vue';

const preference = ref('system');
let media: MediaQueryList | undefined;
function applyTheme() {
    document.documentElement.dataset.theme = preference.value === 'system'
        ? (media?.matches ? 'dark' : 'light') : preference.value;
}
function updateTheme() {
    try { localStorage.setItem('marketcrm.theme', preference.value); } catch { /* Device storage may be disabled. */ }
    applyTheme();
}
onMounted(() => {
    media = window.matchMedia('(prefers-color-scheme: dark)');
    try {
        const stored = localStorage.getItem('marketcrm.theme');
        if (stored && ['light', 'dark', 'system'].includes(stored)) preference.value = stored;
    } catch { /* Use the device theme. */ }
    applyTheme();
    media.addEventListener('change', applyTheme);
});
onUnmounted(() => media?.removeEventListener('change', applyTheme));
</script>

<template>
    <label class="theme-select">
        <PhSun v-if="preference === 'light'" :size="18" aria-hidden="true" />
        <PhMoon v-else-if="preference === 'dark'" :size="18" aria-hidden="true" />
        <PhDesktop v-else :size="18" aria-hidden="true" />
        <select v-model="preference" aria-label="Giao diện" @change="updateTheme">
            <option value="light">Sáng</option>
            <option value="dark">Tối</option>
            <option value="system">Theo thiết bị</option>
        </select>
        <PhCaretDown :size="12" aria-hidden="true" />
    </label>
</template>
