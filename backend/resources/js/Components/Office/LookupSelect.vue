<script setup lang="ts">
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import { PhCaretDown, PhCheck, PhMagnifyingGlass, PhX } from '@phosphor-icons/vue';
import { api, message, queryString } from '../../crm/api';
import { object, type Data, type Option } from '../../crm/types';
const props = defineProps<{ id: string; name?: string; label?: string; modelValue: unknown; source: string; multiple?: boolean; maxChoices?: number; required?: boolean; disabled?: boolean; initial?: Option[]; params?: Data }>();
const emit = defineEmits<{ 'update:modelValue': [value: string | string[] | null]; chosen: [options: Option[]] }>();
const root = ref<HTMLElement>(), trigger = ref<HTMLButtonElement>(), searchInput = ref<HTMLInputElement>();
const open = ref(false), search = ref(''), rows = ref<Option[]>([]), known = ref<Option[]>(props.initial ?? []), loading = ref(false), failure = ref(''), hasMore = ref(false), page = ref(1), active = ref(-1);
const selected = computed(() => Array.isArray(props.modelValue) ? props.modelValue.map(String) : props.modelValue ? [String(props.modelValue)] : []);
const chosen = computed(() => selected.value.map(id => ({ id, label: known.value.find(option => option.id === id)?.label ?? props.initial?.find(option => option.id === id)?.label ?? 'Đã chọn' })));
const preview = computed(() => chosen.value.length ? chosen.value.map(value => value.label).join(', ') : 'Chọn hoặc tìm kiếm…');
let request: AbortController | undefined, timer: ReturnType<typeof setTimeout> | undefined, generation = 0;
let blurFrame = 0;
function endpoint() { return props.source === 'assigned-sites' ? '/crm/lookups/sites' : props.source === 'permissions' ? '/crm/lookups/permissions' : `/api/office/v1/${props.source}`; }
async function load(append = false) {
    request?.abort(); const current = ++generation; request = new AbortController(); loading.value = true; failure.value = '';
    if (!append) { page.value = 1; rows.value = []; active.value = -1; }
    try {
        const result = await api(`${endpoint()}?${queryString({ ...props.params, search: search.value, page: page.value, per_page: 20 })}`, { signal: request.signal });
        if (generation !== current) return;
        const options = (Array.isArray(result.data) ? result.data : []).map(item => { const row = object(item); return { id: String(row.id), label: [row.code, row.name ?? row.title].filter(Boolean).join(' · ') }; });
        rows.value = append ? [...rows.value, ...options] : options;
        known.value = Array.from(new Map([...known.value, ...options].map(option => [option.id, option])).values());
        const pagination = object(result.pagination); hasMore.value = Number(pagination.page ?? 1) < Number(pagination.last_page ?? 1);
    } catch (error) { if (current === generation && !(error instanceof DOMException && error.name === 'AbortError')) failure.value = message(error); }
    finally { if (current === generation) loading.value = false; }
}
function close() { open.value = false; request?.abort(); generation++; clearTimeout(timer); }
async function show() { open.value = true; search.value = ''; load(); await nextTick(); searchInput.value?.focus(); }
function choose(option: Option | null) {
    if (props.multiple && option) {
        if (props.maxChoices && selected.value.length >= props.maxChoices && !selected.value.includes(option.id)) { failure.value = `Chỉ được chọn ${props.maxChoices} mục. Bỏ lựa chọn cũ trước khi đổi.`; return; }
        const ids = selected.value.includes(option.id) ? selected.value.filter(id => id !== option.id) : [...selected.value, option.id];
        emit('update:modelValue', ids); emit('chosen', known.value.filter(item => ids.includes(item.id)));
    }
    else { emit('update:modelValue', option?.id ?? null); close(); trigger.value?.focus(); }
}
function key(event: KeyboardEvent) {
    if (event.key === 'Escape') { event.stopPropagation(); close(); trigger.value?.focus(); }
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') { event.preventDefault(); active.value = Math.max(-1, Math.min(rows.value.length - 1, active.value + (event.key === 'ArrowDown' ? 1 : -1))); nextTick(() => root.value?.querySelector(`[data-option-index="${active.value}"]`)?.scrollIntoView({ block: 'nearest' })); }
    if (event.key === 'Enter' && event.target === searchInput.value) { event.preventDefault(); if (rows.value[active.value]) choose(rows.value[active.value]!); }
}
watch(search, () => { clearTimeout(timer); request?.abort(); generation++; rows.value = []; loading.value = true; timer = setTimeout(load, 250); });
watch(() => props.params, () => { if (open.value) load(); }, { deep: true });
function focusout(event: FocusEvent) {
    if (event.relatedTarget instanceof Node && root.value?.contains(event.relatedTarget)) return;
    cancelAnimationFrame(blurFrame);
    blurFrame = requestAnimationFrame(() => { if (!root.value?.contains(document.activeElement)) close(); });
}
onUnmounted(() => { clearTimeout(timer); cancelAnimationFrame(blurFrame); request?.abort(); generation++; });
</script>
<template>
    <div ref="root" class="office-picker crm-lookup" @keydown="key" @focusout="focusout">
        <input :id="`${id}-constraint`" class="crm-constraint-proxy" :name="name ?? id" :aria-label="label" :data-focus-id="id" :value="selected.length ? 'selected' : ''" :required="required" tabindex="-1" aria-hidden="true" :disabled="disabled" />
        <button :id="id" ref="trigger" type="button" class="office-picker-trigger" :disabled="disabled" aria-haspopup="listbox" :aria-expanded="open" :aria-controls="`${id}-options`" @click="open ? close() : show()"><span>{{ preview }}</span><PhCaretDown :size="16" aria-hidden="true" /></button>
        <div v-if="multiple && chosen.length" class="crm-chips"><button v-for="option in chosen" :key="option.id" type="button" :disabled="disabled" :aria-label="`Bỏ chọn ${option.label}`" @click="choose(option)">{{ option.label }}<PhX :size="12" aria-hidden="true" /></button></div>
        <Transition name="office-pop"><div v-if="open" class="office-picker-panel">
            <div class="office-picker-search"><PhMagnifyingGlass :size="18" aria-hidden="true" /><input ref="searchInput" v-model="search" role="combobox" :aria-label="'Tìm ' + (label ?? 'dữ liệu')" :aria-controls="`${id}-options`" :aria-activedescendant="active >= 0 ? `${id}-option-${active}` : undefined" aria-expanded="true" aria-autocomplete="list" placeholder="Tìm tên hoặc mã…" maxlength="100" /><button class="office-icon-button" type="button" aria-label="Đóng danh sách" @click="close(); trigger?.focus()"><PhX :size="17" aria-hidden="true" /></button></div>
            <div :id="`${id}-options`" role="listbox" :aria-label="source" :aria-multiselectable="multiple || undefined" class="office-picker-options" :aria-busy="loading">
                <button v-if="!required && !multiple" type="button" role="option" :aria-selected="!selected.length" @click="choose(null)">Bỏ lựa chọn</button>
                <button v-for="(option,index) in rows" :id="`${id}-option-${index}`" :key="option.id" type="button" role="option" :data-option-index="index" :aria-selected="selected.includes(option.id)" :class="{ 'is-active': index === active }" @click="choose(option)">{{ option.label }}<PhCheck v-if="selected.includes(option.id)" :size="17" aria-hidden="true" /></button>
            </div>
            <p v-if="loading" class="office-picker-message" role="status">Đang tìm…</p><div v-else-if="failure" role="alert" class="office-picker-message">{{ failure }}<button type="button" class="text-link" @click="load()">Thử lại</button></div><p v-else-if="!rows.length" class="office-picker-message" role="status">Không có kết quả phù hợp.</p>
            <button v-if="hasMore" type="button" class="office-picker-more" :disabled="loading" @click="page++; load(true)">Xem thêm</button>
        </div></Transition>
    </div>
</template>
