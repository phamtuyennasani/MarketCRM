<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import { PhStorefront, PhSquaresFour, PhPackage, PhSignOut, PhList, PhX, PhArrowUpRight } from '@phosphor-icons/vue';
import ThemeSelect from '../Components/ThemeSelect.vue';
import '../../css/office.css';
const page = usePage<{ user: { name: string; username: string | null }; canViewStock: boolean }>();
const menuOpen = ref(false);
const menuTrigger = ref<HTMLButtonElement>();
const main = ref<HTMLElement>();
const logout = useForm({});
const isInventory = computed(() => page.url.startsWith('/crm/inventory'));
watch(() => page.url.split('?')[0], () => nextTick(() => main.value?.focus()));
function closeMenu() { menuOpen.value = false; nextTick(() => menuTrigger.value?.focus()); }
</script>

<template>
    <div class="office-shell">
        <a class="office-skip" href="#office-main">Đến nội dung chính</a>
        <aside class="office-sidebar">
            <Link href="/" class="brand office-brand" @click="menuOpen = false"><span class="brand__mark"><PhStorefront :size="25" aria-hidden="true" /></span><div><strong>Chợ Đầu Mối</strong><span>Không gian quản lý</span></div></Link>
            <button ref="menuTrigger" type="button" class="office-icon-button office-menu-toggle" :aria-expanded="menuOpen" aria-controls="office-navigation" :aria-label="menuOpen ? 'Đóng điều hướng' : 'Mở điều hướng'" @click="menuOpen = !menuOpen"><PhX v-if="menuOpen" :size="22" aria-hidden="true" /><PhList v-else :size="22" aria-hidden="true" /></button>
            <nav id="office-navigation" aria-label="Điều hướng chính" :class="['office-navigation', { 'is-open': menuOpen }]" @keydown.esc="closeMenu">
                <p class="office-nav-label">VĂN PHÒNG</p>
                <Link href="/" class="office-nav-link" :aria-current="!isInventory ? 'page' : undefined" @click="menuOpen = false"><PhSquaresFour :size="21" :weight="!isInventory ? 'fill' : 'regular'" aria-hidden="true" />Trang chính</Link>
                <Link v-if="page.props.canViewStock" href="/crm/inventory" class="office-nav-link" :aria-current="isInventory ? 'page' : undefined" @click="menuOpen = false"><PhPackage :size="21" :weight="isInventory ? 'fill' : 'regular'" aria-hidden="true" />Tồn kho<PhArrowUpRight class="office-nav-arrow" :size="15" aria-hidden="true" /></Link>
                <div class="office-sidebar-note"><span class="office-status-dot" aria-hidden="true"></span>Quản lý tập trung<p>Dữ liệu theo quyền truy cập của bạn.</p></div>
            </nav>
            <div class="office-account"><span class="office-avatar" aria-hidden="true">{{ page.props.user.name.slice(0, 1) }}</span><div><strong>{{ page.props.user.name }}</strong><span>{{ page.props.user.username }}</span></div><form @submit.prevent="logout.post('/logout')"><button type="submit" class="office-icon-button" aria-label="Đăng xuất" title="Đăng xuất" :disabled="logout.processing"><PhSignOut :size="21" aria-hidden="true" /></button></form></div>
        </aside>
        <div class="office-workspace">
            <header class="office-header"><p>Không gian làm việc <span>/ {{ isInventory ? 'Tồn kho' : 'Trang chính' }}</span></p><ThemeSelect /></header>
            <main id="office-main" ref="main" class="office-main" tabindex="-1"><slot /></main>
            <footer class="office-footer">Chợ Đầu Mối CRM<span>Văn phòng quản lý</span></footer>
        </div>
    </div>
</template>
