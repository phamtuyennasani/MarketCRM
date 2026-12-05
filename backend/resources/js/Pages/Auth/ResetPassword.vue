<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { PhArrowLeft, PhCircleNotch, PhEnvelope, PhKey } from '@phosphor-icons/vue';
import AuthLayout from '../../Layouts/AuthLayout.vue';
import FormNotice from '../../Components/FormNotice.vue';
import PasswordInput from '../../Components/PasswordInput.vue';
import ValidatedForm from '../../Components/ValidatedForm.vue';

defineOptions({ layout: AuthLayout });
const props = defineProps<{ token: string; email: string }>();
const page = usePage();
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
function submit() { form.post('/reset-password', { onFinish: () => form.reset('password', 'password_confirmation') }); }
</script>

<template>
    <Head title="Đặt lại mật khẩu" />
    <section class="auth-form" aria-labelledby="reset-title">
        <Link href="/login" class="back-link"><PhArrowLeft :size="18" aria-hidden="true" /> Quay lại đăng nhập</Link>
        <div class="form-heading"><span class="form-symbol"><PhKey :size="27" aria-hidden="true" /></span><h1 id="reset-title">Đặt lại mật khẩu</h1><p>Chọn mật khẩu mới để tiếp tục sử dụng tài khoản của bạn.</p></div>
        <FormNotice :message="page.props.errors.auth || form.errors.token" />
        <ValidatedForm @submit="submit" @validating="form.clearErrors()" @invalid="form.setError($event)" :aria-busy="form.processing">
            <div class="field"><label for="email">Email tài khoản</label><div class="input-wrap" :class="{ 'input-wrap--error': form.errors.email }"><PhEnvelope :size="20" class="input-icon" aria-hidden="true" /><input id="email" v-model="form.email" type="email" name="email" autocomplete="email" required maxlength="255" :aria-invalid="!!form.errors.email" :aria-describedby="form.errors.email ? 'email-error' : undefined" /></div><p v-if="form.errors.email" id="email-error" class="field-error">{{ form.errors.email }} <Link href="/forgot-password" class="text-link">Yêu cầu liên kết mới</Link></p></div>
            <div class="field"><label for="password">Mật khẩu mới</label><PasswordInput id="password" v-model="form.password" autocomplete="new-password" :error="form.errors.password" :minlength="12" describedby="password-hint" placeholder="Tạo mật khẩu mới" /><p v-if="form.errors.password" id="password-error" class="field-error">{{ form.errors.password }}</p><p v-else id="password-hint" class="field-hint">Từ 12 đến 255 ký tự.</p></div>
            <div class="field"><label for="password_confirmation">Xác nhận mật khẩu mới</label><PasswordInput id="password_confirmation" v-model="form.password_confirmation" autocomplete="new-password" :error="form.errors.password_confirmation" :minlength="12" placeholder="Nhập lại mật khẩu mới" /><p v-if="form.errors.password_confirmation" id="password_confirmation-error" class="field-error">{{ form.errors.password_confirmation }}</p></div>
            <button type="submit" class="button button--primary" :disabled="form.processing"><PhCircleNotch v-if="form.processing" class="spin" :size="20" aria-hidden="true" />{{ form.processing ? 'Đang cập nhật…' : 'Lưu mật khẩu mới' }}</button>
        </ValidatedForm>
    </section>
</template>
