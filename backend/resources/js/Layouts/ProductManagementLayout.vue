<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import StitchLayout from './StitchLayout.vue';
import '../../css/stitch-profile-fonts.css';
import '../../css/stitch-product-management.css';
const props = defineProps<{ user: { name: string; username?: string | null }; navigationKeys: string[]; loading: boolean; failure: string; mainId: string; canManage: boolean }>();
const emit = defineEmits<{ create: [] }>();
const collapsed = ref(false), panel = ref<'search' | 'create' | 'account' | null>(null), search = ref(''), header = ref<HTMLElement>(), searchInput = ref<HTMLInputElement>(), searchButton = ref<HTMLButtonElement>(), createButton = ref<HTMLButtonElement>(), accountButton = ref<HTMLButtonElement>();
const destinations = [
    ['dashboard','Dashboard toàn chợ','/crm/dashboard'],['purchase-plans','Kế hoạch & Phiếu nhập','/crm/purchase-plans'],['lot-costs','Lô chờ giá & Tất cả lô','/crm/lot-costs'],['business-periods','Kỳ vận hành & Kiểm kê','/crm/business-periods'],['products','Quản lý sản phẩm','/crm/products'],['inventory','Tồn kho toàn chợ','/crm/inventory'],['stock-movements','Lịch sử điều chỉnh','/crm/stock-adjustments'],['customers','Khách sỉ & Công nợ','/crm/customers'],['payment-receipts','Phiếu thu & Chi hoàn','/crm/payment-receipts'],['returns','Trả hàng & Cấn nợ','/crm/returns'],['sites','Sạp','/crm/sites'],['users','Nhân viên','/crm/users'],['roles','Vai trò & Quyền','/crm/roles'],['suppliers','Nhà cung cấp','/crm/suppliers'],
];
const results = computed(() => destinations.filter(([key,label]) => props.navigationKeys.includes(key!) && label!.toLocaleLowerCase('vi').includes(search.value.trim().toLocaleLowerCase('vi'))));
const initials = computed(() => props.user.name.trim().split(/\s+/).slice(-2).map(value=>value[0]).join('').toUpperCase());
function close() { const old=panel.value; panel.value=null; nextTick(()=>({ search:searchButton, create:createButton, account:accountButton }[old ?? 'search'].value?.focus())); }
function toggle(value: 'search'|'create'|'account') { if(panel.value===value) { close(); return; } panel.value=value; if(value==='search') nextTick(()=>searchInput.value?.focus()); }
function outside(event: PointerEvent) { if(panel.value && !header.value?.contains(event.target as Node)) panel.value=null; }
function hotkey(event: KeyboardEvent) { if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='k') { event.preventDefault(); toggle('search'); } }
onMounted(()=>{document.addEventListener('pointerdown',outside);document.addEventListener('keydown',hotkey);});
onUnmounted(()=>{document.removeEventListener('pointerdown',outside);document.removeEventListener('keydown',hotkey);});
</script>

<template>
    <StitchLayout class="st-product-management-shell" :class="{ 'is-collapsed': collapsed }" :user="user" active-key="products" active-href="/crm/products" :navigation-keys="navigationKeys" :loading="loading" :failure="failure" :exporting="false" :export-disabled="true" :main-id="mainId" shell-variant="compact">
        <template #header>
            <header ref="header" class="pm-header" @keydown.esc.stop="close">
                <div class="pm-header-left">
                    <button class="pm-header-control pm-header-sidebar" type="button" :aria-label="collapsed ? 'Mở thanh điều hướng' : 'Thu gọn thanh điều hướng'" :aria-expanded="!collapsed" aria-controls="st-dashboard-navigation" @click="collapsed=!collapsed"><span class="st-icon" aria-hidden="true">{{ collapsed ? 'menu' : 'menu_open' }}</span></button>
                    <nav class="pm-breadcrumb" aria-label="Breadcrumb"><Link v-if="navigationKeys.includes('dashboard')" href="/crm/dashboard" aria-label="Trang chủ Dashboard"><span class="st-icon" aria-hidden="true">home</span></Link><span v-else class="st-icon" aria-hidden="true">home</span><span class="st-icon pm-chevron" aria-hidden="true">chevron_right</span><span>Kho &amp; Nhập hàng</span><span class="st-icon pm-chevron" aria-hidden="true">chevron_right</span><strong title="Danh mục Sản phẩm">Danh mục Sản phẩm</strong></nav>
                </div>
                <button ref="searchButton" type="button" class="pm-header-search" aria-haspopup="dialog" :aria-expanded="panel==='search'" @click="toggle('search')"><span class="st-icon" aria-hidden="true">search</span><span>Tìm chức năng…</span><kbd>⌘K</kbd></button>
                <div class="pm-header-right">
                    <button v-if="canManage" ref="createButton" type="button" class="pm-header-create" :disabled="loading || !!failure" :aria-expanded="panel==='create'" @click="toggle('create')"><span class="st-icon" aria-hidden="true">add</span>Tạo mới<span class="st-icon" aria-hidden="true">expand_more</span></button>
                    <button type="button" class="pm-header-control pm-header-theme" disabled aria-label="Giao diện: Sáng" title="Giao diện: Sáng"><span class="st-icon" aria-hidden="true">light_mode</span></button>
                    <button type="button" class="pm-header-control pm-header-notifications" disabled aria-label="Thông báo" title="Thông báo"><span class="st-icon" aria-hidden="true">notifications</span></button>
                    <span class="pm-header-divider" aria-hidden="true"></span>
                    <button ref="accountButton" type="button" class="pm-header-account" :aria-expanded="panel==='account'" @click="toggle('account')"><span class="pm-header-avatar" aria-hidden="true">{{ initials }}</span><span><strong>{{ user.name }}</strong><small>{{ user.username || 'Tài khoản đang đăng nhập' }}</small></span><span class="st-icon" aria-hidden="true">expand_more</span></button>
                </div>
                <div v-if="panel==='search'" class="pm-header-popover pm-function-search" role="dialog" aria-label="Tìm chức năng được phân quyền"><input ref="searchInput" v-model="search" type="search" aria-label="Tên chức năng" placeholder="Nhập tên chức năng…" /><Link v-for="[key,label,href] in results" :key="key" :href="href!" @click="panel=null">{{ label }}</Link><p v-if="!results.length">Không có chức năng phù hợp trong phạm vi quyền.</p></div>
                <div v-if="panel==='create' && canManage" class="pm-header-popover"><button type="button" @click="panel=null; emit('create')">Thêm sản phẩm</button></div>
                <div v-if="panel==='account'" class="pm-header-popover pm-account-info"><strong>{{ user.name }}</strong><span>{{ user.username || 'Tài khoản đang đăng nhập' }}</span></div>
            </header>
        </template>
        <slot />
    </StitchLayout>
</template>
