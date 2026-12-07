import type { Data } from './types';

export type PlanCreateSite = { id: string; code: string; name: string; label: string };
export type PlanCreateOption = { id: string; code: string; name: string };
export type PlanCreateOptions = { as_of: string; site: { id: string; code: string; name: string }; suppliers: PlanCreateOption[]; products: PlanCreateOption[]; can_manage_cost: boolean; limits: { lines: number; qty_scale: number; cost_scale: number; options: number } };
export type PlanCreateLine = { key: string; product_id: string; planned_qty: string; optional_expected_cost: string };
export type PlanCreateDraft = { site_id: string; supplier_id: string; expected_date: string; code: string; notes: string; lines: PlanCreateLine[] };
export type PlanCreatePayload = { site_id: string; supplier_id: string; expected_date: string; code: string; notes: string | null; lines: { product_id: string; planned_qty: string; optional_expected_cost?: string }[] };
export type PlanCreateOperation = 'purchasing.purchase-plan.save' | 'purchasing.purchase-plan.send';
export type PlanCreateAck = { operation: PlanCreateOperation; request_key: string; site_id: string; document_id: string; status: 'DRAFT' | 'SENT'; version: number };
export type PlanCreateCommand = { operation: PlanCreateOperation; request_key: string; document_id: string | null; body: Readonly<PlanCreatePayload | { site_id: string; version: number }>; state: 'ready' | 'saving' | 'unknown'; lookup_checked: boolean; failure: string };
export type PlanCreateContext = { site_label: string; supplier_label: string; products: { id: string; label: string }[]; can_manage_cost: boolean };
export type PlanCreateWorkflow = {
    actor_id: string; intent: 'save' | 'publish'; payload: Readonly<PlanCreatePayload>;
    context: Readonly<PlanCreateContext>;
    saved: PlanCreateAck | null; sent: PlanCreateAck | null; pending: PlanCreateCommand | null; blocked: boolean;
};
export const planSaveOperation = 'purchasing.purchase-plan.save' as const;
export const planSendOperation = 'purchasing.purchase-plan.send' as const;
const maxScaled = 999999999999999999n;
export function planUuid(value: unknown): value is string { return typeof value === 'string' && /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/.test(value); }
function record(value: unknown): value is Record<string, unknown> { return value !== null && typeof value === 'object' && !Array.isArray(value); }
function exact(value: Record<string, unknown>, keys: string[]) { return Object.keys(value).length === keys.length && keys.every(key => Object.hasOwn(value, key)); }
function printableKey(value: unknown): value is string { return typeof value === 'string' && /^[\x21-\x7e]{1,128}$/.test(value); }
function validText(value: string, limit: number) { return [...value].length <= limit && !/[\uD800-\uDBFF](?![\uDC00-\uDFFF])|(?<![\uD800-\uDBFF])[\uDC00-\uDFFF]/u.test(value); }
export function planDate(value: unknown): value is string {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    const [year, month, day] = value.split('-').map(Number); if (year < 1000 || year > 9999) return false;
    const date = new Date(Date.UTC(year, month - 1, day)); return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day;
}
/** Separate the canonical decimal transport from Vietnamese input punctuation. */
export function parsePlanNumber(value: string, scale: 3 | 4): string | null {
    const text = value.trim(), pattern = new RegExp('^(?:[0-9]+|[1-9][0-9]{0,2}(?:\\.[0-9]{3})+)(?:,[0-9]{1,' + scale + '})?$');
    if (!pattern.test(text)) return null;
    const [integer, fraction = ''] = text.split(','), whole = integer.replaceAll('.', '').replace(/^0+(?=\d)/, '');
    if (whole.length > 18 - scale) return null;
    return `${whole}.${fraction.padEnd(scale, '0')}`;
}
function canonicalNumber(value: unknown, scale: 3 | 4): value is string { return typeof value === 'string' && new RegExp('^(?:0|[1-9][0-9]{0,' + (17 - scale) + '})\\.[0-9]{' + scale + '}$').test(value); }
export function planNumberInput(value: string, scale: 3 | 4): string {
    if (!canonicalNumber(value, scale)) return '';
    const [whole, fraction] = value.split('.'), part = scale === 3 ? fraction : fraction.replace(/0+$/, ''); return whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (part ? ',' + part : '');
}
export function planQuantityTotal(lines: Pick<PlanCreateLine, 'planned_qty'>[]): string | null {
    let sum = 0n;
    for (const line of lines) {
        if (!line.planned_qty.trim()) continue;
        const value = parsePlanNumber(line.planned_qty, 3); if (!value) return null;
        sum += BigInt(value.replace('.', '')); if (sum > maxScaled) return null;
    }
    const digits = sum.toString().padStart(4, '0'); return digits.slice(0, -3) + '.' + digits.slice(-3);
}
export function planCreateErrors(draft: PlanCreateDraft, canManageCost: boolean): Record<string, string> {
    const errors: Record<string, string> = {}, code = draft.code.trim();
    if (!planUuid(draft.supplier_id)) errors.supplier_id = 'Chọn nhà cung cấp.';
    if (!planUuid(draft.site_id)) errors.site_id = 'Chọn sạp nhận trong phạm vi được phép lập kế hoạch.';
    if (!planDate(draft.expected_date)) errors.expected_date = 'Chọn ngày nhận hợp lệ từ năm 1000 đến năm 9999.';
    if (!/^[A-Za-z0-9][A-Za-z0-9_-]{0,59}$/.test(code)) errors.code = 'Nhập mã lần giao tối đa 60 ký tự, bắt đầu bằng chữ hoặc số; chỉ gồm chữ ASCII, số, gạch ngang và gạch dưới.';
    if (!validText(draft.notes, 5000)) errors.notes = 'Ghi chú tối đa 5.000 ký tự và phải là văn bản hợp lệ.';
    if (!draft.lines.length || draft.lines.length > 200) errors.lines = 'Kế hoạch cần từ 1 đến 200 dòng hàng.';
    const products = new Set<string>();
    draft.lines.forEach((line, index) => {
        const prefix = `lines.${index}.`, qty = parsePlanNumber(line.planned_qty, 3);
        if (!planUuid(line.product_id)) errors[prefix + 'product_id'] = 'Chọn sản phẩm cho dòng hàng.';
        else if (products.has(line.product_id)) errors[prefix + 'product_id'] = 'Mỗi sản phẩm chỉ có một dòng trong kế hoạch.';
        products.add(line.product_id);
        if (!qty || BigInt(qty.replace('.', '')) === 0n) errors[prefix + 'planned_qty'] = 'Số kg dự kiến phải lớn hơn 0, tối đa 3 số lẻ và 15 chữ số phần nguyên.';
        if (line.optional_expected_cost.trim() && (!canManageCost || !parsePlanNumber(line.optional_expected_cost, 4))) errors[prefix + 'optional_expected_cost'] = !canManageCost ? 'Sạp này chưa có quyền ghi giá vốn dự kiến.' : 'Giá vốn dự kiến không âm, tối đa 4 số lẻ và 14 chữ số phần nguyên.';
    });
    if (draft.lines.length && !planQuantityTotal(draft.lines) && !Object.keys(errors).some(key => key.endsWith('.planned_qty'))) errors['lines.0.planned_qty'] = 'Tổng số kg dự kiến vượt giới hạn lưu của một kế hoạch.';
    return errors;
}
export function planCreatePayload(draft: PlanCreateDraft, canManageCost: boolean): PlanCreatePayload {
    return { site_id: draft.site_id, supplier_id: draft.supplier_id, expected_date: draft.expected_date, code: draft.code.trim().toUpperCase(), notes: draft.notes.trim() || null,
        lines: draft.lines.map(line => ({ product_id: line.product_id, planned_qty: parsePlanNumber(line.planned_qty, 3)!, ...(canManageCost && line.optional_expected_cost.trim() ? { optional_expected_cost: parsePlanNumber(line.optional_expected_cost, 4)! } : {}) })) };
}
export function deepFreezePlan<T>(value: T): T {
    if (value && typeof value === 'object') { Object.values(value).forEach(child => deepFreezePlan(child)); Object.freeze(value); } return value;
}
export function validPlanPayload(value: unknown): value is PlanCreatePayload {
    if (!record(value) || !exact(value, ['site_id', 'supplier_id', 'expected_date', 'code', 'notes', 'lines']) || !planUuid(value.site_id) || !planUuid(value.supplier_id) || !planDate(value.expected_date) || typeof value.code !== 'string' || !/^[A-Z0-9][A-Z0-9_-]{0,59}$/.test(value.code) || value.notes !== null && (typeof value.notes !== 'string' || !validText(value.notes, 5000)) || !Array.isArray(value.lines) || !value.lines.length || value.lines.length > 200) return false;
    const products = new Set<string>(); let total = 0n;
    for (const line of value.lines) {
        if (!record(line) || !exact(line, ['product_id', 'planned_qty', ...(Object.hasOwn(line, 'optional_expected_cost') ? ['optional_expected_cost'] : [])]) || !planUuid(line.product_id) || products.has(line.product_id) || !canonicalNumber(line.planned_qty, 3) || BigInt(line.planned_qty.replace('.', '')) === 0n || Object.hasOwn(line, 'optional_expected_cost') && !canonicalNumber(line.optional_expected_cost, 4)) return false;
        products.add(line.product_id); total += BigInt(line.planned_qty.replace('.', '')); if (total > maxScaled) return false;
    }
    return true;
}
export function validPlanAck(value: unknown, operation: PlanCreateOperation, key: string, siteId: string, documentId: string | null = null, version = 1): value is PlanCreateAck {
    return record(value) && value.operation === operation && value.request_key === key && value.site_id === siteId && planUuid(value.document_id) && (!documentId || value.document_id === documentId) && value.version === version && value.status === (operation === planSaveOperation ? 'DRAFT' : 'SENT');
}
export function planAck(value: Data): PlanCreateAck { return { operation: value.operation as PlanCreateOperation, request_key: String(value.request_key), site_id: String(value.site_id), document_id: String(value.document_id), status: value.status as 'DRAFT' | 'SENT', version: Number(value.version) }; }
export function validPlanWorkflow(value: unknown, actorId: string): value is PlanCreateWorkflow {
    if (!record(value) || !exact(value, ['actor_id', 'intent', 'payload', 'context', 'saved', 'sent', 'pending', 'blocked']) || !planUuid(actorId) || value.actor_id !== actorId || !['save', 'publish'].includes(String(value.intent)) || typeof value.blocked !== 'boolean' || !validPlanPayload(value.payload) || !record(value.context) || !exact(value.context, ['site_label', 'supplier_label', 'products', 'can_manage_cost']) || typeof value.context.site_label !== 'string' || typeof value.context.supplier_label !== 'string' || typeof value.context.can_manage_cost !== 'boolean' || !Array.isArray(value.context.products) || value.context.products.length !== value.payload.lines.length) return false;
    const payload = value.payload, context = value.context, contextProducts = value.context.products;
    if (contextProducts.some((product: unknown, index: number) => !record(product) || !exact(product, ['id', 'label']) || product.id !== payload.lines[index]?.product_id || typeof product.label !== 'string')) return false;
    if (!context.can_manage_cost && payload.lines.some(line => Object.hasOwn(line, 'optional_expected_cost'))) return false;
    if (value.saved !== null && (!record(value.saved) || !printableKey(value.saved.request_key) || !validPlanAck(value.saved, planSaveOperation, value.saved.request_key, payload.site_id))) return false;
    if (value.sent !== null && (!record(value.sent) || !record(value.saved) || !printableKey(value.sent.request_key) || value.sent.request_key === value.saved.request_key || !validPlanAck(value.sent, planSendOperation, value.sent.request_key, payload.site_id, String(value.saved.document_id), Number(value.saved.version) + 1))) return false;
    if (value.pending === null) return value.saved !== null;
    const command = value.pending;
    if (!record(command) || !exact(command, ['operation', 'request_key', 'document_id', 'body', 'state', 'lookup_checked', 'failure']) || !printableKey(command.request_key) || !['ready', 'saving', 'unknown'].includes(String(command.state)) || typeof command.lookup_checked !== 'boolean' || typeof command.failure !== 'string' || value.sent !== null) return false;
    if (command.operation === planSaveOperation) return value.saved === null && command.document_id === null && validPlanPayload(command.body) && JSON.stringify(command.body) === JSON.stringify(payload);
    return command.operation === planSendOperation && record(value.saved) && command.request_key !== value.saved.request_key && command.document_id === value.saved.document_id && record(command.body) && exact(command.body, ['site_id', 'version']) && command.body.site_id === payload.site_id && command.body.version === value.saved.version;
}
export function restorePlanWorkflow(value: unknown, actorId: string): PlanCreateWorkflow | null {
    if (!validPlanWorkflow(value, actorId)) return null;
    const workflow = JSON.parse(JSON.stringify(value)) as PlanCreateWorkflow;
    deepFreezePlan(workflow.payload); deepFreezePlan(workflow.context); if (workflow.saved) deepFreezePlan(workflow.saved); if (workflow.sent) deepFreezePlan(workflow.sent);
    if (workflow.pending) { deepFreezePlan(workflow.pending.body); workflow.pending.state = 'unknown'; workflow.pending.lookup_checked = false; workflow.pending.failure = 'Đã khôi phục yêu cầu. Tra cứu kết quả trước khi gửi lại; hệ thống không tự lưu hoặc phát hành.'; }
    return workflow;
}
