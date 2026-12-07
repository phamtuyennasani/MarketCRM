<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import UiSelect from '../components/UiSelect.vue';
import ProductImageField from '../components/ProductImageField.vue';
import { productRecords, saveProductReview } from '../product-review';
import { blankProduct, filterProducts, productDraft, ProductFieldError } from '../products';
import { notify } from '../state';
const route = useRoute();
const selectedId = computed(() => String(route.params.id ?? ''));
const selected = computed(() => productRecords.value.find(product => product.id === selectedId.value));
const query = ref(''), category = ref('all'), page = ref(1), pageSize = 8;
const categories = computed(() => [{ id: 'all', label: 'Tất cả nhóm hàng' }, ...[...new Set(productRecords.value.flatMap(product => product.category ? [product.category] : []))].sort((a, b) => a.localeCompare(b, 'vi')).map(label => ({ id: 'category:' + label, label }))]);
const filtered = computed(() => filterProducts(productRecords.value, query.value, 'all', category.value === 'all' ? null : category.value.slice(9)));
const rows = computed(() => filtered.value.slice((page.value - 1) * pageSize, page.value * pageSize));
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / pageSize)));
const draft = ref(blankProduct()), status = ref('active'), version = ref(0), saved = ref(''), error = ref(''), field = ref(''), imageBusy = ref(false);
const statusOptions = [{ id: 'active', label: 'Hoạt động' }, { id: 'inactive', label: 'Ngừng hoạt động' }];
const stale = computed(() => !!selected.value && selected.value.version !== version.value);
const dirty = computed(() => JSON.stringify({ ...draft.value, active: status.value === 'active' }) !== saved.value);
function load() {
    if (!selected.value) { draft.value = blankProduct(); version.value = 0; return; }
    draft.value = productDraft(selected.value); status.value = selected.value.active ? 'active' : 'inactive'; version.value = selected.value.version;
    saved.value = JSON.stringify(draft.value); error.value = ''; field.value = '';
}
watch(selectedId, load, { immediate: true });
watch([query, category], () => { page.value = 1; });
watch(pages, value => { if (page.value > value) page.value = value; });
async function save() {
    if (imageBusy.value || !selected.value) return;
    try { saveProductReview(selectedId.value, version.value, { ...draft.value, active: status.value === 'active' }); load(); notify('Đã lưu sản phẩm trong phiên minh họa.'); }
    catch (value) { error.value = value instanceof Error ? value.message : 'Không thể lưu sản phẩm.'; field.value = value instanceof ProductFieldError ? value.field : 'name'; notify(error.value, 'error'); await nextTick(); document.getElementById(field.value === 'version' ? 'product-reload' : `product-edit-${field.value}`)?.focus(); }
}
</script>
<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main product-catalog">
        <div class="pc-heading dash-reveal"><div><h1>Danh mục Sản phẩm</h1><p>Quản lý sản phẩm theo đơn vị kg và nhóm hàng. Quản lý thông tin sản phẩm và hình ảnh hiển thị.</p></div><div class="pc-heading-actions"><RouterLink class="pw-button" :to="{ name: 'ST-005' }"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Danh sách sản phẩm</RouterLink><RouterLink class="pw-button pw-button--primary" :to="{ name: 'ST-092' }"><span class="material-symbols-outlined" aria-hidden="true">add</span>Thêm sản phẩm</RouterLink></div></div>
        <div class="pc-notice dash-reveal dash-delay-1" :class="{ 'pc-notice--stale': stale }" :role="stale ? 'alert' : 'note'"><p><strong>{{ stale ? 'Dữ liệu đã thay đổi:' : 'Lỗi lưu / Dữ liệu đã thay đổi:' }}</strong> {{ stale ? 'Sản phẩm vừa được cập nhật. Tải lại dữ liệu mới nhất trước khi lưu để tránh ghi đè.' : 'Nếu có người khác vừa cập nhật bản ghi này, hệ thống chặn ghi đè và yêu cầu tải lại dữ liệu mới nhất.' }}</p><button v-if="stale" id="product-reload" class="pw-button" type="button" @click="load">Tải lại dữ liệu</button><span v-else class="pc-badge">Không xóa cứng · Lưu trữ bằng Trạng thái</span></div>
        <div class="pc-details-grid dash-reveal dash-delay-2"><section class="pc-card" aria-label="Danh mục chọn sản phẩm"><div class="pc-detail-toolbar"><input v-model="query" class="pc-input" type="search" placeholder="Tìm mã hoặc tên sản phẩm..." aria-label="Tìm mã hoặc tên sản phẩm" /><UiSelect id="product-category-filter" v-model="category" :options="categories" label="Lọc nhóm hàng" floating /></div><div class="pc-detail-table-wrap" role="region" aria-label="Danh mục sản phẩm, có thể cuộn ngang" tabindex="0"><table class="pc-table pc-detail-table"><thead><tr><th scope="col">Sản phẩm</th><th scope="col">Nhóm hàng</th><th scope="col">Đơn vị</th><th scope="col">Trạng thái</th></tr></thead><tbody><tr v-for="product in rows" :key="product.id" :class="{ 'pc-highlight': product.id === selectedId }"><th scope="row"><RouterLink :to="{ name: 'ST-020', params: { id: product.id } }" :aria-current="product.id === selectedId ? 'true' : undefined"><strong>{{ product.code }}</strong> · {{ product.name }}</RouterLink></th><td>{{ product.category || '—' }}</td><td>kg</td><td><span class="pc-badge" :class="{ 'pc-badge--active': product.active }">{{ product.active ? 'Hoạt động' : 'Ngừng hoạt động' }}</span></td></tr><tr v-if="!rows.length"><td colspan="4" class="pc-empty">Không có sản phẩm phù hợp.</td></tr></tbody></table></div><nav v-if="pages > 1" class="pc-pagination" aria-label="Phân trang danh mục sản phẩm"><p>{{ page }} / {{ pages }}</p><div><button class="pw-button" type="button" :disabled="page <= 1" @click="page--">Trước</button><button class="pw-button" type="button" :disabled="page >= pages" @click="page++">Sau</button></div></nav></section>
            <form v-if="selected" class="pc-card pc-edit-form" novalidate @submit.prevent="save"><h2>Chi tiết &amp; Sửa Sản phẩm</h2><p v-if="error" id="product-edit-error" class="ui-sr-only">{{ error }}</p><div class="pc-form-grid"><div class="pc-field"><label for="product-edit-code">Mã sản phẩm *</label><input id="product-edit-code" v-model="draft.code" class="pc-input" maxlength="80" :aria-invalid="field === 'code' || undefined" :aria-describedby="error ? 'product-edit-error' : undefined" /></div><div class="pc-field"><label for="product-edit-name">Tên sản phẩm *</label><input id="product-edit-name" v-model="draft.name" class="pc-input" maxlength="160" :aria-invalid="field === 'name' || undefined" :aria-describedby="error ? 'product-edit-error' : undefined" /></div><div class="pc-field"><label for="product-edit-category">Nhóm hàng (tùy chọn, tối đa 100 ký tự)</label><input id="product-edit-category" v-model="draft.category" class="pc-input" maxlength="100" placeholder="Ví dụ: Củ quả, Rau ăn lá..." :aria-invalid="field === 'category' || undefined" :aria-describedby="error ? 'product-edit-error' : undefined" /></div><div class="pc-field"><label for="product-edit-unit">Đơn vị tính *</label><input id="product-edit-unit" class="pc-input" value="kg" readonly /></div></div><div class="pc-field"><label for="product-edit-status">Trạng thái *</label><UiSelect id="product-edit-status" v-model="status" :options="statusOptions" label="Trạng thái sản phẩm" floating /></div><ProductImageField :key="selectedId" id="product-edit-image" :image="draft.image" :file-name="draft.imageName" :name="draft.name" removable @change="(image, name) => { draft.image = image; draft.imageName = name; }" @busy="imageBusy = $event" /><footer><button type="button" class="pw-button" :disabled="imageBusy" @click="load"><span class="material-symbols-outlined" aria-hidden="true">close</span>Hủy</button><button type="submit" class="pw-button pw-button--primary" :disabled="imageBusy || !dirty || stale"><span class="material-symbols-outlined" aria-hidden="true">save</span>Lưu sản phẩm</button></footer></form>
            <section v-else class="pc-card pc-selection-empty" role="status"><span class="material-symbols-outlined" aria-hidden="true">inventory_2</span><h2>{{ selectedId ? 'Không tìm thấy sản phẩm' : 'Chọn sản phẩm để xem chi tiết' }}</h2><p>{{ selectedId ? 'Mã định danh này không có trong phiên hiện tại. Chọn một sản phẩm ở danh sách bên trái.' : 'Chọn đúng sản phẩm ở danh sách bên trái để xem và chỉnh sửa.' }}</p></section>
        </div><p class="pc-demo">Phiên giao diện minh họa · Chưa ghi dữ liệu vào hệ thống.</p>
    </main>
</template>
