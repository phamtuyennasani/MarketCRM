<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { purchasePlans } from '../fixtures/purchase-plans';
import { purchaseDetails, purchaseReceiptStatus } from '../purchase-plans';

const route = useRoute();
const details = computed(() => purchaseDetails(purchasePlans, String(route.params.code ?? '')));
const quantity = (grams: number | null) => grams === null ? '—' : new Intl.NumberFormat('vi-VN', { minimumFractionDigits: 3, maximumFractionDigits: 3 }).format(grams / 1000);
const status = computed(() => details.value ? purchaseReceiptStatus(details.value.plan) : 'new');
const statusLabel = computed(() => status.value === 'received' ? 'Đã nhận hàng' : 'Mới tạo');
</script>

<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main crm-purchase-detail">
        <div class="crm-purchases__heading dash-reveal">
            <div class="flex flex-col gap-xs"><h1 class="font-headline text-headline-lg text-on-surface">Chi tiết phiếu nhập<template v-if="details"> · {{ details.plan.code }}</template></h1><p class="font-body text-body-md text-on-surface-variant">Danh sách sản phẩm và nhà cung cấp trong phiếu.</p></div>
            <RouterLink :to="{ name: 'ST-002' }" class="crm-purchases__button"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Danh sách phiếu nhập</RouterLink>
        </div>
        <template v-if="details">
            <section class="crm-purchase-detail__overview dash-reveal dash-delay-1" aria-label="Thông tin phiếu nhập">
                <dl><div><dt>Mã phiếu</dt><dd>{{ details.plan.code }}</dd></div><div><dt>Sạp nhận</dt><dd>{{ details.plan.siteLabel }}</dd></div><div><dt>Lần giao / Kế hoạch</dt><dd>{{ details.plan.detail }}</dd></div><div><dt>Trạng thái</dt><dd><span class="crm-purchases__badge" :class="`crm-purchases__badge--${status}`">{{ statusLabel }}</span></dd></div></dl>
            </section>
            <section class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg flex flex-col gap-md dash-reveal dash-delay-2" aria-labelledby="purchase-products-title">
                <header class="crm-purchase-detail__table-heading"><h2 id="purchase-products-title" class="font-headline text-headline-md text-on-surface">Sản phẩm trong phiếu</h2><p class="font-body text-body-md text-on-surface-variant">{{ details.products }} sản phẩm · {{ details.suppliers.length }} nhà cung cấp · {{ details.isPlanned ? 'Số lượng dự kiến' : 'Số lượng thực nhận' }}</p></header>
                <div class="crm-purchases__table-scroll" role="region" aria-label="Danh sách sản phẩm trong phiếu, có thể cuộn ngang" tabindex="0">
                    <table class="crm-purchases__table crm-purchase-detail__table"><thead><tr><th scope="col">Tên sản phẩm</th><th scope="col" class="crm-purchases__numeric">Số lượng nhập</th><th scope="col">Nhà cung cấp</th><th scope="col" class="crm-purchases__numeric">Giá nhập</th><th scope="col" class="crm-purchases__numeric">Giá bán</th><th scope="col">Ghi chú</th></tr></thead>
                        <tbody><tr v-for="line in details.items" :key="line.id"><th scope="row"><strong>{{ line.productName }}</strong><small>{{ line.sku }}</small></th><td class="crm-purchases__numeric">{{ quantity(line.quantity) }}<template v-if="line.quantity !== null"> kg</template></td><td>{{ line.supplierName }}</td><td aria-label="Giá nhập chưa có"></td><td aria-label="Giá bán chưa có"></td><td class="crm-purchase-detail__notes">{{ line.notes }}</td></tr><tr v-if="!details.items.length"><td colspan="6" class="crm-purchases__empty">Phiếu chưa có sản phẩm.</td></tr></tbody>
                        <tfoot v-if="details.items.length"><tr><th scope="row">Tổng cộng</th><td class="crm-purchases__numeric">{{ quantity(details.quantity) }}<template v-if="details.quantity !== null"> kg</template></td><td colspan="4"></td></tr></tfoot>
                    </table>
                </div>
            </section>
        </template>
        <section v-else class="bg-surface-container-lowest border border-outline-variant rounded-md p-lg" role="status"><p class="font-body text-body-md text-on-surface-variant">{{ route.params.code ? 'Không tìm thấy phiếu nhập này trong dữ liệu đang xem.' : 'Chọn một phiếu từ danh sách để xem chi tiết.' }}</p></section>
    </main>
</template>
