import type { PurchaseLine, PurchasePlan } from '../purchase-plans';

export const purchaseProducts = [
    { id: 'product-1', label: 'Su su loại 1', sku: 'RAU-001' },
    { id: 'product-2', label: 'Cà rốt Đà Lạt', sku: 'RAU-002' },
    { id: 'product-3', label: 'Bắp cải trắng', sku: 'RAU-003' },
    { id: 'product-4', label: 'Khoai tây vàng', sku: 'CU-001' },
    { id: 'product-5', label: 'Cải thảo Đà Lạt', sku: 'RAU-004' },
    { id: 'product-6', label: 'Hành tây tím', sku: 'CU-002' },
];
export const purchaseSuppliers = [
    { id: 'supplier-1', label: 'HTX Rau Sạch Lâm Đồng' },
    { id: 'supplier-2', label: 'Vựa Đà Lạt Xanh' },
    { id: 'supplier-3', label: 'Nông trại Đức Trọng' },
];

// Local review fixture. Quantities are integer grams; no inventory is written.
export const purchaseSites = ['Sạp 1 · Khu A', 'Sạp 2 · Khu A', 'Sạp 3 · Khu B', 'Sạp 4 · Khu C', 'Sạp 5 · Khu D', 'Sạp 6 · Khu D'].map((label, index) => ({ id: String(index + 1), label }));
type Seed = Omit<PurchasePlan, 'lines' | 'salesFreightClosed' | 'costFreightClosed' | 'deliveryDate'> & { supplier: string; planned: number; received: number | null };
const seedRows: Seed[] = [
    { code: 'KH-0512-06', detail: 'Kế hoạch nháp · 05/12', supplier: 'HTX Rau Sạch Lâm Đồng', siteId: '2', siteLabel: 'Sạp 2 · Khu A', planned: 180000, received: null, status: 'draft' },
    { code: 'PN-0512-05', detail: 'Lần giao: LG-0512-A2', supplier: 'Vựa Đà Lạt Xanh', siteId: '1', siteLabel: 'Sạp 1 · Khu A', planned: 150000, received: 150000, status: 'confirmed', direct: true },
    { code: 'PN-0312-01', detail: 'Lần giao: LG-0312-A1', supplier: 'Vựa Đà Lạt Xanh', siteId: '1', siteLabel: 'Sạp 1 · Khu A', planned: 100000, received: 96000, status: 'short' },
    { code: 'PN-0512-04', detail: 'Lần giao: LG-0512-B1', supplier: 'Nông trại Đức Trọng', siteId: '3', siteLabel: 'Sạp 3 · Khu B', planned: 120000, received: 0, status: 'waiting' },
    { code: 'KH-0512-07', detail: 'Kế hoạch nháp · 05/12', supplier: 'Nông trại Đức Trọng', siteId: '3', siteLabel: 'Sạp 3 · Khu B', planned: 90000, received: null, status: 'draft' },
    ...[150000, 130000, 130000].map((planned,index): Seed => ({ code: `PN-0512-${String(8 + index).padStart(2, '0')}`, detail: `Lần giao: LG-0512-C${index + 1}`, supplier: ['HTX Rau Sạch Lâm Đồng', 'Vựa Đà Lạt Xanh', 'Nông trại Đức Trọng'][index]!, siteId: String(index + 2), siteLabel: ['Sạp 2 · Khu A', 'Sạp 3 · Khu B', 'Sạp 4 · Khu C'][index]!, planned, received: 0, status: 'waiting' })),
    ...[100000, 85000, 110000, 145000, 90000, 125000].map((planned,index): Seed => ({ code: `PN-0412-${String(index + 1).padStart(2, '0')}`, detail: `Lần giao: LG-0412-${index + 1}`, supplier: index % 2 ? 'Nông trại Đức Trọng' : 'HTX Rau Sạch Lâm Đồng', siteId: String(index % 4 + 1), siteLabel: ['Sạp 1 · Khu A', 'Sạp 2 · Khu A', 'Sạp 3 · Khu B', 'Sạp 4 · Khu C'][index % 4]!, planned, received: planned, status: 'confirmed', direct: index === 0 })),
];

const freightStates = [[false, false], [false, true], [true, false], [false, false], [false, false], [true, false], [false, true], [false, false], [true, true], [true, true], [true, false], [false, true], [true, true], [true, true]] as const;
const generatedPlans: PurchasePlan[] = seedRows.map(({ supplier, planned, received, ...row },index) => {
    const firstSupplier = purchaseSuppliers.find(item => item.label === supplier)!;
    const quantities = [Math.floor(planned * 40 / 100), Math.floor(planned * 35 / 100)];
    quantities.push(planned - quantities[0]! - quantities[1]!);
    const dayMonth = row.code.split('-')[1]!;
    return { ...row, deliveryDate: `2026-${dayMonth.slice(2, 4)}-${dayMonth.slice(0, 2)}`, salesFreightClosed: freightStates[index]![0], costFreightClosed: freightStates[index]![1], lines: quantities.map((quantity,line) => {
        const product = purchaseProducts[(index + line) % purchaseProducts.length]!;
        const vendor = line === 0 ? firstSupplier : purchaseSuppliers[(purchaseSuppliers.indexOf(firstSupplier) + line) % purchaseSuppliers.length]!;
        const actual = received === null ? null : received === 0 ? 0 : quantity - (line === 1 ? planned - received : 0);
        return { id: `${row.code}-${line}`, productId: product.id, productName: product.label, sku: product.sku, supplierId: vendor.id, supplierName: vendor.label, planned: quantity, received: actual, salesFreightClosed: index === 1 ? line < 2 : freightStates[index]![0], costFreightClosed: index === 2 ? line === 0 : freightStates[index]![1] };
    }) };
});

// Match the approved list/detail examples instead of giving every document
// the same three products. These remain isolated, disposable UI fixtures.
function sourceLine(code: string, productIndex: number, supplierIndex: number, planned: number, received: number | null, cost: string | null, sale: string | null): PurchaseLine {
    const product = purchaseProducts[productIndex]!;
    const supplier = purchaseSuppliers[supplierIndex]!;
    return { id: `${code}-${productIndex}`, productId: product.id, productName: product.label, sku: product.sku,
        supplierId: supplier.id, supplierName: supplier.label, planned, received, costPrice: cost, salePrice: sale,
        costFreightClosed: cost !== null, salesFreightClosed: sale !== null };
}
const sourceLines: Record<string, PurchaseLine[]> = {
    'KH-0512-06': [sourceLine('KH-0512-06', 0, 0, 100000, null, null, null), sourceLine('KH-0512-06', 1, 2, 80000, null, null, null)],
    'PN-0512-05': [sourceLine('PN-0512-05', 0, 1, 90000, 90000, '9000.0000', '15000.0000'), sourceLine('PN-0512-05', 1, 2, 60000, 60000, '14000.0000', null)],
    'PN-0312-01': [sourceLine('PN-0312-01', 0, 1, 60000, 56000, null, '15000.0000'), sourceLine('PN-0312-01', 1, 2, 40000, 40000, '14000.0000', '19000.0000')],
    'PN-0512-04': [sourceLine('PN-0512-04', 0, 2, 70000, 0, null, null), sourceLine('PN-0512-04', 1, 1, 50000, 0, null, null)],
};
const receivedExample: PurchasePlan = {
    code: 'PN-0512-03', detail: 'Lần giao: LG-0512-C1', deliveryRef: 'LG-0512-C1', deliveryDate: '2026-12-05',
    siteId: '4', siteLabel: 'Sạp 4 · Khu C', status: 'confirmed', salesFreightClosed: true, costFreightClosed: true,
    lines: [sourceLine('PN-0512-03', 0, 1, 40000, 40000, '9000.0000', '15000.0000'), sourceLine('PN-0512-03', 1, 0, 40000, 40000, '14000.0000', '19000.0000'), sourceLine('PN-0512-03', 2, 2, 40000, 40000, '9500.0000', '13000.0000')],
};
const alignedPlans = generatedPlans.map(plan => plan.code === 'PN-0412-02' ? receivedExample : sourceLines[plan.code] ? { ...plan, lines: sourceLines[plan.code]! } : plan);
const firstPage = ['KH-0512-06', 'PN-0512-05', 'PN-0512-03', 'PN-0312-01', 'PN-0512-04'];
export const purchasePlans: PurchasePlan[] = [
    ...firstPage.map(code => alignedPlans.find(plan => plan.code === code)!),
    ...alignedPlans.filter(plan => !firstPage.includes(plan.code)),
];
