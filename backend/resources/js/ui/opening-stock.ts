import { parseStock, stockKg, type InventoryLot, type StockMovement, type InventoryAdjustment } from './inventory';
import { parsePurchasePrice } from './purchase-plans';
export type OpeningLine = { id: string; lot: string; productId: string; product: string; status: 'SELLABLE' | 'HOLD'; quantity: number; cost: string | null; supplier: string; receivedAt: string; fifoAt: string; costDue: string; fifoReason: string; note: string };
export type OpeningDocument = { id: string; code: string; siteId: string; at: string; note: string; version: number; status: 'draft' | 'posted'; lines: OpeningLine[]; postedAt?: string; postedBy?: string; counted?: number };
export type OpeningSite = { id: string; label: string; ready: boolean };
export type OpeningActor = { name: string; sites: readonly string[]; manage: boolean };
export type OpeningLineDraft = { id?: string; mode: 'new' | 'existing'; lot: string; productId: string; status: string; quantity: string; cost: string; supplier: string; receivedAt: string; fifoAt: string; costDue: string; fifoReason: string; note: string };
export class OpeningError extends Error { constructor(public field: string, message: string) { super(message); } }
export const openingSnapshot = (document: OpeningDocument) => JSON.stringify(document);
export const openingTotal = (document: OpeningDocument) => document.lines.reduce((sum, line) => sum + line.quantity, 0);
export function openingMoment(value: string) {
    if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value)) throw new OpeningError('fifo', 'Chọn ngày và giờ hợp lệ.');
    const date = new Date(value + ':00+07:00');
    if (!Number.isFinite(date.getTime())) throw new OpeningError('fifo', 'Ngày hoặc giờ không hợp lệ.');
    const parts = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Ho_Chi_Minh', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(date).replace(' ', 'T');
    if (!Number.isFinite(date.getTime()) || parts !== value) throw new OpeningError('fifo', 'Ngày hoặc giờ không hợp lệ.');
    return date.getTime();
}
export function openingDate(value: string) { return value ? new Intl.DateTimeFormat('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(new Date(value.length === 16 ? value + ':00+07:00' : value)) : '—'; }
export function openingLocal(date: Date | null) { if (!date) return ''; return new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Ho_Chi_Minh', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(date).replace(' ', 'T'); }
export function openingAsDate(value: string) { if (!value) return null; const date = new Date(value + (value.length === 10 ? 'T00:00:00+07:00' : ':00+07:00')); return Number.isFinite(date.getTime()) ? date : null; }
function editable(rows: readonly OpeningDocument[], sites: readonly OpeningSite[], id: string, snapshot: string, actor: OpeningActor) {
    const row = rows.find(item => item.id === id);
    if (!row || !actor.manage || !actor.sites.includes(row.siteId)) throw new OpeningError('permission', 'Không tìm thấy phiếu tồn đầu trong quyền được sửa.');
    if (row.status !== 'draft' || sites.find(site => site.id === row.siteId)?.ready !== false) throw new OpeningError('permission', 'Chỉ sửa phiếu nháp của sạp Chưa sẵn sàng. Phiếu đã ghi sổ chỉ đọc.');
    if (openingSnapshot(row) !== snapshot) throw new OpeningError('version', 'Phiếu nháp đã thay đổi. Tải lại trước khi tiếp tục.');
    return row;
}
function lineMetadata(line: OpeningLine) { return JSON.stringify([line.productId, line.cost, line.supplier, line.receivedAt, line.fifoAt, line.costDue, line.fifoReason]); }
export function validateOpeningDocument(row: OpeningDocument) {
    if (!/^[A-Z0-9][A-Z0-9._/-]{1,79}$/i.test(row.code)) throw new OpeningError('code', 'Mã chứng từ từ 2–80 ký tự, gồm chữ, số và dấu . _ / -.');
    let cutoff: number; try { cutoff = openingMoment(row.at); } catch { throw new OpeningError('at', 'Chọn mốc tồn đầu có ngày và giờ hợp lệ.'); }
    const pairs = new Set<string>(), metadata = new Map<string, string>();
    for (const line of row.lines) {
        if (!Number.isSafeInteger(line.quantity) || line.quantity <= 0) throw new OpeningError('quantity', 'Mỗi dòng tồn đầu phải lớn hơn 0 kg.');
        if (!['SELLABLE', 'HOLD'].includes(line.status)) throw new OpeningError('status', 'Chọn tình trạng SELLABLE hoặc HOLD.');
        const key = line.lot.toUpperCase() + ':' + line.status;
        if (pairs.has(key)) throw new OpeningError('status', 'Mã lô và tình trạng đã có trong phiếu, không thêm trùng.'); pairs.add(key);
        if (metadata.has(line.lot.toUpperCase()) && metadata.get(line.lot.toUpperCase()) !== lineMetadata(line)) throw new OpeningError('lot', 'Các tình trạng của cùng một lô phải dùng chung sản phẩm, NCC, FIFO và giá.');
        metadata.set(line.lot.toUpperCase(), lineMetadata(line));
        if (openingMoment(line.fifoAt) > cutoff) throw new OpeningError('fifo', 'Mốc FIFO không được sau mốc tồn đầu.');
        if (line.receivedAt && openingMoment(line.receivedAt) !== openingMoment(line.fifoAt)) throw new OpeningError('received', 'Khi biết ngày nhận gốc, FIFO phải bằng đúng ngày nhận.');
        if (!line.receivedAt && !line.fifoReason.trim()) throw new OpeningError('fifoReason', 'Chưa biết ngày nhận gốc: cần lý do FIFO ước tính.');
        if (line.cost !== null) parsePurchasePrice(line.cost);
    }
    if (row.lines.length > 200) throw new OpeningError('quantity', 'Mỗi phiếu tối đa 200 dòng.');
    if (row.note.length > 1000) throw new OpeningError('note', 'Ghi chú tối đa 1.000 ký tự.');
}
export function saveOpeningMeta(rows: readonly OpeningDocument[], sites: readonly OpeningSite[], id: string, snapshot: string, input: { code: string; at: string; note: string }, actor: OpeningActor) {
    const row = editable(rows, sites, id, snapshot, actor), updated = { ...row, code: input.code.trim().toUpperCase(), at: input.at, note: input.note.trim(), version: row.version + 1 };
    if (rows.some(item => item.id !== id && item.code.toUpperCase() === updated.code)) throw new OpeningError('code', 'Mã chứng từ đã được sử dụng.');
    validateOpeningDocument(updated);
    return rows.map(item => item.id === id ? updated : item);
}
export function saveOpeningLine(rows: readonly OpeningDocument[], sites: readonly OpeningSite[], id: string, snapshot: string, input: OpeningLineDraft, products: readonly { id: string; label: string }[], actor: OpeningActor) {
    const row = editable(rows, sites, id, snapshot, actor);
    if (!['new', 'existing'].includes(input.mode)) throw new OpeningError('lot', 'Chọn tạo lô mới hoặc dùng lô sẵn có.');
    if (input.id && !row.lines.some(line => line.id === input.id)) throw new OpeningError('version', 'Dòng đang sửa không còn tồn tại.');
    const lot = input.lot.trim().toUpperCase();
    if (!/^[A-Z0-9][A-Z0-9._/-]{1,79}$/.test(lot)) throw new OpeningError('lot', 'Nhập mã lô hợp lệ từ 2–80 ký tự.');
    const existing = row.lines.find(line => line.lot.toUpperCase() === lot && line.id !== input.id) ?? row.lines.find(line => line.lot.toUpperCase() === lot);
    if (input.mode === 'existing' && !existing) throw new OpeningError('lot', 'Chọn lô sẵn có trong đúng phiếu nháp này.');
    if (input.mode === 'new' && row.lines.some(line => line.lot.toUpperCase() === lot && line.id !== input.id)) throw new OpeningError('lot', 'Mã lô đã có. Chọn Dùng lô sẵn có để giữ chung thông tin lô.');
    const product = products.find(item => item.id === input.productId);
    if (input.mode === 'new' && !product) throw new OpeningError('product', 'Chọn sản phẩm cho lô mới.');
    let quantity: number; try { quantity = parseStock(input.quantity); } catch { throw new OpeningError('quantity', 'Nhập số kg hợp lệ, tối đa 3 số lẻ.'); }
    if (quantity <= 0) throw new OpeningError('quantity', 'Số kg của dòng phải lớn hơn 0.');
    let cost: string | null; try { cost = input.mode === 'existing' ? existing!.cost : parsePurchasePrice(input.cost); } catch { throw new OpeningError('cost', 'Giá vốn không hợp lệ. Để trống khi chờ giá hoặc nhập số không âm.'); }
    const shared = input.mode === 'existing' ? existing! : { productId: product!.id, product: product!.label, cost, supplier: input.supplier.trim(), receivedAt: input.receivedAt, fifoAt: input.receivedAt || input.fifoAt, costDue: input.costDue, fifoReason: input.fifoReason.trim() };
    const line: OpeningLine = { id: input.id ?? row.id + '-line-' + (Math.max(0, ...row.lines.map(item => Number(item.id.split('-').at(-1)) || 0)) + 1), lot, productId: shared.productId, product: shared.product, status: input.status as OpeningLine['status'], quantity, cost: shared.cost, supplier: shared.supplier, receivedAt: shared.receivedAt, fifoAt: shared.fifoAt, costDue: shared.costDue, fifoReason: shared.fifoReason, note: input.note.trim() };
    if (line.note.length > 1000 || line.fifoReason.length > 300) throw new OpeningError('note', 'Ghi chú tối đa 1.000 ký tự, lý do FIFO tối đa 300 ký tự.');
    const updated = { ...row, version: row.version + 1, lines: input.id ? row.lines.map(item => item.id === input.id ? line : item) : [...row.lines, line] };
    validateOpeningDocument(updated); return rows.map(item => item.id === id ? updated : item);
}
export function removeOpeningLine(rows: readonly OpeningDocument[], sites: readonly OpeningSite[], id: string, snapshot: string, lineId: string, actor: OpeningActor) { const row = editable(rows, sites, id, snapshot, actor); if (!row.lines.some(line => line.id === lineId)) throw new OpeningError('version', 'Không tìm thấy dòng cần xóa.'); return rows.map(item => item.id === id ? { ...item, version: item.version + 1, lines: item.lines.filter(line => line.id !== lineId) } : item); }
export function postOpeningDocument(rows: readonly OpeningDocument[], sites: readonly OpeningSite[], id: string, snapshot: string, counted: string, verified: boolean, actor: OpeningActor, at: string) {
    const row = editable(rows, sites, id, snapshot, actor); validateOpeningDocument(row);
    let grams: number; try { grams = parseStock(counted); } catch { throw new OpeningError('counted', 'Nhập tổng kiểm đếm hợp lệ (kg). Sạp rỗng được nhập 0.'); }
    if (grams !== openingTotal(row)) throw new OpeningError('counted', `Tổng kiểm đếm phải khớp ${stockKg(openingTotal(row))} kg của các dòng.`);
    if (!verified) throw new OpeningError('verified', 'Vui lòng xác nhận đã kiểm đếm tồn đầu tại sạp.');
    const posted = { ...row, status: 'posted' as const, version: row.version + 1, counted: grams, postedAt: at, postedBy: actor.name };
    return { rows: rows.map(item => item.id === id ? posted : item), sites: sites.map(site => site.id === row.siteId ? { ...site, ready: true } : site), posted };
}
export function openingLedgerLots(documents: readonly OpeningDocument[], start = -Infinity, end = Infinity) {
    return documents.filter(row => row.status === 'posted' && openingMoment(row.at) <= end).flatMap(row => row.lines.map(line => {
        const before = openingMoment(row.at) < start ? line.quantity : 0;
        return { key: row.id + ':' + line.lot + ':' + line.status, siteId: row.siteId, productId: line.productId, product: line.product, lot: line.lot, status: line.status, before, increase: before ? 0 : line.quantity, decrease: 0, ending: line.quantity, origin: row.code, fifoAt: line.fifoAt, at: row.at };
    }));
}
export function ledgerAt(lot: InventoryLot, events: readonly StockMovement[], start: number, end: number) {
    const own = events.filter(row => row.lot === lot.code);
    const before = lot.before + own.filter(row => Date.parse(row.at) < start).reduce((sum, row) => sum + row.delta, 0);
    const inside = own.filter(row => Date.parse(row.at) >= start && Date.parse(row.at) <= end);
    return { before, increase: inside.filter(row => row.delta > 0).reduce((sum, row) => sum + row.delta, 0), decrease: Math.abs(inside.filter(row => row.delta < 0).reduce((sum, row) => sum + row.delta, 0)), ending: before + inside.reduce((sum, row) => sum + row.delta, 0), events: inside };
}
export function stockConditionHistory(lots: readonly InventoryLot[], movements: readonly StockMovement[], adjustments: readonly InventoryAdjustment[], start: number, end: number) {
    const history = adjustments.filter(doc => doc.status === 'HOLD').flatMap(doc => doc.lines.map(line => ({ ...line, id: doc.code + ':' + line.lot, siteId: doc.siteId, productId: doc.productId, code: doc.code, label: 'Điều chỉnh HOLD', note: doc.note, evidence: doc.evidence, actor: doc.actor, at: doc.at, adjustment: true })));
    for (const event of movements) {
        const lot = lots.find(lot => lot.code === event.lot);
        if (!lot || !(['lost', 'condition_in', 'condition_out'].includes(event.kind) || event.kind === 'returned' && lot.status === 'HOLD')) continue;
        const at = Date.parse(event.at), before = ledgerAt(lot, movements, at, at).before;
        const label = event.kind === 'lost' ? 'Hao hụt' : event.kind === 'returned' ? 'Nhập tạm giữ từ hàng trả' : event.kind === 'condition_in' ? 'Chuyển tình trạng vào ' + lot.status : 'Chuyển tình trạng ra ' + lot.status;
        history.push({ id: event.id, lot: lot.code, siteId: lot.siteId, productId: lot.productId, before, delta: event.delta, after: before + event.delta, code: event.reference, label, note: event.description, evidence: 'Nguồn: ' + event.reference, actor: '', at: event.at, adjustment: false });
    }
    return history.filter(row => Date.parse(row.at) >= start && Date.parse(row.at) <= end).sort((a,b) => a.at.localeCompare(b.at) || a.id.localeCompare(b.id));
}
