import { customerSites, type Customer, type CustomerAccount, type CustomerMovement } from '../customers';

const profile = (id: string, code: string, name: string, phone: string, creditLimit: number | null, address = '', notes = ''): Customer => ({ id, code, name, phone, creditLimit, address, notes, kind: 'wholesale', active: true, version: 1 });
export const customers: Customer[] = [
    profile('customer-1', 'KH-0001', 'Bếp KCN Bình Dương', '0918 452 810', 15000000),
    profile('customer-2', 'KH-0002', 'Chị Lan · Bà Chiểu', '0903 771 204', 12000000),
    profile('customer-3', 'KH-0003', 'Nhà hàng Sen Hồng', '0982 119 550', 10000000),
    profile('customer-108', 'KH-0108', 'Chị Lan (Quán Cơm 88)', '0908112244', 4800000, '124 Lê Văn Việt, Q.9', 'Thường lấy hàng lúc 05:00 sáng.'),
    profile('customer-42', 'KH-0042', 'Chị Lan', '0908112233', 5000000),
    ...['Bếp ăn An Phú', 'Quán Bún Cô Mai', 'Vựa Rau Thanh Bình', 'Nhà hàng Hương Việt', 'Bếp trường Hoa Mai', 'Quán Cơm Thuận Phát', 'Quán Phở Anh Tuấn', 'Bếp ăn Tân Bình', 'Nhà hàng Sông Xanh', 'Quán Chay An Nhiên', 'Quán Lẩu Minh Anh', 'Bếp ăn Hòa Bình', 'Quán Cơm Gia Đình'].map((name, index) => profile(`customer-${index + 6}`, `KH-${String(index + 6).padStart(4, '0')}`, name, `090700${String(index + 1).padStart(4, '0')}`, 5000000)),
];
const account = (customerId: string, siteId: string, opening: number, purchases = 0, paidAtSale = 0, collected = 0, returnOffset = 0, creditOrders = 0): CustomerAccount => ({ customerId, siteId, initialized: true, opening, purchases, paidAtSale, collected, returnOffset, adjustment: 0, creditOrders });
const known: CustomerAccount[] = [
    account('customer-1', '1', 8500000, 3200000, 1200000, 1500000, 0, 2), account('customer-1', '2', 4000000, 2000000, 800000, 0, 0, 2),
    account('customer-2', '1', 5000000, 1800000, 200000, 1000000, 150000, 2), account('customer-2', '3', 3000000),
    account('customer-3', '2', 3600000, 1000000, 500000, 600000, 0, 1), account('customer-3', '4', 1600000),
    account('customer-108', '1', 3450000, 1800000, 0, 1000000, 0, 1), account('customer-108', '2', 0),
    account('customer-42', '1', 2500000, 700000, 0, 800000, 0, 1),
    account('customer-6', '2', 2100000, 500000, 0, 800000, 0, 1), account('customer-7', '3', 1950000, 350000, 0, 700000, 0, 1),
    ...[1500000, 1400000, 1300000, 1200000, 1100000, 1000000, 900000, 800000, 700000, 600000, 350000].map((balance, index) => account(`customer-${index + 8}`, String(index % 6 + 1), balance)),
];
export const customerAccounts: CustomerAccount[] = customers.flatMap(customer => customerSites.map(site => known.find(row => row.customerId === customer.id && row.siteId === site.id) ?? { customerId: customer.id, siteId: site.id, initialized: false }));
export const customerMovements: CustomerMovement[] = [
    { id: 'movement-108-1', customerId: 'customer-108', siteId: '1', document: 'DB-0412-12', label: 'Bán ghi nợ', amount: 1800000 },
    { id: 'movement-108-2', customerId: 'customer-108', siteId: '1', document: 'PT-0412-05', label: 'Thu nợ', amount: -1000000 },
    { id: 'movement-1-1', customerId: 'customer-1', siteId: '1', document: 'DB-DEMO-001', label: 'Mua hàng', amount: 3200000 },
    { id: 'movement-1-2', customerId: 'customer-1', siteId: '1', document: 'PT-DEMO-001', label: 'Thu lúc mua', amount: -1200000 },
    { id: 'movement-1-3', customerId: 'customer-1', siteId: '1', document: 'PT-DEMO-002', label: 'Thu nợ', amount: -1500000 },
    { id: 'movement-1-4', customerId: 'customer-1', siteId: '2', document: 'DB-DEMO-002', label: 'Mua hàng', amount: 2000000 },
    { id: 'movement-1-5', customerId: 'customer-1', siteId: '2', document: 'PT-DEMO-003', label: 'Thu lúc mua', amount: -800000 },
];
