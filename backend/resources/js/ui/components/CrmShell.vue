<script setup lang="ts">
import { ref } from 'vue';
import CrmSidebar from './CrmSidebar.vue';
import CrmHeader from './CrmHeader.vue';
import type { Breadcrumb, CrmNotification, CrmUser, NavigationGroup, NavigationItem } from '../navigation';
defineProps<{
    activeId: string; user: CrmUser; groups: NavigationGroup[]; breadcrumbs: Breadcrumb[];
    functions: NavigationItem[]; notifications: CrmNotification[]; quickActions: NavigationItem[]; headerPreview?: 'search'|'notifications';
}>();
const collapsed = ref(false);
</script>
<template>
    <div class="ui-layout">
        <CrmSidebar :groups="groups" :active-id="activeId" :user="user" :collapsed="collapsed" />
        <div class="ui-workspace">
            <CrmHeader :collapsed="collapsed" :user="user" :breadcrumbs="breadcrumbs" :functions="functions" :notifications="notifications" :quick-actions="quickActions" :preview-state="headerPreview" @toggle-sidebar="collapsed = !collapsed" />
            <slot />
        </div>
    </div>
</template>
