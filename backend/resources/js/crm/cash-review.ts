import type { Data } from './types';

export type CashReviewKind = 'all' | 'sale' | 'debt' | 'refund';
export type CashReviewFilters = { site_id: string | null; kind: CashReviewKind; page: number };
export type CashReviewSite = { id: string; code: string; name: string };
export type CashReviewPerson = { id: string; name: string };
export type CashReviewPagination = { page: number; last_page: number; total: number; per_page: number };
export type CashCountCard = {
    id: string; code: string; site: CashReviewSite; version: number; status: 'SUBMITTED'; shift_id: string;
    expected_amount: string; counted_amount: string; difference_amount: string; staff: CashReviewPerson | null;
    denominations: { denomination: string; quantity: string; amount: string }[]; explanation: string | null; submitted_at: string | null;
    permissions: { approve: boolean; return: boolean };
};
export type CashRemittanceCard = {
    id: string; code: string; site: CashReviewSite; version: number; status: 'PENDING_CONFIRMATION'; shift_id: string;
    amount: string; giver: CashReviewPerson | null; recipient: CashReviewPerson | null; is_recipient: boolean;
    permissions: { confirm: boolean };
};
export type CashReviewReceipt = {
    id: string; document_id: string; kind: Exclude<CashReviewKind, 'all'>; code: string; occurred_at: string; content: string;
    creator: CashReviewPerson | null; site: CashReviewSite; signed_amount: string;
    components: { current_sale: string; debt_collection: string; historical_refund: string } | null;
    source_version: number; customer_available: boolean; customer: { id: string; code: string; name: string } | null;
    sale_available: boolean; sale: { id: string; code: string } | null; return_id: string | null;
    refund_details: { payout_number: number; obligation_amount: string; paid_amount: string } | null;
};
type CashMetric = { available: boolean; amount: string | null; caption: string };
export type CashReviewData = {
    as_of: string; captured_at: string; basis: 'EFFECTIVE_RECEIPTS_AND_RETURN_PAYOUTS'; filters: CashReviewFilters;
    scope: { site_ids: string[]; payment_site_ids: string[]; cash_site_ids: string[]; remit_site_ids: string[]; selected_site: { id: string; label: string } | null; payments_label: string; queue_label: string };
    period: { available: boolean; reason: string | null; id: string | null; code: string | null; label: string | null; start_date: string | null; end_date: string | null };
    summary: {
        current_sale: CashMetric;
        debt_collected: CashMetric & { receipt_count: number | null };
        refund_paid: CashMetric & { remaining_available: boolean; remaining_amount: string | null };
        pending: { available: boolean; count: number | null; submitted_count: number | null; remittance_count: number | null; caption: string };
    };
    queue: { counts: { available: boolean; total: number | null; oldest: CashCountCard | null }; remittances: { available: boolean; total: number | null; oldest: CashRemittanceCard | null } };
    receipts: { available: boolean; rows: CashReviewReceipt[]; pagination: CashReviewPagination };
    semantics: { receipts: string; period: string; mixed: string; refunds: string; queue: string }; source_fingerprint: string;
};

export type CashOperation = 'cash.counts.approve' | 'cash.counts.return' | 'cash.fund-movements.confirm';
export type RemittanceInput = { schema: 1; expected_version: number; expected_shift_id: string; actual_amount: string; remainder_not_delivered: boolean; reason: string };
export type RemittancePreview = Omit<RemittanceInput, 'reason'> & { operation: 'cash.fund-movements.confirm'; movement_id: string; site_id: string; giver_id: string; recipient_id: string; amount: string; preview_token: string; expires_at: string };
export type CashCommand = {
    operation: CashOperation; request_key: string; actor_id: string; site_id: string; document_id: string; document_code: string;
    body: Readonly<{ expected_version: number; reason?: string } | (RemittanceInput & { preview_token: string })>;
    context: Readonly<{ shift_id: string; amount?: string; recipient_id?: string }>;
    state: 'ready' | 'saving' | 'unknown'; lookup_checked: boolean; token_refresh_allowed: boolean; failure: string;
};

const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
export function cashUuid(value: unknown): value is string { return typeof value === 'string' && uuid.test(value); }
export function cashVersion(value: unknown): value is number { return Number.isSafeInteger(value) && Number(value) >= 1 && Number(value) <= 4294967295; }
export function cashMoney(value: unknown): value is string { return typeof value === 'string' && /^(?:0|[1-9][0-9]{0,19})$/.test(value); }
/** Office cash money is an integer string; UI dots only separate Vietnamese thousands. */
export function cashMoneyInput(value: string): string | null {
    const text = value.trim();
    if (!/^(?:[0-9]+|[1-9][0-9]{0,2}(?:\.[0-9]{3})+)$/.test(text)) return null;
    const canonical = text.replaceAll('.', '').replace(/^0+(?=\d)/, ''); return cashMoney(canonical) ? canonical : null;
}
export function cashReasonError(value: string): string | null {
    if (!value.trim()) return 'Nhập lý do thực tế trước khi tiếp tục.';
    if (value.includes('\0') || [...value].length > 2000 || new TextEncoder().encode(value).length > 4000 || /[\uD800-\uDBFF](?![\uDC00-\uDFFF])|(?<![\uD800-\uDBFF])[\uDC00-\uDFFF]/u.test(value)) return 'Lý do tối đa 2.000 ký tự, 4.000 byte UTF-8 và không chứa ký tự không hợp lệ.';
    return null;
}
function exactKeys(value: Record<string, unknown>, keys: string[]) { return Object.keys(value).length === keys.length && keys.every(key => Object.hasOwn(value, key)); }
function record(value: unknown): value is Record<string, unknown> { return value !== null && typeof value === 'object' && !Array.isArray(value); }
export function validCashCommand(value: unknown, actorId: string): value is CashCommand {
    if (!record(value) || !exactKeys(value, ['operation', 'request_key', 'actor_id', 'site_id', 'document_id', 'document_code', 'body', 'context', 'state', 'lookup_checked', 'token_refresh_allowed', 'failure']) || !['cash.counts.approve', 'cash.counts.return', 'cash.fund-movements.confirm'].includes(String(value.operation)) || value.actor_id !== actorId || !cashUuid(actorId) || !cashUuid(value.site_id) || !cashUuid(value.document_id) || typeof value.document_code !== 'string' || typeof value.lookup_checked !== 'boolean' || typeof value.token_refresh_allowed !== 'boolean' || value.token_refresh_allowed && value.operation !== 'cash.fund-movements.confirm' || typeof value.failure !== 'string' || typeof value.request_key !== 'string' || !/^[\x21-\x7e]{1,128}$/.test(value.request_key) || !['ready', 'saving', 'unknown'].includes(String(value.state)) || !record(value.body) || !record(value.context) || !cashUuid(value.context.shift_id) || !cashVersion(value.body.expected_version)) return false;
    const body = value.body, context = value.context;
    if (value.operation === 'cash.counts.approve') return Number(body.expected_version) < 4294967295 && exactKeys(body, ['expected_version']) && exactKeys(context, ['shift_id']);
    if (value.operation === 'cash.counts.return') return Number(body.expected_version) < 4294967295 && exactKeys(body, ['expected_version', 'reason']) && exactKeys(context, ['shift_id']) && typeof body.reason === 'string' && body.reason === body.reason.trim() && !cashReasonError(body.reason);
    return exactKeys(body, ['schema', 'expected_version', 'expected_shift_id', 'actual_amount', 'remainder_not_delivered', 'reason', 'preview_token']) && exactKeys(context, ['shift_id', 'amount', 'recipient_id']) && body.schema === 1 && body.expected_shift_id === context.shift_id && cashMoney(body.actual_amount) && body.actual_amount !== '0' && cashMoney(context.amount) && BigInt(body.actual_amount) <= BigInt(context.amount) && typeof body.remainder_not_delivered === 'boolean' && body.remainder_not_delivered === (BigInt(body.actual_amount) < BigInt(context.amount)) && typeof body.reason === 'string' && body.reason === body.reason.trim() && !cashReasonError(body.reason) && typeof body.preview_token === 'string' && body.preview_token.length > 0 && body.preview_token.length <= 16384 && context.recipient_id === actorId;
}
export function validCashResult(result: Data, command: CashCommand): boolean {
    if (result.operation !== command.operation || result.request_key !== command.request_key || result.site_id !== command.site_id || result.document_id !== command.document_id || result.version !== command.body.expected_version + 1) return false;
    if (command.operation !== 'cash.fund-movements.confirm') return result.status === (command.operation === 'cash.counts.approve' ? 'APPROVED' : 'DRAFT');
    return result.schema === 1 && result.document_type === 'CASH_FUND_MOVEMENT' && result.status === 'POSTED' && result.code === command.document_code && result.amount === command.context.amount && 'actual_amount' in command.body && result.actual_amount === command.body.actual_amount && cashUuid(result.cash_event_id);
}
export function cashCommandLabel(operation: CashOperation): string { return operation === 'cash.counts.approve' ? 'Duyệt kiểm quỹ' : operation === 'cash.counts.return' ? 'Trả sửa kiểm quỹ' : 'Xác nhận phiếu nộp tiền'; }
export function cashTokenRefreshRejected(command: CashCommand, wasUnknown: boolean, status: number, code: string): boolean {
    return command.operation === 'cash.fund-movements.confirm' && wasUnknown && command.lookup_checked && status === 409 && ['CASH_MOVEMENT_PREVIEW_EXPIRED', 'CASH_MOVEMENT_PREVIEW_STALE'].includes(code);
}

/** Transport tokens are excluded from the native command's canonical financial intent. */
export function refreshCashToken(command: CashCommand, result: Data): CashCommand['body'] | null {
    if (command.operation !== 'cash.fund-movements.confirm' || !command.token_refresh_allowed || !('actual_amount' in command.body)) return null;
    const body = command.body;
    if (result.schema !== body.schema || result.operation !== command.operation || result.movement_id !== command.document_id || result.site_id !== command.site_id || result.recipient_id !== command.actor_id || result.expected_version !== body.expected_version || result.expected_shift_id !== body.expected_shift_id || result.amount !== command.context.amount || result.actual_amount !== body.actual_amount || result.remainder_not_delivered !== body.remainder_not_delivered || typeof result.preview_token !== 'string' || !result.preview_token || result.preview_token.length > 16384 || typeof result.expires_at !== 'string' || !Number.isFinite(Date.parse(result.expires_at)) || Date.parse(result.expires_at) <= Date.now()) return null;
    return Object.freeze({ ...body, preview_token: result.preview_token });
}
