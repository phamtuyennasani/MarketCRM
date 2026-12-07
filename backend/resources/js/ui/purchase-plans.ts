export type PurchaseStatus = 'draft' | 'waiting' | 'confirmed' | 'short';
export type PurchaseLine = { id: string; productId: string; productName: string; sku: string; supplierId: string; supplierName: string; planned: number; received: number | null; notes?: string; costPrice?: string | null; salePrice?: string | null; salesFreightClosed?: boolean; costFreightClosed?: boolean };
export type PurchasePlan = {
    code: string; detail: string; deliveryDate: string; deliveryRef?: string; siteId: string; siteLabel: string;
    lines: PurchaseLine[]; status: PurchaseStatus; direct?: boolean; notes?: string;
    salesFreightClosed: boolean; costFreightClosed: boolean; shortClosed?: boolean; shortReason?: string;
};

export function purchaseStatusKey(row: PurchasePlan) { return row.status === 'confirmed' ? row.direct ? 'direct' : 'received' : row.status; }
export function purchaseStatusLabel(row: PurchasePlan) {
    const key = purchaseStatusKey(row);
    if (key === 'short') return `Nhận thiếu ${new Intl.NumberFormat('vi-VN', { minimumFractionDigits: 3, maximumFractionDigits: 3 }).format(purchaseTotals(row).missing / 1000)} kg`;
    return { draft: 'Nháp - Chưa áp dụng', direct: 'Admin nhập trực tiếp', waiting: 'Chờ sạp nhận', received: 'Đã nhận đủ' }[key];
}

export function closePurchaseShort(rows: readonly PurchasePlan[], code: string, reason: string): PurchasePlan[] {
    const plan = requirePurchase(rows, code);
    if (plan.status !== 'short' || plan.shortClosed || purchaseTotals(plan).missing <= 0) throw new Error('Phiếu không còn phần thiếu cần đóng.');
    if (!reason.trim() || reason.trim().length > 1000) throw new Error('Vui lòng nhập lý do đóng thiếu, tối đa 1.000 ký tự.');
    return rows.map(row => row.code === code ? { ...row, shortClosed: true, shortReason: reason.trim() } : row);
}

export function purchaseReceiptStatus(row: PurchasePlan): 'new' | 'received' {
    return row.lines.some(line => (line.received ?? 0) > 0) ? 'received' : 'new';
}
export function canEditPurchaseProducts(row: PurchasePlan) { return (row.status === 'draft' || row.status === 'waiting') && purchaseReceiptStatus(row) === 'new'; }

export function purchaseFreightProgress(row: PurchasePlan) {
    const total = row.lines.length;
    const progress = (key: 'costFreightClosed' | 'salesFreightClosed') => {
        const count = row.lines.filter(line => line[key] ?? row[key]).length;
        return { count, total, closed: total > 0 && count === total };
    };
    return { cost: progress('costFreightClosed'), sales: progress('salesFreightClosed') };
}

export function publishPurchaseDraft(rows: readonly PurchasePlan[], code: string): PurchasePlan[] {
    const plan = requirePurchase(rows, code);
    if (plan.status !== 'draft' || !canEditPurchaseProducts(plan)) throw new Error('Chỉ phát hành phiếu nháp chưa nhận hàng.');
    if (!plan.lines.length) throw new Error('Vui lòng thêm ít nhất một sản phẩm trước khi phát hành.');
    return rows.map(row => row.code === code ? { ...row, status: 'waiting', detail: 'Chờ sạp nhận' } : row);
}

export function purchaseTotals(row: PurchasePlan) {
    return {
        planned: row.lines.reduce((sum,line) => sum + line.planned, 0),
        received: row.lines.some(line => line.received === null) ? null : row.lines.reduce((sum,line) => sum + (line.received ?? 0), 0),
        products: new Set(row.lines.map(line => line.productId)).size,
        suppliers: [...new Map(row.lines.map(line => [line.supplierId, line.supplierName])).values()],
        missing: row.lines.reduce((sum,line) => sum + Math.max(0, line.planned - (line.received ?? 0)), 0),
    };
}

export function purchaseDetails(rows: readonly PurchasePlan[], code: string) {
    const plan = rows.find(row => row.code === code);
    if (!plan) return null;
    const isPlanned = plan.status === 'draft' || plan.status === 'waiting';
    const items = plan.lines.map(line => ({
        ...line, quantity: isPlanned ? line.planned : line.received,
        purchasePrice: line.costPrice ?? null, salePrice: line.salePrice ?? null, notes: line.notes ?? '',
    }));
    return {
        plan, items, isPlanned,
        quantity: items.some(line => line.quantity === null) ? null : items.reduce((sum,line) => sum + (line.quantity ?? 0), 0),
        ...purchaseTotals(plan),
    };
}

export type PurchaseLineDraft = { id?: string; productId: string; supplierId: string; quantity: string; notes: string; cost?: string; sale?: string };
export type PurchasePriceDraft = { id: string; cost: string; sale: string };
export type PurchaseDraft = { siteId: string; deliveryDate: string; notes: string; lines: PurchaseLineDraft[]; code?: string; deliveryRef?: string };

export function purchaseDateLabel(value: string) {
    const [year, month, day] = value.split('-');
    return `${day}/${month}/${year}`;
}

export function nextPurchaseCode(rows: readonly PurchasePlan[], date: string, kind = 'KH') {
    const prefix = `${kind}-${date.slice(8, 10)}${date.slice(5, 7)}-`;
    let number = 1;
    while (rows.some(row => row.code === `${prefix}${String(number).padStart(2, '0')}`)) number++;
    return `${prefix}${String(number).padStart(2, '0')}`;
}

export function buildPurchaseDraft(rows: readonly PurchasePlan[], draft: PurchaseDraft, sites: readonly SupplierOption[], products: readonly ProductOption[], suppliers: readonly SupplierOption[], status: 'draft' | 'waiting' = 'draft'): PurchasePlan {
    const site = sites.find(option => option.id === draft.siteId);
    if (!site) throw new Error('Vui lòng chọn sạp nhận.');
    const date = new Date(`${draft.deliveryDate}T12:00:00Z`);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(draft.deliveryDate) || Number.isNaN(date.getTime()) || date.toISOString().slice(0, 10) !== draft.deliveryDate) throw new Error('Vui lòng chọn ngày giao hợp lệ.');
    if (draft.notes.length > 1000) throw new Error('Ghi chú phiếu tối đa 1.000 ký tự.');
    if (!draft.lines.length || draft.lines.length > 200) throw new Error('Phiếu cần từ 1 đến 200 dòng sản phẩm.');
    const code = draft.code?.trim().toUpperCase() || nextPurchaseCode(rows, draft.deliveryDate);
    if (!/^[A-Z0-9][A-Z0-9_-]{0,79}$/.test(code)) throw new Error('Mã phiếu tối đa 80 ký tự, chỉ gồm chữ, số, gạch ngang hoặc gạch dưới.');
    if (rows.some(row => row.code.toUpperCase() === code)) throw new Error('Mã phiếu đã tồn tại.');
    const deliveryRef = draft.deliveryRef?.trim().toUpperCase() || '';
    if (deliveryRef && !/^[A-Z0-9][A-Z0-9_-]{0,79}$/.test(deliveryRef)) throw new Error('Mã lần giao không hợp lệ, tối đa 80 ký tự.');
    let plan: PurchasePlan = { code, deliveryRef, detail: deliveryRef ? `Lần giao: ${deliveryRef}` : status === 'draft' ? 'Kế hoạch nháp' : 'Chờ sạp nhận', deliveryDate: draft.deliveryDate, siteId: site.id, siteLabel: site.label, status, notes: draft.notes.trim(), lines: [], salesFreightClosed: false, costFreightClosed: false };
    for (const [index, line] of draft.lines.entries()) {
        try {
            plan = savePurchaseProduct([plan], plan.code, { ...line, id: undefined }, products, suppliers)[0]!;
            const saved = plan.lines.at(-1)!;
            saved.costPrice = parsePurchasePrice(line.cost ?? ''); saved.salePrice = parsePurchasePrice(line.sale ?? '');
        }
        catch (error) { throw new Error(`Dòng ${index + 1}: ${error instanceof Error ? error.message : 'Dữ liệu không hợp lệ.'}`); }
    }
    return plan;
}
export type ProductOption = { id: string; label: string; sku: string };
export type SupplierOption = { id: string; label: string };

function requirePurchase(rows: readonly PurchasePlan[], code: string) {
    const plan = rows.find(row => row.code === code);
    if (!plan) throw new Error('Không tìm thấy phiếu nhập.');
    return plan;
}
function requireUnreceived(plan: PurchasePlan) {
    if (!canEditPurchaseProducts(plan)) throw new Error('Phiếu đã nhận hàng, chỉ được cập nhật giá bán và giá vốn.');
}
export function removePurchase(rows: readonly PurchasePlan[], code: string): PurchasePlan[] {
    requireUnreceived(requirePurchase(rows, code));
    return rows.filter(row => row.code !== code);
}
export function savePurchaseProduct(rows: readonly PurchasePlan[], code: string, draft: PurchaseLineDraft, products: readonly ProductOption[], suppliers: readonly SupplierOption[]): PurchasePlan[] {
    const plan = requirePurchase(rows, code);
    requireUnreceived(plan);
    const product = products.find(option => option.id === draft.productId);
    const supplier = suppliers.find(option => option.id === draft.supplierId);
    if (!product) throw new Error('Vui lòng chọn sản phẩm.');
    if (!supplier) throw new Error('Vui lòng chọn nhà cung cấp.');
    if (!/^\d{1,9}(?:[.,]\d{1,3})?$/.test(draft.quantity.trim())) throw new Error('Số lượng phải lớn hơn 0, tối đa 3 số lẻ.');
    const [whole, fraction = ''] = draft.quantity.trim().replace(',', '.').split('.');
    const grams = Number(whole) * 1000 + Number(fraction.padEnd(3, '0'));
    if (grams <= 0) throw new Error('Số lượng phải lớn hơn 0.');
    if (draft.notes.length > 1000) throw new Error('Ghi chú tối đa 1.000 ký tự.');
    const old = draft.id ? plan.lines.find(line => line.id === draft.id) : undefined;
    if (draft.id && !old) throw new Error('Sản phẩm này không còn trong phiếu.');
    if (!old && plan.lines.length >= 200) throw new Error('Mỗi phiếu tối đa 200 dòng sản phẩm.');
    let suffix = 1;
    while (plan.lines.some(line => line.id === `${code}-new-${suffix}`)) suffix++;
    const line: PurchaseLine = {
        ...old, id: old?.id ?? `${code}-new-${suffix}`, productId: product.id, productName: product.label, sku: product.sku,
        supplierId: supplier.id, supplierName: supplier.label, planned: grams, received: old?.received ?? null, notes: draft.notes.trim(),
        salesFreightClosed: old ? old.salesFreightClosed ?? plan.salesFreightClosed : false,
        costFreightClosed: old ? old.costFreightClosed ?? plan.costFreightClosed : false,
    };
    const lines = old ? plan.lines.map(item => item.id === old.id ? line : item) : [...plan.lines, line];
    return rows.map(row => row.code === code ? { ...row, lines } : row);
}
export function removePurchaseProduct(rows: readonly PurchasePlan[], code: string, lineId: string): PurchasePlan[] {
    const plan = requirePurchase(rows, code);
    requireUnreceived(plan);
    if (!plan.lines.some(line => line.id === lineId)) throw new Error('Sản phẩm này không còn trong phiếu.');
    return rows.map(row => row.code === code ? { ...row, lines: row.lines.filter(line => line.id !== lineId) } : row);
}
export function purchasePriceInputIsValid(value: string) { return !value.trim() || /^\d{1,14}(?:[.,]\d{1,4})?$/.test(value.trim()); }
export function parsePurchasePrice(value: string) {
    const trimmed = value.trim();
    if (!trimmed) return null;
    if (!purchasePriceInputIsValid(value)) throw new Error('Giá phải là số không âm, tối đa 4 số lẻ.');
    const [whole, fraction = ''] = trimmed.replace(',', '.').split('.');
    return `${whole!.replace(/^0+(?=\d)/, '')}.${fraction.padEnd(4, '0')}`;
}
export function savePurchasePrices(rows: readonly PurchasePlan[], code: string, drafts: readonly PurchasePriceDraft[]): PurchasePlan[] {
    const plan = requirePurchase(rows, code);
    if (canEditPurchaseProducts(plan)) throw new Error('Chỉ cập nhật giá bán và giá vốn sau khi nhận hàng.');
    if (drafts.length !== plan.lines.length || new Set(drafts.map(line => line.id)).size !== plan.lines.length) throw new Error('Danh sách sản phẩm đã thay đổi. Vui lòng kiểm tra lại.');
    const prices = new Map(drafts.map(draft => {
        if (!plan.lines.some(line => line.id === draft.id)) throw new Error('Sản phẩm này không còn trong phiếu.');
        return [draft.id, { costPrice: parsePurchasePrice(draft.cost), salePrice: parsePurchasePrice(draft.sale) }];
    }));
    return rows.map(row => row.code === code ? { ...row, lines: row.lines.map(line => ({ ...line, ...prices.get(line.id)! })) } : row);
}

export function filterPurchasePlans(rows: readonly PurchasePlan[], query: string, siteId: string, status: string) {
    const normalize = (value: string) => value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
    const term = normalize(query.trim());
    return rows.filter(row => (siteId === 'all' || row.siteId === siteId) && (status === 'all' || purchaseStatusKey(row) === status)
        && normalize(`${row.code} ${row.detail} ${row.lines.map(line => `${line.productName} ${line.sku} ${line.supplierName}`).join(' ')}`).includes(term));
}

export function purchaseSummary(rows: readonly PurchasePlan[]) {
    const waiting = rows.filter(row => row.status === 'waiting');
    const confirmed = rows.filter(row => row.status === 'confirmed');
    const short = rows.filter(row => row.status === 'short' && !row.shortClosed);
    return {
        drafts: rows.filter(row => row.status === 'draft').length,
        waiting: waiting.length, planned: waiting.reduce((sum,row) => sum + purchaseTotals(row).planned, 0),
        confirmed: confirmed.length, direct: confirmed.filter(row => row.direct).length,
        field: confirmed.filter(row => !row.direct).length,
        short: short.length, shortCode: short[0]?.code,
        missing: short.reduce((sum,row) => sum + purchaseTotals(row).missing, 0),
    };
}
