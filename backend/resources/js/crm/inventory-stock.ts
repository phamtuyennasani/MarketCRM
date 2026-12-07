export type InventoryStockFilters = {
    product_id: string | null; site_id: string | null; page: number;
    detail_product_id: string | null; detail_site_id: string | null;
};
export type InventoryStockProduct = { id: string; code: string; name: string };
export type InventoryStockSite = { id: string; code: string; name: string };
export type InventoryStockRow = {
    product: InventoryStockProduct; site: InventoryStockSite;
    lot_count: number; sellable_qty: string; hold_qty: string; qty: string; permissions: { adjust: boolean };
};
export type InventoryStockLotRow = {
    lot: { id: string; lot_code: string; origin_received_at: string | null; fifo_at: string; fifo_date_estimated: boolean };
    condition: 'SELLABLE' | 'HOLD'; qty: string;
    latest_movement: { id: string; event_id: string; type: string; label: string; qty_delta: string; posted_at: string } | null;
};
export type InventoryStockData = {
    as_of: string; basis: 'CURRENT_SITE_STOCK'; filters: InventoryStockFilters; capabilities: { adjust: boolean };
    scope: { site_ids: string[]; selected_site: { id: string; label: string } | null; selected_product: { id: string; label: string } | null; label: string };
    summary: { qty: string; sellable_qty: string; hold_qty: string; lot_count: number; hold_lot_count: number };
    stocks: { rows: InventoryStockRow[]; pagination: { page: number; last_page: number; total: number; per_page: number } };
    detail: { product: InventoryStockProduct; site: InventoryStockSite; rows: InventoryStockLotRow[]; total: number; permissions: { adjust: boolean } } | null;
    semantics: { stock: string; lot_count: string; detail: string };
    source_fingerprint: string;
};
