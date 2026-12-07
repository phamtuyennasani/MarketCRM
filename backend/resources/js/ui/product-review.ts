import { computed, ref } from 'vue';
import { products, productSuppliers } from './fixtures/products';
import { createProduct, saveProduct, type ProductDraft } from './products';
export const productRecords = ref(structuredClone(products));
export const productOptions = computed(() => productRecords.value.map(product => ({ id: product.id, label: product.name, sku: product.code, keywords: product.code, disabled: !product.active })));
export const activeProductOptions = computed(() => productOptions.value.filter(product => !product.disabled));
export function createProductReview(draft: ProductDraft) { const result = createProduct(productRecords.value, draft, productSuppliers); productRecords.value = result.rows; return result.product; }
export function saveProductReview(id: string, version: number, draft: ProductDraft) { productRecords.value = saveProduct(productRecords.value, id, version, draft, productSuppliers); }
