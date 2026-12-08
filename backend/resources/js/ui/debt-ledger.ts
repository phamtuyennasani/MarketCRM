import { parseSalesPrice, type Money } from './sales';

export class DebtError extends Error { constructor(public field: string, message: string) { super(message); this.name = 'DebtError'; } }
export type DebtAccount = { id: string; customerId: string; name: string; siteId: string; initialized: boolean; opening: Money | null; debt: Money | null; limit: Money | null; overdue: number; version: number };
export type DebtSite = { id: string; ready: boolean; finance: boolean; cashOpen: boolean; keeper: string; frozen: string | null; basis: string | null; version: number; cutoverState?: 'frozen' | 'active' };
export type DebtEvent = { code: string; accountId: string; kind: 'opening'|'sale'|'collection'|'return'|'adjustment'|'correction'; label: string; before: Money; amount: Money; after: Money; at: string; by: string; note: string; source?: string };
export type DebtWorld = { accounts: DebtAccount[]; sites: DebtSite[]; events: DebtEvent[] };
export type DebtActor = { name: string; sites: readonly string[]; opening: boolean; adjust: boolean };
export type DebtInput = { kind: 'opening'|'adjustment'; accountId: string; amount: string; code: string; reason: string; evidence: string };
export type DebtPreview = { input: DebtInput; snapshot: string; name: string; siteId: string; before: Money | null; amount: Money; after: Money; frozen: string | null; basis: string | null };
export const cloneDebt = <T>(value: T): T => JSON.parse(JSON.stringify(value));
export function debtAmount(text: string, signed = false): Money {
    const value = text.trim(), negative = signed && /^[−-]/.test(value), positive = signed && value.startsWith('+');
    try { return (BigInt(parseSalesPrice(negative || positive ? value.slice(1) : value)) * 1000n * (negative ? -1n : 1n)).toString(); }
    catch { throw new DebtError('amount', 'Nhập số tiền hợp lệ; chấm tách nghìn, phẩy tối đa 4 số lẻ.'); }
}
const required = (value: string, field: string) => { const text = value.trim(); if (!text || text.length > 1000) throw new DebtError(field, 'Nhập lý do và căn cứ từ 1 đến 1.000 ký tự.'); return text; };
export function debtBlock(world: DebtWorld, account: DebtAccount, kind: DebtInput['kind'], actor: DebtActor) {
    if (!actor.sites.includes(account.siteId) || !(kind === 'opening' ? actor.opening : actor.adjust)) return 'Bạn không có quyền quản lý công nợ tại sạp này.';
    const site = world.sites.find(row => row.id === account.siteId);
    if (!site?.ready || !(site.finance || kind === 'opening' && site.cutoverState === 'frozen')) return 'Sạp chưa sẵn sàng hoặc chưa bật quản lý tiền.';
    if (kind === 'opening') {
        if (account.initialized || account.debt !== null || account.opening !== null) return 'Khách đã khởi tạo nợ đầu. Không được ghi đè hoặc khởi tạo lại.';
        if (!site.frozen || !site.basis) return 'Chưa có đợt đóng băng và cơ sở ca kho đã xác minh.';
    } else {
        if (!account.initialized || account.debt === null || BigInt(account.debt) < 0n) return 'Công nợ chưa được khởi tạo hoặc xác minh, không được coi là 0đ.';
        if (!site.cashOpen) return 'Cần ca tiền xử lý đang mở. CRM không tự mở ca.';
    }
    return '';
}
export function previewDebt(world: DebtWorld, input: DebtInput, actor: DebtActor): DebtPreview {
    if (!['opening','adjustment'].includes(input.kind)) throw new DebtError('kind', 'Loại chứng từ không hợp lệ.');
    const account = world.accounts.find(row => row.id === input.accountId);
    if (!account) throw new DebtError('account', 'Chọn đúng khách hàng và sạp cần đối soát.');
    const blocked = debtBlock(world, account, input.kind, actor);
    if (blocked) throw new DebtError('account', blocked);
    const site = world.sites.find(row => row.id === account.siteId)!;
    const code = input.code.trim().toUpperCase();
    if (!/^[A-Z0-9][A-Z0-9_-]{0,79}$/.test(code)) throw new DebtError('code', 'Mã chứng từ gồm chữ, số, gạch ngang hoặc gạch dưới, tối đa 80 ký tự.');
    if (world.events.some(row => row.code === code)) throw new DebtError('code', 'Mã chứng từ đã tồn tại. Không ghi trùng.');
    const evidence = required(input.evidence, 'evidence');
    const reason = input.kind === 'opening' ? 'Khởi tạo nợ đầu' : required(input.reason, 'reason');
    const amount = debtAmount(input.amount, input.kind === 'adjustment');
    if (input.kind === 'adjustment' && BigInt(amount) === 0n) throw new DebtError('amount', 'Điều chỉnh phải tăng hoặc giảm khác 0đ.');
    const after = input.kind === 'opening' ? amount : (BigInt(account.debt!) + BigInt(amount)).toString();
    if (BigInt(after) < 0n) throw new DebtError('amount', 'Số giảm vượt dư nợ hiện tại. Không được ghi nợ âm.');
    return { input: { ...input, code, reason, evidence, amount: input.amount.trim() }, snapshot: JSON.stringify({ account, site, codes: world.events.map(row => row.code) }), name: account.name, siteId: account.siteId, before: account.debt, amount, after, frozen: site.frozen, basis: site.basis };
}
export function postDebt(world: DebtWorld, preview: DebtPreview, actor: DebtActor, at: string): DebtWorld {
    const current = previewDebt(world, preview.input, actor);
    if (JSON.stringify(current) !== JSON.stringify(preview)) throw new DebtError('review', 'Số liệu đã thay đổi. Xem lại trước khi xác nhận.');
    const next = cloneDebt(world), account = next.accounts.find(row => row.id === current.input.accountId)!;
    const opening = current.input.kind === 'opening';
    account.initialized = true; account.debt = current.after; account.version++;
    if (opening) account.opening = current.amount;
    next.events.push({ code: current.input.code, accountId: account.id, kind: current.input.kind, label: current.input.reason, before: current.before ?? '0', amount: current.amount, after: current.after, at, by: actor.name, note: current.input.evidence, ...(opening ? { source: current.frozen! } : {}) });
    return next;
}
