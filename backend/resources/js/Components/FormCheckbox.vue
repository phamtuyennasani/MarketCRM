<script setup lang="ts">
import { PhCheck } from '@phosphor-icons/vue';

defineProps<{ name: string; disabled?: boolean }>();
const model = defineModel<boolean>({ default: false });
</script>

<template>
    <label class="checkbox-row" :data-disabled="disabled || undefined">
        <span class="checkbox-control">
            <input v-model="model" class="checkbox-input" type="checkbox" :name="name" :disabled="disabled" />
            <span class="checkbox-box" aria-hidden="true"><PhCheck :size="13" weight="bold" /></span>
        </span>
        <span class="checkbox-label"><slot /></span>
    </label>
</template>
