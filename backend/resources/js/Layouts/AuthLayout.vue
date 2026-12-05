<script setup lang="ts">
import { PhStorefront, PhShieldCheck } from '@phosphor-icons/vue';
import { usePage } from '@inertiajs/vue3';
import { watch } from 'vue';
import ThemeSelect from '../Components/ThemeSelect.vue';

const page = usePage();
let focusAfterNavigation = false;
watch(() => page.component, () => { focusAfterNavigation = true; });
function focusPageHeading(element: Element) {
    if (!focusAfterNavigation) return;
    focusAfterNavigation = false;
    const heading = element.querySelector<HTMLElement>('h1');
    heading?.setAttribute('tabindex', '-1');
    heading?.focus({ preventScroll: true });
}
</script>

<template>
    <div class="auth-layout">
        <div class="auth-backdrop" aria-hidden="true"><img src="/images/auth-market.webp" alt="" /></div>
        <aside class="auth-story" aria-label="Chợ Đầu Mối CRM">
            <img class="auth-story__image" src="/images/auth-market.webp" alt="Rau củ tươi tại chợ đầu mối lúc sáng sớm" fetchpriority="high" />
            <div class="auth-story__shade" />
            <div class="brand brand--on-image">
                <span class="brand__mark"><PhStorefront :size="27" weight="bold" aria-hidden="true" /></span>
                <div><strong>Chợ Đầu Mối CRM</strong><span>Quản trị & vận hành</span></div>
            </div>
            <div class="auth-story__content">
                <p class="auth-story__eyebrow">TỪ NHỊP CHỢ ĐẾN TỪNG CON SỐ</p>
                <h2>Nắm nhịp chợ.<br />Vững từng quyết định.</h2>
                <p>Kho hàng, doanh thu và công nợ.<br />Một góc nhìn rõ ràng cho mỗi ngày.</p>
                <div class="auth-story__note"><PhShieldCheck :size="23" aria-hidden="true" /><span>Dữ liệu đúng phạm vi.<br />Mỗi thao tác gắn với tài khoản của bạn.</span></div>
            </div>
        </aside>

        <div class="auth-main">
            <header class="auth-header">
                <div class="brand brand--mobile"><span class="brand__mark"><PhStorefront :size="23" weight="bold" aria-hidden="true" /></span><strong>Chợ Đầu Mối CRM</strong></div>
                <ThemeSelect />
            </header>
            <main id="main-content" class="auth-content">
                <Transition name="auth-page" mode="out-in" appear @after-enter="focusPageHeading">
                    <div :key="page.component" class="auth-page"><slot /></div>
                </Transition>
            </main>
            <footer class="auth-footer"><PhShieldCheck :size="16" aria-hidden="true" /> Cổng quản trị dành cho tài khoản được cấp quyền</footer>
        </div>
    </div>
</template>
