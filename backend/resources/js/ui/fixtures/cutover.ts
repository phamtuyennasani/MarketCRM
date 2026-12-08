import type { CutoverActor, CutoverBasis, CutoverWorld } from '../cutover';
import { moneyOf } from '../sales';
import { nextPeriodDate } from '../business-periods';

export const cutoverActor: CutoverActor = { name: 'Chú Tư', sites: ['1','2','3','4','5','6'], manage: true, viewDebt: true, opening: true };
const basis = (site: string, start = '2026-12-03'): CutoverBasis => ({ shift: `CA-KHO-0412${site === '2' ? '' : '-S' + site}`, period: 'KY-KHO-0312', start, closedAt: `${nextPeriodDate(start)}T00:55:00Z`, postedAt: `${nextPeriodDate(start)}T00:56:00Z`, snapshot: `SNAPSHOT-KHO-${site}`, fingerprint: `DEMO-VERIFIED-KHO-${site}-V1`, version: 1 });
export function cutoverFixture(): CutoverWorld {
    const legacy2 = basis('2');
    const accounts = ['2','3','4'].flatMap(siteId => Array.from({ length: siteId === '2' ? 12 : 4 }, (_, i) => {
        const initialized = siteId === '2' && i < 8, opening = initialized ? moneyOf(i === 0 ? 0 : (i + 1) * 100000) : null;
        return { id: `cutover-${siteId}-${i + 1}`, customerId: `cutover-customer-${siteId}-${i + 1}`, name: ['Chú Năm','Cô Lan','Chị Hạnh','Anh Bình','Cô Mai','Chú Ba','Anh Dũng','Chị Hà','Cô Hồng','Anh Tâm','Chị Liên','Chú Sơn'][i]!, siteId, initialized, opening, debt: opening, limit: null, overdue: 0, version: initialized ? 2 : 1 };
    }));
    return {
        sites: [
            { id: '1', label: 'Sạp 1 · Khu A', active: true, ready: true, finance: true, selected: 'CS-SAP1-2026', version: 3, legacy: basis('1', '2026-11-30'), openShift: null, counting: null },
            { id: '2', label: 'Sạp 2 · Khu A', active: true, ready: true, finance: false, selected: 'CS-SAP2-2026', version: 2, legacy: legacy2, openShift: null, counting: null },
            { id: '3', label: 'Sạp 3 · Khu B', active: true, ready: false, finance: false, selected: null, version: 1, legacy: basis('3'), openShift: 'CA-0412-S3', counting: 'KK-0412-02' },
            { id: '4', label: 'Sạp 4 · Khu C', active: true, ready: true, finance: false, selected: null, version: 1, legacy: basis('4'), openShift: null, counting: null },
        ],
        batches: [
            { code: 'CS-SAP2-2026', siteId: '2', state: 'frozen', version: 2, source: 'BB-BAN-GIAO-02 · Đối chiếu sổ kho cũ', notes: '', proposed: null, createdAt: '2026-12-03T01:00:00Z', createdBy: 'Chú Tư', frozen: { at: '2026-12-04T01:25:00Z', by: 'Chú Tư', evidence: 'Đã kiểm đếm tồn cuối ca CA-KHO-0412, khóa sổ cũ để chuyển sang quản lý tiền.', basis: legacy2 } },
            { code: 'CS-SAP1-2026', siteId: '1', state: 'active', version: 3, source: 'BB-BAN-GIAO-01', notes: '', proposed: null, createdAt: '2026-11-30T01:00:00Z', createdBy: 'Chú Tư', frozen: { at: '2026-12-01T01:00:00Z', by: 'Chú Tư', evidence: 'Đã khóa sổ kho cũ.', basis: basis('1', '2026-11-30') }, activation: { at: '2026-12-01T01:05:00Z', by: 'Chú Tư', epoch: 'DEMO-SAP1-ACTIVE', period: { code: 'KY-0112', start: '2026-12-01', end: '2026-12-02' } } },
        ],
        debt: { sites: [], accounts, events: accounts.filter(row => row.initialized).map(row => ({ code: `ND-DEMO-${row.id}`, accountId: row.id, kind: 'opening', label: 'Khởi tạo nợ đầu', before: '0', amount: row.opening!, after: row.opening!, at: '2026-12-04T01:30:00Z', by: 'Chú Tư', note: 'Đối chiếu sổ tay theo cơ sở cũ đã đóng băng.', source: 'CS-SAP2-2026' })) },
    };
}
