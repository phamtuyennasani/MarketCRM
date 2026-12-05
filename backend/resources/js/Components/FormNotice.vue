<script setup lang="ts">
import { PhCheckCircle, PhWarningCircle } from '@phosphor-icons/vue';
withDefaults(defineProps<{ message?: string | null; tone?: 'success' | 'error' }>(), { tone: 'error' });
</script>

<template>
    <div v-if="message" class="form-notice" :class="`form-notice--${tone}`" :role="tone === 'error' ? 'alert' : 'status'">
        <PhCheckCircle v-if="tone === 'success'" :size="21" aria-hidden="true" />
        <PhWarningCircle v-else :size="21" aria-hidden="true" />
        <p>{{ message }}</p>
    </div>
</template>
