import type { Data } from './types';
import { deepFreezePlan, parsePlanNumber, planDate, planNumberInput, planQuantityTotal, planUuid } from './plan-create';
export { parsePlanNumber as parseReceiptNumber, planNumberInput as receiptNumberInput } from './plan-create';
export type ReceiptSite = { id: string; code: string; name: string; label: string; can_post: boolean; blocked_reason: string | null };
export type ReceiptOption = { id: string; code: string; name: string; image_available?: boolean; image_url?: string | null };
export type ReceiptOptions = { as_of: string; site: { id: string; code: string; name: string }; can_post: boolean; blocked_reason: string | null; suppliers: ReceiptOption[]; products: ReceiptOption[]; can_manage_cost: boolean; conditions: ['SELLABLE', 'HOLD']; limits: { lines: number; qty_scale: number; cost_scale: number; options: number }; semantics: { received_date: string } };
export type ReceiptLine = { key: string; product_id: string; accepted_qty: string; condition: 'SELLABLE' | 'HOLD'; unit_cost: string; suggested_sale_price: string };
export type ReceiptDraft = { site_id: string; supplier_id: string; received_date: string; delivery_ref: string; notes: string; lines: ReceiptLine[] };
export type ReceiptPayload = { site_id: string; supplier_id: string; received_date: string; delivery_ref: string; notes: string | null; lines: { product_id: string; accepted_qty: string; condition: 'SELLABLE' | 'HOLD'; unit_cost: string | null; suggested_sale_price: string | null }[] };
export type ReceiptContext = { site_label: string; supplier_label: string; products: { id: string; label: string; image_url: string | null }[]; can_manage_cost: boolean };
export const directReceiptOperation = 'purchasing.admin-receipt.post' as const;
export type ReceiptAck = { document_id: string; code: string; status: 'POSTED'; receipt_channel: 'OFFICE'; delivery_ref: string; version: 1; total_qty: string; plan_id: string; plan_status: 'RECEIVED'; plan_version: 1; lot_ids: string[]; stock_event_id: string; shift_id: null; business_period_id: null; posted_at: string; operation: typeof directReceiptOperation; request_key: string; site_id: string };
export type ReceiptCommand = { actor_id: string; operation: typeof directReceiptOperation; request_key: string; payload: Readonly<ReceiptPayload>; context: Readonly<ReceiptContext>; state: 'ready' | 'saving' | 'unknown'; lookup_checked: boolean; failure: string };
export type ReceiptDuplicate = { duplicate: false } | { duplicate: true; receipt: { id: string; code: string; url: string } };
function record(value: unknown): value is Data { return value !== null && typeof value === 'object' && !Array.isArray(value); }
function exact(value: Data, keys: string[]) { return Object.keys(value).length === keys.length && keys.every(key => Object.hasOwn(value, key)); }
function text(value: string, limit: number) { return [...value].length <= limit && !/[\uD800-\uDBFF](?![\uDC00-\uDFFF])|(?<![\uD800-\uDBFF])[\uDC00-\uDFFF]/u.test(value); }
function canonical(value: unknown, scale: 3 | 4): value is string { return typeof value === 'string' && new RegExp('^(?:0|[1-9][0-9]{0,' + (17 - scale) + '})\\.[0-9]{' + scale + '}$').test(value); }
export function receiptTotal(lines: Pick<ReceiptLine, 'accepted_qty'>[]): string | null { return planQuantityTotal(lines.map(line => ({ planned_qty: line.accepted_qty }))); }
export function receiptErrors(draft: ReceiptDraft, costs: boolean): Record<string, string> {
    const errors: Record<string, string> = {};
    if (!planUuid(draft.supplier_id)) errors.supplier_id = 'Chọn nhà cung cấp.';
    if (!planUuid(draft.site_id)) errors.site_id = 'Chọn sạp nhận đang được phép nhập trực tiếp.';
    if (!planDate(draft.received_date)) errors.received_date = 'Chọn ngày chứng từ hợp lệ từ năm 1000 đến năm 9999.';
    if (!/^[\x21-\x7e]{1,120}$/.test(draft.delivery_ref.trim())) errors.delivery_ref = 'Nhập mã lần giao từ 1 đến 120 ký tự ASCII, không có khoảng trắng.';
    if (!text(draft.notes, 5000)) errors.notes = 'Ghi chú tối đa 5.000 ký tự và phải là văn bản hợp lệ.';
    if (!draft.lines.length || draft.lines.length > 200) errors.lines = 'Phiếu cần từ 1 đến 200 dòng hàng.';
    const products = new Set<string>();
    draft.lines.forEach((line, index) => {
        const prefix = `lines.${index}.`, qty = parsePlanNumber(line.accepted_qty, 3);
        if (!planUuid(line.product_id)) errors[prefix + 'product_id'] = 'Chọn sản phẩm cho dòng hàng.';
        else if (products.has(line.product_id)) errors[prefix + 'product_id'] = 'Mỗi sản phẩm chỉ có một dòng trong phiếu.';
        products.add(line.product_id);
        if (!qty || BigInt(qty.replace('.', '')) === 0n) errors[prefix + 'accepted_qty'] = 'Số kg nhập phải lớn hơn 0, tối đa 3 số lẻ và 15 chữ số phần nguyên.';
        if (!['SELLABLE', 'HOLD'].includes(line.condition)) errors[prefix + 'condition'] = 'Chọn trạng thái Bán được hoặc Tạm giữ.';
        if (line.unit_cost.trim() && (!costs || !parsePlanNumber(line.unit_cost, 4))) errors[prefix + 'unit_cost'] = costs ? 'Giá vốn không âm, tối đa 4 số lẻ và 14 chữ số phần nguyên.' : 'Sạp này chưa có quyền ghi giá vốn. Để trống ô giá vốn.';
        if (line.suggested_sale_price.trim() && !parsePlanNumber(line.suggested_sale_price, 4)) errors[prefix + 'suggested_sale_price'] = 'Giá bán dự kiến không âm, tối đa 4 số lẻ và 14 chữ số phần nguyên.';
    });
    if (draft.lines.length && !receiptTotal(draft.lines) && !Object.keys(errors).some(key => key.endsWith('.accepted_qty'))) errors['lines.0.accepted_qty'] = 'Tổng số kg nhập vượt giới hạn lưu của một phiếu.';
    return errors;
}
export function receiptPayload(draft: ReceiptDraft, costs: boolean): ReceiptPayload {
    return { site_id: draft.site_id, supplier_id: draft.supplier_id, received_date: draft.received_date, delivery_ref: draft.delivery_ref.trim(), notes: draft.notes.trim() || null,
        lines: draft.lines.map(line => ({ product_id: line.product_id, accepted_qty: parsePlanNumber(line.accepted_qty, 3)!, condition: line.condition, unit_cost: costs && line.unit_cost.trim() ? parsePlanNumber(line.unit_cost, 4)! : null, suggested_sale_price: line.suggested_sale_price.trim() ? parsePlanNumber(line.suggested_sale_price, 4)! : null })) };
}
export function validReceiptPayload(value: unknown): value is ReceiptPayload {
    if (!record(value) || !exact(value, ['site_id', 'supplier_id', 'received_date', 'delivery_ref', 'notes', 'lines']) || !planUuid(value.site_id) || !planUuid(value.supplier_id) || !planDate(value.received_date) || typeof value.delivery_ref !== 'string' || !/^[\x21-\x7e]{1,120}$/.test(value.delivery_ref) || value.notes !== null && (typeof value.notes !== 'string' || !text(value.notes, 5000)) || !Array.isArray(value.lines) || !value.lines.length || value.lines.length > 200) return false;
    const products = new Set<string>(); let total = 0n;
    for (const line of value.lines) {
        if (!record(line) || !exact(line, ['product_id', 'accepted_qty', 'condition', 'unit_cost', 'suggested_sale_price']) || !planUuid(line.product_id) || products.has(line.product_id) || !canonical(line.accepted_qty, 3) || BigInt(line.accepted_qty.replace('.', '')) === 0n || !['SELLABLE', 'HOLD'].includes(String(line.condition)) || line.unit_cost !== null && !canonical(line.unit_cost, 4) || line.suggested_sale_price !== null && !canonical(line.suggested_sale_price, 4)) return false;
        products.add(line.product_id); total += BigInt(line.accepted_qty.replace('.', '')); if (total > 999999999999999999n) return false;
    }
    return true;
}
export function receiptImage(value: unknown): string {
    if (typeof value !== 'string') return '';
    return /^\/api\/office\/v1\/attachments\/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/.test(value) ? value : '';
}
export function validReceiptCommand(value: unknown, actor: string): value is ReceiptCommand {
    if (!record(value) || !exact(value, ['actor_id', 'operation', 'request_key', 'payload', 'context', 'state', 'lookup_checked', 'failure']) || !planUuid(actor) || value.actor_id !== actor || value.operation !== directReceiptOperation || typeof value.request_key !== 'string' || !/^[\x21-\x7e]{1,128}$/.test(value.request_key) || !validReceiptPayload(value.payload) || !record(value.context) || !exact(value.context, ['site_label', 'supplier_label', 'products', 'can_manage_cost']) || typeof value.context.site_label !== 'string' || typeof value.context.supplier_label !== 'string' || typeof value.context.can_manage_cost !== 'boolean' || !Array.isArray(value.context.products) || value.context.products.length !== value.payload.lines.length || !['ready', 'saving', 'unknown'].includes(String(value.state)) || typeof value.lookup_checked !== 'boolean' || typeof value.failure !== 'string') return false;
    const payload = value.payload;
    if (!value.context.can_manage_cost && payload.lines.some(line => line.unit_cost !== null)) return false;
    return value.context.products.every((row: unknown, index: number) => record(row) && exact(row, ['id', 'label', 'image_url']) && row.id === payload.lines[index]?.product_id && typeof row.label === 'string' && (row.image_url === null || typeof row.image_url === 'string' && receiptImage(row.image_url) === row.image_url));
}
export function restoreReceiptCommand(value: unknown, actor: string): ReceiptCommand | null {
    if (!validReceiptCommand(value, actor)) return null;
    const result = JSON.parse(JSON.stringify(value)) as ReceiptCommand;
    deepFreezePlan(result.payload); deepFreezePlan(result.context); result.state = 'unknown'; result.lookup_checked = false; result.failure = 'Đã khôi phục yêu cầu nhập kho. Tra cứu kết quả trước khi gửi lại; hệ thống không tự ghi sổ.'; return result;
}
export function validReceiptAck(value: unknown, command: ReceiptCommand): value is ReceiptAck {
    if (!record(value) || !exact(value, ['document_id', 'code', 'status', 'receipt_channel', 'delivery_ref', 'version', 'total_qty', 'plan_id', 'plan_status', 'plan_version', 'lot_ids', 'stock_event_id', 'shift_id', 'business_period_id', 'posted_at', 'operation', 'request_key', 'site_id'])) return false;
    const total = receiptTotal(command.payload.lines.map(line => ({ accepted_qty: planNumberInput(line.accepted_qty, 3) })));
    return value.operation === command.operation && value.request_key === command.request_key && value.site_id === command.payload.site_id && planUuid(value.document_id) && typeof value.code === 'string' && !!value.code.trim() && value.status === 'POSTED' && value.receipt_channel === 'OFFICE' && value.delivery_ref === command.payload.delivery_ref && value.version === 1 && value.total_qty === total && planUuid(value.plan_id) && value.plan_status === 'RECEIVED' && value.plan_version === 1 && Array.isArray(value.lot_ids) && value.lot_ids.length === command.payload.lines.length && value.lot_ids.every(planUuid) && new Set(value.lot_ids).size === value.lot_ids.length && planUuid(value.stock_event_id) && value.shift_id === null && value.business_period_id === null && typeof value.posted_at === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/.test(value.posted_at) && Number.isFinite(Date.parse(value.posted_at));
}
