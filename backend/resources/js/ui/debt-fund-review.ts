import { ref } from 'vue';
import { debtFixture, fundFixture, debtActor, type FundView } from './fixtures/debt-funds';
import { postDebt, type DebtWorld, type DebtPreview } from './debt-ledger';
import { receiptWorlds, type ReceiptContext } from './receipt-review';
import { moneyOf, moneySum } from './sales';

export type FinanceContext = 'ledger' | ReceiptContext;
export const debtWorld = ref(debtFixture());
export function financeContext(value: unknown): FinanceContext | null { return value === undefined || value === 'ledger' ? 'ledger' : value === 'standard' || value === 'refund' ? value : null; }
export function viewDebtWorld(context: FinanceContext): DebtWorld {
    if (context === 'ledger') return debtWorld.value;
    const world = receiptWorlds.value[context];
    return {
        accounts: world.accounts.map(row => ({ ...row, opening: null, limit: null, overdue: 0 })),
        sites: world.sites.map(row => ({ ...row, cashOpen: false, keeper: '', frozen: null, basis: null })),
        events: world.requests.filter(row => row.status === 'approved' && row.decision).flatMap(row => row.decision!.preview.effects.map(effect => ({ code: row.id, accountId: effect.accountId, kind: 'correction' as const, label: 'Đã duyệt sửa phiếu thu ' + row.code, before: effect.before, amount: (BigInt(effect.after)-BigInt(effect.before)).toString(), after: effect.after, at: row.decision!.at, by: row.decision!.by, note: row.decision!.note, source: row.code }))),
    };
}
export function commitDebt(preview: DebtPreview) { debtWorld.value = postDebt(debtWorld.value, preview, debtActor, new Date().toISOString()); }
export function viewFunds(context: FinanceContext): FundView[] {
    if (context === 'ledger') return fundFixture;
    const world = receiptWorlds.value[context];
    return world.funds.map(fund => ({ ...fund, keeper: 'Số dư theo mốc Phiếu thu', opening: null,
        movements: [
            ...world.requests.filter(row => row.status === 'approved' && row.decision && row.decision.preview.fundDelta !== '0' && world.receipts.find(receipt => receipt.code === row.code)?.fundId === fund.id).map(row => {
                const preview = row.decision!.preview;
                const saved = JSON.parse(preview.snapshot).funds.find((source: { id: string }) => source.id === fund.id);
                const before: string | null = saved?.balance ?? null;
                return { code: row.id, kind: 'correction' as const, label: 'Đã duyệt sửa phiếu thu ' + row.code, at: row.decision!.at, amount: preview.fundDelta, before, after: before === null ? null : (BigInt(before)+BigInt(preview.fundDelta)).toString(), source: row.code };
            }),
            ...world.receipts.filter(row => row.fundId === fund.id).map(row => ({ code: row.code, kind: row.kind === 'collection' ? 'receipt' as const : row.kind === 'sale' ? 'sale' as const : 'refund' as const, label: row.kind === 'collection' ? 'Thu nợ ' + row.customer : row.kind === 'sale' ? 'Thu đơn bán ' + row.customer : 'Chi hoàn ' + row.customer, at: row.at, amount: (BigInt(row.original.retained)*(row.kind === 'collection' || row.kind === 'sale' ? 1n : -1n)).toString(), before: null, after: null })),
        ].sort((a,b) => b.at.localeCompare(a.at)),
    }));
}
export function fundTotals(funds: readonly FundView[]) {
    // A closed source is a historical snapshot, not additional cash in the
    // current till. It stays readable but must not be counted a second time.
    const active = funds.filter(row => row.state !== 'closed');
    const total = (channel: FundView['channel']) => active.filter(row => row.channel === channel).some(row => row.balance === null) ? null : moneySum(active.filter(row => row.channel === channel).map(row => row.balance ?? moneyOf(0)));
    return { cash: total('cash'), bank: total('bank'), cashCount: active.filter(row => row.channel === 'cash').length, bankCount: active.filter(row => row.channel === 'bank').length };
}
