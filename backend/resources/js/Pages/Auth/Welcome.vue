<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { PhCheck, PhSignOut } from '@phosphor-icons/vue';
import AuthLayout from '../../Layouts/AuthLayout.vue';
defineOptions({ layout: AuthLayout });
defineProps<{ user: { name: string; username: string | null; email: string } }>();
const form = useForm({});
</script>

<template>
    <Head title="Đăng nhập thành công" />
    <section class="auth-form confirmation"><span class="form-symbol"><PhCheck :size="30" aria-hidden="true" /></span><h1>Xin chào, {{ user.name }}</h1><p>Bạn đã đăng nhập thành công vào Chợ Đầu Mối CRM.</p><p class="field-hint">Các trang quản lý đang được xây dựng.</p><form @submit.prevent="form.post('/logout')"><button type="submit" class="button button--secondary" :disabled="form.processing"><PhSignOut :size="20" aria-hidden="true" />Đăng xuất</button></form></section>
</template>
