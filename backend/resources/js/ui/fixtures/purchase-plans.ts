import type { PurchasePlan } from '../purchase-plans';

// Local review fixture. Quantities are integer grams; no inventory is written.
export const purchasePlans: PurchasePlan[] = [
    { code: 'KH-0512-06', detail: 'Kế hoạch nháp · 05/12', supplier: 'HTX Rau Sạch Lâm Đồng', siteId: '2', siteLabel: 'Sạp 2 · Khu A', planned: 180000, received: null, status: 'draft' },
    { code: 'PN-0512-05', detail: 'Lần giao: LG-0512-A2', supplier: 'Vựa Đà Lạt Xanh', siteId: '1', siteLabel: 'Sạp 1 · Khu A', planned: 150000, received: 150000, status: 'confirmed', direct: true },
    { code: 'PN-0312-01', detail: 'Lần giao: LG-0312-A1', supplier: 'Vựa Đà Lạt Xanh', siteId: '1', siteLabel: 'Sạp 1 · Khu A', planned: 100000, received: 96000, status: 'short' },
    { code: 'PN-0512-04', detail: 'Lần giao: LG-0512-B1', supplier: 'Nông trại Đức Trọng', siteId: '3', siteLabel: 'Sạp 3 · Khu B', planned: 120000, received: 0, status: 'waiting' },
    { code: 'KH-0512-07', detail: 'Kế hoạch nháp · 05/12', supplier: 'Nông trại Đức Trọng', siteId: '3', siteLabel: 'Sạp 3 · Khu B', planned: 90000, received: null, status: 'draft' },
    ...[150000, 130000, 130000].map((planned,index): PurchasePlan => ({ code: `PN-0512-${String(8 + index).padStart(2, '0')}`, detail: `Lần giao: LG-0512-C${index + 1}`, supplier: ['HTX Rau Sạch Lâm Đồng', 'Vựa Đà Lạt Xanh', 'Nông trại Đức Trọng'][index]!, siteId: String(index + 2), siteLabel: ['Sạp 2 · Khu A', 'Sạp 3 · Khu B', 'Sạp 4 · Khu C'][index]!, planned, received: 0, status: 'waiting' })),
    ...[100000, 85000, 110000, 145000, 90000, 125000].map((planned,index): PurchasePlan => ({ code: `PN-0412-${String(index + 1).padStart(2, '0')}`, detail: `Lần giao: LG-0412-${index + 1}`, supplier: index % 2 ? 'Nông trại Đức Trọng' : 'HTX Rau Sạch Lâm Đồng', siteId: String(index % 4 + 1), siteLabel: ['Sạp 1 · Khu A', 'Sạp 2 · Khu A', 'Sạp 3 · Khu B', 'Sạp 4 · Khu C'][index % 4]!, planned, received: planned, status: 'confirmed', direct: index === 0 })),
];
