import { moneyOf, moneySum, moneyDifference, salesMoney, salesPriceInput, parseSalesPrice, type Money } from './sales';

export { salesMoney as receiptMoney } from './sales';
export const receiptMoneyInput = (value: Money) => salesPriceInput((BigInt(value) / 1000n).toString());
export class ReceiptError extends Error {
    constructor(public field: string, message: string) { super(message); this.name = 'ReceiptError'; }
}
export function receiptAmount(text: string, field: string): Money {
    try { return (BigInt(parseSalesPrice(text)) * 1000n).toString(); }
    catch { throw new ReceiptError(field, 'Nhập số tiền không âm; chấm tách nghìn, phẩy tối đa 4 số lẻ.'); }
}
export type ReceiptAccount = { id: string; customerId: string; name: string; siteId: string; initialized: boolean; debt: Money | null; version: number };
export type ReceiptAllocation = { id: string; accountId: string; amount: Money; kind: 'collection' | 'sale' };
export type ReceiptFacts = { given: Money; change: Money; retained: Money; allocations: ReceiptAllocation[]; refund: Money };
export type ReceiptRecord = { code: string; kind: 'collection' | 'sale' | 'return-refund' | 'cancel-refund'; customerId: string | null; customer: string; siteId: string; fundId: string; processingFundId: string; at: string; businessDate: string; by: string; notes: string; proof: 'verified' | 'pending'; source?: string; original: ReceiptFacts; effective: ReceiptFacts; version: number };
export type ReceiptFund = { id: string; label: string; siteId: string; channel: 'cash' | 'bank'; state: 'open' | 'closed' | 'counting'; balance: Money | null; reserved: Money; version: number };
export type ReceiptSite = { id: string; ready: boolean; finance: boolean; version: number };
export type CorrectionActor = { name: string; sites: readonly string[]; request: boolean; approve: boolean; viewCustomers: boolean };
export type ReceiptCorrectionInput = { kind: 'amount'; given: string; change: string; reason: string; evidence: string } | { kind: 'customer'; allocationId: string; targetAccountId: string; reason: string; evidence: string };
export type ReceiptEffect = { accountId: string; customerId: string; name: string; before: Money; after: Money };
export type ReceiptPreview = { code: string; kind: 'amount' | 'customer'; input: ReceiptCorrectionInput; snapshot: string; retainedBefore: Money; retainedAfter: Money; collection: Money; refund: Money; cashIfOpen: Money; cashDelta: Money; fundDelta: Money; effects: ReceiptEffect[]; allocationId: string; sourceName: string; targetName: string; sourceAccountId: string; targetAccountId: string };
export type ReceiptCorrection = { id: string; code: string; status: 'draft' | 'pending' | 'approved' | 'rejected'; submitted: ReceiptPreview; latest?: ReceiptPreview; version: number; by: string; at: string; recheckedAt?: string; decision?: { note: string; by: string; at: string; preview: ReceiptPreview }; result?: { obligation: string | null; paid: Money; remaining: Money } };
export type ReceiptWorld = { receipts: ReceiptRecord[]; accounts: ReceiptAccount[]; funds: ReceiptFund[]; sites: ReceiptSite[]; requests: ReceiptCorrection[] };
export const cloneReceiptState = <T>(value: T): T => JSON.parse(JSON.stringify(value));
const note = (value: string, field: string) => { const text = value.trim(); if (!text || text.length > 1000) throw new ReceiptError(field, 'Nhập lý do hoặc căn cứ từ 1 đến 1.000 ký tự.'); return text; };
const getReceipt = (world: ReceiptWorld, code: string) => { const row = world.receipts.find(row => row.code === code); if (!row) throw new ReceiptError('code', 'Không tìm thấy phiếu thu.'); return row; };
const getAccount = (world: ReceiptWorld, id: string, site: string) => {
    const row = world.accounts.find(row => row.id === id && row.siteId === site);
    if (!row || !row.initialized || row.debt === null || BigInt(row.debt) < 0n) throw new ReceiptError('target', 'Khách chưa có số nợ đã xác minh tại đúng sạp gốc.');
    return row as ReceiptAccount & { debt: Money };
};
export function receiptCorrectionBlock(world: ReceiptWorld, row: ReceiptRecord, actor: CorrectionActor) {
    if (!actor.request || !actor.sites.includes(row.siteId)) return 'Bạn không có quyền lập yêu cầu sửa phiếu tại sạp này.';
    if (row.kind !== 'collection') return 'Chỉ sửa phần thu nợ độc lập trong nhóm giao diện này; chứng từ bán hàng và chi hoàn chỉ xem.';
    const site = world.sites.find(site => site.id === row.siteId);
    if (!site?.ready || !site.finance) return 'Sạp chưa sẵn sàng hoặc chưa bật Tài chính. CRM không mở ca hộ.';
    const source = world.funds.find(fund => fund.id === row.fundId), processing = world.funds.find(fund => fund.id === row.processingFundId);
    if (!source || source.siteId !== row.siteId || source.state === 'counting' || !processing || processing.siteId !== row.siteId || processing.state !== 'open' || processing.channel !== 'cash') return 'Cần ca tiền/quỹ xử lý đang mở; quỹ nguồn không được đang kiểm đếm.';
    if (source.state === 'open' && source.channel === 'cash' && source.id !== processing.id) return 'Ca nguồn còn mở phải được xử lý đúng quỹ gốc.';
    if (BigInt(row.effective.refund) > 0n) return 'Nguồn đã có nghĩa vụ hoàn. Chỉ xem, không tự sửa chuỗi hoàn tiền cũ.';
    return '';
}
function snapshot(world: ReceiptWorld, row: ReceiptRecord, accounts: string[]) {
    return JSON.stringify({ receipt: row, site: world.sites.find(site => site.id === row.siteId), funds: world.funds.filter(fund => [row.fundId, row.processingFundId].includes(fund.id)), accounts: world.accounts.filter(account => accounts.includes(account.id)).sort((a,b) => a.id.localeCompare(b.id)) });
}
export function previewReceiptCorrection(world: ReceiptWorld, code: string, input: ReceiptCorrectionInput, actor: CorrectionActor): ReceiptPreview {
    const row = getReceipt(world, code), blocked = receiptCorrectionBlock(world, row, actor);
    if (blocked) throw new ReceiptError('permission', blocked);
    const allowed = input.kind === 'amount' ? ['kind','given','change','reason','evidence'] : ['kind','allocationId','targetAccountId','reason','evidence'];
    if (!['amount','customer'].includes(input.kind) || Object.keys(input).some(key => !allowed.includes(key))) throw new ReceiptError('kind', 'Một yêu cầu chỉ sửa số tiền hoặc sửa khách hàng.');
    const reason = note(input.reason, 'reason'), evidence = note(input.evidence, 'evidence');
    const fund = world.funds.find(fund => fund.id === row.fundId)!;
    let normalized: ReceiptCorrectionInput, effects: ReceiptEffect[], collection: Money, refund: Money, retainedAfter: Money, cashIfOpen = moneyOf(0), allocationId: string, sourceAccountId: string, targetAccountId: string;
    const effect = (account: ReceiptAccount & { debt: Money }, after: Money): ReceiptEffect => ({ accountId: account.id, customerId: account.customerId, name: account.name, before: account.debt, after });
    if (input.kind === 'amount') {
        const given = receiptAmount(input.given, 'given'), change = receiptAmount(input.change, 'change');
        if (BigInt(change) > BigInt(given)) throw new ReceiptError('change', 'Tiền thối thực trả không được vượt tiền khách thực đưa.');
        retainedAfter = moneyDifference(given, change);
        if (retainedAfter === row.effective.retained) throw new ReceiptError('given', 'Số tiền giữ lại chưa thay đổi.');
        const allocations = row.effective.allocations.filter(line => line.kind === 'collection');
        if (allocations.length !== 1 || moneySum(allocations.map(line => line.amount)) !== row.effective.retained) throw new ReceiptError('allocation', 'Cần nguồn thu nợ độc lập có một phần phân bổ xác minh.');
        const selected = allocations[0]!, account = getAccount(world, selected.accountId, row.siteId);
        const beforeCollection = BigInt(account.debt) + BigInt(selected.amount);
        collection = (BigInt(retainedAfter) < beforeCollection ? BigInt(retainedAfter) : beforeCollection).toString();
        refund = moneyDifference(retainedAfter, collection);
        effects = [effect(account, (beforeCollection - BigInt(collection)).toString())];
        cashIfOpen = fund.channel === 'cash' ? moneyDifference(retainedAfter, row.effective.retained) : moneyOf(0);
        allocationId = selected.id; sourceAccountId = targetAccountId = account.id;
        normalized = { kind: 'amount', given: receiptMoneyInput(given), change: receiptMoneyInput(change), reason, evidence };
    } else {
        if (!actor.viewCustomers) throw new ReceiptError('target', 'Bạn chưa có quyền xem khách hàng để chọn người nhận phân bổ.');
        const selected = row.effective.allocations.find(line => line.id === input.allocationId && line.kind === 'collection' && BigInt(line.amount) > 0n);
        if (!selected) throw new ReceiptError('allocation', 'Chọn phần thu nợ độc lập còn số tiền dương; không đổi khách thanh toán đơn bán.');
        const wrong = getAccount(world, selected.accountId, row.siteId), target = getAccount(world, input.targetAccountId, row.siteId);
        if (wrong.id === target.id) throw new ReceiptError('target', 'Khách hàng đúng phải khác khách đang được phân bổ.');
        retainedAfter = row.effective.retained;
        collection = (BigInt(selected.amount) < BigInt(target.debt) ? BigInt(selected.amount) : BigInt(target.debt)).toString();
        refund = moneyDifference(selected.amount, collection);
        effects = [effect(wrong, moneySum([wrong.debt, selected.amount])), effect(target, moneyDifference(target.debt, collection))];
        allocationId = selected.id; sourceAccountId = wrong.id; targetAccountId = target.id;
        normalized = { kind: 'customer', allocationId, targetAccountId, reason, evidence };
    }
    const cashDelta = fund.state === 'open' ? cashIfOpen : moneyOf(0);
    const fundDelta = fund.state === 'open' && input.kind === 'amount' ? moneyDifference(retainedAfter,row.effective.retained) : moneyOf(0);
    if (BigInt(fundDelta) !== 0n && (fund.balance === null || BigInt(fund.balance) + BigInt(fundDelta) < BigInt(fund.reserved))) throw new ReceiptError('fund', 'Quỹ nguồn chưa xác minh hoặc không đủ phần tiền khả dụng sau điều chỉnh.');
    return { code, kind: input.kind, input: normalized, snapshot: snapshot(world, row, [sourceAccountId,targetAccountId]), retainedBefore: row.effective.retained, retainedAfter, collection, refund, cashIfOpen, cashDelta, fundDelta, effects, allocationId, sourceAccountId, targetAccountId, sourceName: effects[0]!.name, targetName: effects.at(-1)!.name };
}
export const latestReceiptPreview = (request: ReceiptCorrection) => request.latest ?? request.submitted;
export function receiptPreviewStale(world: ReceiptWorld, preview: ReceiptPreview, actor: CorrectionActor) {
    try { return JSON.stringify(previewReceiptCorrection(world, preview.code, preview.input, actor)) !== JSON.stringify(preview); } catch { return true; }
}
export function createReceiptDraft(world: ReceiptWorld, preview: ReceiptPreview, actor: CorrectionActor, at: string) {
    const current = previewReceiptCorrection(world, preview.code, preview.input, actor);
    if (JSON.stringify(current) !== JSON.stringify(preview)) throw new ReceiptError('version', 'Nguồn đã thay đổi. Xem lại tác động mới nhất.');
    let number = 1; while (world.requests.some(row => row.id === `YC-DEMO-${number}`)) number++;
    const request: ReceiptCorrection = { id: `YC-DEMO-${number}`, code: preview.code, status: 'draft', submitted: cloneReceiptState(preview), by: actor.name, at, version: 1 };
    return { ...cloneReceiptState(world), requests: [...cloneReceiptState(world.requests), request] };
}
export function sendReceiptCorrection(world: ReceiptWorld, id: string, actor: CorrectionActor) {
    const request = world.requests.find(row => row.id === id);
    if (!request || request.status !== 'draft') throw new ReceiptError('status', 'Yêu cầu không còn ở trạng thái chưa gửi.');
    if (receiptPreviewStale(world, request.submitted, actor)) throw new ReceiptError('version', 'Nguồn đã thay đổi. Quay lại form để xem lại trước khi gửi.');
    const next = cloneReceiptState(world), updated = next.requests.find(row => row.id === id)!;
    updated.status = 'pending'; updated.version++; return next;
}
export function refreshReceiptCorrection(world: ReceiptWorld, id: string, actor: CorrectionActor, at: string) {
    const request = world.requests.find(row => row.id === id);
    if (!request || request.status !== 'pending' || !actor.approve) throw new ReceiptError('permission', 'Chỉ người có quyền duyệt được xem lại yêu cầu đang chờ.');
    const preview = previewReceiptCorrection(world, request.code, request.submitted.input, actor), next = cloneReceiptState(world), updated = next.requests.find(row => row.id === id)!;
    updated.latest = preview; updated.recheckedAt = at; updated.version++; return next;
}
export function decideReceiptCorrection(world: ReceiptWorld, id: string, expectedVersion: number, decision: 'approve' | 'reject', decisionNote: string, actor: CorrectionActor, at: string) {
    if (!['approve','reject'].includes(decision)) throw new ReceiptError('decision','Quyết định không hợp lệ.');
    const request = world.requests.find(row => row.id === id);
    if (!request || request.status !== 'pending' || request.version !== expectedVersion) throw new ReceiptError('version', 'Yêu cầu đã thay đổi hoặc đã có quyết định.');
    const row = getReceipt(world, request.code);
    if (!actor.approve || !actor.sites.includes(row.siteId)) throw new ReceiptError('permission', 'Bạn không có quyền duyệt yêu cầu tại sạp này.');
    const text = note(decisionNote, 'decision'), preview = latestReceiptPreview(request);
    if (decision === 'approve' && (preview.code !== request.code || JSON.stringify(preview.input) !== JSON.stringify(request.submitted.input) || receiptPreviewStale(world, preview, actor))) throw new ReceiptError('version', 'Dữ liệu nguồn đã thay đổi. Tải lại số mới nhất trước khi duyệt.');
    const next = cloneReceiptState(world), updated = next.requests.find(row => row.id === id)!;
    updated.status = decision === 'approve' ? 'approved' : 'rejected'; updated.version++;
    updated.decision = { note: text, by: actor.name, at, preview: cloneReceiptState(preview) };
    if (decision === 'reject') return next;
    for (const effect of preview.effects) { const account = next.accounts.find(row => row.id === effect.accountId)!; account.debt = effect.after; account.version++; }
    const receipt = next.receipts.find(row => row.code === request.code)!;
    if (preview.kind === 'amount') {
        const input = preview.input as Extract<ReceiptCorrectionInput,{kind:'amount'}>;
        receipt.effective.given = receiptAmount(input.given, 'given'); receipt.effective.change = receiptAmount(input.change, 'change'); receipt.effective.retained = preview.retainedAfter;
    }
    receipt.effective.allocations = receipt.effective.allocations.map(line => line.id === preview.allocationId ? { ...line, accountId: preview.targetAccountId, amount: preview.collection } : line);
    receipt.effective.refund = preview.refund; receipt.version++;
    if (BigInt(preview.fundDelta) !== 0n) { const fund = next.funds.find(row => row.id === receipt.fundId)!; fund.balance = moneySum([fund.balance!,preview.fundDelta]); fund.version++; }
    updated.result = { obligation: BigInt(preview.refund) > 0n ? `HT-${updated.id}` : null, paid: moneyOf(0), remaining: preview.refund };
    return next;
}
export function receiptSummary(rows: readonly ReceiptRecord[]) {
    const collections = rows.filter(row => row.kind === 'collection'), refunds = rows.filter(row => row.kind === 'return-refund' || row.kind === 'cancel-refund');
    const collected = moneySum(collections.map(row => row.effective.retained)), paid = moneySum(refunds.map(row => row.effective.retained));
    return { collected, paid, difference: moneyDifference(collected,paid), collections: collections.length, refunds: refunds.length, pendingProof: rows.filter(row => row.proof === 'pending').length };
}
