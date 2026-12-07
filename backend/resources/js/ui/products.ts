export type Product = { id: string; code: string; name: string; category: string | null; active: boolean; unit: 'kg'; image: string | null; imageName: string; defaultSupplierId: string | null; received: number; sold: number; lost: number; version: number };
export type ProductDraft = Pick<Product, 'code' | 'name' | 'active' | 'image' | 'imageName'> & { category: string; defaultSupplierId: string };
export class ProductFieldError extends Error { constructor(public field: string, message: string) { super(message); } }
export const blankProduct = (): ProductDraft => ({ code: '', name: '', category: '', active: true, image: null, imageName: '', defaultSupplierId: '' });
export function productDraft(product: Product): ProductDraft { return { code: product.code, name: product.name, category: product.category ?? '', active: product.active, image: product.image, imageName: product.imageName, defaultSupplierId: product.defaultSupplierId ?? '' }; }
export function productSearch(value: string) { return value.toLocaleLowerCase('vi').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replaceAll('đ', 'd'); }
export function filterProducts(rows: readonly Product[], query: string, status = 'all', category: string | null = null) {
    const term = productSearch(query.trim());
    return rows.filter(row => productSearch(`${row.code} ${row.name}`).includes(term) && (status === 'all' || row.active === (status === 'active')) && (category === null || row.category === category));
}
export function productSummary(rows: readonly Product[]) {
    return rows.reduce((total, row) => ({ active: total.active + Number(row.active), received: total.received + row.received, sold: total.sold + row.sold, lost: total.lost + row.lost }), { active: 0, received: 0, sold: 0, lost: 0 });
}
function validatedProduct(rows: readonly Product[], draft: ProductDraft, suppliers: readonly { id: string }[], id?: string, requireSupplier = false) {
    const code = draft.code.trim().toUpperCase(), name = draft.name.trim(), category = draft.category.trim();
    if (!name || name.length > 160) throw new ProductFieldError('name', 'Tên sản phẩm bắt buộc, tối đa 160 ký tự.');
    if (!/^[A-Z0-9][A-Z0-9_.-]{0,79}$/.test(code)) throw new ProductFieldError('code', 'Mã sản phẩm bắt buộc, tối đa 80 ký tự, chỉ gồm chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.');
    if (rows.some(row => row.id !== id && row.code.toUpperCase() === code)) throw new ProductFieldError('code', 'Mã sản phẩm đã tồn tại.');
    if (category.length > 100) throw new ProductFieldError('category', 'Nhóm hàng tối đa 100 ký tự.');
    if ((requireSupplier || draft.defaultSupplierId) && !suppliers.some(supplier => supplier.id === draft.defaultSupplierId)) throw new ProductFieldError('supplier', 'Vui lòng chọn nhà cung cấp hợp lệ.');
    if (draft.image !== null && !/^(?:asset:product-[1-4]|data:image\/(?:jpeg|png|webp);base64,[A-Za-z0-9+/]+=*)$/.test(draft.image)) throw new ProductFieldError('image', 'Ảnh sản phẩm không hợp lệ. Vui lòng chọn lại ảnh.');
    return { code, name, category: category || null, active: !!draft.active, image: draft.image, imageName: draft.image ? draft.imageName : '', defaultSupplierId: draft.defaultSupplierId || null };
}
export function createProduct(rows: readonly Product[], draft: ProductDraft, suppliers: readonly { id: string }[]) {
    const values = validatedProduct(rows, draft, suppliers, undefined, true);
    let sequence = 1; while (rows.some(row => row.id === `product-demo-${sequence}`)) sequence++;
    const product: Product = { ...values, id: `product-demo-${sequence}`, unit: 'kg', received: 0, sold: 0, lost: 0, version: 1 };
    return { rows: [product, ...rows], product };
}
export function saveProduct(rows: readonly Product[], id: string, version: number, draft: ProductDraft, suppliers: readonly { id: string }[]) {
    const current = rows.find(row => row.id === id);
    if (!current) throw new ProductFieldError('version', 'Không tìm thấy sản phẩm.');
    if (current.version !== version) throw new ProductFieldError('version', 'Dữ liệu đã thay đổi. Tải lại sản phẩm trước khi lưu.');
    const values = validatedProduct(rows, draft, suppliers, id);
    return rows.map(row => row.id === id ? { ...row, ...values, version: row.version + 1 } : row);
}
export function validateProductImageMeta(type: string, size: number) {
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(type)) throw new ProductFieldError('image', 'Chỉ chọn ảnh JPG, PNG hoặc WebP.');
    if (!Number.isSafeInteger(size) || size <= 0 || size > 2 * 1024 * 1024) throw new ProductFieldError('image', 'Ảnh phải lớn hơn 0 và không vượt quá 2MB.');
}
export function validateProductImageBytes(type: string, bytes: Uint8Array) {
    const jpeg = bytes.length >= 3 && bytes[0] === 255 && bytes[1] === 216 && bytes[2] === 255;
    const png = [137, 80, 78, 71, 13, 10, 26, 10].every((value, index) => bytes[index] === value);
    const webp = bytes.length >= 12 && String.fromCharCode(...bytes.slice(0, 4)) === 'RIFF' && String.fromCharCode(...bytes.slice(8, 12)) === 'WEBP';
    if (!(type === 'image/jpeg' && jpeg || type === 'image/png' && png || type === 'image/webp' && webp)) throw new ProductFieldError('image', 'Nội dung tệp không khớp định dạng ảnh.');
}
export function validateProductImageDimensions(width: number, height: number) { if (![width, height].every(value => Number.isInteger(value) && value > 0 && value <= 6000)) throw new ProductFieldError('image', 'Kích thước ảnh tối đa 6000 × 6000 pixel.'); }
