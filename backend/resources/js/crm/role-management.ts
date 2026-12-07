export type RolePermission = { id: string; code: string; name: string; is_site_scoped: boolean; disabled: boolean; disabled_reason: string | null };
export type RolePermissionGroup = { id: string; title: string; permissions: RolePermission[] };
export type ManagedRole = { id: string; code: string; name: string; version: number; users_count: number; permission_ids: string[] };
export type RoleManagementData = { as_of: string; filters: { role_id: string | null }; selected: ManagedRole | null; catalog: { groups: RolePermissionGroup[]; total: number; global_count: number; site_count: number } };
export type RoleDraft = { code: string; name: string; permission_ids: string[] };
export type RoleSaveBody = { code: string; name: string; permission_ids: string[]; version?: number };
export const roleRecord = (value: unknown): value is Record<string, unknown> => !!value && typeof value === 'object' && !Array.isArray(value);
export const roleExactKeys = (value: Record<string, unknown>, keys: string[]) => Object.keys(value).length === keys.length && keys.every(key => Object.hasOwn(value, key));
export const roleUuid = (value: unknown): value is string => typeof value === 'string' && /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(value);
export const roleVersion = (value: unknown): value is number => Number.isInteger(value) && Number(value) >= 1 && Number(value) <= 4294967295;
export const roleIds = (value: unknown): value is string[] => Array.isArray(value) && value.every(roleUuid) && new Set(value).size === value.length;
const count = (value: unknown): value is number => Number.isSafeInteger(value) && Number(value) >= 0;
export function sameRoleIds(left: string[], right: string[]) { if (left.length !== right.length) return false; const sorted = [...right].sort(); return [...left].sort().every((id, index) => id === sorted[index]); }
export function roleDraft(value: ManagedRole | null = null): RoleDraft { return { code: value?.code ?? '', name: value?.name ?? '', permission_ids: [...(value?.permission_ids ?? [])].sort() }; }
export function roleDraftBody(value: RoleDraft, version?: number): RoleSaveBody { return { code: value.code.trim().toLowerCase(), name: value.name.trim(), permission_ids: [...value.permission_ids].sort(), ...(version === undefined ? {} : { version }) }; }
export function roleDraftErrors(value: RoleDraft): Record<string, string> {
    const errors: Record<string, string> = {}, code = value.code.trim().toLowerCase(), name = value.name.trim();
    if (!code) errors.code = 'Nhập mã vai trò.';
    else if (code.length > 100 || !/^[a-z][a-z0-9_.-]*$/.test(code)) errors.code = 'Mã vai trò bắt đầu bằng chữ a–z; chỉ gồm chữ, số, dấu chấm, gạch dưới hoặc gạch ngang, tối đa 100 ký tự.';
    if (!name) errors.name = 'Nhập tên vai trò.';
    else if ([...name].length > 160) errors.name = 'Tên vai trò không vượt quá 160 ký tự.';
    if (!roleIds(value.permission_ids)) errors.permission_ids = 'Danh sách quyền chưa hợp lệ. Tải lại vai trò trước khi lưu.';
    return errors;
}
export function validRoleBody(value: unknown, mode: 'create' | 'update'): value is RoleSaveBody {
    return roleRecord(value) && roleExactKeys(value, ['code', 'name', 'permission_ids', ...(mode === 'update' ? ['version'] : [])]) && typeof value.code === 'string' && value.code.length <= 100 && /^[a-z][a-z0-9_.-]*$/.test(value.code) && typeof value.name === 'string' && value.name.trim() === value.name && value.name.length > 0 && [...value.name].length <= 160 && roleIds(value.permission_ids) && value.permission_ids.every((id, index, ids) => index === 0 || ids[index - 1]! < id) && (mode === 'create' || roleVersion(value.version));
}
export function sameRoleBody(left: RoleSaveBody, right: RoleSaveBody): boolean { return left.code === right.code && left.name === right.name && sameRoleIds(left.permission_ids, right.permission_ids) && left.version === right.version && Object.hasOwn(left, 'version') === Object.hasOwn(right, 'version'); }
export function validManagedRole(value: unknown): value is ManagedRole { return roleRecord(value) && roleUuid(value.id) && typeof value.code === 'string' && typeof value.name === 'string' && roleVersion(value.version) && count(value.users_count) && roleIds(value.permission_ids); }
export function validRolePermission(value: unknown): value is RolePermission { return roleRecord(value) && roleUuid(value.id) && typeof value.code === 'string' && typeof value.name === 'string' && typeof value.is_site_scoped === 'boolean' && typeof value.disabled === 'boolean' && (value.disabled_reason === null || typeof value.disabled_reason === 'string'); }
export function validRoleManagementData(value: unknown): value is RoleManagementData {
    if (!roleRecord(value) || typeof value.as_of !== 'string' || !roleRecord(value.filters) || value.filters.role_id !== null && !roleUuid(value.filters.role_id) || value.selected !== null && !validManagedRole(value.selected) || !roleRecord(value.catalog) || !Array.isArray(value.catalog.groups) || !count(value.catalog.total) || !count(value.catalog.global_count) || !count(value.catalog.site_count)) return false;
    const groups = value.catalog.groups;
    if (!groups.every(group => roleRecord(group) && typeof group.id === 'string' && typeof group.title === 'string' && Array.isArray(group.permissions) && group.permissions.every(validRolePermission))) return false;
    const permissions = (groups as RolePermissionGroup[]).flatMap(group => group.permissions);
    return new Set(groups.map(group => (group as RolePermissionGroup).id)).size === groups.length && new Set(permissions.map(permission => permission.id)).size === permissions.length && permissions.length === value.catalog.total && permissions.filter(permission => permission.is_site_scoped).length === value.catalog.site_count && permissions.filter(permission => !permission.is_site_scoped).length === value.catalog.global_count;
}
export function roleFieldErrors(body: Record<string, unknown>): Record<string, string> {
    const details = roleRecord(body.details) ? body.details : {}, source = roleRecord(details.errors) ? details.errors : roleRecord(body.errors) ? body.errors : {}, result: Record<string, string> = {};
    for (const [key, value] of Object.entries(source)) { const nativeKey = key.replace(/^body\./, ''), field = nativeKey.startsWith('permission_ids') ? 'permission_ids' : nativeKey; if (!['code', 'name', 'permission_ids'].includes(field) || result[field]) continue; result[field] = Array.isArray(value) ? String(value[0] ?? '') : String(value); }
    return result;
}
export function rolePermissionChanges(before: string[], after: string[]) { return { added: after.filter(id => !before.includes(id)), removed: before.filter(id => !after.includes(id)) }; }
