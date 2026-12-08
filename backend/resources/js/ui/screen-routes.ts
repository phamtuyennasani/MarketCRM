import { screens } from './screens';

const paths: Record<number, string> = {
    1: '/dashboard', 2: '/purchase-plans', 3: '/lot-costs', 4: '/business-periods',
    5: '/products', 6: '/customers', 7: '/cash-reconciliation', 8: '/inventory',
    9: '/purchase-plans/create', 10: '/purchase-plans/details/:code?', 11: '/goods-receipts/create',
    12: '/inventory/adjustments/create', 13: '/inventory/adjustments', 14: '/returns',
    15: '/sites', 16: '/employees', 17: '/roles', 18: '/suppliers', 19: '/customers/details/:id?',
    20: '/products/details/:id?', 21: '/reasons', 23: '/account', 24: '/sales', 25: '/receipts',
    26: '/cash-funds', 27: '/cash-counts', 28: '/handoffs', 29: '/cash-deposits',
    30: '/debt-ledger', 31: '/accounting-periods', 32: '/opening-stock', 33: '/reports',
    34: '/notifications', 35: '/notifications/preferences', 36: '/broadcasts',
    37: '/notifications/status', 38: '/ui-states', 39: '/receipts/corrections/customer',
    40: '/receipts/corrections/customer-refund', 41: '/accounting-periods/prepare',
    42: '/accounting-periods/freeze', 43: '/opening-stock/review', 44: '/opening-stock/result',
    45: '/business-periods/actions', 46: '/employees/edit', 47: '/account/password',
    48: '/reports/operations/details', 49: '/purchase-plans/receive', 50: '/purchase-plans/receive/review',
    51: '/opening-stock/line', 52: '/reports/finance/revenue', 53: '/reports/finance/receipts',
    54: '/reports/finance/debt', 55: '/reports/finance/cash', 56: '/reports/finance/handoffs',
    57: '/reports/operations', 58: '/reports/operations/sales', 59: '/reports/operations/inventory',
    60: '/reports/operations/losses', 61: '/reports/operations/legacy-transfers',
    62: '/reports/export', 63: '/reports/date-filter', 64: '/handoffs/activity',
    65: '/inventory/lots/movements', 66: '/broadcasts/list-preview', 67: '/broadcasts/create',
    68: '/broadcasts/review', 69: '/broadcasts/details', 70: '/notifications/status/admin',
    71: '/notifications/preferences/preview', 72: '/notifications/details',
    73: '/receipts/corrections/amount', 74: '/receipts/corrections/customer/edit',
    75: '/receipts/corrections/review', 76: '/sales/reversal', 77: '/sales/price-correction',
    78: '/sales/legacy-review', 79: '/debt-ledger/opening', 80: '/debt-ledger/adjustments/create',
    81: '/accounting-periods/wizard', 82: '/cash-deposits/confirm', 83: '/cash-deposits/cancel',
    84: '/handoffs/resolution', 85: '/opening-stock/wizard', 86: '/inventory/ledger',
    87: '/business-periods/review', 88: '/employees/form', 89: '/reports/states',
    90: '/ui/header/search', 91: '/ui/header/notifications', 92: '/products/create',
};
export function screenPath(id: string) { return paths[Number(id.slice(3))] ?? '/not-found'; }
export function screenNavigationId(id: string) {
    const number = Number(id.slice(3));
    if ([90,91].includes(number)) return 'ST-001';
    if ([67,68,69].includes(number)) return 'ST-066';
    if (number === 71) return 'ST-035';
    if ([37,72].includes(number)) return 'ST-034';
    if (number === 48 || number >= 52 && number <= 63 || number === 89 || number === 64) return 'ST-033';
    if ([9, 10, 49, 50].includes(number)) return 'ST-002';
    if ([20, 92].includes(number)) return 'ST-005';
    if (number === 84) return 'ST-028';
    if ([82, 83].includes(number)) return 'ST-029';
    if ([41, 42, 81].includes(number)) return 'ST-031';
    if ([79, 80].includes(number)) return 'ST-030';
    if (number === 65) return 'ST-008';
    if ([43, 44, 51, 85, 86].includes(number)) return 'ST-032';
    if (number === 19) return 'ST-006';
    if ([46, 88].includes(number)) return 'ST-016';
    if ([39, 40, 73, 74, 75].includes(number)) return 'ST-025';
    if ([76, 77].includes(number)) return 'ST-024';
    if (number === 78) return 'ST-014';
    if (number === 47) return 'ST-023';
    if ([45, 87].includes(number)) return 'ST-004';
    return id;
}

export const screenRoutes = screens.map(screen => ({ id: screen.id, label: screen.label, path: screenPath(screen.id) }));
export function screenLocation(id: string) { return { name: id }; }
