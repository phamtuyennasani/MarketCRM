<script setup lang="ts">
import { RouterLink } from 'vue-router';
import { screenLocation } from '../screen-routes';
import type { NavigationItem } from '../navigation';
defineProps<{items:NavigationItem[]}>();
const emit=defineEmits<{choose:[]}>();
</script>
<template><RouterLink v-for="item in items" :key="item.id" :to="screenLocation(item.id)" role="menuitem" class="crm-action-menu-item" @click="emit('choose')"><span class="material-symbols-outlined" aria-hidden="true">{{ item.icon }}</span><span><strong>{{ item.label }}</strong><small v-if="item.keywords">{{ item.keywords }}</small></span></RouterLink><p v-if="!items.length" class="crm-header-popover__empty">Chưa có thao tác tạo mới.</p></template>
