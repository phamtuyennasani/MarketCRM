import { moneyOf as M } from '../sales';
import type { DebtWorld, DebtActor } from '../debt-ledger';

export const debtActor: DebtActor = { name: 'Chú Tư', sites: ['1','2','3','4','5','6'], opening: true, adjust: true };
export function debtFixture(): DebtWorld {
    return {
        accounts: [
            { id: 'lan-1', customerId: 'customer-42', name: 'Chị Lan', siteId: '1', initialized: true, opening: M(4450000), debt: M(4250000), limit: M(20000000), overdue: 0, version: 1 },
            { id: 'bep-2', customerId: 'customer-1', name: 'Bếp KCN', siteId: '2', initialized: true, opening: M(12800000), debt: M(12800000), limit: null, overdue: 3, version: 1 },
            { id: 'chu-nam-1', customerId: 'receipt-chu-nam', name: 'Chú Năm Bún Bò', siteId: '1', initialized: false, opening: null, debt: null, limit: null, overdue: 0, version: 1 },
            { id: 'co-ba-1', customerId: 'receipt-co-ba', name: 'Quán Ăn Cô Ba', siteId: '1', initialized: false, opening: null, debt: null, limit: null, overdue: 0, version: 1 },
        ],
        sites: Array.from({ length: 6 }, (_,i) => ({ id: String(i+1), ready: true, finance: true, cashOpen: i < 2, keeper: i === 0 ? 'Minh Tuấn' : 'Hoàng Nam', frozen: i === 0 ? 'DB-0412-S1' : null, basis: i === 0 ? 'Ca kho #118 đã chốt' : null, version: 1 })),
        events: [
            { code: 'ND-0412-08', accountId: 'lan-1', kind: 'opening', label: 'Khởi tạo nợ đầu', before: M(0), amount: M(4450000), after: M(4450000), at: '2026-12-04T16:00:00+07:00', by: 'Chú Tư', source: 'DB-0412-S1', note: 'Đối chiếu sổ tay trước khi chuyển sang quản lý tiền.' },
            { code: 'DH-0512-18', accountId: 'lan-1', kind: 'sale', label: 'Ghi nợ đơn bán sỉ (Su su + Cà rốt)', before: M(4450000), amount: M(1450000), after: M(5900000), at: '2026-12-05T05:45:00+07:00', by: 'Minh Tuấn', note: 'Dữ liệu minh họa theo frame Sổ nợ.' },
            { code: 'PT-0512-08', accountId: 'lan-1', kind: 'collection', label: 'Thu nợ tiền mặt tại quầy Sạp 1', before: M(5900000), amount: M(-1500000), after: M(4400000), at: '2026-12-05T06:05:00+07:00', by: 'Minh Tuấn', note: '' },
            { code: 'TH-0512-01', accountId: 'lan-1', kind: 'return', label: 'Tự động cấn nợ từ phiếu trả hàng', before: M(4400000), amount: M(-150000), after: M(4250000), at: '2026-12-05T06:15:00+07:00', by: 'Hệ thống', note: '' },
        ],
    };
}
export type FundMovement = { code: string; kind: 'sale'|'receipt'|'refund'|'deposit'|'correction'|'prior'; label: string; at: string; amount: string; before: string | null; after: string | null; source?: string };
export type FundView = { id: string; label: string; siteId: string | null; channel: 'cash'|'bank'; state: 'open'|'closed'|'counting'; keeper: string; opening: string | null; balance: string | null; movements: FundMovement[] };
export const fundFixture: FundView[] = [
    { id: 'cash-1', label: 'Tiền mặt quầy · Sạp 1', siteId: '1', channel: 'cash', state: 'open', keeper: 'Minh Tuấn giữ két', opening: M(5000000), balance: M(14230000), movements: [
        { code: 'PC-0512-01', kind: 'refund', label: 'Chi hoàn trả hàng Chị Lan', at: '2026-12-05T06:15:00+07:00', amount: M(-20000), before: M(14250000), after: M(14230000), source: 'TH-0512-01' },
        { code: 'PT-0512-08', kind: 'receipt', label: 'Thu nợ khách sỉ Chị Lan', at: '2026-12-05T06:05:00+07:00', amount: M(1500000), before: M(12750000), after: M(14250000) },
        { code: 'DH-0512-18', kind: 'sale', label: 'Thu tiền mặt đơn bán Chị Lan', at: '2026-12-05T05:45:00+07:00', amount: M(1000000), before: M(11750000), after: M(12750000) },
        { code: 'NT-0512-01', kind: 'deposit', label: 'Nộp tiền mặt về chủ chợ', at: '2026-12-05T04:30:00+07:00', amount: M(-18000000), before: M(29750000), after: M(11750000) },
        { code: 'TONG-DEMO-TRUOC-0430', kind: 'prior', label: 'Tổng phát sinh trước 04:30 · Dữ liệu minh họa', at: '2026-12-05T04:00:00+07:00', amount: M(24750000), before: M(5000000), after: M(29750000) },
    ] },
    { id: 'cash-2', label: 'Tiền mặt quầy · Sạp 2', siteId: '2', channel: 'cash', state: 'open', keeper: 'Hoàng Nam giữ két', opening: M(11420000), balance: M(11420000), movements: [] },
    { id: 'bank-owner-1', label: 'Tài khoản Vietcombank · Chủ chợ', siteId: null, channel: 'bank', state: 'open', keeper: 'Nhận chuyển khoản khách sỉ toàn chợ', opening: M(28900000), balance: M(28900000), movements: [] },
    ...[8000000,5000000,4000000,4200000].map((amount,i): FundView => ({ id: `cash-${i+3}`, label: `Tiền mặt quầy · Sạp ${i+3}`, siteId: String(i+3), channel: 'cash', state: 'open', keeper: 'Số dư mẫu đã xác minh', opening: M(amount), balance: M(amount), movements: [] })),
    { id: 'bank-owner-2', label: 'Tài khoản ngân hàng thứ 2 · Chủ chợ', siteId: null, channel: 'bank', state: 'open', keeper: 'Số dư đã xác minh 0đ', opening: M(0), balance: M(0), movements: [] },
];
