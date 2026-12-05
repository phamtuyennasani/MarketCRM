<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { PhMoon, PhSun, PhDesktop } from '@phosphor-icons/vue';

type Theme = 'light' | 'dark' | 'system';
const preference = ref<Theme>('system');
const options = [
    { value: 'light', label: 'Giao diện sáng', icon: PhSun },
    { value: 'dark', label: 'Giao diện tối', icon: PhMoon },
    { value: 'system', label: 'Theo giao diện thiết bị', icon: PhDesktop },
] as const;
let media: MediaQueryList | undefined;
function applyTheme() {
    document.documentElement.dataset.theme = preference.value === 'system'
        ? (media?.matches ? 'dark' : 'light') : preference.value;
}
function updateTheme(value: Theme) {
    preference.value = value;
    try { localStorage.setItem('marketcrm.theme', preference.value); } catch { /* Device storage may be disabled. */ }
    applyTheme();
}
onMounted(() => {
    media = window.matchMedia('(prefers-color-scheme: dark)');
    try {
        const stored = localStorage.getItem('marketcrm.theme');
        if (stored === 'light' || stored === 'dark' || stored === 'system') preference.value = stored;
    } catch { /* Use the device theme. */ }
    applyTheme();
    media.addEventListener('change', applyTheme);
});
onUnmounted(() => media?.removeEventListener('change', applyTheme));
</script>

<template>
    <div class="theme-select" role="group" aria-label="Giao diện">
        <button v-for="option in options" :key="option.value" type="button" class="theme-select__button"
            :aria-label="option.label" :title="option.label" :aria-pressed="preference === option.value" @click="updateTheme(option.value)">
            <component :is="option.icon" :size="20" :weight="preference === option.value ? 'fill' : 'regular'" aria-hidden="true" />
        </button>
    </div>
</template>
