import { buildPurchaseDraft, nextPurchaseCode, parsePurchasePrice, purchaseTotals, type PurchaseDraft, type PurchasePlan, type ProductOption, type SupplierOption } from './purchase-plans';

export type ReceiptCondition = 'SELLABLE' | 'HOLD';
export class ReceiptInputError extends Error {
    constructor(message: string, readonly field: string) { super(message); this.name = 'ReceiptInputError'; }
}
export type ReceiptInput = { id: string; selected: boolean; quantity: string; condition: ReceiptCondition; cost: string };
export type ReceiptForm = { deliveryRef: string; notes: string; excessReason: string; lines: ReceiptInput[] };
export type ReceiptEventLine = { id: string; productName: string; supplierName: string; quantity: number; condition: ReceiptCondition; costPrice: string | null; lotCode: string };
export type ReceiptEvent = { id: string; code: string; planCode: string; deliveryRef: string; siteId: string; createdAt: string; notes: string; excessReason: string; lines: ReceiptEventLine[]; outcome?: { remaining: number; excess: number } };
export type ReceiptReview = { id: string; planCode: string; snapshot: string; siteLabel: string; deliveryRef: string; notes: string; excessReason: string; lines: Omit<ReceiptEventLine, 'lotCode'>[]; excess: number; remaining: number };
export function quantityLabel(grams: number | null) { return grams === null ? '—' : new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 }).format(grams / 1000); }
export function priceLabel(value: string | null | undefined) {
    if (value == null) return 'Chờ giá';
    const [whole, fraction = ''] = value.split('.');
    const digits = fraction.replace(/0+$/, '');
    return whole!.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (digits ? ',' + digits : '') + 'đ';
}
export function deliveryReference(plan: PurchasePlan) { return plan.deliveryRef || plan.detail.match(/Lần giao:\s*(.+)$/)?.[1] || ''; }
export function normalizedDelivery(value: string) {
    const ref = value.trim().toUpperCase();
    if (!/^[A-Z0-9][A-Z0-9_-]{0,79}$/.test(ref)) throw new Error('Vui lòng nhập mã lần giao hợp lệ, tối đa 80 ký tự.');
    return ref;
}
export function duplicateDelivery(rows: readonly PurchasePlan[], events: readonly ReceiptEvent[], value: string) {
    const ref = value.trim().toUpperCase();
    if (!ref) return undefined;
    const event = events.find(row => row.deliveryRef.toUpperCase() === ref);
    return event?.planCode || rows.find(row => (row.status === 'confirmed' || row.status === 'short') && deliveryReference(row).toUpperCase() === ref)?.code;
}
export function parseReceiptQuantity(value: string) {
    if (!/^\d{1,9}(?:[.,]\d{1,3})?$/.test(value.trim())) throw new Error('Khối lượng phải lớn hơn 0, tối đa 3 số lẻ.');
    const [whole, fraction = ''] = value.trim().replace(',', '.').split('.');
    const grams = Number(whole) * 1000 + Number(fraction.padEnd(3, '0'));
    if (grams <= 0) throw new Error('Khối lượng phải lớn hơn 0.');
    return grams;
}
export function canReceivePurchase(plan: PurchasePlan) { return !plan.direct && !plan.shortClosed && ['waiting', 'short'].includes(plan.status) && purchaseTotals(plan).missing > 0; }
export function buildDirectReceipt(rows: readonly PurchasePlan[], events: readonly ReceiptEvent[], draft: PurchaseDraft, sites: readonly SupplierOption[], products: readonly ProductOption[], suppliers: readonly SupplierOption[], readySites: readonly string[]) {
    const ref = normalizedDelivery(draft.deliveryRef ?? '');
    if (duplicateDelivery(rows, events, ref)) throw new Error('Mã lần giao đã được nhận trước đó.');
    if (!readySites.includes(draft.siteId)) throw new Error('Sạp nhận chưa sẵn sàng hoặc đang kiểm kê.');
    const code = nextPurchaseCode(rows, draft.deliveryDate, 'PN');
    const plan = buildPurchaseDraft(rows, { ...draft, code, deliveryRef: ref }, sites, products, suppliers);
    return { ...plan, direct: true, status: 'confirmed' as const, lines: plan.lines.map(line => ({ ...line, received: line.planned })) };
}
export function buildReceiptReview(plan: PurchasePlan, events: readonly ReceiptEvent[], allPlans: readonly PurchasePlan[], form: ReceiptForm, readySites: readonly string[], id: string): ReceiptReview {
    if (!canReceivePurchase(plan)) throw new Error('Phiếu này không còn được nhận thêm hàng.');
    if (!readySites.includes(plan.siteId)) throw new Error('Sạp đang kiểm kê hoặc chưa sẵn sàng nhận hàng.');
    const ref = normalizedDelivery(form.deliveryRef);
    if (duplicateDelivery(allPlans, events, ref)) throw new Error('Mã lần giao đã được nhận trước đó.');
    if (form.notes.length > 1000 || form.excessReason.length > 1000) throw new Error('Ghi chú hoặc giải trình tối đa 1.000 ký tự.');
    if (new Set(form.lines.map(line => line.id)).size !== form.lines.length || form.lines.some(line => !plan.lines.some(item => item.id === line.id))) throw new Error('Danh sách sản phẩm đã thay đổi.');
    const selected = form.lines.filter(line => line.selected);
    if (!selected.length) throw new Error('Vui lòng chọn ít nhất một sản phẩm thực nhận.');
    let excess = 0;
    const lines = selected.map((input, index) => {
        const line = plan.lines.find(item => item.id === input.id)!;
        const read = <T>(field: string, parse: () => T): T => {
            try { return parse(); }
            catch (error) { throw new ReceiptInputError(`Dòng ${index + 1}: ${error instanceof Error ? error.message : 'Dữ liệu không hợp lệ.'}`, `receive-${field}-${line.id}`); }
        };
        const quantity = read('quantity', () => parseReceiptQuantity(input.quantity));
        if (!['SELLABLE', 'HOLD'].includes(input.condition)) throw new ReceiptInputError(`Dòng ${index + 1}: Vui lòng chọn tình trạng hàng.`, `receive-condition-${line.id}`);
        const costPrice = read('cost', () => parsePurchasePrice(input.cost));
        excess += Math.max(0, quantity - Math.max(0, line.planned - (line.received ?? 0)));
        return { id: line.id, productName: line.productName, supplierName: line.supplierName, quantity, condition: input.condition, costPrice };
    });
    if (excess > 0 && !form.excessReason.trim()) throw new Error('Vui lòng giải trình phần nhận thừa trước khi xem lại.');
    const remaining = plan.lines.reduce((sum, line) => sum + Math.max(0, line.planned - (line.received ?? 0) - (lines.find(input => input.id === line.id)?.quantity ?? 0)), 0);
    return { id, planCode: plan.code, snapshot: JSON.stringify(plan), siteLabel: plan.siteLabel, deliveryRef: ref, notes: form.notes.trim(), excessReason: form.excessReason.trim(), lines, excess, remaining };
}
export function applyReceiptReview(rows: readonly PurchasePlan[], events: readonly ReceiptEvent[], review: ReceiptReview, readySites: readonly string[], createdAt: string) {
    const previous = events.find(event => event.id === review.id);
    if (previous) return { rows: [...rows], events: [...events], result: previous };
    const plan = rows.find(row => row.code === review.planCode);
    if (!plan || JSON.stringify(plan) !== review.snapshot) throw new Error('Phiếu đã thay đổi. Vui lòng quay lại và xem lại lần nhận.');
    if (!canReceivePurchase(plan) || !readySites.includes(plan.siteId)) throw new Error('Phiếu hoặc sạp không còn được nhận hàng.');
    if (duplicateDelivery(rows, events, review.deliveryRef)) throw new Error('Mã lần giao đã được nhận trước đó.');
    const index = events.length + 1;
    const result: ReceiptEvent = {
        id: review.id, code: `PTN-DEMO-${String(index).padStart(3, '0')}`, planCode: plan.code, deliveryRef: review.deliveryRef, siteId: plan.siteId, createdAt,
        notes: review.notes, excessReason: review.excessReason, outcome: { remaining: review.remaining, excess: review.excess },
        lines: review.lines.map((line, position) => ({ ...line, lotCode: `LO-DEMO-${index}-${position + 1}` })),
    };
    const lines = plan.lines.map(line => {
        const received = review.lines.find(item => item.id === line.id);
        return received ? { ...line, received: (line.received ?? 0) + received.quantity, costPrice: received.costPrice ?? line.costPrice } : { ...line, received: line.received ?? 0 };
    });
    const updated: PurchasePlan = { ...plan, status: review.remaining > 0 ? 'short' : 'confirmed', lines };
    return { rows: rows.map(row => row.code === plan.code ? updated : row), events: [...events, result], result };
}
