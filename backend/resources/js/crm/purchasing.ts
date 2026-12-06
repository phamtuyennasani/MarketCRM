import type { DashboardOption } from './dashboard';

export type PurchasingStatus = 'ALL' | 'DRAFT' | 'WAITING' | 'CONFIRMED' | 'SHORT';
export type PurchasingFilters = { search: string; site_id: string | null; status: PurchasingStatus; page: number };
export type PurchasingCount = { available: boolean; count: number | null };
export type PurchasingRow = {
    kind: 'PLAN' | 'DIRECT_RECEIPT'; id: string; code: string;
    delivery_refs: string[]; supplier: { id: string; name: string } | null; supplier_available: boolean;
    site: { id: string; code: string; name: string }; expected_date: string | null;
    planned_qty: string | null; received_qty: string | null; remaining_qty: string | null; receipt_count: number | null;
    quantities_available: boolean; quantity_unavailable_reason: string | null;
    raw_status: string; display_status: string; label: string; shortage_open: boolean;
    permissions: { view: boolean; edit: boolean; publish: boolean; close_short: boolean };
    detail_url: string | null;
};
export type PurchasingData = {
    captured_at: string; basis: 'CURRENT_STATE'; filters: PurchasingFilters; selected_site: DashboardOption | null;
    summary: {
        drafts: PurchasingCount;
        waiting: PurchasingCount & { planned_qty: string | null };
        confirmed: PurchasingCount & { field_count: number | null; office_direct_count: number | null; office_plan_count: number | null };
        shortages: PurchasingCount & { remaining_qty: string | null; preview: { code: string; remaining_qty: string } | null };
    };
    records: { data: PurchasingRow[]; pagination: { page: number; last_page: number; total: number; per_page: number } };
    scope: { site_ids: string[]; plans_available: boolean; receipts_available: boolean; suppliers_available: boolean };
    source_fingerprint: string;
};

export const purchasingStatuses: { value: PurchasingStatus; label: string }[] = [
    { value: 'ALL', label: 'Tất cả trạng thái' },
    { value: 'DRAFT', label: 'Kế hoạch nháp (Chưa tăng tồn)' },
    { value: 'WAITING', label: 'Chờ sạp nhận' },
    { value: 'CONFIRMED', label: 'Đã xác nhận tăng tồn' },
    { value: 'SHORT', label: 'Nhận thiếu' },
];
