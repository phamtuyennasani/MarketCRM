import { readFile, writeFile } from 'node:fs/promises';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';
const root = new URL('../../', import.meta.url);
const readJson = async path => JSON.parse(await readFile(new URL(path, root), 'utf8'));
const legacy = await readJson('docs/evidence/CRM-light-inventory-20261207.json');
const inventory = await readJson('docs/design/stitch-source/catalog-20261208.json');
const crm = inventory.screens.filter(screen => /^(CRM Admin ·|CRM ·|QA\d{2} ·)/.test(screen.title));
const light = crm.filter(screen => !/\((?:Dark|Tối)\)$/.test(screen.title));
const nodes = new Map(legacy.screens.map(screen => [screen.id, screen.name]));
nodes.set('ST-092', 'projects/12100456644064816762/screens/node_4188002858763045677');
const vite = await createServer({ configFile: fileURLToPath(new URL('../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
try {
    const { routes } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
    const records = [];
    for (const route of routes.filter(route => route.meta?.screenId)) {
        const id = route.meta.screenId, source = light.find(screen => screen.name === nodes.get(id));
        assert.ok(source, `${id}: missing current MCP frame`);
        const imported = typeof route.component === 'function' ? await route.component() : route.component;
        const component = imported.default ?? imported, name = component.__name ?? component.name;
        const implemented = name !== 'PendingScreen';
        assert.equal(!!route.meta.ready, implemented, `${id}: ready flag disagrees with actual component`);
        records.push({ id, label: route.meta.title, path: route.path, stitch: source.name, stitchTitle: source.title, component: name, codeStatus: implemented ? 'source_present_pending_visual_QA' : 'pending_implementation', acceptance: 'pending', ...(id === 'ST-090' || id === 'ST-091' ? { note: implemented ? 'Dashboard with the matching shared header panel open; visual QA pending.' : 'Shared header exists; standalone frame still pending.' } : {}) });
    }
    records.sort((a, b) => a.id.localeCompare(b.id));
    assert.equal(records.length, light.length, 'Each light CRM frame must be mapped once; login is absent from current MCP inventory.');
    assert.equal(new Set(records.map(record => record.stitch)).size, light.length);
    const sourcePresent = records.filter(record => record.codeStatus.startsWith('source_present')).length;
    const audit = { observedDate: inventory.observedDate, projectId: inventory.projectId, scope: 'Standalone Vue UI-only rewrite; light desktop. Excludes historical authentication screen ST-022.', counts: { project: inventory.screens.length, crmLight: light.length, crmDark: crm.length - light.length, routes: records.length, sourcePresent, pendingImplementation: records.length - sourcePresent, visuallyAccepted: 0 }, records };
    await writeFile(new URL('docs/evidence/CRM-current-ui-audit-20261208.json', root), JSON.stringify(audit, null, 2) + '\n');
    const lines = ['# Danh sách màn CRM Sáng — vòng frontend hiện tại', '', 'Đối chiếu trực tiếp danh sách Stitch MCP ngày08/12/2026 với component thực tế của từng route Vue. “Có source” chỉ xác nhận component đã dựng; checkbox nghiệm thu vẫn để trống khi chưa đủ QA/ảnh đối chiếu.', '', `Toàn project **${inventory.screens.length} screen**; **${light.length} CRM Sáng**, **${crm.length - light.length} CRM Tối**. Vòng UI-only có **${sourcePresent}/${records.length} route có source**, **${records.length - sourcePresent} chờ triển khai**, **0 nghiệm thu toàn frame**.`, '', 'ST-022 đăng nhập không còn trên MCP hiện tại; không thêm lại vào phạm vi. Frame mới **Thêm sản phẩm mới (Modal)** được đặt mã **ST-092** để giữ nguyên các mã cũ, URL `/products/create`, được theo dõi cùng nhóm ST-005/ST-020 theo trạng thái source trong bảng. Số mục hiện tại là91, thay mốc90 của kiểm kê trước.', '', 'ST-004/ST-087 hiện có cùng nội dung main trong HTML MCP, dùng chung component; ST-045 là bố cục thao tác riêng. Hai trạng thái Header đã có source trên Dashboard hiện tại với panel tương ứng mở; QA hình ảnh vẫn còn chờ.', '', '| Mã | Tên | URL | Source | Nghiệm thu Sáng |', '| --- | --- | --- | --- | --- |', ...records.map(record => `| ${record.id} | ${record.stitchTitle.replaceAll('|', '\\|')} | \`${record.path}\` | ${record.codeStatus.startsWith('source_present') ? 'Có' : 'Chưa'} | [ ] |`), '', 'Kiểm kê máy đọc: [JSON](docs/evidence/CRM-current-ui-audit-20261208.json). Nguồn MCP: [catalog](docs/design/stitch-source/catalog-20261208.json). Chạy lại từ thư mục backend: `node scripts/audit-crm-screens.mjs`. Không kế thừa19tick QA revision Inertia cũ vào vòng UI-only.', ''];
    await writeFile(new URL('DANH_SACH_CRM_HIEN_TAI.md', root), lines.join('\n'));
    process.stdout.write(JSON.stringify(audit.counts) + '\n');
} finally { await vite.close(); }
