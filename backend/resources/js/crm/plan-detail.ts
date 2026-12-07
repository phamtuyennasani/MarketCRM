import type { Data } from './types';

export type PlanDetailKind = 'PLAN' | 'RECEIPT';
export type PlanDetailProduct = { id: string; code: string; name: string };
export type PlanDetailLot = { id: string; lot_code: string; origin_received_at: string | null; cost_available: boolean; cost_status: 'KNOWN' | 'PENDING' | null; cost_due_date: string | null; unit_cost: string | null };
export type PlanDetailReceipt = {
    id: string; code: string; receipt_channel: string; source_kind: string; delivery_ref: string | null; received_at: string;
    received_by: { id: string; name: string } | null; total_qty: string; has_discrepancy: boolean; notes: string | null;
    lines: { id: string; product: PlanDetailProduct; condition: 'SELLABLE' | 'HOLD'; accepted_qty: string; remaining_before_qty: string | null; over_received_qty: string | null; discrepancy_note: string | null; lot: PlanDetailLot }[];
};
export type PlanDetailData = {
    as_of: string; basis: 'CURRENT_PLAN_AND_POSTED_RECEIPTS'; kind: PlanDetailKind;
    document: { id: string; code: string; status: string; version: number; site: { id: string; code: string; name: string }; expected_date: string | null; notes: string | null; sent_at: string | null; closed_at: string | null; close_reason: string | null };
    scope: { site_id: string; label: string; supplier_available: boolean; costs_available: boolean; receipts_available: boolean };
    supplier: { id: string; code: string; name: string } | null;
    progress: { planned_available: boolean; received_available: boolean; remaining_available: boolean; planned_qty: string | null; received_qty: string | null; remaining_qty: string | null; condition_breakdown_available: boolean; sellable_qty: string | null; hold_qty: string | null };
    lines: { id: string; product: PlanDetailProduct; planned_qty: string | null; received_qty: string | null; remaining_qty: string | null; expected_date: string | null; expected_cost_available: boolean; optional_expected_cost: string | null }[];
    receipts: { available: boolean; total: number | null; rows: PlanDetailReceipt[] };
    permissions: { close_short: boolean; receive: boolean; view_costs: boolean; enter_costs: boolean };
    cost_url?: string | null; semantics: { quantities: string; receipts: string; prices: string; close_short: string }; source_fingerprint: string;
};
export type CloseShortChoice = 'supplier_no_replacement' | 'damaged_in_transit' | 'settle_actual';
export type CloseShortBody = { site_id: string; version: number; reason: string };
export type CloseShortCommand = {
    readonly operation: 'purchasing.purchase-plan.close-short'; readonly request_key: string; readonly actor_id: string;
    readonly document_id: string; readonly document_code: string; readonly site_id: string; readonly site_label: string;
    readonly remaining_qty: string; readonly choice: CloseShortChoice; readonly evidence: string; readonly body: Readonly<CloseShortBody>;
    state: 'ready' | 'saving' | 'unknown'; lookup_checked: boolean; failure: string;
};
export const closeShortOperation = 'purchasing.purchase-plan.close-short' as const;
export function detailUuid(value: unknown): value is string { return typeof value === 'string' && /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/.test(value); }
export function detailCostHref(value: unknown, siteId: string): string {
    if (typeof value !== 'string' || !value.startsWith('/crm/lot-costs/') || !detailUuid(siteId)) return '';
    try {
        const url = new URL(value, 'https://crm.invalid');
        const lot = /^\/crm\/lot-costs\/([^/]+)\/focus$/.exec(url.pathname)?.[1];
        if (url.origin !== 'https://crm.invalid' || !detailUuid(lot) || url.hash || [...url.searchParams].length !== 1 || url.searchParams.get('site_id') !== siteId) return '';
        return url.pathname + '?site_id=' + encodeURIComponent(siteId);
    } catch { return ''; }
}
export function detailQuantity(value: string | null | undefined): string {
    if (typeof value !== 'string' || !/^-?\d+(?:\.\d{1,3})?$/.test(value)) return '—';
    const [whole, fraction = ''] = value.split('.'); return whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + fraction.padEnd(3, '0');
}
export function positiveDetailQuantity(value: unknown): value is string { return typeof value === 'string' && /^(?:0|[1-9][0-9]{0,14})\.\d{3}$/.test(value) && /[1-9]/.test(value); }
export function closeShortChoices(remaining: string | null | undefined): { value: CloseShortChoice; label: string }[] {
    return [
        { value: 'supplier_no_replacement', label: 'Nhà cung cấp không giao bù ' + (positiveDetailQuantity(remaining) ? detailQuantity(remaining) + ' kg' : 'phần thiếu') },
        { value: 'damaged_in_transit', label: 'Hàng hư trên xe, sạp từ chối nhận phần thiếu' },
        { value: 'settle_actual', label: 'Chốt lại số lượng theo thực tế cân' },
    ];
}
function validUnicode(value: string) { return !/[\uD800-\uDBFF](?![\uDC00-\uDFFF])|(?<![\uD800-\uDBFF])[\uDC00-\uDFFF]/u.test(value); }
export function closeShortReason(choice: string, evidence: string, remaining: string): string | null {
    const selected = closeShortChoices(remaining).find(item => item.value === choice); return selected ? selected.label + '\nCăn cứ: ' + evidence.trim() : null;
}
export function closeShortErrors(choice: string, evidence: string, remaining: string | null | undefined): Record<string, string> {
    const errors: Record<string, string> = {};
    if (!closeShortChoices(remaining).some(item => item.value === choice)) errors.choice = 'Chọn lý do đóng thiếu.';
    if (!evidence.trim()) errors.evidence = 'Nhập căn cứ đối soát thực tế để lưu cùng quyết định.';
    else if (!validUnicode(evidence)) errors.evidence = 'Căn cứ đối soát phải là văn bản hợp lệ.';
    if (!positiveDetailQuantity(remaining)) errors.choice = 'Chưa có phần thiếu được xác minh để đóng.';
    const combined = remaining ? closeShortReason(choice, evidence, remaining) : null;
    if (combined && [...combined].length > 1000) errors.evidence = 'Tổng lý do và căn cứ đối soát tối đa 1.000 ký tự.';
    return errors;
}
function record(value: unknown): value is Record<string, unknown> { return value !== null && typeof value === 'object' && !Array.isArray(value); }
function exact(value: Record<string, unknown>, keys: string[]) { return Object.keys(value).length === keys.length && keys.every(key => Object.hasOwn(value, key)); }
export function validCloseShortCommand(value: unknown, actorId: string, documentId: string): value is CloseShortCommand {
    if (!record(value) || !exact(value, ['operation', 'request_key', 'actor_id', 'document_id', 'document_code', 'site_id', 'site_label', 'remaining_qty', 'choice', 'evidence', 'body', 'state', 'lookup_checked', 'failure']) || value.operation !== closeShortOperation || value.actor_id !== actorId || value.document_id !== documentId || !detailUuid(actorId) || !detailUuid(documentId) || !detailUuid(value.site_id) || typeof value.document_code !== 'string' || !value.document_code.trim() || typeof value.site_label !== 'string' || !value.site_label.trim() || typeof value.request_key !== 'string' || !/^[\x21-\x7e]{1,128}$/.test(value.request_key) || !positiveDetailQuantity(value.remaining_qty) || typeof value.choice !== 'string' || typeof value.evidence !== 'string' || value.evidence !== value.evidence.trim() || Object.keys(closeShortErrors(value.choice, value.evidence, value.remaining_qty)).length || !record(value.body) || !exact(value.body, ['site_id', 'version', 'reason']) || value.body.site_id !== value.site_id || !Number.isSafeInteger(value.body.version) || Number(value.body.version) < 1 || Number(value.body.version) > 4294967295 || value.body.reason !== closeShortReason(value.choice, value.evidence, value.remaining_qty) || !['ready', 'saving', 'unknown'].includes(String(value.state)) || typeof value.lookup_checked !== 'boolean' || typeof value.failure !== 'string') return false;
    return true;
}
export function restoreCloseShortCommand(value: unknown, actorId: string, documentId: string): CloseShortCommand | null {
    if (!validCloseShortCommand(value, actorId, documentId)) return null;
    const command = JSON.parse(JSON.stringify(value)) as CloseShortCommand;
    Object.freeze(command.body); command.state = 'unknown'; command.lookup_checked = false; command.failure = 'Đã khôi phục yêu cầu đóng thiếu. Tra cứu kết quả trước khi gửi lại; hệ thống không tự gửi.'; return command;
}
export function validCloseShortAck(value: Data, command: CloseShortCommand): boolean {
    return value.operation === command.operation && value.request_key === command.request_key && value.site_id === command.site_id && value.document_id === command.document_id && value.status === 'CLOSED_SHORT' && value.version === command.body.version + 1 && Number.isSafeInteger(value.version) && Number(value.version) <= 4294967295;
}
