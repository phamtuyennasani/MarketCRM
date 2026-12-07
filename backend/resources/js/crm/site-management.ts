import { timestamp } from './dashboard';

export type SitePageMode = 'edit' | 'create';
export type SiteFilters = { search: string; active: 'all' | '1' | '0'; page: number; selected_id: string | null; mode: SitePageMode };
export type ManagedSite = { id: string; code: string; name: string; location_note: string | null; is_active: boolean; opening_status: string; ready_at: string | null; version: number; can_manage_opening: boolean; opening_draft: { id: string; code: string } | null };
export type SiteManagementData = { as_of: string; filters: SiteFilters; records: { rows: ManagedSite[]; pagination: { page: number; last_page: number; total: number; per_page: 3 } }; selected: ManagedSite | null };
export type SiteDraft = { code: string; name: string; location_note: string; is_active: boolean };
export type SiteSaveBody = { code: string; name: string; location_note: string | null; is_active: boolean; version?: number };
export const siteUuid = (value: unknown): value is string => typeof value === 'string' && /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(value);
export const siteRecord = (value: unknown): value is Record<string, unknown> => !!value && typeof value === 'object' && !Array.isArray(value);
export const siteExactKeys = (value: Record<string, unknown>, keys: string[]) => Object.keys(value).length === keys.length && keys.every(key => Object.hasOwn(value, key));
export function validSiteText(value: unknown, limit: number): value is string { return typeof value === 'string' && [...value].length <= limit && !/[\uD800-\uDBFF](?![\uDC00-\uDFFF])|(?<![\uD800-\uDBFF])[\uDC00-\uDFFF]/u.test(value); }
export function siteDraft(row?: ManagedSite | null): SiteDraft { return { code: row?.code ?? '', name: row?.name ?? '', location_note: row?.location_note ?? '', is_active: row?.is_active ?? true }; }
export function siteDraftErrors(draft: SiteDraft): Record<string, string> {
    const errors: Record<string, string> = {};
    if (!/^[A-Za-z0-9_-]{1,40}$/.test(draft.code.trim())) errors.code = 'Nhập mã sạp tối đa 40 ký tự, chỉ gồm chữ ASCII, số, gạch ngang hoặc gạch dưới.';
    if (!draft.name.trim() || !validSiteText(draft.name, 160)) errors.name = 'Nhập tên sạp hợp lệ, tối đa 160 ký tự.';
    if (!validSiteText(draft.location_note, 500)) errors.location_note = 'Ghi chú vị trí tối đa 500 ký tự và phải là văn bản hợp lệ.';
    return errors;
}
export function siteFieldErrors(value: unknown): Record<string, string> {
    if (!siteRecord(value)) return {};
    const details = siteRecord(value.details) ? value.details : {}, native = siteRecord(details.errors) ? details.errors : siteRecord(value.errors) ? value.errors : {}, result: Record<string, string> = {};
    for (const key of ['code', 'name', 'location_note', 'is_active']) { const entry = native['body.' + key] ?? native[key], first = Array.isArray(entry) ? entry[0] : entry; if (typeof first === 'string' && first) result[key] = first; }
    return result;
}
/** Only ASCII code casing is local. Laravel prepares text/null normalization and the native hash. */
export function siteDraftBody(draft: SiteDraft, version?: number): SiteSaveBody { return { code: draft.code.trim().toUpperCase(), name: draft.name, location_note: draft.location_note, is_active: draft.is_active, ...(version === undefined ? {} : { version }) }; }
export function validSiteBody(value: unknown, mode: 'create' | 'update'): value is SiteSaveBody {
    return siteRecord(value) && siteExactKeys(value, ['code', 'name', 'location_note', 'is_active', ...(mode === 'update' ? ['version'] : [])]) && typeof value.code === 'string' && /^[A-Z0-9_-]{1,40}$/.test(value.code) && validSiteText(value.name, 160) && value.name.length > 0 && (value.location_note === null || validSiteText(value.location_note, 500)) && typeof value.is_active === 'boolean' && (mode === 'create' || Number.isSafeInteger(value.version) && Number(value.version) >= 1 && Number(value.version) < Number.MAX_SAFE_INTEGER);
}
export function sameSiteBody(a: SiteSaveBody, b: SiteSaveBody): boolean { return a.code === b.code && a.name === b.name && a.location_note === b.location_note && a.is_active === b.is_active && a.version === b.version && Object.keys(a).length === Object.keys(b).length; }
export function validManagedSite(value: unknown): value is ManagedSite {
    return siteRecord(value) && siteUuid(value.id) && typeof value.code === 'string' && typeof value.name === 'string' && (value.location_note === null || typeof value.location_note === 'string') && typeof value.is_active === 'boolean' && typeof value.opening_status === 'string' && (value.ready_at === null || typeof value.ready_at === 'string' && !Number.isNaN(Date.parse(value.ready_at))) && Number.isSafeInteger(value.version) && Number(value.version) >= 1 && typeof value.can_manage_opening === 'boolean' && (value.opening_draft === null || value.can_manage_opening === true && siteRecord(value.opening_draft) && siteUuid(value.opening_draft.id) && typeof value.opening_draft.code === 'string');
}
export function validSiteManagementData(value: unknown): value is SiteManagementData {
    if (!siteRecord(value) || typeof value.as_of !== 'string' || !siteRecord(value.filters) || typeof value.filters.search !== 'string' || !['all', '1', '0'].includes(String(value.filters.active)) || !['create', 'edit'].includes(String(value.filters.mode)) || !siteRecord(value.records) || !Array.isArray(value.records.rows) || !value.records.rows.every(validManagedSite) || !siteRecord(value.records.pagination)) return false;
    const p = value.records.pagination;
    return ['page', 'last_page', 'total'].every(key => Number.isSafeInteger(p[key]) && Number(p[key]) >= (key === 'total' ? 0 : 1)) && p.per_page === 3 && (value.selected === null || validManagedSite(value.selected));
}
export function siteOpeningLabel(row: ManagedSite): string { return ({ READY_TO_OPERATE: 'Sẵn sàng', OPENING_IN_PROGRESS: 'Đang khởi tạo tồn đầu', NOT_READY: 'Chưa sẵn sàng' } as Record<string, string>)[row.opening_status] ?? 'Chưa xác định trạng thái tồn đầu'; }
export function siteOpeningTone(row: ManagedSite): string { return row.opening_status === 'READY_TO_OPERATE' ? 'is-ready' : row.opening_status === 'OPENING_IN_PROGRESS' ? 'is-opening' : 'is-not-ready'; }
export function siteReadyTime(value: string | null, short = false): string { if (!value || Number.isNaN(Date.parse(value))) return 'Chưa có'; const result = timestamp(value).replace(' · ', ' '); return short ? result.replace(/\/\d{4}/, '') : result; }
