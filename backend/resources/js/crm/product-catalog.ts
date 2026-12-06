export type ProductCatalogActive = 'all' | '1' | '0';
export type ProductCatalogFilters = { search: string; active: ProductCatalogActive; page: number };
export type ProductCatalogPagination = { page: number; last_page: number; total: number; per_page: number };
export type ProductCatalogRow = {
    id: string; code: string; name: string; category: string | null; unit: 'kg'; is_active: boolean; version: number;
    image_url: string | null; received_qty: string | null; sold_qty: string | null; waste_qty: string | null;
    availability: { received: boolean; sold: boolean; waste: boolean }; permissions: { edit: boolean };
};
export type ProductCatalogQuantityMetric = { available: boolean; qty: string | null; caption: string; basis?: string };
export type ProductCatalogData = {
    as_of: string; captured_at: string; filters: ProductCatalogFilters; source_fingerprint: string;
    basis: 'SOLD_AFTER_VOID_BEFORE_RETURNS'; semantics: { received: string; sold: string; waste: string; rate: string };
    products: { rows: ProductCatalogRow[]; pagination: ProductCatalogPagination };
    summary: {
        active_products: { available: boolean; count: number | null; caption: string };
        received: ProductCatalogQuantityMetric; sold: ProductCatalogQuantityMetric;
        waste: ProductCatalogQuantityMetric & { rate_pct: string | null };
    };
    scope: { site_ids: string[]; label: string; metrics: { received: boolean; sold: boolean; waste: boolean } };
    capabilities: { manage: boolean };
};

export const productCatalogStatuses: { value: ProductCatalogActive; label: string }[] = [
    { value: 'all', label: 'Tất cả trạng thái' }, { value: '1', label: 'Đang bán' }, { value: '0', label: 'Tạm ngưng' },
];
