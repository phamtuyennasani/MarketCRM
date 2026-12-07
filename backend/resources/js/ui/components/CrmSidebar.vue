<script setup lang="ts">
import { ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import { screenLocation } from '../screen-routes';
import type { CrmUser, NavigationGroup } from '../navigation';

const props = defineProps<{ groups: NavigationGroup[]; activeId: string; collapsed: boolean; user: CrmUser }>();
const openGroups = ref(new Set(props.groups.filter(group => group.initiallyExpanded).map(group => group.label)));
watch(() => props.activeId, id => {
    const group = props.groups.find(group => group.items.some(item => item.id === id));
    if (group) openGroups.value.add(group.label);
}, { immediate: true });
function toggle(label: string, event: Event) {
    if (props.collapsed) return;
    if ((event.target as HTMLDetailsElement).open) openGroups.value.add(label);
    else openGroups.value.delete(label);
}
</script>

<template>
    <aside id="crm-sidebar" class="crm-sidebar" :class="{ 'is-collapsed': collapsed }" aria-label="Thanh điều hướng CRM">
        <RouterLink :to="screenLocation('ST-001')" class="crm-brand" :title="collapsed ? 'Chợ Đầu Mối CRM' : undefined" aria-label="Chợ Đầu Mối CRM — Dashboard">
            <span class="crm-brand__mark"><span class="material-symbols-outlined" aria-hidden="true">storefront</span></span>
            <span class="crm-brand__text"><strong>Chợ Đầu Mối CRM</strong><small>Quản trị đa điểm bán</small></span>
        </RouterLink>
        <nav aria-label="Điều hướng CRM Admin" class="crm-navigation">
            <details v-for="group in groups" :key="group.label" class="crm-navigation__group" :open="collapsed || openGroups.has(group.label)" @toggle="toggle(group.label, $event)">
                <summary class="crm-navigation__heading"><span>{{ group.label }}</span><span class="material-symbols-outlined" aria-hidden="true">expand_more</span></summary>
                <div class="crm-navigation__items">
                    <RouterLink v-for="item in group.items" :key="item.id" :to="screenLocation(item.id)" class="crm-navigation__link" :aria-current="activeId === item.id ? 'page' : undefined" :aria-label="item.badge ? `${item.label}, ${item.badge} cần xử lý` : item.label" :title="collapsed ? item.label : undefined">
                        <span class="material-symbols-outlined" aria-hidden="true">{{ item.icon }}</span><span class="crm-navigation__text">{{ item.label }}</span><span v-if="item.badge" class="crm-navigation__badge" aria-hidden="true">{{ item.badge }}</span>
                    </RouterLink>
                </div>
            </details>
        </nav>
        <RouterLink :to="screenLocation('ST-023')" class="crm-sidebar__account" :aria-label="`Tài khoản ${user.name}, ${user.role}`" :title="collapsed ? user.name : undefined">
            <span class="crm-avatar crm-avatar--sidebar" aria-hidden="true">{{ user.initials }}</span><span class="crm-sidebar__account-text"><strong>{{ user.name }} · {{ user.role }}</strong><small>{{ user.caption }}</small></span>
        </RouterLink>
    </aside>
</template>
