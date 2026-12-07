import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'vite';
import { fileURLToPath } from 'node:url';
import { createMemoryHistory } from 'vue-router';
import { createRenderer, createSSRApp, ssrContextKey } from 'vue';
import { renderToString } from '@vue/server-renderer';

test('Stitch administration implements seven routes, metadata guards and account/permission preview state', async t => {
    const vite = await createServer({ configFile: fileURLToPath(new URL('../../vite.ui.config.ts', import.meta.url)), server: { middlewareMode: true, hmr: false }, logLevel: 'error' });
    try {
        const d = await vite.ssrLoadModule('/resources/js/ui/admin.ts');
        const f = await vite.ssrLoadModule('/resources/js/ui/fixtures/admin.ts');
        const { permissionGroups } = await vite.ssrLoadModule('/resources/js/ui/fixtures/admin-permissions.ts');
        const catalog = permissionGroups.flatMap(group => group.permissions);
        const state = await vite.ssrLoadModule('/resources/js/ui/admin-review.ts');
        const { stockDate } = await vite.ssrLoadModule('/resources/js/ui/inventory.ts');
        const opening = await vite.ssrLoadModule('/resources/js/ui/opening-review.ts');
        const { createCrmRouter } = await vite.ssrLoadModule('/resources/js/ui/router.ts');
        const { dismissToast } = await vite.ssrLoadModule('/resources/js/ui/state.ts');
        const router = createCrmRouter(createMemoryHistory());
        const render = async path => { await router.push(path); return renderToString(createSSRApp(router.currentRoute.value.matched.at(-1).components.default).use(router)); };
        const supplier = f.adminSuppliers[0], reason = f.adminReasons[0], employee = f.adminEmployees[0];
        const account = changes => ({ name: 'Nhân viên thử', email: 'new@example.test', username: '', password: 'Only-A-Demo-Password', active: true, roles: ['STAFF'], sites: ['1'], note: '', ...changes });
        const saveAccount = (input, id = null, snapshot = '') => d.saveEmployeeRecord(f.adminEmployees,id,snapshot,input,f.adminSites,f.adminActor,'2026-12-08T08:00:00+07:00');

        await t.test('masters preserve optional contact/address/notes, reject duplicate codes, stale saves and false readiness', () => {
            const before = JSON.stringify(f.adminSuppliers);
            const changed = d.saveMasterRecord('suppliers',f.adminSuppliers,supplier.id,d.adminSnapshot(supplier),{ ...supplier, phone: '', address: 'Địa chỉ riêng', notes: 'Ghi chú riêng' });
            assert.equal(changed.row.phone,''); assert.equal(changed.row.address,'Địa chỉ riêng'); assert.equal(changed.row.notes,'Ghi chú riêng');
            assert.equal(JSON.stringify(f.adminSuppliers),before);
            assert.throws(() => d.saveMasterRecord('suppliers',f.adminSuppliers,null,'',{ ...supplier, code: supplier.code.toLowerCase() }), /đã được sử dụng/);
            assert.throws(() => d.saveMasterRecord('suppliers',f.adminSuppliers,supplier.id,'stale',supplier), /thay đổi/);
            assert.throws(() => d.saveMasterRecord('suppliers',f.adminSuppliers,supplier.id,d.adminSnapshot(supplier),{ ...supplier, phone: 'invalid' }), /điện thoại/);
            assert.throws(() => d.saveMasterRecord('sites',f.adminSites,null,'',{ code: 'SAP-NEW', name: 'Sạp mới', active: true, notes: '' },false), /quyền/);
            const created = d.saveMasterRecord('sites',f.adminSites,null,'',{ code: 'SAP-NEW', name: 'Sạp mới', active: true, notes: '', ready: true });
            assert.equal('ready' in created.row,false);
        });
        await t.test('reason types are restricted to WASTE and ADJUSTMENT and archive preserves the original row', () => {
            for (const type of ['HOLD','RETURN','']) assert.throws(() => d.saveMasterRecord('reasons',f.adminReasons,reason.id,d.adminSnapshot(reason),{ ...reason,type }), /Chỉ chọn loại/);
            const result = d.saveMasterRecord('reasons',f.adminReasons,reason.id,d.adminSnapshot(reason),{ ...reason,active:false });
            assert.equal(result.rows.length,f.adminReasons.length); assert.equal(result.row.active,false); assert.equal(reason.active,true);
        });
        await t.test('permission catalog matches all 55 independent Stitch choices and retired transfer writers remain disabled', () => {
            assert.equal(catalog.length,55); assert.equal(new Set(catalog.map(row => row.id)).size,55);
            assert.equal(catalog.filter(row => row.scope === 'global').length,6);
            assert.equal(catalog.filter(row => row.scope === 'site').length,49);
            assert.equal(catalog.filter(row => row.selected).length,31);
            assert.deepEqual(catalog.filter(row => row.deprecated).map(row => row.id),['transfers.create','transfers.receive','transfers.reconcile']);
            const role = f.adminRoles[0], snapshot = d.adminSnapshot(role);
            for (const key of ['UNKNOWN','transfers.create']) assert.throws(() => d.saveAdminRole(f.adminRoles,role.id,snapshot,{ ...role,permissions:[...role.permissions,key] },catalog), /quyền/);
            assert.throws(() => d.saveAdminRole(f.adminRoles,role.id,'old',role,catalog), /thay đổi/);
            const updated = d.saveAdminRole(f.adminRoles,role.id,snapshot,{ ...role,permissions:['catalog.view'] },catalog);
            assert.deepEqual(updated.row.permissions,['catalog.view']); assert.equal(role.permissions.length,31);
        });
        await t.test('account creation normalizes unique email, generates available usernames and never retains a password', () => {
            const result = saveAccount(account({ email:'  NEW@EXAMPLE.TEST  ' }));
            assert.equal(result.row.email,'new@example.test'); assert.equal(result.row.username,'new');
            assert.equal('password' in result.row,false); assert.equal(JSON.stringify(result.row).includes('Only-A-Demo-Password'),false);
            assert.throws(() => saveAccount(account({ email:'BEHAI@CHODAU.VN' })),/Email đã/);
            assert.throws(() => saveAccount(account({ username:'be.hai_01' })),/Tên đăng nhập đã/);
            assert.throws(() => saveAccount(account({ username:'BAD SPACE' })),/Tên đăng nhập tối đa/);
            for (const password of ['', 'short', 'x'.repeat(256)]) assert.throws(() => saveAccount(account({ password })),/Mật khẩu/);
            const collision = saveAccount(account({ email:'be.hai_01@example.test' })); assert.equal(collision.row.username,'be.hai_01_2');
        });
        await t.test('Staff and Leader keep exactly one active site even with Admin; owner cannot disable their own access', () => {
            for (const roles of [['STAFF'],['LEADER'],['STAFF','ADMIN']]) assert.throws(() => saveAccount(account({roles,sites:['1','2']})),/đúng một sạp/);
            assert.throws(() => saveAccount(account({sites:['5']})),/sạp hoạt động/);
            assert.throws(() => saveAccount(account({roles:[]})),/vai trò/);
            assert.equal(saveAccount(account({roles:['ADMIN'],sites:['1','2']})).row.sites.length,2);
            const owner = f.adminEmployees[2];
            assert.throws(() => saveAccount(account({ ...owner,password:'',active:false }),owner.id,d.adminSnapshot(owner)),/tự khóa/);
        });
        await t.test('editing site, password, roles or status simulates revocation; name-only edits do not fabricate a site change', () => {
            assert.equal(stockDate('2026-12-08T04:14:00Z'),stockDate('2026-12-08T11:14:00+07:00'));
            assert.match(stockDate('2026-12-08T04:14:00Z'),/11:14/);
            assert.match(stockDate('2026-12-08T18:14:00Z'),/09\/12\/2026/);
            const input = account({ ...employee,password:'',note:'Điều động thử' }), snapshot = d.adminSnapshot(employee);
            const named = saveAccount({ ...input,name:'Bé Hai cập nhật' },employee.id,snapshot); assert.equal(named.revoked,false); assert.equal(named.row.history.length,employee.history.length);
            const moved = saveAccount({ ...input,sites:['2'] },employee.id,snapshot); assert.equal(moved.revoked,true); assert.equal(moved.row.revoked,1); assert.match(moved.row.history[0].title,/Sạp 1 → Sạp 2/); assert.equal(moved.row.history[0].note,'Điều động thử');
            for (const change of [{ password:'Changed-Demo-Password' },{ active:false },{ roles:['STAFF'] }]) assert.equal(saveAccount({ ...input,...change },employee.id,snapshot).revoked,true);
            assert.throws(() => saveAccount(input,employee.id,'old'),/thay đổi/);
            assert.equal(employee.sites[0],'1'); assert.equal(employee.revoked,0);
        });
        await t.test('seven routes render the approved distinct layouts and keep correct navigation context', async () => {
            for (const [path,heading,count] of [['/sites','Quản trị Sạp',4],['/suppliers','Nhà cung cấp',3],['/reasons','Danh mục Lý do',4]]) {
                const html=await render(path); assert.ok(html.includes(heading)); assert.equal(router.currentRoute.value.meta.ready,true); assert.equal((html.match(/scope="col"/g)??[]).length,count); assert.ok(html.includes('admin-master-code'));
            }
            const roles=await render('/roles'); assert.equal((roles.match(/type="checkbox"/g)??[]).length,55); assert.ok(roles.includes('31 / 55 quyền')); assert.equal((roles.match(/disabled aria-label="[^"]*transfers\./g)??[]).length,3);
            for (const path of ['/employees','/employees/edit']) { const html=await render(path); assert.ok(html.includes('Sửa tài khoản &amp; Đổi sạp')); assert.ok(html.includes('Lịch sử đổi sạp')); assert.equal(router.currentRoute.value.meta.navigationId,'ST-016'); }
            const create=await render('/employees/form'); assert.ok(create.includes('Tạo tài khoản nhân viên mới')); assert.ok(create.includes('Danh sách tài khoản hiện có')); assert.ok(create.includes('/employees/edit?id=employee-1')); assert.equal(router.currentRoute.value.meta.navigationId,'ST-016');
            assert.ok((await render('/sites?id=UNKNOWN')).includes('Không tìm thấy bản ghi'));
            assert.ok((await render('/employees/edit?id=UNKNOWN')).includes('Không tìm thấy tài khoản'));
            assert.ok((await render('/roles?id=UNKNOWN')).includes('Không tìm thấy vai trò'));
        });
        await t.test('new sites open their own empty opening draft and cannot become READY via master editing', async () => {
            const row=state.saveMasterReview('sites',null,'',{code:'SAP-QA',name:'Sạp thử',notes:'',active:true});
            const code=state.startSiteOpening(row.id), again=state.startSiteOpening(row.id);
            assert.equal(code,again); assert.equal(opening.openingRecords.value.filter(row => row.code===code).length,1);
            assert.equal(opening.openingSiteRecords.value.find(site=>site.id===row.id).ready,false);
            assert.equal(opening.openingRecords.value.find(row=>row.code===code).lines.length,0);
            assert.ok((await render('/opening-stock/wizard?code='+code)).includes('Sạp thử'));
            assert.throws(()=>state.startSiteOpening('1'),/đã sẵn sàng/);
        });
        await t.test('permission review freezes selected values, saves once and discards the review on another URL', async () => {
            await router.push('/roles');
            const {default:Screen}=await vite.ssrLoadModule('/resources/js/ui/screens/AdminRoles.vue'); let ctx;
            const renderer=createRenderer({createElement:()=>({}),createText:()=>({}),createComment:()=>({}),setText(){},setElementText(){},insert(){},remove(){},patchProp(){},parentNode:()=>null,nextSibling:()=>null});
            const app=renderer.createApp({setup(){ctx=Screen.setup({}, {expose(){}});return()=>null;}}).use(router).provide(ssrContextKey,{modules:new Set()});app.mount({});
            try { ctx.draft.value.permissions=['catalog.view']; await ctx.review(); ctx.draft.value.permissions.push('suppliers.view'); await ctx.save(); assert.deepEqual(state.roleRecords.value[0].permissions,['catalog.view']); const version=state.roleRecords.value[0].version; await ctx.save(); assert.equal(state.roleRecords.value[0].version,version); await ctx.review(); assert.ok(ctx.reviewed.value); await router.push('/roles?new=1'); assert.equal(ctx.reviewed.value,null); } finally {app.unmount();dismissToast();}
        });
        await t.test('account form focuses invalid email and site, creates only after valid input and clears password', async () => {
            await router.push('/employees/form');
            const {default:Screen}=await vite.ssrLoadModule('/resources/js/ui/screens/AdminEmployees.vue');let ctx,focused='';
            const previous=globalThis.document;globalThis.document={getElementById:id=>({focus(){focused=id;}})};
            const renderer=createRenderer({createElement:()=>({}),createText:()=>({}),createComment:()=>({}),setText(){},setElementText(){},insert(){},remove(){},patchProp(){},parentNode:()=>null,nextSibling:()=>null});
            const app=renderer.createApp({setup(){ctx=Screen.setup({}, {expose(){}});return()=>null;}}).use(router).provide(ssrContextKey,{modules:new Set()});app.mount({});
            try { const count=state.employeeRecords.value.length;ctx.draft.value.email='invalid';await ctx.save();assert.equal(focused,'admin-employee-email');ctx.draft.value.email='NEWFORM@EXAMPLE.TEST';ctx.draft.value.password='Only-A-Demo-Password';ctx.draft.value.sites=['1','2'];await ctx.save();assert.equal(focused,'admin-employee-sites');assert.equal(state.employeeRecords.value.length,count);ctx.draft.value.sites=['1'];await ctx.save();assert.equal(state.employeeRecords.value.length,count+1);assert.equal(router.currentRoute.value.name,'ST-046');assert.equal(ctx.draft.value.password,'');assert.equal(state.employeeRecords.value.at(-1).email,'newform@example.test'); } finally {globalThis.document=previous;app.unmount();dismissToast();}
        });
    } finally {await vite.close();}
});
