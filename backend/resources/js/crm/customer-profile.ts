export const customerRecord = (value: unknown): value is Record<string, unknown> => !!value && typeof value === 'object' && !Array.isArray(value);
export const customerKeys = (value: Record<string, unknown>, keys: readonly string[]) => Object.keys(value).length === keys.length && keys.every(key => Object.hasOwn(value, key));
export const customerUuid = (value: unknown): value is string => typeof value === 'string' && /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(value);
export const customerVersion = (value: unknown): value is number => Number.isInteger(value) && Number(value) >= 1 && Number(value) <= 4294967295;
export const customerInstant = (value: unknown): value is string => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/.test(value) && !Number.isNaN(Date.parse(value)) && new Date(Date.parse(value)).toISOString() === value.slice(0, 23) + 'Z';
export const customerInteger = (value: unknown): value is string => typeof value === 'string' && /^(?:0|-?[1-9]\d*)$/.test(value);
const text = (value: unknown, max: number): value is string => typeof value === 'string' && [...value].length <= max;
const optional = (value: unknown, max: number) => value === null || text(value, max);
export type CustomerFields = { code: string; name: string; phone: string | null; address: string | null; notes: string | null; type: 'WHOLESALE' | 'RETAIL'; is_active: boolean };
export type CustomerEntry = CustomerFields & { id: string; version: number; created_at: string | null; updated_at: string | null };
export type CustomerMode = 'create' | 'update';
export type CustomerBody = CustomerFields & { confirm_duplicate_phone: boolean; version?: number };
export type CustomerDraft = { code: string; name: string; phone: string; address: string; notes: string; type: 'WHOLESALE' | 'RETAIL'; is_active: boolean };
export type CustomerFilters = { customer_id: string | null; site_id: string | null; ledger_page: number };
export type CustomerSite = { id: string; code: string; name: string };
export type CustomerDebtRow = { site: CustomerSite; account_id: string | null; initialization_status: 'READY' | 'NOT_INITIALIZED_AT_AS_OF' | 'NO_PERMISSION'; available: boolean; current_debt: string | null; reason: null | 'NOT_INITIALIZED_AT_AS_OF' | 'NO_PERMISSION' };
export type CustomerDebtTotal = { available: boolean; complete: boolean; amount: string | null; known_subtotal: string | null; known_site_count: number; unknown_site_count: number; unavailable_site_count: number };
export type CustomerLedgerRow = { id: string; site: CustomerSite; source_type: string; source_id: string; source_code: string | null; entry_type: string; entry_label: string; signed_amount: string; posted_at: string; document_url: null };
export type CustomerData = {
    as_of: string; filters: CustomerFilters; capabilities: { manage: boolean };
    scope: { site_ids: string[]; customer_site_ids: string[]; debt_site_ids: string[]; selected_site_id: string | null; label: string };
    customer: CustomerEntry | null;
    debt: { available: boolean; reason: null | 'NO_CUSTOMER' | 'NO_FINANCIAL_PERMISSION'; rows: CustomerDebtRow[]; total: CustomerDebtTotal };
    ledger: { available: boolean; complete: boolean; reason: null | 'NO_CUSTOMER' | 'NO_FINANCIAL_PERMISSION' | 'NO_INITIALIZED_ACCOUNTS'; rows: CustomerLedgerRow[]; pagination: { page: number; last_page: number; total: number; per_page: 20 } };
};
export const customerFieldNames = ['code', 'name', 'phone', 'address', 'notes', 'type', 'is_active'] as const;
export function customerFields(value: CustomerFields): CustomerFields { return { code: value.code, name: value.name, phone: value.phone, address: value.address, notes: value.notes, type: value.type, is_active: value.is_active }; }
export function validCustomerFields(value: unknown): value is CustomerFields {
    return customerRecord(value) && typeof value.code === 'string' && /^[A-Z0-9][A-Z0-9_-]{0,39}$/.test(value.code) && text(value.name, 200) && !!value.name && value.name.trim() === value.name && optional(value.phone, 32) && (value.phone === null || value.phone === '' || /^[0-9+().\s-]+$/u.test(String(value.phone))) && optional(value.address, 500) && optional(value.notes, 5000) && ['WHOLESALE', 'RETAIL'].includes(String(value.type)) && typeof value.is_active === 'boolean';
}
export function validCustomerEntry(value: unknown): value is CustomerEntry { return customerRecord(value) && customerKeys(value, [...customerFieldNames, 'id', 'version', 'created_at', 'updated_at']) && customerUuid(value.id) && customerVersion(value.version) && (value.created_at === null || customerInstant(value.created_at)) && (value.updated_at === null || customerInstant(value.updated_at)) && validCustomerFields(value); }
export function validCustomerBody(value: unknown, mode: CustomerMode): value is CustomerBody { return customerRecord(value) && customerKeys(value, [...customerFieldNames, 'confirm_duplicate_phone', ...(mode === 'update' ? ['version'] : [])]) && typeof value.confirm_duplicate_phone === 'boolean' && (mode === 'create' || customerVersion(value.version)) && ['phone', 'address', 'notes'].every(field => value[field] === null || typeof value[field] === 'string' && !!value[field] && value[field].trim() === value[field]) && validCustomerFields(value); }
export function sameCustomerFields(left: CustomerFields, right: CustomerFields) { return customerFieldNames.every(field => left[field] === right[field]); }
export function sameCustomerBody(left: CustomerBody, right: CustomerBody) { return sameCustomerFields(left, right) && left.confirm_duplicate_phone === right.confirm_duplicate_phone && left.version === right.version && Object.hasOwn(left, 'version') === Object.hasOwn(right, 'version'); }
export function customerDraft(row: CustomerFields | null = null): CustomerDraft { return { code: row?.code ?? '', name: row?.name ?? '', phone: row?.phone ?? '', address: row?.address ?? '', notes: row?.notes ?? '', type: row?.type ?? 'WHOLESALE', is_active: row?.is_active ?? true }; }
export function customerDraftBody(draft: CustomerDraft, version?: number, confirm = false): CustomerBody { const nullable = (value: string) => value.trim() || null; return { code: draft.code.trim().toUpperCase(), name: draft.name.trim(), phone: nullable(draft.phone), address: nullable(draft.address), notes: nullable(draft.notes), type: draft.type, is_active: draft.is_active, confirm_duplicate_phone: confirm, ...(version === undefined ? {} : { version }) }; }
export function customerDraftErrors(draft: CustomerDraft): Record<string, string> {
    const errors: Record<string, string> = {}, body = customerDraftBody(draft);
    if (!body.code) errors.code = 'Nhập mã khách hàng.';
    else if (!/^[A-Za-z0-9][A-Za-z0-9_-]{0,39}$/.test(draft.code.trim())) errors.code = 'Mã khách tối đa 40 ký tự; bắt đầu bằng chữ hoặc số, chỉ gồm chữ, số, gạch ngang và gạch dưới.';
    if (!body.name) errors.name = 'Nhập tên khách hàng.';
    else if ([...body.name].length > 200) errors.name = 'Tên khách hàng không vượt quá 200 ký tự.';
    if (body.phone !== null && ([...body.phone].length > 32 || !/^[0-9+().\s-]+$/u.test(body.phone))) errors.phone = 'Số điện thoại tối đa 32 ký tự, chỉ gồm số, khoảng trắng và dấu + ( ) . -; có thể để trống.';
    if (body.address !== null && [...body.address].length > 500) errors.address = 'Địa chỉ không vượt quá 500 ký tự.';
    if (body.notes !== null && [...body.notes].length > 5000) errors.notes = 'Ghi chú không vượt quá 5.000 ký tự.';
    if (!['WHOLESALE', 'RETAIL'].includes(body.type)) errors.type = 'Chọn loại khách sỉ hoặc khách lẻ.';
    return errors;
}
const ids = (value: unknown): value is string[] => Array.isArray(value) && value.every(customerUuid) && new Set(value).size === value.length;
const count = (value: unknown) => Number.isSafeInteger(value) && Number(value) >= 0;
const site = (value: unknown): value is CustomerSite => customerRecord(value) && customerUuid(value.id) && text(value.code, 255) && text(value.name, 255);
const sources = ['OPENING_RECEIVABLE', 'RECEIVABLE_ADJUSTMENT', 'PAYMENT_RECEIPT', 'SALE_SETTLEMENT_SNAPSHOT', 'SETTLEMENT_CORRECTION', 'RETURN_FINANCIAL_RESOLUTION'];
const entries = ['OPENING', 'SALE_CREDIT', 'DEBT_COLLECTION', 'RETURN_DEBT_CANCEL', 'ADJUSTMENT', 'CORRECTION'];
export function validCustomerData(value: unknown): value is CustomerData {
    if (!customerRecord(value) || !customerInstant(value.as_of) || !customerRecord(value.filters) || !customerRecord(value.capabilities) || typeof value.capabilities.manage !== 'boolean' || !customerRecord(value.scope) || !customerRecord(value.debt) || !customerRecord(value.ledger)) return false;
    const f = value.filters, s = value.scope, d = value.debt, l = value.ledger;
    if (!ids(s.site_ids) || !ids(s.customer_site_ids) || !ids(s.debt_site_ids)) return false;
    const siteIds = s.site_ids, customerSites = s.customer_site_ids, debtSites = s.debt_site_ids;
    if ((f.customer_id !== null && !customerUuid(f.customer_id)) || (f.site_id !== null && !customerUuid(f.site_id)) || !Number.isSafeInteger(f.ledger_page) || Number(f.ledger_page) < 1 || !text(s.label, 1000) || s.selected_site_id !== f.site_id || (f.site_id !== null && (siteIds.length !== 1 || siteIds[0] !== f.site_id)) || !customerSites.every(id => siteIds.includes(id)) || !debtSites.every(id => customerSites.includes(id))) return false;
    if (f.customer_id === null ? value.customer !== null : !validCustomerEntry(value.customer) || value.customer.id !== f.customer_id) return false;
    if (!Array.isArray(d.rows) || !customerRecord(d.total) || !Array.isArray(l.rows) || !customerRecord(l.pagination)) return false;
    if (d.rows.length !== (value.customer === null ? 0 : s.site_ids.length)) return false;
    let subtotal = 0n, known = 0, unknown = 0, unavailable = 0;
    const seen = new Set<string>();
    for (const row of d.rows) {
        if (!customerRecord(row) || !site(row.site) || !s.site_ids.includes(row.site.id) || seen.has(row.site.id)) return false;
        seen.add(row.site.id);
        if (row.available === true) {
            if (!s.debt_site_ids.includes(row.site.id) || row.initialization_status !== 'READY' || row.reason !== null || !customerUuid(row.account_id) || !customerInteger(row.current_debt)) return false;
            known++; subtotal += BigInt(row.current_debt);
        } else if (row.available === false && row.current_debt === null) {
            if (s.debt_site_ids.includes(row.site.id)) { if (row.initialization_status !== 'NOT_INITIALIZED_AT_AS_OF' || row.reason !== 'NOT_INITIALIZED_AT_AS_OF' || row.account_id !== null && !customerUuid(row.account_id)) return false; unknown++; }
            else { if (row.initialization_status !== 'NO_PERMISSION' || row.reason !== 'NO_PERMISSION' || row.account_id !== null) return false; unavailable++; }
        } else return false;
    }
    const total = d.total, complete = value.customer !== null && s.site_ids.length > 0 && known === s.site_ids.length;
    if (total.available !== complete || total.complete !== complete || total.amount !== (complete ? String(subtotal) : null) || total.known_subtotal !== (known ? String(subtotal) : null) || total.known_site_count !== known || total.unknown_site_count !== unknown || total.unavailable_site_count !== unavailable) return false;
    const debtAvailable = value.customer !== null && s.debt_site_ids.length > 0, reason = value.customer === null ? 'NO_CUSTOMER' : !debtAvailable ? 'NO_FINANCIAL_PERMISSION' : null;
    if (d.available !== debtAvailable || d.reason !== reason || l.available !== (known > 0) || l.complete !== complete || l.reason !== (reason ?? (known ? null : 'NO_INITIALIZED_ACCOUNTS'))) return false;
    const p = l.pagination;
    if (!count(p.total) || !Number.isSafeInteger(p.page) || Number(p.page) < 1 || p.page !== f.ledger_page || p.last_page !== Math.max(1, Math.ceil(Number(p.total) / 20)) || Number(p.page) > Number(p.last_page) || p.per_page !== 20 || l.rows.length > 20 || l.rows.length > Number(p.total) || !known && (l.rows.length || p.total !== 0)) return false;
    const ledgerIds = new Set<string>();
    return l.rows.every(row => { if (!customerRecord(row) || !customerUuid(row.id) || ledgerIds.has(row.id) || !site(row.site) || !debtSites.includes(row.site.id) || !customerUuid(row.source_id) || !sources.includes(String(row.source_type)) || !entries.includes(String(row.entry_type)) || !text(row.entry_label, 500) || !optional(row.source_code, 255) || !customerInteger(row.signed_amount) || !customerInstant(row.posted_at) || row.document_url !== null) return false; ledgerIds.add(row.id); return true; });
}
export function customerMoney(value: string | null | undefined, signed = false) { if (!customerInteger(value)) return '—'; const amount = BigInt(value), absolute = (amount < 0n ? -amount : amount).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.'); return (amount < 0n ? '-' : signed && amount > 0n ? '+' : '') + absolute + 'đ'; }
export function customerDebtCaption(total: CustomerDebtTotal) { return total.complete ? 'Tổng nợ: ' + customerMoney(total.amount) : total.known_site_count ? 'Đã xác minh: ' + customerMoney(total.known_subtotal) : 'Chưa có số dư đầy đủ'; }
export function customerFieldErrors(body: Record<string, unknown>): Record<string, string> { const details = customerRecord(body.details) ? body.details : {}, source = customerRecord(details.errors) ? details.errors : customerRecord(body.errors) ? body.errors : {}, result: Record<string, string> = {}; for (const [key, value] of Object.entries(source)) { const field = key.replace(/^body\./, ''); if (customerFieldNames.includes(field as typeof customerFieldNames[number]) && !result[field]) result[field] = Array.isArray(value) ? String(value[0] ?? '') : String(value); } return result; }
export type CustomerDuplicate = { id: string; code: string; name: string; phone: string | null; is_active: boolean };
export type CustomerDuplicateDetails = { count: number; matches: CustomerDuplicate[] };
export function customerDuplicateDetails(body: Record<string, unknown>): CustomerDuplicateDetails | null {
    const details = customerRecord(body.details) ? body.details : {};
    if (body.code !== 'CUSTOMER_PHONE_DUPLICATE' || !Number.isInteger(details.duplicate_count) || Number(details.duplicate_count) < 1 || Number(details.duplicate_count) > 5 || details.duplicates !== undefined && !Array.isArray(details.duplicates)) return null;
    const matches: CustomerDuplicate[] = [];
    for (const row of (details.duplicates ?? []) as unknown[]) { if (!customerRecord(row) || !customerUuid(row.id) || !text(row.code, 40) || !text(row.name, 200) || !optional(row.phone, 32) || typeof row.is_active !== 'boolean') return null; matches.push({ id: row.id, code: row.code, name: row.name, phone: row.phone as string | null, is_active: row.is_active }); }
    if (matches.length > Number(details.duplicate_count) || new Set(matches.map(row => row.id)).size !== matches.length) return null;
    return { count: Number(details.duplicate_count), matches };
}
