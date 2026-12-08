<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import HeaderQuickActions from './HeaderQuickActions.vue';
import { screenLocation } from '../screen-routes';
import type { Breadcrumb, CrmNotification, CrmUser, NavigationItem } from '../navigation';
import { notify, searchText } from '../state';

const props = defineProps<{
    collapsed: boolean; user: CrmUser; breadcrumbs: Breadcrumb[]; functions: NavigationItem[];
    notifications: CrmNotification[]; quickActions: NavigationItem[]; previewState?: 'search'|'notifications';
}>();
const emit = defineEmits<{ 'toggle-sidebar': [] }>();
type Panel = '' | 'search' | 'create' | 'notifications' | 'account';
const panel = ref<Panel>(''), query = ref(''), active = ref(0);
watch(() => props.previewState, value => { panel.value = value ?? ''; query.value = value === 'search' ? 'tồn' : ''; active.value = 0; }, { immediate: true });
const root = ref<HTMLElement>(), searchInput = ref<HTMLInputElement>();
const createTrigger = ref<HTMLButtonElement>(), notificationTrigger = ref<HTMLButtonElement>(), accountTrigger = ref<HTMLButtonElement>();
const unread = computed(() => props.notifications.filter(item => item.unread).length);
const prioritizedIds = ['ST-008', 'ST-002', 'ST-006', 'ST-052'];
const results = computed(() => {
    const term = searchText(query.value);
    if (term) return props.functions.filter(item => searchText(`${item.label} ${item.keywords ?? ''}`).includes(term)).slice(0, 8);
    return prioritizedIds.flatMap(id => props.functions.find(item => item.id === id) ?? []);
});
const hint = computed(() => typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘K' : 'Ctrl K');
const activeId = computed(() => results.value[active.value] ? `crm-function-${active.value}` : undefined);
watch(query, () => { active.value = 0; });
const router = useRouter();
function navigate(id: string) { close(); router.push(screenLocation(id)); }
function close(restore = false) {
    const old = panel.value; panel.value = '';
    if (restore) nextTick(() => ({ search: searchInput, create: createTrigger, notifications: notificationTrigger, account: accountTrigger }[old || 'search']).value?.focus());
}
async function toggle(next: Panel) {
    if (panel.value === next) { close(true); return; }
    panel.value = next;
    if (next === 'search') { active.value = 0; await nextTick(); searchInput.value?.focus(); }
    else { await nextTick(); root.value?.querySelector<HTMLElement>(`[data-panel="${next}"] a,[data-panel="${next}"] button`)?.focus(); }
}
function onKey(event: KeyboardEvent) {
    if (event.key === 'Escape' && panel.value) { event.preventDefault(); event.stopPropagation(); close(true); }
    if (!['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) return;
    if (event.target !== searchInput.value || panel.value !== 'search') return;
    event.preventDefault();
    if (event.key === 'Enter') { const selected = results.value[active.value]; if (selected) navigate(selected.id); }
    else { active.value = Math.max(0, Math.min(results.value.length - 1, active.value + (event.key === 'ArrowDown' ? 1 : -1))); nextTick(() => root.value?.querySelector(`#${activeId.value}`)?.scrollIntoView({ block: 'nearest' })); }
}
function shortcut(event: KeyboardEvent) {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') { event.preventDefault(); panel.value = 'search'; nextTick(() => { searchInput.value?.focus(); searchInput.value?.select(); }); }
}
function outside(event: PointerEvent) { if (event.target instanceof Node && !root.value?.contains(event.target)) close(); }
function blur(event: FocusEvent) { if (event.relatedTarget instanceof Node && !root.value?.contains(event.relatedTarget)) close(); }
onMounted(() => { if (typeof window !== 'undefined') window.addEventListener('keydown', shortcut); if (typeof document !== 'undefined') document.addEventListener('pointerdown', outside); });
onUnmounted(() => { if (typeof window !== 'undefined') window.removeEventListener('keydown', shortcut); if (typeof document !== 'undefined') document.removeEventListener('pointerdown', outside); });
</script>

<template>
    <header ref="root" class="crm-header" @keydown="onKey" @focusout="blur">
        <div class="crm-header__context">
            <div class="crm-tooltip-wrap">
                <button type="button" class="crm-header__icon crm-header__collapse" :aria-label="collapsed ? 'Mở rộng thanh điều hướng' : 'Thu gọn thanh điều hướng'" :aria-expanded="!collapsed" aria-controls="crm-sidebar" @click="emit('toggle-sidebar')"><span class="material-symbols-outlined" aria-hidden="true">{{ collapsed ? 'menu' : 'menu_open' }}</span></button>
                <span role="tooltip" class="crm-tooltip crm-tooltip--left">{{ collapsed ? 'Mở rộng sidebar' : 'Thu gọn sidebar' }}</span>
            </div>
            <nav class="crm-breadcrumb" aria-label="Breadcrumb">
                <RouterLink :to="screenLocation('ST-001')" aria-label="Trang chủ Dashboard" @click="close()"><span class="material-symbols-outlined" aria-hidden="true">home</span></RouterLink>
                <template v-for="(crumb,index) in breadcrumbs" :key="index"><span class="material-symbols-outlined crm-breadcrumb__separator" aria-hidden="true">chevron_right</span><RouterLink v-if="crumb.screenId && index < breadcrumbs.length - 1" :to="screenLocation(crumb.screenId)" @click="close()">{{ crumb.label }}</RouterLink><span v-else :class="{ 'crm-breadcrumb__current': index === breadcrumbs.length - 1 }" :title="crumb.label" :aria-current="index === breadcrumbs.length - 1 ? 'page' : undefined">{{ crumb.label }}</span></template>
            </nav>
        </div>
        <div class="crm-function-search">
            <div class="crm-function-search__control" :class="{ 'is-open': panel === 'search' }">
                <span class="material-symbols-outlined" aria-hidden="true">search</span>
                <input ref="searchInput" v-model="query" type="search" placeholder="Tìm chức năng…" role="combobox" aria-label="Tìm chức năng" aria-controls="crm-function-results" :aria-expanded="panel === 'search'" :aria-activedescendant="panel === 'search' ? activeId : undefined" aria-autocomplete="list" autocomplete="off" @focus="panel = 'search'" @click="panel = 'search'" />
                <button v-if="query" type="button" class="crm-search-clear" aria-label="Xóa từ khóa" @click="query = ''; searchInput?.focus()"><span class="material-symbols-outlined" aria-hidden="true">close</span></button><kbd>{{ hint }}</kbd>
            </div>
            <Transition name="ui-pop">
                <section v-if="panel === 'search'" class="crm-header-popover crm-header-popover--search" aria-label="Kết quả tìm kiếm chức năng">
                    <div class="crm-header-popover__heading"><strong>Chức năng trong quyền</strong><small>Dữ liệu mẫu điều hướng</small></div>
                    <div id="crm-function-results" class="crm-function-results" role="listbox" aria-label="Chức năng CRM">
                        <RouterLink v-for="(item,index) in results" :id="`crm-function-${index}`" :key="item.id" :to="screenLocation(item.id)" class="crm-function-result" :class="{ 'is-active': index === active }" role="option" :aria-selected="index === active" @pointerdown.prevent @click="close()">
                            <span class="crm-function-result__icon"><span class="material-symbols-outlined" aria-hidden="true">{{ item.icon }}</span></span><span class="crm-function-result__text"><strong>{{ item.label }}</strong><small>{{ item.keywords }}</small></span><span v-if="index === active" class="crm-function-result__selected">Đang chọn</span><span v-else class="material-symbols-outlined crm-function-result__arrow" aria-hidden="true">arrow_forward</span>
                        </RouterLink><p v-if="!results.length" class="crm-header-popover__empty" role="status">Không tìm thấy chức năng phù hợp.</p>
                    </div>
                    <footer class="crm-header-popover__footer"><span>↑↓ Chọn · ↵ Mở trang · Esc Đóng</span><span>{{ results.length }} kết quả{{ query ? '' : ' ưu tiên' }}</span></footer>
                </section>
            </Transition>
        </div>
        <div class="crm-header__actions">
            <div class="crm-header__anchor">
                <button ref="createTrigger" type="button" class="crm-create-button" aria-haspopup="menu" aria-controls="crm-create-menu" :aria-expanded="panel === 'create'" @click="toggle('create')"><span class="material-symbols-outlined" aria-hidden="true">add</span><span>Tạo mới</span><span class="material-symbols-outlined crm-create-button__chevron" aria-hidden="true">expand_more</span></button>
                <Transition name="ui-pop"><div v-if="panel === 'create'" id="crm-create-menu" class="crm-header-popover crm-header-popover--create" role="menu" aria-label="Tạo mới" data-panel="create"><HeaderQuickActions :items="quickActions" @choose="close()" /></div></Transition>
            </div>
            <div class="crm-tooltip-wrap"><button type="button" class="crm-header__icon crm-header__theme" aria-label="Giao diện: Sáng" @click="notify('Giao diện Sáng đang được sử dụng.')"><span class="material-symbols-outlined" aria-hidden="true">light_mode</span></button><span role="tooltip" class="crm-tooltip">Giao diện: Sáng</span></div>
            <div class="crm-header__anchor">
                <button ref="notificationTrigger" type="button" class="crm-header__icon crm-header__notification" :class="{ 'is-open': panel === 'notifications' }" :aria-label="`Thông báo chưa đọc (${unread})`" aria-haspopup="dialog" aria-controls="crm-notification-panel" :aria-expanded="panel === 'notifications'" @click="toggle('notifications')"><span class="material-symbols-outlined" aria-hidden="true">notifications</span><span v-if="unread" class="crm-unread-badge" aria-hidden="true">{{ unread > 99 ? '99+' : unread }}</span></button>
                <Transition name="ui-pop">
                    <section v-if="panel === 'notifications'" id="crm-notification-panel" class="crm-header-popover crm-header-popover--notifications" role="dialog" aria-label="Hộp thư thông báo nhanh" data-panel="notifications">
                        <div class="crm-header-popover__heading"><div class="crm-notification-heading"><strong>Thông báo</strong><span v-if="unread">{{ unread }} chưa đọc</span></div><small>Dữ liệu mẫu</small></div>
                        <div class="crm-notification-list"><RouterLink v-for="(item,index) in notifications.slice(0,5)" :key="item.id" :to="{...screenLocation(item.screenId),query:item.query}" class="crm-notification" :class="{ 'is-highlighted': index === 0 }" @click="close()"><span class="crm-notification__icon" :class="`crm-notification__icon--${item.tone}`"><span class="material-symbols-outlined" aria-hidden="true">{{ item.icon }}</span></span><span class="crm-notification__content"><span class="crm-notification__title"><strong>{{ item.title }}</strong><span v-if="item.unread" class="crm-notification__dot" aria-label="Chưa đọc"></span></span><span>{{ item.description }}</span><small>{{ item.time }} · {{ item.group }}</small></span></RouterLink><p v-if="!notifications.length" class="crm-header-popover__empty" role="status">Không có thông báo mới</p></div>
                        <footer class="crm-header-popover__footer"><span>{{ unread ? `${unread} thông báo chưa đọc` : 'Bạn đã xem hết thông báo' }}</span><RouterLink :to="screenLocation('ST-034')" @click="close()">Xem tất cả<span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></RouterLink></footer>
                    </section>
                </Transition>
            </div>
            <span class="crm-header__divider" aria-hidden="true"></span>
            <div class="crm-header__anchor">
                <button ref="accountTrigger" type="button" class="crm-account-button" aria-haspopup="menu" aria-controls="crm-account-menu" :aria-expanded="panel === 'account'" @click="toggle('account')"><span class="crm-avatar" aria-hidden="true">{{ user.initials }}</span><span class="crm-account-button__text"><strong>{{ user.name }}</strong><small>{{ user.role }}</small></span><span class="material-symbols-outlined" aria-hidden="true">expand_more</span></button>
                <Transition name="ui-pop"><div v-if="panel === 'account'" id="crm-account-menu" class="crm-header-popover crm-header-popover--account" role="menu" aria-label="Tài khoản" data-panel="account"><RouterLink :to="screenLocation('ST-023')" role="menuitem" class="crm-action-menu-item" @click="close()"><span class="material-symbols-outlined" aria-hidden="true">manage_accounts</span>Tài khoản của tôi</RouterLink><RouterLink :to="screenLocation('ST-047')" role="menuitem" class="crm-action-menu-item" @click="close()"><span class="material-symbols-outlined" aria-hidden="true">lock_reset</span>Đổi mật khẩu</RouterLink><div class="crm-account-menu-caption">{{ user.caption }}</div></div></Transition>
            </div>
        </div>
    </header>
</template>
