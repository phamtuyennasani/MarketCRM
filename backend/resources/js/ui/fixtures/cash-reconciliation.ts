import type { CashActor, CashCount, CashDeposit, CashReceipt } from '../cash-reconciliation';
export const cashActor: CashActor = { id: 'owner-1', name: 'Chú Tư', sites: ['1', '2', '3', '4', '5', '6'], approveCount: true, confirmDeposit: true, cancelDeposit: true };
export const cashCounts: CashCount[] = [
    { code: 'KQ-0512-03', siteId: '3', counter: 'Thu Hà', submittedAt: '2026-12-05T08:15:00+07:00', businessDate: '2026-12-04', book: 8650000, denominations: [{ value: 500000, pieces: 10 }, { value: 200000, pieces: 12 }, { value: 100000, pieces: 10 }, { value: 50000, pieces: 4 }], explanation: 'Thiếu 50.000đ tiền lẻ thối khách đầu giờ, đang kiểm tra lại cuống phiếu thu.', status: 'pending', version: 1 },
    { code: 'KQ-0512-02', siteId: '4', counter: 'Quốc Bảo', submittedAt: '2026-12-05T07:50:00+07:00', businessDate: '2026-12-04', book: 8900000, denominations: [{ value: 500000, pieces: 16 }, { value: 100000, pieces: 9 }], explanation: 'Đã đối chiếu đủ tiền mặt tại sạp.', status: 'approved', version: 2, decision: { action: 'approve', note: 'Khớp sổ quỹ.', actor: 'Chú Tư', at: '2026-12-05T08:00:00+07:00' } },
    { code: 'KQ-0512-01', siteId: '1', counter: 'Minh Tuấn', submittedAt: '2026-12-05T07:40:00+07:00', businessDate: '2026-12-04', book: 9000000, denominations: [{ value: 500000, pieces: 18 }], explanation: 'Khớp số dư sổ quỹ.', status: 'approved', version: 2, decision: { action: 'approve', note: '', actor: 'Chú Tư', at: '2026-12-05T07:55:00+07:00' } },
];
export const cashDeposits: CashDeposit[] = [
    { code: 'PN-0512-01', siteId: '1', businessDate: '2026-12-04', shiftOpen: true, payer: 'Bé Hai · Thu ngân', recipientId: 'owner-1', recipient: 'Chú Tư · Chủ chợ', expected: 10000000, suggestedActual: 8000000, cancelAllowed: true, version: 1, status: 'pending' },
    { code: 'PN-0512-02', siteId: '2', businessDate: '2026-12-04', shiftOpen: false, payer: 'Anh Ba · Tổ trưởng', recipientId: 'accountant-1', recipient: 'Cô Sáu · Kế toán', expected: 6500000, suggestedActual: 6500000, cancelAllowed: false, version: 1, status: 'pending' },
    { code: 'NT-0512-04', siteId: '4', businessDate: '2026-12-04', shiftOpen: true, payer: 'Quốc Bảo', recipientId: 'owner-1', recipient: 'Chú Tư · Chủ chợ', expected: 8900000, suggestedActual: 8900000, cancelAllowed: true, version: 1, status: 'pending' },
    { code: 'NP-0512-04', siteId: '2', businessDate: '2026-12-04', shiftOpen: true, payer: 'Hoàng Nam', recipientId: 'owner-1', recipient: 'Chú Tư · Chủ chợ', expected: 6000000, suggestedActual: 6000000, cancelAllowed: true, version: 1, status: 'pending' },
];
const receipt = (code: string, siteId: string, time: string, type: CashReceipt['type'], title: string, author: string, amount: number, note = ''): CashReceipt => ({ code, siteId, at: `2026-12-05T${time}:00+07:00`, businessDate: '2026-12-04', type, title, author, amount, note });
export const cashReceipts: CashReceipt[] = [
    receipt('PT-0512-12', '1', '06:40', 'debt', 'Thu nợ Chị Lan', 'Minh Tuấn (POS)', 1800000),
    receipt('PC-0512-01', '1', '06:15', 'refund', 'Chi hoàn trả hàng · Chị Lan', 'Minh Tuấn', 20000, 'Đợt 1 (20.000đ / 50.000đ phải hoàn)'),
    receipt('BH-0512-41', '2', '05:55', 'sale', 'Thu bán hàng (12 đơn tiền mặt)', 'Hoàng Nam (POS)', 4650000),
    ...[1000000, 800000, 750000, 650000, 600000, 500000, 300000].map((amount, index) => receipt(`PT-DEMO-${String(index + 1).padStart(3, '0')}`, String(index % 6 + 1), `05:${String(50 - index).padStart(2, '0')}`, 'debt', `Thu nợ khách sỉ ${index + 1}`, 'Nhân viên sạp (POS)', amount)),
    ...[4000000, 4000000, 3500000, 3500000, 3200000, 3100000, 3000000, 2900000, 2800000, 2700000, 2600000, 2500000, 2000000, 1750000].map((amount, index) => receipt(`BH-DEMO-${String(index + 1).padStart(3, '0')}`, String(index % 6 + 1), `04:${String(50 - index).padStart(2, '0')}`, 'sale', 'Thu bán hàng tại sạp', 'Nhân viên sạp (POS)', amount)),
];
export const cashRefundCase = { code: 'TH-0512-01', payable: 50000, paid: 20000 };
