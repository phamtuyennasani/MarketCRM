<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { PhArrowRight, PhCircleNotch, PhUser } from '@phosphor-icons/vue';
import AuthLayout from '../../Layouts/AuthLayout.vue';
import FormNotice from '../../Components/FormNotice.vue';
import PasswordInput from '../../Components/PasswordInput.vue';
import FormCheckbox from '../../Components/FormCheckbox.vue';
import ValidatedForm from '../../Components/ValidatedForm.vue';

defineOptions({ layout: AuthLayout });
defineProps<{ status?: string | null }>();
const page = usePage();
const form = useForm({ username: '', password: '', remember: false });
function submit() { form.post('/login', { onFinish: () => form.reset('password') }); }
</script>

<template>
    <Head title="Đăng nhập" />
    <section class="auth-form" aria-labelledby="login-title">
        <div class="form-heading"><p class="form-eyebrow">CHÀO MỪNG TRỞ LẠI</p><h1 id="login-title">Đăng nhập CRM</h1><p>Đăng nhập để theo dõi và quản lý hoạt động của chợ.</p></div>
        <FormNotice :message="status" tone="success" />
        <FormNotice :message="page.props.errors.auth" />
        <ValidatedForm @submit="submit" @validating="form.clearErrors()" @invalid="form.setError($event)" :aria-busy="form.processing">
            <div class="field">
                <label for="username">Tên đăng nhập</label>
                <div class="input-wrap" :class="{ 'input-wrap--error': form.errors.username }">
                    <PhUser :size="20" class="input-icon" aria-hidden="true" />
                    <input id="username" v-model="form.username" name="username" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="Nhập tên đăng nhập" required maxlength="64" :aria-invalid="!!form.errors.username" :aria-describedby="form.errors.username ? 'username-error' : undefined" />
                </div>
                <p v-if="form.errors.username" id="username-error" class="field-error">{{ form.errors.username }}</p>
            </div>
            <div class="field">
                <div class="field-label-row"><label for="password">Mật khẩu</label><Link href="/forgot-password" class="text-link">Quên mật khẩu?</Link></div>
                <PasswordInput id="password" v-model="form.password" autocomplete="current-password" :error="form.errors.password" />
                <p v-if="form.errors.password" id="password-error" class="field-error">{{ form.errors.password }}</p>
            </div>
            <FormCheckbox v-model="form.remember" name="remember">Ghi nhớ đăng nhập</FormCheckbox>
            <button type="submit" class="button button--primary" :disabled="form.processing"><PhCircleNotch v-if="form.processing" class="spin" :size="20" aria-hidden="true" /><span>{{ form.processing ? 'Đang đăng nhập…' : 'Đăng nhập' }}</span><PhArrowRight v-if="!form.processing" :size="20" aria-hidden="true" /></button>
        </ValidatedForm>
        <p class="form-support">Chưa có tài khoản? <span>Liên hệ quản trị viên để được cấp quyền.</span></p>
    </section>
</template>
