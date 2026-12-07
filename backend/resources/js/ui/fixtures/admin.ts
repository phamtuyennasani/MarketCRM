import type { MasterRecord, Employee, AdminRole } from '../admin';
import { permissionGroups } from './admin-permissions';
export const adminActor = { id: 'employee-3', name: 'Chú Tư (Admin)', manage: true };
export const adminSites: MasterRecord[] = [
    { id: '1', code: 'SAP-01', name: 'Sạp 1 (Dãy A đầu chợ)', active: true, notes: 'Dãy A đầu chợ', version: 1 },
    { id: '4', code: 'SAP-04', name: 'Sạp 4 · Rau củ Đà Lạt', active: true, notes: 'Góc phải gần cổng nhập hàng', version: 1 },
    { id: '5', code: 'SAP-05', name: 'Sạp 5', active: false, notes: '', version: 1 },
    { id: '2', code: 'SAP-02', name: 'Sạp 2 · Khu A', active: true, notes: '', version: 1 },
    { id: '3', code: 'SAP-03', name: 'Sạp 3 · Khu B', active: true, notes: '', version: 1 },
    { id: '6', code: 'SAP-06', name: 'Sạp 6 · Khu D', active: true, notes: '', version: 1 },
];
export const adminSuppliers: MasterRecord[] = [
    { id: 'supplier-2', code: 'NCC-DLX', name: 'Vựa Đà Lạt Xanh', contact: 'Anh Tuấn (Chủ vựa)', phone: '0912345678', address: 'QL20, Đức Trọng, Lâm Đồng', notes: 'Giao xe tải lúc 03:30 sáng tại cổng B.', active: true, version: 1 },
    { id: 'supplier-1', code: 'NCC-HTXLD', name: 'HTX Rau Sạch Lâm Đồng', contact: 'Chị Nga', phone: '', address: 'Lâm Đồng', notes: '', active: true, version: 1 },
    { id: 'supplier-3', code: 'NCC-DT', name: 'Nông trại Đức Trọng', contact: '', phone: '', address: 'Đức Trọng, Lâm Đồng', notes: '', active: true, version: 1 },
    { id: 'supplier-4', code: 'NCC-RAULD', name: 'Vựa Rau Củ Lâm Đồng', contact: '', phone: '', address: '', notes: '', active: true, version: 1 },
];
export const adminReasons: MasterRecord[] = [
    { id: 'reason-1', code: 'HH-DAP', name: 'Hư hỏng / Dập nát trong ngày', type: 'WASTE', active: true, notes: '', version: 1 },
    { id: 'reason-2', code: 'DC-CAN', name: 'Sai số cân lúc kiểm đếm', type: 'ADJUSTMENT', active: true, notes: '', version: 1 },
];
export const adminRoles: AdminRole[] = [{ id: 'role-1', code: 'KE_TOAN_CHO', name: 'Kế toán & Kiểm soát chợ', permissions: permissionGroups.flatMap(group => group.permissions.filter(permission => permission.selected).map(permission => permission.id)), members: 3, version: 1 }];
export const adminEmployees: Employee[] = [
    { id: 'employee-1', name: 'Nguyễn Thị Bé Hai', email: 'behai@chodau.vn', username: 'be.hai_01', roles: ['STAFF','ADMIN'], sites: ['1'], active: true, version: 1, revoked: 0, history: [
        { title: 'Sạp 3 → Sạp 1', actor: 'Chú Tư', at: '2026-11-15T08:20:00+07:00', note: 'Bổ sung ca sáng Sạp 1.' },
        { title: 'Khởi tạo · Sạp 3', actor: 'Chú Tư', at: '2026-10-01T09:00:00+07:00', note: 'Vai trò: Nhân viên bán hàng.' },
    ] },
    { id: 'employee-2', name: 'Anh Ba', email: 'anhba@chodau.vn', username: 'anhba', roles: ['LEADER'], sites: ['2'], active: true, version: 1, revoked: 0, history: [] },
    { id: 'employee-3', name: 'Chú Tư', email: 'chutu@chodau.vn', username: 'chutu', roles: ['ADMIN'], sites: ['1','2','3','4','5','6'], active: true, version: 1, revoked: 0, history: [] },
];
