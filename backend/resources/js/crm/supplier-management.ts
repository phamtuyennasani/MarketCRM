export const supplierRecord = (value: unknown): value is Record<string, unknown> => !!value && typeof value === 'object' && !Array.isArray(value);
export const supplierKeys = (value: Record<string, unknown>, keys: string[]) => Object.keys(value).length === keys.length && keys.every(key => Object.hasOwn(value, key));
export const supplierUuid = (value: unknown): value is string => typeof value === 'string' && /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(value);
export const supplierVersion = (value: unknown): value is number => Number.isInteger(value) && Number(value) >= 1 && Number(value) <= 4294967295;
const text = (value: unknown, max: number): value is string => typeof value === 'string' && [...value].length <= max;
const instant = (value: unknown): value is string => {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/.test(value)) return false;
    const milliseconds = Date.parse(value);
    return !Number.isNaN(milliseconds) && new Date(milliseconds).toISOString() === value.slice(0, 23) + 'Z';
};
const optional = (value: unknown, max: number) => value === null || text(value, max);
export type SupplierFields = { code: string; name: string; phone: string | null; address: string | null; contact: string | null; notes: string | null; is_active: boolean };
export type SupplierEntry = SupplierFields & { id: string; version: number; created_at: string | null; updated_at: string | null };
export type SupplierMode = 'create' | 'update';
export type SupplierBody = SupplierFields & { version?: number };
export type SupplierDraft = { code: string; name: string; phone: string; address: string; contact: string; notes: string; is_active: boolean };
export type SupplierFilters = { search: string; active: 'all' | '1' | '0'; page: number; supplier_id: string | null };
export type SupplierData = { as_of: string; filters: SupplierFilters; capabilities: { manage: boolean }; records: { rows: SupplierEntry[]; pagination: { page: number; last_page: number; total: number; per_page: 20 } }; selected: SupplierEntry | null };
export const supplierFieldNames = ['code', 'name', 'phone', 'address', 'contact', 'notes', 'is_active'] as const;
export function supplierFields(value: SupplierFields): SupplierFields { return { code: value.code, name: value.name, phone: value.phone, address: value.address, contact: value.contact, notes: value.notes, is_active: value.is_active }; }
export function validSupplierFields(value: unknown): value is SupplierFields {
    return supplierRecord(value) && typeof value.code === 'string' && /^[A-Z0-9][A-Z0-9_-]{0,39}$/.test(value.code) && text(value.name, 200) && value.name.length > 0 && value.name.trim() === value.name && optional(value.phone, 32) && (value.phone === null || value.phone === '' || /^[0-9+().\s-]+$/u.test(String(value.phone))) && optional(value.address, 500) && optional(value.contact, 200) && optional(value.notes, 5000) && typeof value.is_active === 'boolean';
}
export function validSupplierEntry(value: unknown): value is SupplierEntry { return supplierRecord(value) && supplierKeys(value, [...supplierFieldNames, 'id', 'version', 'created_at', 'updated_at']) && supplierUuid(value.id) && supplierVersion(value.version) && (value.created_at === null || instant(value.created_at)) && (value.updated_at === null || instant(value.updated_at)) && validSupplierFields(value); }
export function validSupplierBody(value: unknown, mode: SupplierMode): value is SupplierBody { return supplierRecord(value) && supplierKeys(value, [...supplierFieldNames, ...(mode === 'update' ? ['version'] : [])]) && (mode === 'create' || supplierVersion(value.version)) && ['phone', 'address', 'contact', 'notes'].every(field => value[field] === null || typeof value[field] === 'string' && value[field].length > 0 && value[field].trim() === value[field]) && validSupplierFields(value); }
export function sameSupplierFields(left: SupplierFields, right: SupplierFields) { return supplierFieldNames.every(field => left[field] === right[field]); }
export function sameSupplierBody(left: SupplierBody, right: SupplierBody) { return sameSupplierFields(left, right) && left.version === right.version && Object.hasOwn(left, 'version') === Object.hasOwn(right, 'version'); }
export function supplierDraft(row: SupplierFields | null = null): SupplierDraft { return { code: row?.code ?? '', name: row?.name ?? '', phone: row?.phone ?? '', address: row?.address ?? '', contact: row?.contact ?? '', notes: row?.notes ?? '', is_active: row?.is_active ?? true }; }
export function supplierDraftBody(draft: SupplierDraft, version?: number): SupplierBody { const nullable = (value: string) => value.trim() || null; return { code: draft.code.trim().toUpperCase(), name: draft.name.trim(), phone: nullable(draft.phone), address: nullable(draft.address), contact: nullable(draft.contact), notes: nullable(draft.notes), is_active: draft.is_active, ...(version === undefined ? {} : { version }) }; }
export function supplierDraftErrors(draft: SupplierDraft): Record<string, string> {
    const errors: Record<string, string> = {}, body = supplierDraftBody(draft);
    if (!body.code) errors.code = 'Nhập mã nhà cung cấp.';
    else if (!/^[A-Za-z0-9][A-Za-z0-9_-]{0,39}$/.test(draft.code.trim())) errors.code = 'Mã NCC tối đa 40 ký tự, bắt đầu bằng chữ hoặc số; chỉ gồm chữ, số, gạch ngang và gạch dưới.';
    if (!body.name) errors.name = 'Nhập tên nhà cung cấp.';
    else if ([...body.name].length > 200) errors.name = 'Tên nhà cung cấp không vượt quá 200 ký tự.';
    if (body.phone !== null && ([...body.phone].length > 32 || !/^[0-9+().\s-]+$/u.test(body.phone))) errors.phone = 'Số điện thoại tối đa 32 ký tự, chỉ gồm số, khoảng trắng và dấu + ( ) . -; có thể để trống.';
    if (body.address !== null && [...body.address].length > 500) errors.address = 'Địa chỉ không vượt quá 500 ký tự.';
    if (body.contact !== null && [...body.contact].length > 200) errors.contact = 'Người liên hệ không vượt quá 200 ký tự.';
    if (body.notes !== null && [...body.notes].length > 5000) errors.notes = 'Ghi chú không vượt quá 5.000 ký tự.';
    return errors;
}
export function validSupplierData(value: unknown): value is SupplierData {
    if (!supplierRecord(value) || !instant(value.as_of) || !supplierRecord(value.filters) || !supplierRecord(value.capabilities) || typeof value.capabilities.manage !== 'boolean' || !supplierRecord(value.records) || !Array.isArray(value.records.rows) || !value.records.rows.every(validSupplierEntry) || !supplierRecord(value.records.pagination) || value.selected !== null && !validSupplierEntry(value.selected)) return false;
    const f = value.filters, p = value.records.pagination;
    return typeof f.search === 'string' && [...f.search].length <= 200 && typeof f.active === 'string' && ['all', '1', '0'].includes(f.active) && Number.isSafeInteger(f.page) && Number(f.page) >= 1 && (f.supplier_id === null || supplierUuid(f.supplier_id)) && p.per_page === 20 && ['page', 'last_page', 'total'].every(key => Number.isSafeInteger(p[key]) && Number(p[key]) >= (key === 'total' ? 0 : 1)) && p.page === f.page && Number(p.page) <= Number(p.last_page) && p.last_page === Math.max(1, Math.ceil(Number(p.total) / 20)) && value.records.rows.length <= 20 && value.records.rows.length <= Number(p.total) && new Set(value.records.rows.map(row => row.id)).size === value.records.rows.length && (f.supplier_id === null ? value.selected === null : value.selected !== null && (value.selected as SupplierEntry).id === f.supplier_id);
}
export function supplierFieldErrors(body: Record<string, unknown>): Record<string, string> { const details = supplierRecord(body.details) ? body.details : {}, source = supplierRecord(details.errors) ? details.errors : supplierRecord(body.errors) ? body.errors : {}, result: Record<string, string> = {}; for (const [key, value] of Object.entries(source)) { const field = key.replace(/^body\./, ''); if (!supplierFieldNames.includes(field as typeof supplierFieldNames[number]) || result[field]) continue; result[field] = Array.isArray(value) ? String(value[0] ?? '') : String(value); } return result; }
export function supplierContact(row: SupplierEntry) { return [row.contact, row.phone || '(Chưa có SĐT)'].filter(Boolean).join(' · '); }
export { instant as supplierInstant };
