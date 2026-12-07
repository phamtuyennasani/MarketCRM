import type { InventoryActor, InventoryAdjustment, InventoryLot, StockMovement, StockStatus } from '../inventory';
export const inventoryActor: InventoryActor = { name: 'Chú Tư (Admin)', sites: ['1', '2', '3', '4', '5', '6'], adjust: true, readySites: ['1', '2', '4', '5', '6'] };
const names = ['Su su loại 1', 'Cà rốt Đà Lạt', 'Bắp cải trắng', 'Khoai tây vàng', 'Cải thảo Đà Lạt'];
type Seed = [string, number, string, StockStatus, number];
const seeds: Seed[] = [
    ['1', 1, 'SS-041226-001', 'SELLABLE', 102000], ['1', 1, 'SS-041226-002', 'SELLABLE', 100500],
    ['2', 2, 'CR-041226-001', 'SELLABLE', 140000], ['2', 2, 'CR-041226-002', 'HOLD', 22500], ['2', 2, 'CR-041226-003', 'SELLABLE', 100000],
    ['3', 3, 'BC-041226-001', 'SELLABLE', 80000], ['3', 3, 'BC-041226-002', 'SELLABLE', 64000],
    ['4', 4, 'KT-041226-001', 'SELLABLE', 210000], ['4', 4, 'KT-041226-002', 'HOLD', 15000],
    ['1', 5, 'LOT-CT-01', 'SELLABLE', 114000], ['2', 1, 'SS-041226-003', 'SELLABLE', 110000],
    ['3', 2, 'CR-041226-004', 'SELLABLE', 140000], ['4', 3, 'BC-041226-003', 'SELLABLE', 105000],
    ['5', 4, 'KT-041226-003', 'SELLABLE', 95000], ['5', 1, 'SS-041226-004', 'SELLABLE', 120000],
    ['6', 2, 'CR-041226-005', 'SELLABLE', 145000], ['6', 3, 'BC-041226-004', 'SELLABLE', 134500],
];
const seedDocument = (code: string, lot: string, before: number, delta: number, at: string, reference = ''): InventoryAdjustment => {
    const seed = seeds.find(row => row[2] === lot)!;
    return { code, siteId: seed[0], productId: 'product-' + seed[1], product: names[seed[1] - 1]!, status: seed[3], at, actor: 'Chú Tư (Admin)', reason: delta < 0 ? 'Hàng hư hỏng / loại bỏ từ hàng tạm giữ' : 'Sai sót cân nhập ban đầu (cần căn cứ)', evidence: 'Biên bản kiểm tra tại sạp ' + seed[0], note: code === 'DC-0512-03' ? 'Loại bỏ 4,5 kg cà rốt dập úng từ lô HOLD CR-041226-002. Đính kèm ảnh biên bản kiểm tra tại Sạp 2.' : reference ? 'Phiếu bù tham chiếu: đối chiếu lại cân thực tế và biên bản, bổ sung 4,5 kg.' : 'Đối chiếu phiếu cân và kiểm tra lượng tồn tại sạp.', reference, lines: [{ lot, before, delta, after: before + delta }] };
};
export const inventoryHistory: InventoryAdjustment[] = [seedDocument('DC-0512-03', 'CR-041226-002', 22500, -4500, '2026-12-05T07:40:00+07:00'), seedDocument('DC-0412-02', 'SS-041226-001', 100000, 2000, '2026-12-04T19:20:00+07:00'), seedDocument('DC-0512-04', 'CR-041226-002', 18000, 4500, '2026-12-05T08:00:00+07:00', 'DC-0512-03'), ...seeds.slice(10, 16).map((row, i) => seedDocument('DC-0412-' + String(i + 10), row[2], row[4] - 500, 500, '2026-12-04T18:00:00+07:00'))];
export const inventoryMovements: StockMovement[] = [
    ...inventoryHistory.flatMap(doc => doc.lines.map((line, i): StockMovement => ({ id: doc.code + ':' + i, lot: line.lot, kind: 'adjusted', delta: line.delta, at: doc.at, reference: doc.code, description: doc.note }))),
    { id: 'ct-in', lot: 'LOT-CT-01', kind: 'received', delta: 50000, at: '2026-12-04T10:00:00+07:00', reference: 'PN-0412-01', description: 'Nhận hàng nhà cung cấp' },
    { id: 'ct-sale', lot: 'LOT-CT-01', kind: 'sold', delta: -40000, at: '2026-12-04T14:00:00+07:00', reference: '8 đơn bán', description: 'Xuất bán trong khoảng' },
    { id: 'ct-return', lot: 'LOT-CT-01', kind: 'returned', delta: 5000, at: '2026-12-04T15:00:00+07:00', reference: 'TH-0412-02', description: 'Khách trả hàng bán được' },
    { id: 'ct-loss', lot: 'LOT-CT-01', kind: 'lost', delta: -3000, at: '2026-12-04T16:00:00+07:00', reference: 'HH-0412-01', description: 'Hao hụt' },
    { id: 'ct-count', lot: 'LOT-CT-01', kind: 'counted', delta: 2000, at: '2026-12-04T19:00:00+07:00', reference: 'KK-0412-S1', description: 'Điều chỉnh kiểm kê' },
    { id: 'cr-sale', lot: 'CR-041226-001', kind: 'sold', delta: -60000, at: '2026-12-05T06:20:00+07:00', reference: 'Đơn bán Sạp 2', description: 'Xuất bán 60 kg' },
    { id: 'cr-hold', lot: 'CR-041226-002', kind: 'returned', delta: 22500, at: '2026-12-05T05:10:00+07:00', reference: 'TH-0512-01', description: 'Trả hàng nhập HOLD' },
];
export const inventoryLots: InventoryLot[] = seeds.map(([siteId, product, code, status, quantity]) => ({ code, siteId, productId: 'product-' + product, product: names[product - 1]!, status, quantity, receivedOn: '2026-12-04', version: 1, before: quantity - inventoryMovements.filter(row => row.lot === code).reduce((sum, row) => sum + row.delta, 0), from: '2026-12-04T00:00:00+07:00', asOf: code === 'LOT-CT-01' ? '2026-12-04T20:00:00+07:00' : '2026-12-05T08:30:00+07:00' }));
