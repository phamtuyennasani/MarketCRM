import { validPeriodDate, type BusinessPeriod } from './business-periods';
import { cloneDebt, postDebt, type DebtActor, type DebtPreview, type DebtWorld } from './debt-ledger';

export type CutoverBasis = { shift: string; period: string; start: string; closedAt: string; postedAt: string; snapshot: string; fingerprint: string; version: number };
export type CutoverSite = { id: string; label: string; active: boolean; ready: boolean; finance: boolean; selected: string | null; version: number; legacy: CutoverBasis | null; openShift: string | null; counting: string | null };
export type CutoverBatch = { code: string; siteId: string; state: 'preparing' | 'frozen' | 'active'; version: number; source: string; notes: string; proposed: string | null; createdAt: string; createdBy: string; frozen?: { at: string; by: string; evidence: string; basis: CutoverBasis }; activation?: { at: string; by: string; epoch: string; period: Pick<BusinessPeriod, 'code' | 'start' | 'end'> } };
export type CutoverWorld = { sites: CutoverSite[]; batches: CutoverBatch[]; debt: DebtWorld };
export type CutoverActor = { name: string; sites: readonly string[]; manage: boolean; viewDebt: boolean; opening: boolean };
export class CutoverError extends Error { constructor(public field: string, message: string) { super(message); this.name = 'CutoverError'; } }
const fail = (field: string, message: string): never => { throw new CutoverError(field, message); };
const stamp = (at: string) => { if (!Number.isFinite(Date.parse(at))) fail('review', 'Không xác định được thời điểm hệ thống.'); return Date.parse(at); };
const required = (value: string, field: string) => { const text = value.trim(); if (!text || text.length > 1000) fail(field, 'Nhập căn cứ từ 1 đến 1.000 ký tự.'); return text; };
export const cutoverLabels = { preparing: 'Đang chuẩn bị', frozen: 'Đã đóng băng cơ sở cũ', active: 'Đã kích hoạt' };
export function cutoverRecord(world: CutoverWorld, code: string, actor: CutoverActor) {
    const batch = world.batches.find(row => row.code === code);
    const site = world.sites.find(row => row.id === batch?.siteId);
    return batch && site && actor.sites.includes(site.id) ? { batch, site } : null;
}
function selectedRecord(world: CutoverWorld, code: string, actor: CutoverActor) {
    const record = cutoverRecord(world, code, actor);
    if (!record || !actor.manage) return fail('batch', 'Không tìm thấy đợt chuyển đổi trong quyền quản lý.');
    if (!record.site.active || record.site.selected !== record.batch.code) return fail('batch', 'Đợt chuyển đổi không còn được chọn cho sạp này.');
    return record;
}
export type CutoverDraft = { siteId: string; code: string; source: string; notes: string; proposed: string };
export function prepareCutover(world: CutoverWorld, draft: CutoverDraft, actor: CutoverActor, at: string): CutoverWorld {
    const site = world.sites.find(row => row.id === draft.siteId);
    if (!actor.manage || !site || !site.active || !actor.sites.includes(site.id)) return fail('site', 'Chọn sạp trong quyền quản lý.');
    if (site.finance || site.selected) return fail('site', 'Sạp đã bật quản lý tiền hoặc đã có đợt chuyển đổi.');
    const code = draft.code.trim().toUpperCase();
    if (!/^[A-Z0-9][A-Z0-9_-]{0,79}$/.test(code)) return fail('code', 'Mã đợt gồm chữ, số, gạch ngang hoặc gạch dưới; tối đa 80 ký tự.');
    if (world.batches.some(row => row.code === code)) return fail('code', 'Mã đợt đã tồn tại.');
    const source = required(draft.source, 'source');
    if (draft.notes.length > 1000) return fail('notes', 'Ghi chú tối đa 1.000 ký tự.');
    if (draft.proposed && !validPeriodDate(draft.proposed)) return fail('proposed', 'Ngày dự kiến không hợp lệ.');
    stamp(at);
    const next = cloneDebt(world), target = next.sites.find(row => row.id === site.id)!;
    target.selected = code; target.version++;
    next.batches.unshift({ code, siteId: site.id, state: 'preparing', version: 1, source, notes: draft.notes.trim(), proposed: draft.proposed || null, createdAt: at, createdBy: actor.name });
    return next;
}
export function freezeBlockers(world: CutoverWorld, code: string, actor: CutoverActor, at: string) {
    const { batch, site } = selectedRecord(world, code, actor), errors: string[] = [];
    if (batch.state !== 'preparing' || site.finance) errors.push('Cơ sở cũ đã đóng băng hoặc đã kích hoạt; không được đóng băng lại.');
    if (!site.ready) errors.push('Sạp chưa sẵn sàng vận hành.');
    if (site.openShift) errors.push(`Ca ${site.openShift} tại ${site.label} vẫn đang MỞ.`);
    if (site.counting) errors.push(`Phiếu kiểm kê ${site.counting} chưa hoàn tất đối chiếu.`);
    const basis = site.legacy;
    if (!basis || !basis.snapshot || !basis.fingerprint || !validPeriodDate(basis.start)) errors.push('Chưa có cơ sở ca chỉ kho đã chốt và được xác minh.');
    else if (![basis.closedAt, basis.postedAt].every(value => Number.isFinite(Date.parse(value)) && Date.parse(value) <= stamp(at))) errors.push('Thời điểm chốt cơ sở cũ chưa hợp lệ.');
    if (batch.proposed && Date.parse(`${batch.proposed}T00:00:00+07:00`) > stamp(at)) errors.push('Chưa đến ngày dự kiến chuyển đổi.');
    return errors;
}
export type FreezePreview = { code: string; evidence: string; snapshot: string; basis: CutoverBasis };
export function previewFreeze(world: CutoverWorld, code: string, evidence: string, actor: CutoverActor, at: string): FreezePreview {
    const { batch, site } = selectedRecord(world, code, actor);
    const errors = freezeBlockers(world, code, actor, at);
    if (errors.length) return fail('review', errors.join(' '));
    return { code, evidence: required(evidence, 'evidence'), snapshot: JSON.stringify({ batch, site }), basis: cloneDebt(site.legacy!) };
}
export function freezeCutover(world: CutoverWorld, review: FreezePreview, actor: CutoverActor, at: string): CutoverWorld {
    const current = previewFreeze(world, review.code, review.evidence, actor, at);
    if (JSON.stringify(current) !== JSON.stringify(review)) return fail('review', 'Cơ sở cũ đã thay đổi. Vui lòng xem lại trước khi xác nhận.');
    const next = cloneDebt(world), { batch, site } = selectedRecord(next, review.code, actor);
    batch.state = 'frozen'; batch.version++;
    batch.frozen = { at, by: actor.name, evidence: current.evidence, basis: current.basis };
    site.version++;
    return next;
}
export function activationBlock(world: CutoverWorld, code: string, period: BusinessPeriod | undefined, actor: CutoverActor) {
    const { batch, site } = selectedRecord(world, code, actor);
    if (batch.state !== 'frozen' || !batch.frozen || site.finance) return 'Cần đóng băng cơ sở cũ trước khi kích hoạt một lần duy nhất.';
    if (!site.ready || site.openShift || site.counting) return 'Sạp chưa sẵn sàng, còn ca đang mở hoặc kiểm kê chưa hoàn tất.';
    if (JSON.stringify(site.legacy) !== JSON.stringify(batch.frozen.basis)) return 'Cơ sở ca kho cũ đã thay đổi; không thể kích hoạt.';
    if (!period || period.status !== 'active' || !validPeriodDate(period.start) || period.start <= batch.frozen.basis.start) return 'Chọn kỳ đang hoạt động có ngày bắt đầu sau ngày ca kho cũ.';
    const participant = period.participants.find(row => row.siteId === site.id);
    if (participant?.status === 'skipped') return 'Sạp đã bị bỏ qua trong kỳ này.';
    if (participant?.shiftCode || participant && ['open', 'counting', 'cash-review', 'closed'].includes(participant.status)) return 'Sạp đã phát sinh ca trong kỳ này.';
    return '';
}
export function eligibleCutoverPeriods(world: CutoverWorld, code: string, periods: readonly BusinessPeriod[], actor: CutoverActor) {
    return periods.filter(period => !activationBlock(world, code, period, actor));
}
export function cutoverDebtProgress(world: CutoverWorld, code: string, actor: CutoverActor) {
    const record = cutoverRecord(world, code, actor);
    if (!record || !actor.viewDebt) return null;
    const accounts = world.debt.accounts.filter(row => row.siteId === record.site.id);
    return { total: accounts.length, initialized: accounts.filter(row => row.initialized).length };
}
export type ActivatePreview = { code: string; periodCode: string; snapshot: string; period: Pick<BusinessPeriod, 'code' | 'start' | 'end'>; progress: ReturnType<typeof cutoverDebtProgress> };
export function previewActivation(world: CutoverWorld, code: string, periodCode: string, periods: readonly BusinessPeriod[], actor: CutoverActor): ActivatePreview {
    const { batch, site } = selectedRecord(world, code, actor), period = periods.find(row => row.code === periodCode);
    const blocked = activationBlock(world, code, period, actor);
    if (blocked) return fail('period', blocked);
    const progress = cutoverDebtProgress(world, code, actor);
    return { code, periodCode, snapshot: JSON.stringify({ batch, site, period, progress }), period: { code: period!.code, start: period!.start, end: period!.end }, progress };
}
export function activateCutover(world: CutoverWorld, review: ActivatePreview, periods: readonly BusinessPeriod[], actor: CutoverActor, at: string): CutoverWorld {
    const current = previewActivation(world, review.code, review.periodCode, periods, actor);
    if (JSON.stringify(current) !== JSON.stringify(review)) return fail('review', 'Số liệu hoặc kỳ áp dụng đã thay đổi. Vui lòng xem lại.');
    const next = cloneDebt(world), { batch, site } = selectedRecord(next, review.code, actor);
    if (stamp(at) < stamp(batch.frozen!.at)) return fail('review', 'Thời điểm kích hoạt không được trước lúc đóng băng.');
    batch.state = 'active'; batch.version++;
    batch.activation = { at, by: actor.name, epoch: `DEMO-${batch.siteId}-${batch.version}-${at}`, period: current.period };
    site.finance = true; site.version++;
    return next;
}
export const cutoverDebtActor = (actor: CutoverActor): DebtActor => ({ name: actor.name, sites: actor.sites, opening: actor.opening && actor.viewDebt, adjust: false });
export function cutoverDebtWorld(world: CutoverWorld, code: string, actor: CutoverActor): DebtWorld | null {
    const record = cutoverRecord(world, code, actor);
    if (!record || !actor.viewDebt || record.site.selected !== code || !record.site.active || !record.batch.frozen || !['frozen','active'].includes(record.batch.state)) return null;
    const { batch, site } = record;
    const accounts = world.debt.accounts.filter(row => row.siteId === site.id);
    return cloneDebt({ accounts, sites: [{ id: site.id, ready: site.ready, finance: site.finance, cashOpen: false, keeper: '', frozen: batch.code, basis: batch.frozen!.basis.shift, version: site.version, cutoverState: batch.state === 'frozen' ? 'frozen' as const : 'active' as const }], events: world.debt.events.filter(row => accounts.some(account => account.id === row.accountId)) });
}
export function postCutoverOpening(world: CutoverWorld, code: string, review: DebtPreview, actor: CutoverActor, at: string): CutoverWorld {
    const record = cutoverRecord(world, code, actor), projected = cutoverDebtWorld(world, code, actor);
    if (!record || !projected || !actor.opening || review.siteId !== record.site.id || review.input.kind !== 'opening' || JSON.stringify(record.site.legacy) !== JSON.stringify(record.batch.frozen?.basis)) return fail('account', 'Không thể khởi tạo nợ đầu trong đợt chuyển đổi này.');
    if (stamp(at) < stamp(record.batch.frozen!.at)) return fail('review', 'Thời điểm khởi tạo không được trước lúc đóng băng.');
    const updated = postDebt(projected, review, cutoverDebtActor(actor), at), next = cloneDebt(world);
    next.debt.accounts = next.debt.accounts.map(row => updated.accounts.find(account => account.id === row.id) ?? row);
    next.debt.events = [...next.debt.events.filter(row => !projected.accounts.some(account => account.id === row.accountId)), ...updated.events];
    return next;
}
