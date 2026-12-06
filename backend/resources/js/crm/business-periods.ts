export type BusinessPeriodStatus = 'DRAFT' | 'ACTIVE' | 'CLOSING' | 'CLOSED' | 'CANCELLED';
export type PeriodParticipantStatus = 'CLOSED' | 'NOT_OPEN' | 'NOT_OPERATING' | 'SKIPPED' | 'OPEN' | 'COUNTING';
export type BusinessPeriodsFilters = { page: number; period_id: string | null; participant_page: number };
export type BusinessPeriodsPagination = { page: number; last_page: number; total: number; per_page: number };
export type BusinessPeriodRow = {
    id: string; code: string; label: string; start_date: string; end_date: string;
    status: BusinessPeriodStatus; version: number; can_manage: boolean;
    progress: { participating_count: number; closed_count: number; waiting_count: number; waiting_site_labels: string[]; waiting_more_count: number };
};
export type BusinessPeriodParticipant = {
    site_id: string; site_code: string; site_name: string; participation_status: string;
    status: PeriodParticipantStatus; skip_reason: string | null; shift_id: string | null; can_view_shift: boolean;
};
export type BusinessPeriodsData = {
    as_of: string; capabilities: { manage: boolean }; scope: { partial: boolean; label: string; progress_label: string };
    periods: { rows: BusinessPeriodRow[]; pagination: BusinessPeriodsPagination }; selected_period_id: string | null;
    participants: { period_id: string | null; label: string | null; rows: BusinessPeriodParticipant[]; pagination: BusinessPeriodsPagination };
};
export type PeriodDraftInput = { start_date: string; end_date: string; code: string };
export type PeriodDraftPayload = { start_date: string; end_date: string; code?: string };
export type PeriodDraftCommand = {
    operation: 'shifts.period.create'; request_key: string; body: Readonly<PeriodDraftPayload>;
    state: 'ready' | 'saving' | 'unknown'; lookup_checked: boolean; failure: string;
};

export const businessPeriodLabels: Record<BusinessPeriodStatus, string> = {
    DRAFT: 'Nháp', ACTIVE: 'Đang hoạt động', CLOSING: 'Đang đóng', CLOSED: 'Đã đóng', CANCELLED: 'Đã hủy',
};
export const participantStatusLabels: Record<PeriodParticipantStatus, string> = {
    CLOSED: 'Đã chốt ca', NOT_OPEN: 'Chưa mở ca', NOT_OPERATING: 'Chưa hoạt động', SKIPPED: 'Đã bỏ qua', OPEN: 'Đang mở ca', COUNTING: 'Đang kiểm kê',
};

/** Calendar dates only: never add a duration in the browser's local time zone. */
export function calendarDate(value: string): Date | null {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return null;
    const [year = 0, month = 0, day = 0] = value.split('-').map(Number);
    if (year < 1000 || year > 9999) return null;
    const date = new Date(Date.UTC(year, month - 1, day));
    return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day ? date : null;
}
export function nextCalendarDate(value: string): string | null {
    const date = calendarDate(value); if (!date) return null;
    date.setUTCDate(date.getUTCDate() + 1);
    if (date.getUTCFullYear() > 9999) return null;
    return date.toISOString().slice(0, 10);
}
export function periodDateLabel(value: string): string {
    if (!calendarDate(value)) return '';
    const [year, month, day] = value.split('-'); return `${day}/${month}/${year}`;
}
export function periodDraftLabel(start: string, end: string): string {
    const from = periodDateLabel(start), to = periodDateLabel(end); return from && to ? `${from} → ${to}` : '';
}
export function periodDraftErrors(input: PeriodDraftInput): Partial<Record<keyof PeriodDraftInput, string>> {
    const errors: Partial<Record<keyof PeriodDraftInput, string>> = {};
    if (!calendarDate(input.start_date)) errors.start_date = 'Chọn ngày bắt đầu hợp lệ từ năm 1000 đến năm 9999.';
    if (!calendarDate(input.end_date)) errors.end_date = 'Chọn ngày kết thúc hợp lệ từ năm 1000 đến năm 9999.';
    else if (!errors.start_date && nextCalendarDate(input.start_date) !== input.end_date) errors.end_date = 'Ngày kết thúc phải là ngày kế tiếp ngày bắt đầu.';
    const code = input.code.trim();
    if (code && (code.length > 50 || !/^[A-Z0-9_-]+$/.test(code))) errors.code = 'Mã kỳ tối đa 50 ký tự, chỉ gồm chữ in hoa, chữ số, dấu gạch ngang hoặc gạch dưới.';
    return errors;
}
export function periodDraftPayload(input: PeriodDraftInput): PeriodDraftPayload {
    const code = input.code.trim(); return { start_date: input.start_date, end_date: input.end_date, ...(code ? { code } : {}) };
}
