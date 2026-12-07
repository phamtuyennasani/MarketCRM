<script setup lang="ts">
import { onUnmounted, ref } from 'vue';
import { productImageUrl } from '../product-images';
import { validateProductImageMeta, validateProductImageBytes, validateProductImageDimensions } from '../products';
import { notify } from '../state';
const props = defineProps<{ id: string; image: string | null; fileName: string; name?: string; removable?: boolean }>();
const emit = defineEmits<{ change: [image: string | null, name: string]; busy: [value: boolean] }>();
const fileInput = ref<HTMLInputElement>(), loading = ref(false);
let sequence = 0, reader: FileReader | null = null;
onUnmounted(() => { sequence++; reader?.abort(); });
async function changed(event: Event) {
    const input = event.target as HTMLInputElement, file = input.files?.[0]; if (!file) return;
    const current = ++sequence; loading.value = true; emit('busy', true);
    try {
        validateProductImageMeta(file.type, file.size);
        validateProductImageBytes(file.type, new Uint8Array(await file.arrayBuffer()));
        const bitmap = await createImageBitmap(file);
        try { validateProductImageDimensions(bitmap.width, bitmap.height); } finally { bitmap.close(); }
        const value = await new Promise<string>((resolve, reject) => { reader = new FileReader(); reader.onload = () => resolve(String(reader!.result)); reader.onerror = () => reject(new Error('Không đọc được ảnh. Vui lòng chọn lại.')); reader.onabort = () => reject(new Error('Đã hủy đọc ảnh.')); reader.readAsDataURL(file); });
        if (current === sequence) emit('change', value, file.name);
    } catch (error) { if (current === sequence) { notify(error instanceof Error ? error.message : 'Không đọc được ảnh.', 'error'); fileInput.value?.focus(); } }
    finally { input.value = ''; if (current === sequence) { loading.value = false; emit('busy', false); } }
}
function remove() { sequence++; reader?.abort(); loading.value = false; emit('busy', false); emit('change', null, ''); }
</script>
<template>
    <div class="pc-image-field" :class="{ 'pc-image-field--editable': removable }" :aria-busy="loading">
        <div class="pc-image-info"><div class="pc-image-preview"><img v-if="productImageUrl(image)" :src="productImageUrl(image)" :alt="name || 'Xem trước ảnh sản phẩm'" /><span v-else class="material-symbols-outlined" aria-hidden="true">image</span></div><div><strong>{{ removable ? 'Ảnh sản phẩm' : image ? fileName : 'Chưa chọn ảnh sản phẩm' }}</strong><p>{{ removable ? 'JPG/PNG/WebP tối đa 2MB' : 'Định dạng JPG, PNG hoặc WebP · Tối đa 2MB' }}</p><small v-if="loading">Đang xử lý ảnh…</small></div></div>
        <div class="pc-image-actions"><input :id="id" ref="fileInput" class="ui-sr-only" type="file" accept="image/jpeg,image/png,image/webp" :aria-label="removable ? 'Tải ảnh hoặc thay ảnh sản phẩm' : 'Chọn hình sản phẩm'" :disabled="loading" @change="changed" /><button class="pw-button" :class="{ 'pw-button--primary': removable }" type="button" :disabled="loading" @click="fileInput?.click()"><span class="material-symbols-outlined" aria-hidden="true">upload</span>{{ removable ? 'Tải ảnh / Thay ảnh' : 'Chọn hình' }}</button><button v-if="removable" type="button" class="pw-button pc-button--danger" :disabled="!image || loading" @click="remove"><span class="material-symbols-outlined" aria-hidden="true">hide_image</span>Bỏ ảnh</button></div>
    </div>
</template>
