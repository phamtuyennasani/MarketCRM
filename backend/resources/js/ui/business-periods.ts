export type PeriodStatus = 'draft' | 'active' | 'closing' | 'closed' | 'cancelled';
export type ParticipantStatus = 'not-open' | 'not-operating' | 'open' | 'counting' | 'cash-review' | 'closed' | 'skipped';
export type PeriodParticipant = { siteId: string; label: string; status: ParticipantStatus; shiftCode?: string; reason?: string };
export type BusinessPeriod = { code: string; start: string; end: string; status: PeriodStatus; version: number; participants: PeriodParticipant[] };
export const periodStatusLabels: Record<PeriodStatus, string> = { draft: 'Nháp', active: 'Đang hoạt động', closing: 'Đang đóng', closed: 'Đã đóng', cancelled: 'Đã hủy' };
export const participantLabels: Record<ParticipantStatus, string> = { 'not-open': 'Chưa mở ca', 'not-operating': 'Chưa hoạt động', open: 'Đang mở ca', counting: 'Đang kiểm kê', 'cash-review': 'Chờ duyệt kiểm quỹ', closed: 'Đã chốt ca', skipped: 'Đã bỏ qua' };
export function validPeriodDate(value: string) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    const date = new Date(`${value}T12:00:00Z`);
    return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
}
export function nextPeriodDate(value: string) {
    if (!validPeriodDate(value)) throw new Error('Ngày bắt đầu không hợp lệ.');
    const date = new Date(`${value}T12:00:00Z`); date.setUTCDate(date.getUTCDate() + 1);
    return date.toISOString().slice(0, 10);
}
export function periodDateLabel(value: string) { const [year, month, day] = value.split('-'); return `${day}/${month}/${year}`; }
export const periodLabel = (period: Pick<BusinessPeriod, 'start'>) => `Ca ngày ${periodDateLabel(period.start)}`;
export function periodProgress(period: BusinessPeriod) {
    const operating = period.participants.filter(site => !['skipped', 'not-operating'].includes(site.status));
    return { total: operating.length, closed: operating.filter(site => site.status === 'closed').length, blockers: operating.filter(site => site.status !== 'closed') };
}
function requirePeriod(rows: readonly BusinessPeriod[], code: string, version: number) {
    const current = rows.find(period => period.code === code);
    if (!current) throw new Error('Không tìm thấy kỳ vận hành.');
    if (current.version !== version) throw new Error('Kỳ đã thay đổi. Vui lòng xem lại trước khi xác nhận.');
    return current;
}
export function createBusinessPeriod(rows: readonly BusinessPeriod[], draft: { start: string; end: string; code: string }, sites: readonly { siteId: string; label: string; ready: boolean }[]) {
    if (!validPeriodDate(draft.start) || !validPeriodDate(draft.end) || nextPeriodDate(draft.start) !== draft.end) throw new Error('Ngày kết thúc phải là ngày kế tiếp ngày bắt đầu.');
    if (rows.some(period => period.start === draft.start && period.status !== 'cancelled')) throw new Error('Ngày ca đã có kỳ vận hành chưa hủy.');
    if (!sites.length || new Set(sites.map(site => site.siteId)).size !== sites.length) throw new Error('Danh sách sạp tham gia không hợp lệ.');
    let suffix = 1;
    const prefix = `KY-DEMO-${draft.start.replaceAll('-', '')}`;
    while (rows.some(period => period.code === `${prefix}-${suffix}`)) suffix++;
    const code = draft.code.trim().toUpperCase() || `${prefix}-${suffix}`;
    if (!/^[A-Z0-9][A-Z0-9_-]{0,79}$/.test(code)) throw new Error('Mã kỳ tối đa 80 ký tự, chỉ gồm chữ, số, gạch ngang hoặc gạch dưới.');
    if (rows.some(period => period.code.toUpperCase() === code)) throw new Error('Mã kỳ đã tồn tại.');
    const period: BusinessPeriod = { code, start: draft.start, end: draft.end, status: 'draft', version: 1, participants: sites.map(site => ({ siteId: site.siteId, label: site.label, status: site.ready ? 'not-open' : 'not-operating' })) };
    return [period, ...rows];
}
export function activateBusinessPeriod(rows: readonly BusinessPeriod[], code: string, version: number) {
    const target = requirePeriod(rows, code, version);
    if (target.status !== 'draft') throw new Error('Chỉ kích hoạt kỳ đang Nháp.');
    const active = rows.find(period => period.status === 'active');
    if (active && target.start <= active.start) throw new Error('Kỳ mới phải nằm sau kỳ đang hoạt động.');
    return rows.map(period => period.code === code ? { ...period, status: 'active' as const, version: period.version + 1 } : period.status === 'active' ? { ...period, status: 'closing' as const, version: period.version + 1 } : period);
}
export function cancelBusinessPeriod(rows: readonly BusinessPeriod[], code: string, version: number) {
    const target = requirePeriod(rows, code, version);
    if (target.status !== 'draft') throw new Error('Chỉ hủy bản nháp; giữ lịch sử kỳ đã phát sinh.');
    return rows.map(period => period.code === code ? { ...period, status: 'cancelled' as const, version: period.version + 1 } : period);
}
export function skipBusinessParticipant(rows: readonly BusinessPeriod[], code: string, version: number, siteId: string, reason: string) {
    const target = requirePeriod(rows, code, version), site = target.participants.find(item => item.siteId === siteId);
    if (!['active', 'closing'].includes(target.status) || !site || site.status !== 'not-open') throw new Error('Chỉ bỏ qua sạp chưa mở ca trong kỳ đang hoạt động hoặc đang đóng.');
    if (!reason.trim() || reason.trim().length > 1000) throw new Error('Nhập lý do bỏ qua sạp, tối đa 1.000 ký tự.');
    return rows.map(period => period.code === code ? { ...period, version: period.version + 1, participants: period.participants.map(item => item.siteId === siteId ? { ...item, status: 'skipped' as const, reason: reason.trim() } : item) } : period);
}
export function closeBusinessPeriod(rows: readonly BusinessPeriod[], code: string, version: number) {
    const target = requirePeriod(rows, code, version);
    if (!['active', 'closing'].includes(target.status)) throw new Error('Chỉ đóng kỳ đang hoạt động hoặc đang đóng.');
    if (periodProgress(target).blockers.length) throw new Error('Còn sạp chưa chốt ca. Không thể đóng kỳ.');
    return rows.map(period => period.code === code ? { ...period, status: 'closed' as const, version: period.version + 1 } : period);
}
