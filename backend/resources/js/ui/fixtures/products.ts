import type { Product } from '../products';
import { purchaseSuppliers } from './purchase-plans';
export const productSuppliers = [...purchaseSuppliers, { id: 'supplier-4', label: 'Vựa Rau Củ Lâm Đồng' }];
export const products: Product[] = [
    { id: 'product-1', code: 'SP-SUSU-01', name: 'Su su loại 1', category: 'Củ quả', active: true, unit: 'kg', image: 'asset:product-1', imageName: 'product_susu.jpg', defaultSupplierId: 'supplier-2', received: 1438000, sold: 820000, lost: 5500, version: 1 },
    { id: 'product-2', code: 'SP-CAROT-02', name: 'Cà rốt Đà Lạt', category: 'Củ quả', active: true, unit: 'kg', image: 'asset:product-2', imageName: 'product_carot.jpg', defaultSupplierId: 'supplier-3', received: 1087500, sold: 595500, lost: 7000, version: 1 },
    { id: 'product-3', code: 'SP-BAPCAI-03', name: 'Bắp cải trắng', category: 'Rau ăn lá', active: true, unit: 'kg', image: 'asset:product-3', imageName: 'product_bapcai.jpg', defaultSupplierId: 'supplier-2', received: 834000, sold: 440000, lost: 4000, version: 1 },
    { id: 'product-4', code: 'SP-KHOAI-04', name: 'Khoai tây vàng', category: 'Củ quả', active: true, unit: 'kg', image: 'asset:product-4', imageName: 'product_khoaitay.jpg', defaultSupplierId: 'supplier-4', received: 687000, sold: 330000, lost: 2000, version: 1 },
    { id: 'product-5', code: 'RAU-004', name: 'Cải thảo Đà Lạt', category: 'Rau ăn lá', active: false, unit: 'kg', image: null, imageName: '', defaultSupplierId: null, received: 0, sold: 0, lost: 0, version: 1 },
    { id: 'product-6', code: 'CU-002', name: 'Hành tây tím', category: 'Củ quả', active: false, unit: 'kg', image: null, imageName: '', defaultSupplierId: null, received: 0, sold: 0, lost: 0, version: 1 },
];
