import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createMemoryHistory } from 'vue-router';
import { createSSRApp } from 'vue';
import { renderToString } from '@vue/server-renderer';
test('period routes render Stitch layouts and keep document/site context', async t => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    try {
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const router = createCrmRouter(createMemoryHistory());
        const render = async path => { await router.push(path); return renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router)); };
        await t.test('main screen contains five states, draft form, participant roster and start-day labels', async () => {
            const html = await render('/business-periods');
            assert.equal(router.currentRoute.value.meta.ready, true);
            for (const label of ['Nháp', 'Đang hoạt động', 'Đang đóng', 'Đã đóng', 'Đã hủy', 'Ca ngày 04/12/2026', 'Lưu bản nháp', 'Sạp 6']) assert.ok(html.includes(label), label);
            assert.ok(html.includes('3/4 sạp đã chốt ca'));
            assert.ok(html.includes('period-start') && html.includes('period-end'));
            assert.ok(!html.includes('Tên kỳ tự do'));
            assert.ok(html.includes('/business-periods/actions?period=KY-0412'));
            assert.ok(!html.includes('href="#"'));
        });
        await t.test('review alias uses same source layout and exact readonly shift context', async () => {
            const html = await render('/business-periods/review?period=KY-0312&site=3');
            assert.equal(router.currentRoute.value.meta.ready, true);
            assert.equal(router.currentRoute.value.meta.navigationId, 'ST-004');
            assert.ok(html.includes('Chi tiết ca chỉ đọc') && html.includes('CA-0312-S3'));
            assert.ok(html.includes('Chờ duyệt kiểm quỹ'));
            assert.ok(html.includes('Ca ngày 03/12/2026'));
        });
        await t.test('unknown period/site never silently opens another document', async () => {
            assert.ok((await render('/business-periods/review?period=missing')).includes('Không tìm thấy kỳ missing'));
            assert.ok((await render('/business-periods/review?period=KY-0412&site=missing')).includes('Không tìm thấy sạp trong kỳ đang xem'));
            const html = await render('/business-periods/actions?period=missing');
            assert.ok(html.includes('Không tìm thấy kỳ missing'));
            assert.ok(!html.includes('Xác nhận Kích hoạt'));
        });
        await t.test('action panels expose explicit confirmation, blocked close and readonly links', async () => {
            const html = await render('/business-periods/actions?period=KY-0312');
            assert.equal(router.currentRoute.value.meta.navigationId, 'ST-004');
            assert.ok(html.includes('Xác nhận Kích hoạt') && html.includes('Xác nhận Hủy bản nháp') && html.includes('Xác nhận Bỏ qua sạp'));
            assert.ok(html.includes('Đóng kỳ (đã khóa)'));
            assert.ok(html.includes('CA-0312-S2') && html.includes('CA-0312-S3'));
            assert.ok(html.includes('/business-periods/review?period=KY-0312&amp;site=2'));
        });
        await t.test('state transition changes close eligibility and list without opening or closing a shift', async () => {
            const { periodRecords } = await vite.ssrLoadModule('/resources/js/ui/business-period-review.ts');
            const { skipBusinessParticipant, closeBusinessPeriod } = await vite.ssrLoadModule('/resources/js/ui/business-periods.ts');
            const old = periodRecords.value;
            try {
                periodRecords.value = skipBusinessParticipant(old, 'KY-0412', 1, '2', 'Sửa quầy');
                const ready = await render('/business-periods/actions?period=KY-0412');
                assert.ok(ready.includes('Sẵn sàng đóng') && ready.includes('Xác nhận Đóng kỳ'));
                periodRecords.value = closeBusinessPeriod(periodRecords.value, 'KY-0412', 2);
                const closedActions = await render('/business-periods/actions?period=KY-0412');
                assert.ok(closedActions.includes('4. Đã đóng kỳ'));
                assert.ok(!closedActions.includes('Còn sạp chưa chốt ca'));
                const html = await render('/business-periods/review?period=KY-0412');
                assert.ok(html.includes('3/3 sạp hoàn tất') && html.includes('Lý do: Sửa quầy'));
            } finally { periodRecords.value = old; }
        });
    } finally { await vite.close(); }
});
