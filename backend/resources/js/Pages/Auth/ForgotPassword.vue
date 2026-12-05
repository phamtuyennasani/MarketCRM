<script setup lang="ts">
import { ref, watch } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { PhArrowLeft, PhArrowRight, PhCircleNotch, PhEnvelope, PhEnvelopeOpen } from '@phosphor-icons/vue';
import AuthLayout from '../../Layouts/AuthLayout.vue';
import FormNotice from '../../Components/FormNotice.vue';
import ValidatedForm from '../../Components/ValidatedForm.vue';

defineOptions({ layout: AuthLayout });
const props = defineProps<{ status?: string | null }>();
const confirmation = ref(false);
watch(() => props.status, (status) => { confirmation.value = !!status; }, { immediate: true });
const page = usePage();
const form = useForm({ email: '' });
let focusEmailAfterEnter = false;
function submit() { form.post('/forgot-password', { onSuccess: () => { confirmation.value = true; } }); }
function changeEmail() {
    focusEmailAfterEnter = true;
    confirmation.value = false;
    form.clearErrors();
}
function focusRequestEmail(element: Element) {
    if (!focusEmailAfterEnter) return;
    focusEmailAfterEnter = false;
    element.querySelector<HTMLInputElement>('#email')?.focus({ preventScroll: true });
}
</script>

<template>
    <Head title="Quên mật khẩu" />
    <section class="auth-form" aria-labelledby="forgot-title">
        <Link href="/login" class="back-link"><PhArrowLeft :size="18" aria-hidden="true" /> Quay lại đăng nhập</Link>
        <Transition name="auth-state" mode="out-in" @after-enter="focusRequestEmail">
            <div v-if="!confirmation" key="request">
                <div class="form-heading"><span class="form-symbol"><PhEnvelope :size="27" aria-hidden="true" /></span><h1 id="forgot-title">Quên mật khẩu?</h1><p>Nhập email của tài khoản. Chúng tôi sẽ gửi cho bạn liên kết để đặt lại mật khẩu.</p></div>
                <FormNotice :message="page.props.errors.auth" />
                <ValidatedForm @submit="submit" @validating="form.clearErrors()" @invalid="form.setError($event)" :aria-busy="form.processing">
                    <div class="field"><label for="email">Email tài khoản</label><div class="input-wrap" :class="{ 'input-wrap--error': form.errors.email }"><PhEnvelope :size="20" class="input-icon" aria-hidden="true" /><input id="email" v-model="form.email" type="email" name="email" autocomplete="email" autocapitalize="none" spellcheck="false" placeholder="tenban@congty.vn" maxlength="255" required :aria-invalid="!!form.errors.email" :aria-describedby="form.errors.email ? 'email-error' : undefined" /></div><p v-if="form.errors.email" id="email-error" class="field-error">{{ form.errors.email }}</p></div>
                    <button type="submit" class="button button--primary" :disabled="form.processing"><PhCircleNotch v-if="form.processing" class="spin" :size="20" aria-hidden="true" /><span>{{ form.processing ? 'Đang gửi yêu cầu…' : 'Gửi liên kết đặt lại' }}</span><PhArrowRight v-if="!form.processing" :size="20" aria-hidden="true" /></button>
                </ValidatedForm>
                <p class="form-support">Không nhớ email? <span>Liên hệ quản trị viên để được hỗ trợ.</span></p>
            </div>
            <div v-else key="confirmation" class="confirmation" role="status">
                <span class="form-symbol"><PhEnvelopeOpen :size="30" aria-hidden="true" /></span>
                <h1 id="forgot-title">Kiểm tra hộp thư</h1>
                <p>{{ status }}</p>
                <FormNotice :message="page.props.errors.auth || form.errors.email" />
                <button type="button" class="button button--primary" :disabled="form.processing" @click="submit"><PhCircleNotch v-if="form.processing" class="spin" :size="20" aria-hidden="true" />{{ form.processing ? 'Đang gửi yêu cầu…' : 'Gửi lại liên kết' }}</button>
                <button type="button" class="button button--secondary" @click="changeEmail">Dùng email khác</button>
            </div>
        </Transition>
    </section>
</template>
