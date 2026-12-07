export type CustomerKind = 'wholesale' | 'retail';
export type Customer = {
    id: string; code: string; name: string; phone: string; kind: CustomerKind; active: boolean;
    address: string; notes: string; creditLimit: number | null; version: number;
};
export type CustomerDraft = Pick<Customer, 'code' | 'name' | 'phone' | 'kind' | 'active' | 'address' | 'notes'>;
export type CustomerAccount = { customerId: string; siteId: string } & ({ initialized: false } | {
    initialized: true; opening: number; purchases: number; paidAtSale: number; collected: number;
    returnOffset: number; adjustment: number; creditOrders: number;
});
export type CustomerMovement = { id: string; customerId: string; siteId: string; document: string; label: string; amount: number };
export const customerSites = [
    { id: '1', label: 'Sạp 1 · Khu A' }, { id: '2', label: 'Sạp 2 · Khu A' }, { id: '3', label: 'Sạp 3 · Khu B' },
    { id: '4', label: 'Sạp 4 · Khu C' }, { id: '5', label: 'Sạp 5 · Khu D' }, { id: '6', label: 'Sạp 6 · Khu D' },
];
export const customerMoney = (value: number) => new Intl.NumberFormat('vi-VN').format(value) + 'đ';
export const customerShortMoney = (value: number) => value !== 0 && value % 100000 === 0 ? new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 1 }).format(value / 1000000) + 'tr' : customerMoney(value);
export function customerSearch(value: string) { return value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/gi, 'd').toLocaleLowerCase('vi').trim(); }
export function normalizedCustomerPhone(value: string) {
    const phone = value.replace(/[\s().-]/g, '');
    return phone.startsWith('+84') ? '0' + phone.slice(3) : phone;
}
export const blankCustomer = (): CustomerDraft => ({ code: '', name: '', phone: '', kind: 'wholesale', active: true, address: '', notes: '' });
export function customerDraft(customer: Customer): CustomerDraft { return { code: customer.code, name: customer.name, phone: customer.phone, kind: customer.kind, active: customer.active, address: customer.address, notes: customer.notes }; }
export function customerDuplicates(rows: readonly Customer[], phone: string, exceptId = '') {
    const normalized = normalizedCustomerPhone(phone);
    return normalized ? rows.filter(row => row.id !== exceptId && normalizedCustomerPhone(row.phone) === normalized) : [];
}
export function customerDuplicateKey(rows: readonly Customer[], phone: string, exceptId = '') {
    const duplicates = customerDuplicates(rows, phone, exceptId);
    return duplicates.length ? JSON.stringify([normalizedCustomerPhone(phone), duplicates.map(row => [row.id, row.version]).sort((a, b) => String(a[0]).localeCompare(String(b[0])))]) : '';
}
export class CustomerFieldError extends Error {
    field: string;
    constructor(field: string, message: string) { super(message); this.field = field; }
}
function validatedCustomer(rows: readonly Customer[], draft: CustomerDraft, exceptId: string, duplicateKey: string): CustomerDraft {
    const code = draft.code.trim().toUpperCase(), name = draft.name.trim(), phone = draft.phone.trim();
    if (!/^[A-Z0-9][A-Z0-9_-]{0,79}$/.test(code)) throw new CustomerFieldError('code', 'Vui lòng nhập mã khách hàng tối đa 80 ký tự, gồm chữ không dấu, số, gạch ngang hoặc gạch dưới.');
    if (rows.some(row => row.id !== exceptId && row.code.toUpperCase() === code)) throw new CustomerFieldError('code', 'Mã khách hàng đã tồn tại, kể cả hồ sơ ngừng hoạt động.');
    if (!name || name.length > 160) throw new CustomerFieldError('name', 'Vui lòng nhập tên khách hàng, tối đa 160 ký tự.');
    if (phone && !/^(?:0\d{8,10}|\+?\d{8,15})$/.test(normalizedCustomerPhone(phone))) throw new CustomerFieldError('phone', 'Số điện thoại không hợp lệ. Có thể để trống khi chưa có số.');
    if (!['wholesale', 'retail'].includes(draft.kind)) throw new CustomerFieldError('kind', 'Vui lòng chọn loại khách hàng.');
    if (typeof draft.active !== 'boolean') throw new CustomerFieldError('active', 'Vui lòng chọn trạng thái khách hàng.');
    if (draft.address.trim().length > 300) throw new CustomerFieldError('address', 'Địa chỉ tối đa 300 ký tự.');
    if (draft.notes.trim().length > 1000) throw new CustomerFieldError('notes', 'Ghi chú tối đa 1.000 ký tự.');
    const currentKey = customerDuplicateKey(rows, phone, exceptId);
    const current = rows.find(row => row.id === exceptId);
    const retainedPhone = !!current && normalizedCustomerPhone(current.phone) === normalizedCustomerPhone(phone);
    if (currentKey && !retainedPhone && duplicateKey !== currentKey) throw new CustomerFieldError('phone', 'Số điện thoại đã có hồ sơ. Chọn khách đã có hoặc xác nhận khác người trước khi lưu.');
    return { code, name, phone, kind: draft.kind, active: draft.active, address: draft.address.trim(), notes: draft.notes.trim() };
}
export function createCustomer(rows: readonly Customer[], draft: CustomerDraft, duplicateKey = ''): Customer {
    const fields = validatedCustomer(rows, draft, '', duplicateKey);
    let sequence = 1;
    while (rows.some(row => row.id === `customer-demo-${sequence}`)) sequence++;
    return { ...fields, id: `customer-demo-${sequence}`, version: 1, creditLimit: null };
}
export function saveCustomer(rows: readonly Customer[], id: string, version: number, draft: CustomerDraft, duplicateKey = '') {
    const current = rows.find(row => row.id === id);
    if (!current) throw new CustomerFieldError('version', 'Không tìm thấy khách hàng đang sửa.');
    if (current.version !== version) throw new CustomerFieldError('version', 'Hồ sơ đã thay đổi. Tải lại dữ liệu trước khi lưu.');
    const fields = validatedCustomer(rows, draft, id, duplicateKey);
    // Only profile metadata can change here. Debt, limit and document history remain read-only.
    return rows.map(row => row.id === id ? { ...row, ...fields, version: row.version + 1 } : row);
}
export function accountBalance(account: CustomerAccount): number | null {
    return account.initialized ? account.opening + account.purchases - account.paidAtSale - account.collected - account.returnOffset + account.adjustment : null;
}
export function customerDebt(accounts: readonly CustomerAccount[], customerId: string, site = 'all') {
    const visible = accounts.filter(row => row.customerId === customerId && (site === 'all' || row.siteId === site));
    const known = visible.filter((row): row is Extract<CustomerAccount, { initialized: true }> => row.initialized);
    const sum = (key: 'opening' | 'purchases' | 'paidAtSale' | 'collected' | 'returnOffset' | 'adjustment' | 'creditOrders') => known.reduce((total, row) => total + row[key], 0);
    return { accounts: visible, initialized: known.length > 0, balance: known.length ? known.reduce((total, row) => total + accountBalance(row)!, 0) : null, opening: sum('opening'), purchases: sum('purchases'), paidAtSale: sum('paidAtSale'), collected: sum('collected'), returnOffset: sum('returnOffset'), adjustment: sum('adjustment'), creditOrders: sum('creditOrders') };
}
export function nearCustomerLimit(customer: Customer, accounts: readonly CustomerAccount[]) {
    const balance = customerDebt(accounts, customer.id).balance;
    return customer.creditLimit !== null && balance !== null && (customer.creditLimit === 0 ? balance > 0 : balance * 100 > customer.creditLimit * 85);
}
function hasCustomerDebtProfile(customer: Customer, accounts: readonly CustomerAccount[]) {
    return customer.kind === 'wholesale' || accounts.some(account => account.customerId === customer.id && account.initialized && accountBalance(account) !== 0);
}
export function filterCustomers(rows: readonly Customer[], accounts: readonly CustomerAccount[], query = '', site = 'all') {
    const q = customerSearch(query), phone = normalizedCustomerPhone(query);
    return rows.filter(row => hasCustomerDebtProfile(row, accounts) && (site === 'all' || accounts.some(account => account.customerId === row.id && account.siteId === site && account.initialized)) && (!q || customerSearch(`${row.name} ${row.code} ${row.phone}`).includes(q) || !!phone && normalizedCustomerPhone(row.phone).includes(phone)));
}
export function customerOverview(rows: readonly Customer[], accounts: readonly CustomerAccount[], site = 'all') {
    const wholesale = rows.filter(row => hasCustomerDebtProfile(row, accounts));
    const scoped = site === 'all' ? wholesale : wholesale.filter(row => accounts.some(account => account.customerId === row.id && account.siteId === site && account.initialized));
    const totals = scoped.map(row => customerDebt(accounts, row.id, site));
    return { balance: totals.reduce((sum, row) => sum + (row.balance ?? 0), 0), owing: totals.filter(row => (row.balance ?? 0) > 0).length, credit: totals.reduce((sum, row) => sum + row.purchases - row.paidAtSale, 0), collected: totals.reduce((sum, row) => sum + row.collected, 0), returnOffset: totals.reduce((sum, row) => sum + row.returnOffset, 0), creditOrders: totals.reduce((sum, row) => sum + row.creditOrders, 0), nearLimit: scoped.filter(row => nearCustomerLimit(row, accounts)).length };
}
