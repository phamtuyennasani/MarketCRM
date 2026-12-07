import type { BusinessPeriod, ParticipantStatus } from '../business-periods';
export const periodSites = ['Sạp 1 · Khu A', 'Sạp 2 · Khu A', 'Sạp 3 · Khu B', 'Sạp 4 · Khu C', 'Sạp 5 · Khu D', 'Sạp 6 · Khu D'].map((label, index) => ({ siteId: String(index + 1), label, ready: index !== 2 }));
const participants = (day: string, statuses: ParticipantStatus[]) => periodSites.map((site, index) => ({ siteId: site.siteId, label: site.label, status: statuses[index]!, shiftCode: ['closed', 'open', 'counting', 'cash-review'].includes(statuses[index]!) ? `CA-${day}-S${site.siteId}` : undefined, reason: statuses[index] === 'skipped' ? 'Sửa chữa quầy' : undefined }));
export const businessPeriods: BusinessPeriod[] = [
    { code: 'KY-0512', start: '2026-12-05', end: '2026-12-06', status: 'draft', version: 1, participants: participants('0512', ['not-open', 'not-open', 'not-operating', 'not-open', 'not-open', 'not-open']) },
    { code: 'KY-0412', start: '2026-12-04', end: '2026-12-05', status: 'active', version: 1, participants: participants('0412', ['closed', 'not-open', 'not-operating', 'skipped', 'closed', 'closed']) },
    { code: 'KY-0312', start: '2026-12-03', end: '2026-12-04', status: 'closing', version: 1, participants: participants('0312', ['closed', 'open', 'cash-review', 'skipped', 'closed', 'closed']) },
    { code: 'KY-0212', start: '2026-12-02', end: '2026-12-03', status: 'closed', version: 1, participants: participants('0212', ['closed', 'closed', 'not-operating', 'closed', 'closed', 'closed']) },
    { code: 'KY-0112', start: '2026-12-01', end: '2026-12-02', status: 'cancelled', version: 1, participants: participants('0112', ['not-open', 'not-open', 'not-operating', 'not-open', 'not-open', 'not-open']) },
];
