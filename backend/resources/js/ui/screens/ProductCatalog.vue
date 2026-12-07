<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import UiSelect from '../components/UiSelect.vue';
import ProductCreateDialog from '../components/ProductCreateDialog.vue';
import { productRecords } from '../product-review';
import { filterProducts, productSummary } from '../products';
import { productImageUrl } from '../product-images';
const route = useRoute(), router = useRouter();
const query = ref(''), status = ref('all'), page = ref(1), pageSize = 4;
const modalOpen = computed(() => route.name === 'ST-092');
const summary = computed(() => productSummary(productRecords.value));
const filtered = computed(() => filterProducts(productRecords.value, query.value, status.value));
const rows = computed(() => filtered.value.slice((page.value - 1) * pageSize, page.value * pageSize));
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / pageSize)));
const range = computed(() => filtered.value.length ? `${(page.value - 1) * pageSize + 1}–${Math.min(page.value * pageSize, filtered.value.length)}` : '0');
const statusOptions = [{ id: 'all', label: 'Tất cả trạng thái' }, { id: 'active', label: 'Đang bán' }, { id: 'inactive', label: 'Tạm ngưng' }];
const kg = (grams: number) => new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 }).format(grams / 1000);
const lossRate = computed(() => summary.value.received ? new Intl.NumberFormat('vi-VN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(summary.value.lost * 100 / summary.value.received) + '%' : 'Chưa có lượng nhập để tính tỷ lệ');
watch([query, status], () => { page.value = 1; });
watch(pages, value => { if (page.value > value) page.value = value; });
function closeCreate() { router.push({ name: 'ST-005' }); }
function created(id: string) { query.value = ''; status.value = 'all'; page.value = 1; router.push({ name: 'ST-005', query: { created: id } }); }
</script>
<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main product-catalog">
        <div class="pc-heading dash-reveal"><div><h1>Quản lý sản phẩm</h1><p>Danh mục sản phẩm, hình ảnh, trạng thái kinh doanh và tổng sản lượng đã nhập, đã bán, hao hụt. Giá vốn và giá bán dự kiến được gắn theo từng lô nhập.</p></div><RouterLink id="product-add" :to="{ name: 'ST-092' }" class="pw-button pw-button--primary"><span class="material-symbols-outlined" aria-hidden="true">add</span>Thêm sản phẩm</RouterLink></div>
        <section class="pc-kpis dash-reveal dash-delay-1" aria-label="Tổng hợp sản lượng toàn danh mục, không thay đổi theo bộ lọc bảng"><article><span>Mặt hàng đang bán</span><strong>{{ summary.active }} sản phẩm</strong><p>Áp dụng trên toàn bộ sạp</p></article><article><span>Tổng đã nhập</span><strong class="pc-primary">{{ kg(summary.received) }} kg</strong><p>Lũy kế nhận hàng từ NCC</p></article><article><span>Tổng đã bán</span><strong class="pc-secondary">{{ kg(summary.sold) }} kg</strong><p>Xuất bán FIFO tại các sạp</p></article><article><span>Tổng hao hụt</span><strong class="pc-error">{{ kg(summary.lost) }} kg</strong><p>{{ summary.received ? 'Tỷ lệ hao hụt: ' + lossRate : lossRate }}</p></article></section>
        <section class="pc-card dash-reveal dash-delay-2" aria-label="Danh sách sản phẩm và sản lượng"><div class="pc-toolbar"><div><label class="pc-search"><span class="material-symbols-outlined" aria-hidden="true">search</span><input v-model="query" type="search" placeholder="Tìm tên sản phẩm hoặc mã hàng..." aria-label="Tìm tên sản phẩm hoặc mã hàng" /></label><UiSelect id="product-status-filter" v-model="status" :options="statusOptions" label="Lọc trạng thái kinh doanh" floating /></div><RouterLink :to="{ name: 'ST-020' }" class="pw-button"><span class="material-symbols-outlined" aria-hidden="true">inventory_2</span>Chi tiết &amp; Form SP</RouterLink></div><div class="pc-table-wrap" role="region" aria-label="Sản lượng từng sản phẩm, có thể cuộn ngang" tabindex="0"><table class="pc-table pc-catalog-table"><thead><tr><th scope="col">Sản phẩm</th><th scope="col" class="pc-numeric">Tổng đã nhập</th><th scope="col" class="pc-numeric">Tổng đã bán</th><th scope="col" class="pc-numeric">Tổng hao hụt</th><th scope="col">Trạng thái</th><th scope="col" class="pc-numeric">Thao tác</th></tr></thead><tbody><tr v-for="product in rows" :key="product.id" :class="{ 'pc-highlight': route.query.created === product.id }"><th scope="row"><RouterLink class="pc-product-cell" :to="{ name: 'ST-020', params: { id: product.id } }"><img v-if="productImageUrl(product.image)" :src="productImageUrl(product.image)" :alt="product.name" /><span v-else class="pc-thumb material-symbols-outlined" aria-hidden="true">image</span><span><strong>{{ product.name }}</strong><small>{{ product.code }}</small></span></RouterLink></th><td class="pc-numeric">{{ kg(product.received) }} kg</td><td class="pc-numeric pc-secondary">{{ kg(product.sold) }} kg</td><td class="pc-numeric pc-error">{{ kg(product.lost) }} kg</td><td><span class="pc-badge" :class="{ 'pc-badge--active': product.active }">{{ product.active ? 'Đang bán' : 'Tạm ngưng' }}</span></td><td class="pc-numeric"><RouterLink :to="{ name: 'ST-020', params: { id: product.id } }" class="pw-button pc-edit-button" :aria-label="`Chỉnh sửa ${product.name}`"><span class="material-symbols-outlined" aria-hidden="true">edit</span>Chỉnh sửa</RouterLink></td></tr><tr v-if="!rows.length"><td colspan="6" class="pc-empty">Không có sản phẩm phù hợp với bộ lọc.</td></tr></tbody></table></div><footer class="pc-pagination"><p aria-live="polite">Hiển thị {{ range }} / {{ filtered.length }} sản phẩm</p><div><button class="pw-button" type="button" :disabled="page <= 1" @click="page--"><span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>Trước</button><button class="pw-button" type="button" :disabled="page >= pages" @click="page++">Sau<span class="material-symbols-outlined" aria-hidden="true">chevron_right</span></button></div></footer></section>
        <p class="pc-demo">Phiên giao diện minh họa · Chưa ghi dữ liệu vào hệ thống.</p><ProductCreateDialog :open="modalOpen" @close="closeCreate" @created="created" />
    </main>
</template>
