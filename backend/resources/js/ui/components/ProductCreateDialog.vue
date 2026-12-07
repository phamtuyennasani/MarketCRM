<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import UiDialog from './UiDialog.vue';
import UiSelect from './UiSelect.vue';
import ProductImageField from './ProductImageField.vue';
import { blankProduct, ProductFieldError } from '../products';
import { createProductReview } from '../product-review';
import { productSuppliers } from '../fixtures/products';
import { notify } from '../state';
const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: []; created: [id: string] }>();
const draft = ref(blankProduct()), field = ref(''), error = ref(''), imageBusy = ref(false);
const status = ref('active'), statusOptions = [{ id: 'active', label: 'Đang bán' }, { id: 'inactive', label: 'Tạm ngưng' }];
watch(() => props.open, value => { if (value) { draft.value = blankProduct(); status.value = 'active'; error.value = ''; field.value = ''; imageBusy.value = false; } });
async function save() {
    if (imageBusy.value) return;
    try { const product = createProductReview({ ...draft.value, active: status.value === 'active' }); notify('Đã thêm sản phẩm trong phiên minh họa.'); emit('created', product.id); }
    catch (value) { error.value = value instanceof Error ? value.message : 'Không thể thêm sản phẩm.'; field.value = value instanceof ProductFieldError ? value.field : 'name'; notify(error.value, 'error'); await nextTick(); document.getElementById(`product-create-${field.value}`)?.focus(); }
}
</script>
<template>
    <UiDialog id="product-create-dialog" :open="open" title="Thêm sản phẩm mới" class="pc-create-dialog" @close="emit('close')">
        <template #heading="{ titleId }"><div class="pc-modal-heading"><span class="pc-modal-icon material-symbols-outlined" aria-hidden="true">add_box</span><div><h2 :id="titleId">Thêm sản phẩm mới</h2><p>Khai báo mặt hàng mới vào danh mục toàn chợ</p></div></div></template>
        <form v-if="open" novalidate class="pc-create-form" @submit.prevent="save"><p v-if="error" id="product-create-error" class="ui-sr-only">{{ error }}</p><div class="pc-form-grid"><div class="pc-field"><label for="product-create-name">Tên sản phẩm <span aria-hidden="true">*</span></label><input id="product-create-name" v-model="draft.name" class="pc-input" maxlength="160" placeholder="Ví dụ: Cải thảo Đà Lạt" autofocus :aria-invalid="field === 'name' || undefined" :aria-describedby="error ? 'product-create-error' : undefined" /></div><div class="pc-field"><label for="product-create-code">Mã sản phẩm <span aria-hidden="true">*</span></label><input id="product-create-code" v-model="draft.code" class="pc-input" maxlength="80" placeholder="Ví dụ: SP-CAITHAO-05" autocomplete="off" :aria-invalid="field === 'code' || undefined" :aria-describedby="error ? 'product-create-error' : undefined" /></div><div class="pc-field"><label for="product-create-supplier">Nhà cung cấp <span aria-hidden="true">*</span></label><UiSelect id="product-create-supplier" v-model="draft.defaultSupplierId" :options="productSuppliers" label="Nhà cung cấp" placeholder="Chọn nhà cung cấp" :invalid="field === 'supplier'" :described-by="error ? 'product-create-error' : undefined" /></div><div class="pc-field"><label for="product-create-status">Trạng thái <span aria-hidden="true">*</span></label><UiSelect id="product-create-status" v-model="status" :options="statusOptions" label="Trạng thái sản phẩm" /></div></div><div class="pc-field"><label for="product-create-image">Hình ảnh sản phẩm</label><ProductImageField id="product-create-image" :image="draft.image" :file-name="draft.imageName" :name="draft.name" @change="(image, name) => { draft.image = image; draft.imageName = name; }" @busy="imageBusy = $event" /></div><footer><button class="pw-button" type="button" @click="emit('close')">Hủy</button><button class="pw-button pw-button--primary" type="submit" :disabled="imageBusy"><span class="material-symbols-outlined" aria-hidden="true">save</span>Lưu sản phẩm</button></footer></form>
    </UiDialog>
</template>
