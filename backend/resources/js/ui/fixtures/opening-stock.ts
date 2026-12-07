import type { OpeningDocument, OpeningSite, OpeningActor } from '../opening-stock';
export const openingActor: OpeningActor = { name: 'Chú Tư (Admin)', sites: ['1', '2', '3', '4', '5', '6'], manage: true };
export const openingSites: OpeningSite[] = ['Sạp 1 · Khu A', 'Sạp 2 · Khu A', 'Sạp 3 · Khu B', 'Sạp 4 · Khu C', 'Sạp 5 · Khu D', 'Sạp 6 · Khu D'].map((label, i) => ({ id: String(i + 1), label, ready: ![4, 5].includes(i + 1) }));
export const openingProducts = [{ id: 'product-5', label: 'Cải thảo Đà Lạt' }, { id: 'product-2', label: 'Cà rốt Đà Lạt' }, { id: 'product-4', label: 'Khoai tây vàng' }, { id: 'product-1', label: 'Su su loại 1' }, { id: 'product-3', label: 'Bắp cải trắng' }];
export const openingDocuments: OpeningDocument[] = [
    { id: 'opening-4', code: 'TD-SAP4-01', siteId: '4', at: '2026-12-04T06:00', note: 'Kiểm đếm đầu ngày trước khi mở bán', version: 1, status: 'draft', lines: [
        { id: 'opening-4-line-1', lot: 'LOT-CT-01', productId: 'product-5', product: 'Cải thảo Đà Lạt', status: 'SELLABLE', quantity: 550000, cost: '12000.0000', supplier: 'HTX Lâm Đồng', receivedAt: '2026-12-03T05:00', fifoAt: '2026-12-03T05:00', costDue: '2026-12-05', fifoReason: 'Hàng nhập hôm qua', note: '' },
        { id: 'opening-4-line-2', lot: 'LOT-CR-02', productId: 'product-2', product: 'Cà rốt Đà Lạt', status: 'SELLABLE', quantity: 450000, cost: null, supplier: 'Vựa Đức Trọng', receivedAt: '2026-12-04T04:30', fifoAt: '2026-12-04T04:30', costDue: '', fifoReason: 'Hàng mới về', note: '' },
        { id: 'opening-4-line-3', lot: 'LOT-KT-03', productId: 'product-4', product: 'Khoai tây vàng', status: 'HOLD', quantity: 250000, cost: '18500.0000', supplier: '', receivedAt: '', fifoAt: '2026-12-02T06:00', costDue: '', fifoReason: 'Tạm giữ phân loại, ước tính theo biên bản', note: '' },
    ] },
    { id: 'opening-5', code: 'TD-SAP5-01', siteId: '5', at: '2026-12-04T06:00', note: 'Kiểm đếm sạp rỗng', version: 1, status: 'draft', lines: [] },
    { id: 'opening-1', code: 'TD-SAP1-01', siteId: '1', at: '2026-12-03T06:00', note: 'Sạp đã hoàn tất tồn đầu', version: 2, status: 'posted', lines: [], counted: 0, postedAt: '2026-12-03T06:15:00+07:00', postedBy: 'Chú Tư (Admin)' },
];
