export type AdminKind = 'sites' | 'suppliers' | 'reasons';
export type MasterRecord = { id: string; code: string; name: string; active: boolean; version: number; notes: string; contact?: string; phone?: string; address?: string; type?: 'WASTE' | 'ADJUSTMENT' };
export type MasterDraft = Omit<MasterRecord, 'id' | 'version'>;
export type Employee = { id: string; name: string; email: string; username: string; active: boolean; roles: string[]; sites: string[]; version: number; revoked: number; history: { title: string; actor: string; at: string; note: string }[] };
export type EmployeeDraft = { name: string; email: string; username: string; password: string; active: boolean; roles: string[]; sites: string[]; note: string };
export type AdminRole = { id: string; code: string; name: string; permissions: string[]; members: number; version: number };
export type Permission = { id: string; label: string; deprecated: boolean; scope: string };
export class AdminError extends Error { constructor(public field: string, message: string) { super(message); this.name = 'AdminError'; } }
export const adminSnapshot = (row: unknown) => JSON.stringify(row);
const text = (value: string, field: string, label: string, max: number, required = true) => {
    const clean = value.trim();
    if (required && !clean) throw new AdminError(field, `Vui lòng nhập ${label}.`);
    if (clean.length > max) throw new AdminError(field, `${label} tối đa ${max} ký tự.`);
    return clean;
};
function version<T extends { id: string }>(rows: readonly T[], id: string | null, snapshot: string) {
    if (!id) return undefined;
    const row = rows.find(row => row.id === id);
    if (!row || adminSnapshot(row) !== snapshot) throw new AdminError('version', 'Dữ liệu đã thay đổi. Tải lại bản mới nhất trước khi lưu.');
    return row;
}
function uniqueCode(rows: readonly { id: string; code: string }[], id: string | null, value: string) {
    const code = text(value, 'code', 'mã', 64).toUpperCase();
    if (!/^[A-Z0-9][A-Z0-9_-]{1,63}$/.test(code)) throw new AdminError('code', 'Mã gồm 2–64 chữ, số, dấu gạch ngang hoặc gạch dưới.');
    if (rows.some(row => row.id !== id && row.code.toUpperCase() === code)) throw new AdminError('code', 'Mã đã được sử dụng. Vui lòng chọn mã khác.');
    return code;
}
function nextId(rows: readonly { id: string }[], prefix: string) { let index = 1; while (rows.some(row => row.id === prefix + index)) index++; return prefix + index; }
export function saveMasterRecord(kind: AdminKind, rows: readonly MasterRecord[], id: string | null, snapshot: string, input: MasterDraft, manage = true) {
    if (!manage) throw new AdminError('permission', 'Bạn không có quyền sửa danh mục này.');
    const current = version(rows, id, snapshot);
    const code = uniqueCode(rows, id, input.code), name = text(input.name, 'name', 'tên', 160), notes = text(input.notes, 'notes', 'Ghi chú', 1000, false);
    if (typeof input.active !== 'boolean') throw new AdminError('active', 'Chọn trạng thái hợp lệ.');
    const row: MasterRecord = { id: current?.id ?? nextId(rows, kind === 'sites' ? 'site-demo-' : kind === 'suppliers' ? 'supplier-demo-' : 'reason-demo-'), code, name, active: input.active, notes, version: (current?.version ?? 0) + 1 };
    if (kind === 'suppliers') {
        const phone = text(input.phone ?? '', 'phone', 'Số điện thoại', 30, false);
        if (phone && !/^\+?[0-9 ().-]+$/.test(phone)) throw new AdminError('phone', 'Số điện thoại chỉ gồm chữ số và ký tự phân cách hợp lệ.');
        if (phone && !/^\d{7,15}$/.test(phone.replace(/\D/g, ''))) throw new AdminError('phone', 'Số điện thoại cần từ 7 đến 15 chữ số.');
        Object.assign(row, { phone, contact: text(input.contact ?? '', 'contact', 'Người liên hệ', 160, false), address: text(input.address ?? '', 'address', 'Địa chỉ', 500, false) });
    }
    if (kind === 'reasons') {
        if (!['WASTE', 'ADJUSTMENT'].includes(input.type ?? '')) throw new AdminError('type', 'Chỉ chọn loại Hao hụt (WASTE) hoặc Điều chỉnh (ADJUSTMENT).');
        row.type = input.type;
    }
    return { rows: current ? rows.map(old => old.id === id ? row : old) : [...rows, row], row };
}
export function saveAdminRole(rows: readonly AdminRole[], id: string | null, snapshot: string, input: { code: string; name: string; permissions: string[] }, catalog: readonly Permission[], manage = true) {
    if (!manage) throw new AdminError('permission', 'Bạn không có quyền sửa vai trò.');
    const current = version(rows, id, snapshot), code = uniqueCode(rows, id, input.code), name = text(input.name, 'name', 'tên vai trò', 160);
    if (new Set(input.permissions).size !== input.permissions.length || input.permissions.some(key => !catalog.some(permission => permission.id === key && !permission.deprecated))) throw new AdminError('permissions', 'Danh sách quyền không hợp lệ hoặc có quyền đã ngừng sử dụng.');
    const row: AdminRole = { id: current?.id ?? nextId(rows, 'role-demo-'), code, name, permissions: [...input.permissions], members: current?.members ?? 0, version: (current?.version ?? 0) + 1 };
    return { rows: current ? rows.map(old => old.id === id ? row : old) : [...rows, row], row };
}
export const employeeRoleOptions = [{ id: 'STAFF', label: 'Nhân viên bán hàng' }, { id: 'LEADER', label: 'Tổ trưởng sạp' }, { id: 'ADMIN', label: 'Quản trị viên (Admin)' }];
export function employeeNeedsOneSite(roles: readonly string[]) { return roles.includes('STAFF') || roles.includes('LEADER'); }
export function saveEmployeeRecord(rows: readonly Employee[], id: string | null, snapshot: string, input: EmployeeDraft, sites: readonly { id: string; active: boolean }[], actor: { id: string; name: string; manage: boolean }, at: string) {
    if (!actor.manage) throw new AdminError('permission', 'Bạn không có quyền sửa tài khoản.');
    const current = version(rows, id, snapshot), name = text(input.name, 'name', 'họ và tên', 160), email = text(input.email, 'email', 'email', 254).toLowerCase();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) throw new AdminError('email', 'Vui lòng nhập email hợp lệ.');
    if (rows.some(row => row.id !== id && row.email.toLowerCase() === email)) throw new AdminError('email', 'Email đã được sử dụng cho tài khoản khác.');
    if ((!current || input.password) && (input.password.length < 12 || input.password.length > 255)) throw new AdminError('password', 'Mật khẩu cần từ 12 đến 255 ký tự.');
    const note = text(input.note, 'note', 'Ghi chú đổi sạp', 1000, false);
    let username = input.username.trim();
    if (username && !/^[a-z0-9._-]{1,64}$/.test(username)) throw new AdminError('username', 'Tên đăng nhập tối đa 64 ký tự, chỉ dùng a-z, 0-9, dấu . _ -.');
    const used = (value: string) => rows.some(row => row.id !== id && row.username.toLowerCase() === value.toLowerCase());
    if (!username) {
        const base = email.split('@')[0]!.replace(/[^a-z0-9._-]/g, '').slice(0, 58) || 'nhanvien'; username = base;
        let suffix = 2; while (used(username)) username = base + '_' + suffix++;
    } else if (used(username)) throw new AdminError('username', 'Tên đăng nhập đã được sử dụng.');
    if (!input.roles.length || new Set(input.roles).size !== input.roles.length || input.roles.some(role => !employeeRoleOptions.some(option => option.id === role))) throw new AdminError('roles', 'Chọn ít nhất một vai trò hợp lệ.');
    if (!input.sites.length || new Set(input.sites).size !== input.sites.length || input.sites.some(key => !sites.some(site => site.id === key && (site.active || current?.sites.includes(key))))) throw new AdminError('sites', 'Chọn sạp hoạt động trong danh sách.');
    if (employeeNeedsOneSite(input.roles) && input.sites.length !== 1) throw new AdminError('sites', 'Tài khoản có Nhân viên hoặc Tổ trưởng, dù kèm Admin, phải thuộc đúng một sạp.');
    if (typeof input.active !== 'boolean') throw new AdminError('active', 'Chọn trạng thái tài khoản hợp lệ.');
    if (current?.id === actor.id && (!input.active || !input.roles.includes('ADMIN'))) throw new AdminError('active', 'Không thể tự khóa hoặc bỏ vai trò Admin của tài khoản đang thao tác.');
    const changedSites = !!current && JSON.stringify([...current.sites].sort()) !== JSON.stringify([...input.sites].sort());
    const revoked = !!current && (changedSites || !!input.password || current.active !== input.active || JSON.stringify([...current.roles].sort()) !== JSON.stringify([...input.roles].sort()));
    const history = current ? [...current.history] : [];
    if (!current || changedSites) history.unshift({ title: current ? `Sạp ${current.sites.join(', ')} → Sạp ${input.sites.join(', ')}` : `Khởi tạo · Sạp ${input.sites.join(', ')}`, actor: actor.name, at, note });
    const row: Employee = { id: current?.id ?? nextId(rows, 'employee-demo-'), name, email, username, active: input.active, roles: [...input.roles], sites: [...input.sites], version: (current?.version ?? 0) + 1, revoked: (current?.revoked ?? 0) + (revoked ? 1 : 0), history };
    return { rows: current ? rows.map(old => old.id === id ? row : old) : [...rows, row], row, revoked };
}
