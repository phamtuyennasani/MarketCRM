export type StockStatus = 'SELLABLE' | 'HOLD';
export type InventoryLot = { code: string; siteId: string; productId: string; product: string; status: StockStatus; quantity: number; receivedOn: string; version: number; before: number; from: string; asOf: string };
export type MovementKind = 'opening' | 'received' | 'sold' | 'sale_reversed' | 'returned' | 'lost' | 'counted' | 'count_reversed' | 'adjusted' | 'condition_in' | 'condition_out' | 'legacy_in' | 'legacy_out';
export type StockMovement = { id: string; lot: string; kind: MovementKind; delta: number; at: string; reference: string; description: string };
export type InventoryAdjustment = { code: string; siteId: string; productId: string; product: string; status: StockStatus; at: string; actor: string; reason: string; evidence: string; note: string; reference: string; lines: { lot: string; before: number; delta: number; after: number }[] };
export type InventoryActor = { name: string; sites: readonly string[]; adjust: boolean; readySites: readonly string[] };
export type AdjustmentDraft = { siteId: string; productId: string; status: StockStatus; mode: 'correct' | 'delta'; amount: string; reason: string; evidence: string; note: string; reference: string; allocations: { lot: string; amount: string }[]; snapshot: string };
export class InventoryError extends Error { constructor(public field: string, message: string) { super(message); } }
export const stockSites = ['Sạp 1 · Khu A', 'Sạp 2 · Khu A', 'Sạp 3 · Khu B', 'Sạp 4 · Khu C', 'Sạp 5 · Khu D', 'Sạp 6 · Khu D'].map((label, index) => ({ id: String(index + 1), label }));
export const stockReasons = [{ id: 'damaged', label: 'Hàng hư hỏng / loại bỏ từ hàng tạm giữ' }, { id: 'weighing', label: 'Sai sót cân nhập ban đầu (cần căn cứ)' }, { id: 'extra', label: 'Kiểm kê bổ sung phát hiện thừa (tăng tồn)' }];
export const stockKg = (grams: number) => new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 }).format(grams / 1000);
export const stockSigned = (grams: number) => (grams > 0 ? '+' : grams < 0 ? '−' : '') + stockKg(Math.abs(grams));
export const stockInput = (grams: number) => (grams / 1000).toFixed(3).replace(/0+$/, '').replace(/\.$/, '').replace('.', ',');
export const stockDate = (value: string) => new Intl.DateTimeFormat('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(new Date(value));
export function parseStock(value: string, signed = false) {
    const text = value.trim().replace(',', '.');
    if (!(signed ? /^[+-]?\d{1,9}(?:\.\d{1,3})?$/ : /^\d{1,9}(?:\.\d{1,3})?$/).test(text)) throw new InventoryError('amount', 'Nhập số kg hợp lệ, tối đa 3 số lẻ; dấu phẩy hoặc dấu chấm là phần thập phân.');
    const negative = text.startsWith('-'), [whole, decimal = ''] = text.replace(/^[+-]/, '').split('.');
    const grams = Number(whole) * 1000 + Number(decimal.padEnd(3, '0'));
    return negative ? -grams : grams;
}
export function stockPairs(lots: readonly InventoryLot[], sites: readonly string[]) {
    const rows = new Map<string, { id: string; siteId: string; productId: string; product: string; sellable: number; hold: number; total: number; lots: number }>();
    for (const lot of lots) {
        if (!sites.includes(lot.siteId) || lot.quantity <= 0) continue;
        const id = lot.siteId + ':' + lot.productId;
        const row = rows.get(id) ?? { id, siteId: lot.siteId, productId: lot.productId, product: lot.product, sellable: 0, hold: 0, total: 0, lots: 0 };
        lot.status === 'SELLABLE' ? row.sellable += lot.quantity : row.hold += lot.quantity;
        row.total += lot.quantity; row.lots++; rows.set(id, row);
    }
    return [...rows.values()];
}
export function stockScope(lots: readonly InventoryLot[], siteId: string, productId: string, status: StockStatus) { return lots.filter(lot => lot.siteId === siteId && lot.productId === productId && lot.status === status); }
export function stockSnapshot(lots: readonly InventoryLot[]) { return JSON.stringify(lots.map(lot => [lot.code, lot.siteId, lot.productId, lot.status, lot.quantity, lot.version]).sort((a, b) => String(a[0]).localeCompare(String(b[0])))); }
export function adjustmentTotals(document: InventoryAdjustment) { return document.lines.reduce((s, line) => ({ before: s.before + line.before, delta: s.delta + line.delta, after: s.after + line.after }), { before: 0, delta: 0, after: 0 }); }
export function reviewStockAdjustment(lots: readonly InventoryLot[], history: readonly InventoryAdjustment[], draft: AdjustmentDraft, actor: InventoryActor) {
    if (!actor.adjust || !actor.sites.includes(draft.siteId)) throw new InventoryError('site', 'Bạn không có quyền điều chỉnh tồn tại sạp này.');
    if (!actor.readySites.includes(draft.siteId)) throw new InventoryError('site', 'Sạp đang kiểm kê hoặc chưa sẵn sàng. Không thể điều chỉnh tồn.');
    if (!['SELLABLE', 'HOLD'].includes(draft.status)) throw new InventoryError('status', 'Chọn tình trạng tồn hợp lệ.');
    if (!['correct', 'delta'].includes(draft.mode)) throw new InventoryError('mode', 'Chọn cách nhập điều chỉnh hợp lệ.');
    const scope = stockScope(lots, draft.siteId, draft.productId, draft.status);
    if (!scope.length) throw new InventoryError('product', 'Không có lô sẵn có thuộc sản phẩm, sạp và tình trạng đã chọn.');
    if (stockSnapshot(scope) !== draft.snapshot) throw new InventoryError('version', 'Tồn kho đã thay đổi. Tải lại số tồn và phân bổ trước khi xác nhận.');
    const before = scope.reduce((sum, lot) => sum + lot.quantity, 0), amount = parseStock(draft.amount, draft.mode === 'delta'), delta = draft.mode === 'correct' ? amount - before : amount;
    if (!delta) throw new InventoryError('amount', 'Chênh lệch bằng 0, không cần lập phiếu điều chỉnh.');
    if (before + delta < 0) throw new InventoryError('amount', 'Số tồn sau điều chỉnh không được âm.');
    if (!stockReasons.some(reason => reason.id === draft.reason)) throw new InventoryError('reason', 'Vui lòng chọn lý do điều chỉnh.');
    if (!draft.note.trim()) throw new InventoryError('note', 'Vui lòng nhập ghi chú điều chỉnh.');
    if (delta > 0 && !draft.evidence.trim()) throw new InventoryError('evidence', 'Tăng tồn cần căn cứ nguồn như biên bản, phiếu cân hoặc đối soát.');
    if (draft.note.trim().length > 1000 || draft.evidence.trim().length > 300) throw new InventoryError('note', 'Ghi chú tối đa 1.000 ký tự, căn cứ tối đa 300 ký tự.');
    const reference = draft.reference ? history.find(row => row.code === draft.reference && row.siteId === draft.siteId && row.productId === draft.productId && row.status === draft.status) : undefined;
    if (draft.reference && !reference) throw new InventoryError('reference', 'Phiếu tham chiếu không tồn tại hoặc không cùng sạp, sản phẩm và tình trạng tồn.');
    const seen = new Set<string>();
    const lines = draft.allocations.map(row => {
        if (seen.has(row.lot)) throw new InventoryError('allocation', 'Một lô chỉ được phân bổ một lần.'); seen.add(row.lot);
        const lot = scope.find(item => item.code === row.lot);
        if (!lot) throw new InventoryError('allocation', 'Chỉ phân bổ lô sẵn có đúng sạp, sản phẩm và tình trạng đã chọn.');
        let change: number; try { change = row.amount.trim() ? parseStock(row.amount, true) : 0; } catch { throw new InventoryError('allocation', 'Phân bổ từng lô phải là số kg hợp lệ, tối đa 3 số lẻ.'); }
        if (change && Math.sign(change) !== Math.sign(delta)) throw new InventoryError('allocation', 'Phân bổ từng lô phải cùng chiều với chênh lệch tổng.');
        if (lot.quantity + change < 0) throw new InventoryError('allocation', `Lô ${lot.code} không đủ tồn để giảm theo phân bổ.`);
        return { lot: lot.code, before: lot.quantity, delta: change, after: lot.quantity + change };
    }).filter(line => line.delta !== 0);
    if (!lines.length || lines.reduce((sum, line) => sum + line.delta, 0) !== delta) throw new InventoryError('allocation', 'Tổng phân bổ các lô phải bằng đúng chênh lệch điều chỉnh.');
    return { siteId: draft.siteId, productId: draft.productId, product: scope[0]!.product, status: draft.status, reason: stockReasons.find(row => row.id === draft.reason)!.label, evidence: draft.evidence.trim(), note: draft.note.trim(), reference: draft.reference, lines };
}
export function applyStockAdjustment(lots: readonly InventoryLot[], history: readonly InventoryAdjustment[], movements: readonly StockMovement[], draft: AdjustmentDraft, actor: InventoryActor, code: string, at: string) {
    if (history.some(row => row.code === code)) throw new InventoryError('version', 'Chứng từ này đã được ghi nhận, không xác nhận lặp.');
    const reviewed = reviewStockAdjustment(lots, history, draft, actor);
    const document: InventoryAdjustment = { ...reviewed, code, at, actor: actor.name };
    const updates = new Map(reviewed.lines.map(line => [line.lot, line.after]));
    return { lots: lots.map(lot => updates.has(lot.code) ? { ...lot, quantity: updates.get(lot.code)!, version: lot.version + 1, asOf: at } : lot), history: [document, ...history], movements: [...movements, ...reviewed.lines.map((line, index): StockMovement => ({ id: code + ':' + index, lot: line.lot, kind: 'adjusted', delta: line.delta, at, reference: code, description: reviewed.note }))], document };
}
export const stockMovementLabels: Record<MovementKind, string> = { opening: 'Tồn đầu ghi sổ trong khoảng', received: 'Nhập NCC', sold: 'Bán', sale_reversed: 'Đảo bán', returned: 'Khách trả', lost: 'Hao hụt', counted: 'Điều chỉnh kiểm kê', count_reversed: 'Bù kiểm kê', adjusted: 'Điều chỉnh quản trị', condition_in: 'Chuyển tình trạng vào', condition_out: 'Chuyển tình trạng ra', legacy_in: 'Điều chuyển cũ vào', legacy_out: 'Điều chuyển cũ ra' };
export function stockLedger(lot: InventoryLot, movements: readonly StockMovement[]) { const events = movements.filter(row => row.lot === lot.code); const amount = (kind: MovementKind) => events.filter(row => row.kind === kind).reduce((sum, row) => sum + row.delta, 0); const net = events.reduce((sum, row) => sum + row.delta, 0); return { events, amount, net, ending: lot.before + net, matches: lot.before + net === lot.quantity }; }
