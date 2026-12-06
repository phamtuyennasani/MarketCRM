<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { PhPackage, PhArrowRight, PhLockKey } from '@phosphor-icons/vue';
import OfficeLayout from '../../Layouts/OfficeLayout.vue';
defineOptions({ layout: OfficeLayout });
defineProps<{ user: { name: string; username: string | null; email: string }; canViewStock: boolean }>();
</script>

<template>
    <Head title="Trang chính" />
    <div class="office-page-heading"><p class="office-eyebrow">CHỢ ĐẦU MỐI · CRM</p><h1>Xin chào, {{ user.name }}</h1><p>Thông tin rõ ràng, quản lý chủ động.</p></div>
    <section class="office-welcome" aria-labelledby="welcome-title">
        <div><span class="office-section-icon"><PhPackage :size="30" aria-hidden="true" /></span><p class="office-eyebrow">QUẢN LÝ KHO</p><h2 id="welcome-title">Nắm rõ hàng tại từng sạp.</h2><p>Tra cứu tồn sản phẩm, lượng bán được và hàng tạm giữ trong cùng một màn hình.</p><Link v-if="canViewStock" href="/crm/inventory" class="button button--primary">Xem tồn kho<PhArrowRight :size="20" aria-hidden="true" /></Link><p v-else class="office-access-note"><PhLockKey :size="20" aria-hidden="true" />Liên hệ quản trị viên để được cấp quyền xem kho.</p></div>
        <div class="office-welcome-illustration" aria-hidden="true"><PhPackage :size="126" weight="duotone" /><span>Từng sạp độc lập.<br />Một góc nhìn tổng thể.</span></div>
    </section>
</template>
