<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import UiDialog from '../components/UiDialog.vue';
import { roleRecords, saveRoleReview } from '../admin-review';
import { permissionGroups } from '../fixtures/admin-permissions';
import { adminActor } from '../fixtures/admin';
import { AdminError, adminSnapshot, saveAdminRole, type Permission } from '../admin';
import { notify } from '../state';
const route = useRoute(), router = useRouter();
const creating = computed(() => route.query.new === '1');
const selected = computed(() => creating.value ? undefined : roleRecords.value.find(row => row.id === String(route.query.id ?? 'role-1')));
const catalog = permissionGroups.reduce<Permission[]>((all,group) => [...all,...group.permissions], []);
const draft = ref({ code: '', name: '', permissions: [] as string[] });
const snapshot = ref(''), error = ref(''), field = ref('');
const reviewed = ref<{ code: string; name: string; permissions: string[] } | null>(null);
const stale = computed(() => !!selected.value && adminSnapshot(selected.value) !== snapshot.value);
function load() { draft.value = selected.value ? { code: selected.value.code, name: selected.value.name, permissions: [...selected.value.permissions] } : { code: '', name: '', permissions: [] }; snapshot.value = selected.value ? adminSnapshot(selected.value) : ''; error.value = ''; field.value = ''; reviewed.value = null; }
watch(() => route.fullPath, load, { immediate: true });
async function create() { await router.replace({ name: 'ST-017', query: { new: '1' } }); await nextTick(); document.getElementById('admin-role-code')?.focus(); }
async function cancel() { if (creating.value || !selected.value) await router.replace({ name: 'ST-017' }); else load(); }
async function fail(value: unknown) { error.value = value instanceof Error ? value.message : 'Không thể lưu vai trò.'; field.value = value instanceof AdminError ? value.field : 'code'; notify(error.value,'error'); await nextTick(); document.getElementById(field.value === 'version' ? 'admin-role-reload' : 'admin-role-' + field.value)?.focus(); }
async function review() { if (!selected.value && !creating.value) return; try { saveAdminRole(roleRecords.value, selected.value?.id ?? null, snapshot.value, draft.value, catalog, adminActor.manage); reviewed.value = { code: draft.value.code, name: draft.value.name, permissions: [...draft.value.permissions] }; error.value = ''; field.value = ''; } catch (value) { await fail(value); } }
async function save() { if (!reviewed.value) return; try { const row = saveRoleReview(selected.value?.id ?? null,snapshot.value,reviewed.value); reviewed.value = null; await router.replace({ name: 'ST-017', query: { id: row.id } }); load(); notify('Đã lưu vai trò trong phiên minh họa.'); } catch (value) { reviewed.value = null; await fail(value); } }
const added = computed(() => reviewed.value?.permissions.filter(key => !selected.value?.permissions.includes(key)) ?? []);
const removed = computed(() => selected.value?.permissions.filter(key => !reviewed.value?.permissions.includes(key)) ?? []);
const label = (id: string) => catalog.find(permission => permission.id === id)?.label ?? id;
</script>

<template>
    <main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main admin-ui">
        <div class="ad-heading dash-reveal"><div><h1>Vai trò &amp; Phân quyền</h1><p>Mỗi quyền là một lựa chọn độc lập (tổng 55 quyền: 6 toàn hệ thống, 49 theo sạp). Sạp được gán trực tiếp ở hồ sơ nhân viên.</p></div><button class="pw-button pw-button--primary" type="button" @click="create"><span class="material-symbols-outlined" aria-hidden="true">add</span>Tạo vai trò mới</button></div>
        <form v-if="selected || creating" class="ad-card dash-reveal dash-delay-1" novalidate @submit.prevent="review">
            <div v-if="stale" class="ad-notice ad-notice--error" role="status"><p>Vai trò đã thay đổi. Tải lại trước khi lưu.</p><button id="admin-role-reload" type="button" class="ad-link" @click="load">Tải lại vai trò</button></div><p v-if="error" id="admin-role-error" class="ui-sr-only">{{ error }}</p>
            <div class="ad-four"><div class="ad-field"><label for="admin-role-code">Mã vai trò *</label><input id="admin-role-code" v-model="draft.code" class="pw-input" maxlength="64" aria-required="true" :aria-invalid="field === 'code' || undefined" :aria-describedby="error ? 'admin-role-error' : undefined" /></div><div class="ad-field"><label for="admin-role-name">Tên vai trò *</label><input id="admin-role-name" v-model="draft.name" class="pw-input" maxlength="160" aria-required="true" :aria-invalid="field === 'name' || undefined" :aria-describedby="error ? 'admin-role-error' : undefined" /></div><div class="ad-role-total"><span class="ad-label">Thành viên:</span><strong>{{ selected?.members ?? 0 }} tài khoản</strong></div><div class="ad-role-total ad-role-total--selected" aria-live="polite"><span class="ad-label">Đã chọn:</span><strong>{{ draft.permissions.length }} / 55 quyền</strong></div></div>
            <div id="admin-role-permissions" tabindex="-1" class="ad-two" :aria-describedby="error ? 'admin-role-error' : undefined"><section v-for="group in permissionGroups" :key="group.label" class="ad-permission-group"><h3>{{ group.label }}</h3><div class="ad-permission-list"><label v-for="permission in group.permissions" :key="permission.id" class="ad-permission" :class="{ 'is-disabled': permission.deprecated }"><span><input v-model="draft.permissions" class="ad-checkbox" type="checkbox" :value="permission.id" :disabled="permission.deprecated" :aria-label="permission.label + ' (' + permission.id + ')'" /><span><span>{{ permission.label }}</span><small>{{ permission.id }}</small></span></span><span v-if="permission.deprecated" class="ad-badge">Ngừng sử dụng</span><small v-else>{{ permission.scope === 'global' ? 'Toàn hệ thống' : 'Theo sạp' }}</small></label></div></section></div>
            <footer class="ad-actions"><button v-if="creating" type="button" class="pw-button" @click="cancel">Hủy</button><button type="button" class="pw-button ad-secondary" :disabled="stale" @click="review"><span class="material-symbols-outlined" aria-hidden="true">fact_check</span>Xem lại thay đổi ({{ draft.permissions.length }} quyền)</button><button type="submit" class="pw-button pw-button--primary" :disabled="stale"><span class="material-symbols-outlined" aria-hidden="true">save</span>Lưu vai trò</button></footer>
        </form><section v-else class="ad-card ad-empty" role="status">Không tìm thấy vai trò này.<button type="button" class="ad-link" @click="cancel">Về vai trò mặc định</button></section>
        <p class="ad-demo">Phiên giao diện minh họa · Thay đổi không cấp quyền hoặc thu hồi phiên đăng nhập thật.</p>
        <UiDialog :open="!!reviewed" title="Xem lại thay đổi vai trò" id="admin-role-review" @close="reviewed = null"><template v-if="reviewed"><p class="ui-dialog__message"><strong>{{ reviewed.code }}</strong> · {{ reviewed.name }}<br />Đã chọn {{ reviewed.permissions.length }} / 55 quyền.</p><div class="ad-two"><section><h3>Thêm ({{ added.length }})</h3><p v-for="id in added" :key="id" class="ui-dialog__message">{{ label(id) }}<small class="ad-muted"> · {{ id }}</small></p><p v-if="!added.length">Không có quyền thêm.</p></section><section><h3>Bỏ ({{ removed.length }})</h3><p v-for="id in removed" :key="id" class="ui-dialog__message">{{ label(id) }}<small class="ad-muted"> · {{ id }}</small></p><p v-if="!removed.length">Không có quyền bỏ.</p></section></div><div class="crm-purchase-dialog-actions"><button type="button" class="pw-button" @click="reviewed = null">Quay lại sửa</button><button type="button" class="pw-button pw-button--primary" @click="save">Xác nhận lưu vai trò</button></div></template></UiDialog>
    </main>
</template>
