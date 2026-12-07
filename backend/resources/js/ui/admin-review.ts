import { computed, ref } from 'vue';
import { adminSites, adminSuppliers, adminReasons, adminRoles, adminEmployees, adminActor } from './fixtures/admin';
import { permissionGroups } from './fixtures/admin-permissions';
import { saveMasterRecord, saveAdminRole, saveEmployeeRecord, type AdminKind, type MasterDraft, type EmployeeDraft } from './admin';
import { openingRecords, openingSiteRecords } from './opening-review';
import { openingActor } from './fixtures/opening-stock';
import { openingLocal } from './opening-stock';
export const masterRecords = ref({ sites: structuredClone(adminSites), suppliers: structuredClone(adminSuppliers), reasons: structuredClone(adminReasons) });
export const roleRecords = ref(structuredClone(adminRoles));
export const employeeRecords = ref(structuredClone(adminEmployees));
export const adminSupplierOptions = computed(() => masterRecords.value.suppliers.map(row => ({ id: row.id, label: row.name, disabled: !row.active })));
export const activeAdminSuppliers = computed(() => adminSupplierOptions.value.filter(row => !row.disabled));
export function saveMasterReview(kind: AdminKind, id: string | null, snapshot: string, input: MasterDraft) { const result = saveMasterRecord(kind, masterRecords.value[kind], id, snapshot, input, adminActor.manage); masterRecords.value[kind] = result.rows; return result.row; }
export function saveRoleReview(id: string | null, snapshot: string, input: { code: string; name: string; permissions: string[] }) { const result = saveAdminRole(roleRecords.value, id, snapshot, input, permissionGroups.flatMap(group => [...group.permissions]), adminActor.manage); roleRecords.value = result.rows; return result.row; }
export function saveEmployeeReview(id: string | null, snapshot: string, input: EmployeeDraft) { const result = saveEmployeeRecord(employeeRecords.value, id, snapshot, input, masterRecords.value.sites, adminActor, new Date().toISOString()); employeeRecords.value = result.rows; return result; }
export function startSiteOpening(id: string) {
    const site = masterRecords.value.sites.find(row => row.id === id);
    if (!site || !adminActor.manage) throw new Error('Không tìm thấy sạp trong quyền quản lý.');
    if (openingSiteRecords.value.find(row => row.id === id)?.ready) throw new Error('Sạp đã sẵn sàng, không khởi tạo tồn đầu lần nữa.');
    if (!openingSiteRecords.value.some(row => row.id === id)) openingSiteRecords.value.push({ id, label: site.name, ready: false });
    if (!openingActor.sites.includes(id)) openingActor.sites = [...openingActor.sites, id];
    let draft = openingRecords.value.find(row => row.siteId === id && row.status === 'draft');
    if (!draft) {
        let suffix = 1, code = `TD-${site.code}-${suffix}`;
        while (openingRecords.value.some(row => row.code === code)) code = `TD-${site.code}-${++suffix}`;
        draft = { id: `opening-${id}`, code, siteId: id, at: openingLocal(new Date()).slice(0,10) + 'T06:00', note: '', version: 1, status: 'draft', lines: [] };
        openingRecords.value.push(draft);
    }
    return draft.code;
}
