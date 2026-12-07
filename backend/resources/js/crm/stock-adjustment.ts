import type { Data, Option } from './types';
import { deepFreezePlan, parsePlanNumber, planUuid } from './plan-create';
export type AdjustmentCondition = 'SELLABLE' | 'HOLD';
export type AdjustmentMode = 'target' | 'delta';
export type AdjustmentSite = { id: string; code: string; name: string; label: string; can_post: boolean; blocked_reason: string | null; block_code?: 'COUNTING' | 'NOT_READY' | null };
export type AdjustmentProduct = { id: string; code: string; name: string; label: string };
export type AdjustmentOptions = { as_of: string; site: { id: string; code: string; name: string; label: string }; can_post: boolean; blocked_reason: string | null; block_code: 'COUNTING' | 'NOT_READY' | null; selected_product: AdjustmentProduct | null; conditions: AdjustmentCondition[]; limits: { lines: number; qty_scale: number; qty_integer_digits: number; source_basis: number; reason_text: number; notes: number; source_rows: number } };
export type AdjustmentLot = { id: string; lot_code: string; origin_received_at: string | null; fifo_at: string | null; qty_before: string; balance_version: number; balance_exists: boolean };
export type AdjustmentSnapshot = { as_of: string; site: { id: string; code: string; name: string; label: string }; product: AdjustmentProduct; condition: AdjustmentCondition; can_post: boolean; blocked_reason: string | null; block_code: 'COUNTING' | 'NOT_READY' | null; total_qty_before: string; lots: AdjustmentLot[]; source_fingerprint: string };
export type AdjustmentDraft = { site_id: string; product_id: string; condition: AdjustmentCondition; mode: AdjustmentMode; amount: string; reason: Option | null; source_basis: string; notes: string; allocations: Record<string, string> };
export type AdjustmentLine = { lot_id: string; condition: AdjustmentCondition; qty_delta: string; expected_qty_before: string; expected_balance_version: number; source_basis: string | null };
export type AdjustmentPayload = { site_id: string; reason_id: string; reason_text: string; notes: string; lines: AdjustmentLine[] };
export type AdjustmentContext = { site_label: string; product: AdjustmentProduct; condition: AdjustmentCondition; mode: AdjustmentMode; amount: string; before: string; target: string; delta: string; source_fingerprint: string; lots: { id: string; lot_code: string; qty_before: string; balance_version: number }[] };
export const adjustmentOperation = 'inventory.admin-adjustment.post' as const;
export type AdjustmentCommand = { actor_id: string; operation: typeof adjustmentOperation; request_key: string; payload: Readonly<AdjustmentPayload>; context: Readonly<AdjustmentContext>; state: 'ready' | 'saving' | 'unknown'; lookup_checked: boolean; failure: string };
export type AdjustmentAck = { document_id: string; code: string; site_id: string; status: 'POSTED'; version: 1; reference_adjustment_id: null; stock_event_id: string; posted_by: string; posted_at: string; lines: { line_no: number; lot_id: string; product_id: string; condition: AdjustmentCondition; qty_before: string; qty_delta: string; qty_after: string; lot_balance_version_before: number; source_basis: string | null; notes: null }[]; operation: typeof adjustmentOperation; request_key: string };
const maxUnits = 999999999999999999n;
const maxAggregateUnits = 10n ** 25n - 1n;
function record(value: unknown): value is Data { return value !== null && typeof value === 'object' && !Array.isArray(value); }
function exact(value: Data, keys: string[]) { return Object.keys(value).length === keys.length && keys.every(key => Object.hasOwn(value, key)); }
function text(value: unknown, min: number, max: number): value is string { return typeof value === 'string' && value === value.trim() && [...value].length >= min && [...value].length <= max && !/[\uD800-\uDBFF](?![\uDC00-\uDFFF])|(?<![\uD800-\uDBFF])[\uDC00-\uDFFF]/u.test(value); }
function utcInstant(value: unknown): value is string { if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/.test(value)) return false; const date = new Date(value); return Number.isFinite(date.getTime()) && date.toISOString().slice(0, 23) === value.slice(0, 23); }
export function adjustmentUnits(value: unknown): bigint | null { return typeof value === 'string' && /^-?(?:0|[1-9][0-9]*)\.\d{3}$/.test(value) ? BigInt(value.replace('.', '')) : null; }
export function adjustmentCanonical(units: bigint): string { const absolute = (units < 0n ? -units : units).toString().padStart(4, '0'); return (units < 0n ? '-' : '') + absolute.slice(0, -3) + '.' + absolute.slice(-3); }
export function parseAdjustmentInput(value: string, signed = false, integerDigits = 15): string | null {
    const trimmed = value.trim(), negative = trimmed.startsWith('-'), hasSign = negative || trimmed.startsWith('+'); if (hasSign && !signed) return null;
    const raw = hasSign ? trimmed.slice(1) : trimmed;
    if (raw !== raw.trim()) return null;
    let parsed = integerDigits === 15 ? parsePlanNumber(raw, 3) : null;
    if (integerDigits !== 15 && /^(?:[0-9]+|[1-9][0-9]{0,2}(?:\.[0-9]{3})+)(?:,[0-9]{1,3})?$/.test(raw)) { const [whole, fraction = ''] = raw.split(','), digits = whole.replaceAll('.', '').replace(/^0+(?=\d)/, ''); if (digits.length <= integerDigits) parsed = digits + '.' + fraction.padEnd(3, '0'); }
    if (parsed === null) return null; const units = adjustmentUnits(parsed)!; return adjustmentCanonical(negative ? -units : units);
}
export function adjustmentInput(value: string, aggregate = false): string { const units = adjustmentUnits(value), max = aggregate ? maxAggregateUnits : maxUnits; return units === null || units < -max || units > max ? '' : adjustmentDisplay(value); }
export function adjustmentDisplay(value: unknown): string { const units = adjustmentUnits(value); if (units === null) return '—'; const [whole, fraction] = adjustmentCanonical(units).split('.'); return whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + fraction; }
export function adjustmentTotals(before: string | null | undefined, input: string, mode: AdjustmentMode) {
    const initial = adjustmentUnits(before), parsed = parseAdjustmentInput(input, mode === 'delta', 22); if (initial === null || initial < 0n || parsed === null) return null;
    const value = adjustmentUnits(parsed)!, target = mode === 'target' ? value : initial + value, delta = target - initial; if (target < 0n) return null;
    return { before: adjustmentCanonical(initial), target: adjustmentCanonical(target), delta: adjustmentCanonical(delta) };
}
export function validAdjustmentSnapshot(value: unknown, siteId: string, productId: string, condition: AdjustmentCondition): value is AdjustmentSnapshot {
    if (!record(value) || !record(value.site) || value.site.id !== siteId || !record(value.product) || value.product.id !== productId || typeof value.product.name !== 'string' || value.condition !== condition || typeof value.can_post !== 'boolean' || typeof value.source_fingerprint !== 'string' || !value.source_fingerprint || !Array.isArray(value.lots) || adjustmentUnits(value.total_qty_before) === null) return false;
    const lots = new Set<string>(); let total = 0n;
    for (const lot of value.lots) { if (!record(lot) || !planUuid(lot.id) || lots.has(lot.id) || typeof lot.lot_code !== 'string' || !lot.lot_code || typeof lot.balance_exists !== 'boolean' || !Number.isSafeInteger(lot.balance_version) || Number(lot.balance_version) < 0) return false; const qty = adjustmentUnits(lot.qty_before); if (qty === null || qty < 0n || qty > maxUnits || !lot.balance_exists && (qty !== 0n || lot.balance_version !== 0)) return false; lots.add(lot.id); total += qty; }
    return adjustmentCanonical(total) === value.total_qty_before;
}
export function adjustmentErrors(draft: AdjustmentDraft, snapshot: AdjustmentSnapshot | null): Record<string, string> {
    const errors: Record<string, string> = {};
    if (!planUuid(draft.site_id)) errors.site_id = 'Chọn sạp điều chỉnh trong phạm vi được phép.';
    if (!planUuid(draft.product_id)) errors.product_id = 'Chọn sản phẩm cần điều chỉnh.';
    if (!['SELLABLE', 'HOLD'].includes(draft.condition)) errors.condition = 'Chọn tình trạng tồn hợp lệ.';
    if (!snapshot || snapshot.site.id !== draft.site_id || snapshot.product.id !== draft.product_id || snapshot.condition !== draft.condition || !snapshot.can_post) errors.amount = snapshot?.blocked_reason ?? 'Tải tồn lô hiện tại trước khi xem lại.';
    const totals = adjustmentTotals(snapshot?.total_qty_before, draft.amount, draft.mode);
    if (!totals) errors.amount = draft.mode === 'target' ? 'Nhập số tồn đúng không âm, tối đa 3 số lẻ; dấu phẩy phân cách phần lẻ.' : 'Nhập chênh lệch hợp lệ, không làm tồn sau âm; tối đa 3 số lẻ.';
    if (!draft.reason || !planUuid(draft.reason.id) || !text(draft.reason.label.trim(), 3, 500)) errors.reason_id = 'Chọn lý do điều chỉnh đang hoạt động.';
    if (!text(draft.notes.trim(), 3, 5000)) errors.notes = 'Nhập ghi chú thực tế từ 3 đến 5.000 ký tự.';
    if (draft.source_basis.trim() && !text(draft.source_basis.trim(), 1, 500)) errors.source_basis = 'Căn cứ nguồn tối đa 500 ký tự và phải là văn bản hợp lệ.';
    let sum = 0n, changes = 0, positive = false;
    for (const lot of snapshot?.lots ?? []) {
        const input = draft.allocations[lot.id] ?? '', parsed = input.trim() ? parseAdjustmentInput(input, true) : '0.000', delta = adjustmentUnits(parsed), before = adjustmentUnits(lot.qty_before)!;
        if (delta === null) { errors['allocations.' + lot.id] = 'Nhập phân bổ tăng/giảm hợp lệ, tối đa 3 số lẻ.'; continue; }
        if (before + delta < 0n || before + delta > maxUnits) errors['allocations.' + lot.id] = 'Tồn sau của lô phải không âm và trong giới hạn lưu.';
        if (delta !== 0n) changes++; if (delta > 0n) positive = true; sum += delta;
    }
    if (!changes) errors.allocations = 'Phân bổ thay đổi cho ít nhất một lô trước khi ghi sổ.';
    else if (changes > 200) errors.allocations = 'Mỗi phiếu tối đa 200 lô có thay đổi.';
    if (totals && sum !== adjustmentUnits(totals.delta)) errors.allocations = 'Tổng phân bổ theo lô phải bằng chênh lệch tự tính.';
    if (positive && !draft.source_basis.trim()) errors.source_basis = 'Nhập căn cứ nguồn vì có lô tăng tồn, kể cả khi tổng chênh lệch giảm.';
    return errors;
}
export function makeAdjustment(draft: AdjustmentDraft, snapshot: AdjustmentSnapshot): { payload: AdjustmentPayload; context: AdjustmentContext } {
    const totals = adjustmentTotals(snapshot.total_qty_before, draft.amount, draft.mode)!, basis = draft.source_basis.trim() || null;
    const lines = snapshot.lots.flatMap(lot => { const qty = parseAdjustmentInput(draft.allocations[lot.id] ?? '', true); return qty && adjustmentUnits(qty) !== 0n ? [{ lot_id: lot.id, condition: draft.condition, qty_delta: qty, expected_qty_before: lot.qty_before, expected_balance_version: lot.balance_version, source_basis: basis }] : []; });
    return { payload: { site_id: draft.site_id, reason_id: draft.reason!.id, reason_text: draft.reason!.label.trim(), notes: draft.notes.trim(), lines }, context: { site_label: snapshot.site.name, product: snapshot.product, condition: draft.condition, mode: draft.mode, amount: parseAdjustmentInput(draft.amount, draft.mode === 'delta', 22)!, ...totals, source_fingerprint: snapshot.source_fingerprint, lots: snapshot.lots.map(lot => ({ id: lot.id, lot_code: lot.lot_code, qty_before: lot.qty_before, balance_version: lot.balance_version })) } };
}
export function validAdjustmentCommand(value: unknown, actor: string): value is AdjustmentCommand {
    if (!record(value) || !exact(value, ['actor_id', 'operation', 'request_key', 'payload', 'context', 'state', 'lookup_checked', 'failure']) || value.actor_id !== actor || !planUuid(actor) || value.operation !== adjustmentOperation || typeof value.request_key !== 'string' || !/^[\x21-\x7e]{1,128}$/.test(value.request_key) || !record(value.payload) || !exact(value.payload, ['site_id', 'reason_id', 'reason_text', 'notes', 'lines']) || !planUuid(value.payload.site_id) || !planUuid(value.payload.reason_id) || !text(value.payload.reason_text, 3, 500) || !text(value.payload.notes, 3, 5000) || !Array.isArray(value.payload.lines) || !value.payload.lines.length || value.payload.lines.length > 200 || !record(value.context) || !exact(value.context, ['site_label', 'product', 'condition', 'mode', 'amount', 'before', 'target', 'delta', 'source_fingerprint', 'lots']) || typeof value.context.site_label !== 'string' || !record(value.context.product) || !planUuid(value.context.product.id) || typeof value.context.product.name !== 'string' || typeof value.context.product.code !== 'string' || typeof value.context.product.label !== 'string' || !['SELLABLE', 'HOLD'].includes(String(value.context.condition)) || !['target', 'delta'].includes(String(value.context.mode)) || typeof value.context.source_fingerprint !== 'string' || !value.context.source_fingerprint || !Array.isArray(value.context.lots) || !['ready', 'saving', 'unknown'].includes(String(value.state)) || typeof value.lookup_checked !== 'boolean' || typeof value.failure !== 'string') return false;
    const context = value.context, payload = value.payload, snapshots = new Map<string, { qty: string; version: number }>(); let initial = 0n;
    for (const lot of context.lots as unknown[]) { if (!record(lot) || !exact(lot, ['id', 'lot_code', 'qty_before', 'balance_version']) || !planUuid(lot.id) || snapshots.has(lot.id) || typeof lot.lot_code !== 'string' || !Number.isSafeInteger(lot.balance_version) || Number(lot.balance_version) < 0) return false; const qty = adjustmentUnits(lot.qty_before); if (qty === null || qty < 0n || qty > maxUnits) return false; initial += qty; snapshots.set(lot.id, { qty: lot.qty_before as string, version: Number(lot.balance_version) }); }
    if (adjustmentCanonical(initial) !== context.before || adjustmentUnits(context.target) === null || adjustmentUnits(context.target)! < 0n || adjustmentUnits(context.delta) === null || initial + adjustmentUnits(context.delta)! !== adjustmentUnits(context.target)) return false;
    const input = adjustmentUnits(context.amount); if (input === null || input < -maxAggregateUnits || input > maxAggregateUnits || (context.mode === 'target' ? input !== adjustmentUnits(context.target) : input !== adjustmentUnits(context.delta))) return false;
    let delta = 0n; const changed = new Set<string>();
    for (const row of payload.lines as unknown[]) { if (!record(row) || !exact(row, ['lot_id', 'condition', 'qty_delta', 'expected_qty_before', 'expected_balance_version', 'source_basis']) || !planUuid(row.lot_id) || changed.has(row.lot_id) || row.condition !== context.condition || row.expected_qty_before !== snapshots.get(row.lot_id)?.qty || row.expected_balance_version !== snapshots.get(row.lot_id)?.version || row.source_basis !== null && !text(row.source_basis, 1, 500)) return false; const movement = adjustmentUnits(row.qty_delta), before = adjustmentUnits(row.expected_qty_before); if (movement === null || before === null || movement === 0n || movement < -maxUnits || movement > maxUnits || before + movement < 0n || before + movement > maxUnits || movement > 0n && !row.source_basis) return false; delta += movement; changed.add(row.lot_id); }
    return adjustmentCanonical(delta) === context.delta;
}
export function restoreAdjustmentCommand(value: unknown, actor: string): AdjustmentCommand | null { if (!validAdjustmentCommand(value, actor)) return null; const result = JSON.parse(JSON.stringify(value)) as AdjustmentCommand; deepFreezePlan(result.payload); deepFreezePlan(result.context); result.state = 'unknown'; result.lookup_checked = false; result.failure = 'Đã khôi phục yêu cầu điều chỉnh. Tra cứu kết quả trước khi gửi lại; không tự ghi sổ hoặc lấy tồn mới thay yêu cầu cũ.'; return result; }
export function validAdjustmentAck(value: unknown, command: AdjustmentCommand): value is AdjustmentAck {
    if (!record(value) || !exact(value, ['document_id', 'code', 'site_id', 'status', 'version', 'reference_adjustment_id', 'stock_event_id', 'posted_by', 'posted_at', 'lines', 'operation', 'request_key']) || !planUuid(value.document_id) || typeof value.code !== 'string' || !/^[A-Z0-9][A-Z0-9_-]{0,59}$/.test(value.code) || value.site_id !== command.payload.site_id || value.status !== 'POSTED' || value.version !== 1 || value.reference_adjustment_id !== null || !planUuid(value.stock_event_id) || value.posted_by !== command.actor_id || value.operation !== command.operation || value.request_key !== command.request_key || !utcInstant(value.posted_at) || !Array.isArray(value.lines) || value.lines.length !== command.payload.lines.length) return false;
    return value.lines.every((line: unknown, index: number) => { const body = command.payload.lines[index]; if (!body || !record(line) || !exact(line, ['line_no', 'lot_id', 'product_id', 'condition', 'qty_before', 'qty_delta', 'qty_after', 'lot_balance_version_before', 'source_basis', 'notes'])) return false; return line.line_no === index + 1 && line.lot_id === body.lot_id && line.product_id === command.context.product.id && line.condition === body.condition && line.qty_before === body.expected_qty_before && line.qty_delta === body.qty_delta && line.qty_after === adjustmentCanonical(adjustmentUnits(body.expected_qty_before)! + adjustmentUnits(body.qty_delta)!) && line.lot_balance_version_before === body.expected_balance_version && line.source_basis === body.source_basis && line.notes === null; });
}
