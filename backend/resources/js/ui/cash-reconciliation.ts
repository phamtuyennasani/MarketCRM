export type CashActor = { id: string; name: string; sites: readonly string[]; approveCount: boolean; confirmDeposit: boolean; cancelDeposit: boolean };
export type CashCountAction = 'approve' | 'return' | 'cancel';
export type CashCount = {
    code: string; siteId: string; counter: string; submittedAt: string; businessDate: string; book: number;
    denominations: { value: number; pieces: number }[]; explanation: string; version: number;
    status: 'pending' | 'approved' | 'returned' | 'cancelled';
    decision?: { action: CashCountAction; note: string; actor: string; at: string };
};
export type CashDeposit = {
    code: string; siteId: string; businessDate: string; shiftOpen: boolean; payer: string; recipientId: string; recipient: string;
    expected: number; suggestedActual: number; cancelAllowed: boolean; version: number; status: 'pending' | 'confirmed' | 'cancelled';
    actual?: number; notDelivered?: number; note?: string; decidedBy?: string; decidedAt?: string;
};
export type CashReceipt = { code: string; siteId: string; at: string; businessDate: string; type: 'sale' | 'debt' | 'refund'; title: string; author: string; amount: number; note: string };
export const cashSites = [
    { id: '1', label: 'Sạp 1 · Khu A' }, { id: '2', label: 'Sạp 2 · Khu A' }, { id: '3', label: 'Sạp 3 · Khu B' },
    { id: '4', label: 'Sạp 4 · Khu C' }, { id: '5', label: 'Sạp 5 · Khu D' }, { id: '6', label: 'Sạp 6 · Khu D' },
];
export const cashMoney = (amount: number) => new Intl.NumberFormat('vi-VN').format(amount) + 'đ';
export const cashInput = (amount: number) => new Intl.NumberFormat('vi-VN').format(amount);
export const cashSignedMoney = (amount: number) => (amount > 0 ? '+' : amount < 0 ? '−' : '') + cashMoney(Math.abs(amount));
export function cashDate(value: string) { return value.split('-').reverse().join('/'); }
export function cashTime(value: string) { const date = new Date(value); return new Intl.DateTimeFormat('vi-VN', { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit', timeZone: 'Asia/Ho_Chi_Minh' }).format(date); }
export class CashFieldError extends Error { field: string; constructor(field: string, message: string) { super(message); this.field = field; } }
export function parseCashAmount(value: string): number {
    const input = value.trim().replace(/\s*đ$/i, '');
    if (!/^(?:0|[1-9]\d{0,14}|[1-9]\d{0,2}(?:\.\d{3}){1,4})$/.test(input)) throw new CashFieldError('actual', 'Vui lòng nhập số đồng nguyên không âm, dùng dấu chấm để tách hàng nghìn.');
    const amount = Number(input.replaceAll('.', ''));
    if (!Number.isSafeInteger(amount)) throw new CashFieldError('actual', 'Số tiền vượt giới hạn hiển thị chính xác.');
    return amount;
}
export function cashCountTotal(row: CashCount) { return row.denominations.reduce((sum, item) => sum + item.value * item.pieces, 0); }
export function cashCountDifference(row: CashCount) { return cashCountTotal(row) - row.book; }
export const cashCountStatus = (status: CashCount['status']) => ({ pending: 'Chờ duyệt', approved: 'Đã duyệt', returned: 'Trả đếm lại', cancelled: 'Đã hủy' })[status];
export const cashDepositStatus = (status: CashDeposit['status']) => ({ pending: 'Chờ xác nhận', confirmed: 'Đã xác nhận', cancelled: 'Đã hủy' })[status];
export function canReviewCount(row: CashCount, actor: CashActor) { return actor.approveCount && actor.sites.includes(row.siteId) && row.status === 'pending'; }
export function depositBlock(row: CashDeposit, actor: CashActor): string {
    if (!actor.sites.includes(row.siteId)) return 'Phiếu ngoài phạm vi sạp được xem.';
    if (!actor.confirmDeposit || row.recipientId !== actor.id) return 'Chỉ xem: bạn không phải người nhận được chỉ định hoặc chưa có quyền xác nhận.';
    if (row.status !== 'pending') return 'Phiếu không còn ở trạng thái Chờ xác nhận.';
    if (!row.shiftOpen) return 'Ca gốc đã chốt/đóng, chặn xác nhận nộp tiền mới.';
    return '';
}
export function canCancelDeposit(row: CashDeposit, actor: CashActor) { return actor.cancelDeposit && row.cancelAllowed && actor.sites.includes(row.siteId) && row.status === 'pending'; }
export function cashSnapshot<T extends CashCount | CashDeposit>(row: T) { return JSON.stringify(row); }
function checkedNote(note: string, required: boolean) { const value = note.trim(); if (required && !value) throw new CashFieldError('note', 'Vui lòng nhập lý do và căn cứ cho quyết định này.'); if (value.length > 1000) throw new CashFieldError('note', 'Lý do và căn cứ tối đa 1.000 ký tự.'); return value; }
function unchanged<T extends CashCount | CashDeposit>(row: T | undefined, snapshot: string): T {
    if (!row) throw new CashFieldError('version', 'Không tìm thấy chứng từ đang xem.');
    if (cashSnapshot(row) !== snapshot) throw new CashFieldError('version', 'Dữ liệu đã thay đổi. Tải lại chứng từ trước khi xác nhận.');
    return row;
}
export function decideCashCount(rows: readonly CashCount[], code: string, snapshot: string, action: CashCountAction, note: string, actor: CashActor, at: string) {
    const row = unchanged(rows.find(item => item.code === code), snapshot);
    if (!canReviewCount(row, actor)) throw new CashFieldError('permission', 'Phiếu không còn chờ duyệt hoặc bạn không có quyền quyết định tại sạp này.');
    if (!['approve', 'return', 'cancel'].includes(action)) throw new CashFieldError('action', 'Quyết định không hợp lệ.');
    const reason = checkedNote(note, action !== 'approve');
    return rows.map(item => item.code === code ? { ...item, status: ({ approve: 'approved', return: 'returned', cancel: 'cancelled' } as const)[action], version: item.version + 1, decision: { action, note: reason, actor: actor.name, at } } : item);
}
export function confirmCashDeposit(rows: readonly CashDeposit[], code: string, snapshot: string, input: { actual: string; verifiedNotDelivered: boolean; note: string }, actor: CashActor, at: string) {
    const row = unchanged(rows.find(item => item.code === code), snapshot);
    const block = depositBlock(row, actor); if (block) throw new CashFieldError('permission', block);
    const actual = parseCashAmount(input.actual);
    if (actual > row.expected) throw new CashFieldError('actual', 'Tiền thực nhận không được lớn hơn số tiền dự kiến trên phiếu.');
    const notDelivered = row.expected - actual;
    if (notDelivered > 0 && !input.verifiedNotDelivered) throw new CashFieldError('verified', 'Vui lòng xác nhận phần tiền còn lại thực sự chưa được giao.');
    const note = checkedNote(input.note, notDelivered > 0);
    return rows.map(item => item.code === code ? { ...item, status: 'confirmed' as const, actual, notDelivered, note, decidedBy: actor.name, decidedAt: at, version: item.version + 1 } : item);
}
export function cancelCashDeposit(rows: readonly CashDeposit[], code: string, snapshot: string, verifiedNotDelivered: boolean, note: string, actor: CashActor, at: string) {
    const row = unchanged(rows.find(item => item.code === code), snapshot);
    if (!canCancelDeposit(row, actor)) throw new CashFieldError('permission', 'Chỉ được hủy phiếu Chờ xác nhận trong quyền, không hủy phiếu đã nhận hoặc đã hủy.');
    if (!verifiedNotDelivered) throw new CashFieldError('verified', 'Vui lòng xác minh toàn bộ tiền trên phiếu thực sự chưa được giao.');
    const reason = checkedNote(note, true);
    return rows.map(item => item.code === code ? { ...item, status: 'cancelled' as const, note: reason, decidedBy: actor.name, decidedAt: at, version: item.version + 1 } : item);
}
export function cashOverview(receipts: readonly CashReceipt[], counts: readonly CashCount[], deposits: readonly CashDeposit[], actor: CashActor) {
    const visible = receipts.filter(row => actor.sites.includes(row.siteId));
    const sum = (type: CashReceipt['type']) => visible.filter(row => row.type === type).reduce((total, row) => total + row.amount, 0);
    return { sales: sum('sale'), debt: sum('debt'), debtReceipts: visible.filter(row => row.type === 'debt').length, refunds: sum('refund'), counts: counts.filter(row => canReviewCount(row, actor)).length, deposits: deposits.filter(row => !depositBlock(row, actor)).length };
}
