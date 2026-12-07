<script setup lang="ts">
import { ref } from 'vue';
import CrmSidebar from './CrmSidebar.vue';
import CrmHeader from './CrmHeader.vue';
import type { Breadcrumb, CrmNotification, CrmUser, NavigationGroup, NavigationItem } from '../navigation';
defineProps<{
    activeId: string; user: CrmUser; groups: NavigationGroup[]; breadcrumbs: Breadcrumb[];
    functions: NavigationItem[]; notifications: CrmNotification[]; quickActions: NavigationItem[];
}>();
const emit = defineEmits<{ navigate: [id: string] }>();
const collapsed = ref(false);
</script>
<template>
    <div class="ui-layout">
        <CrmSidebar :groups="groups" :active-id="activeId" :user="user" :collapsed="collapsed" @navigate="emit('navigate', $event)" />
        <div class="ui-workspace">
            <CrmHeader :collapsed="collapsed" :user="user" :breadcrumbs="breadcrumbs" :functions="functions" :notifications="notifications" :quick-actions="quickActions" @toggle-sidebar="collapsed = !collapsed" @navigate="emit('navigate', $event)" />
            <slot />
        </div>
    </div>
</template>
