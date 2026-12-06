<script setup lang="ts">
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import { api, message, queryString } from '../../crm/api';
import { object, type Option } from '../../crm/types';

const props = defineProps<{ id: string; label: string; endpoint: string; modelValue: string; placeholder: string; initial?: Option | null; allowClear?: boolean; params?: Record<string, string> }>();
const emit = defineEmits<{ 'update:modelValue': [value: string]; chosen: [option: Option | null] }>();
const root = ref<HTMLElement>(), trigger = ref<HTMLButtonElement>(), searchField = ref<HTMLInputElement>();
const open = ref(false), search = ref(''), rows = ref<Option[]>([]), selected = ref(props.initial ?? null);
const loading = ref(false), failure = ref(''), page = ref(0), hasMore = ref(false), active = ref(-1), retryAppend = ref(false);
const label = computed(() => props.modelValue ? (selected.value?.id === props.modelValue ? selected.value.label : props.initial?.id === props.modelValue ? props.initial.label : 'Đã chọn') : props.placeholder);
const choices = computed(() => props.allowClear ? [null, ...rows.value] : rows.value);
const activeId = computed(() => active.value >= 0 ? `${props.id}-option-${active.value}` : undefined);
let request: AbortController | undefined, timer: ReturnType<typeof setTimeout> | undefined, revision = 0;
function close(restoreFocus = false) {
    open.value = false; request?.abort(); revision++; clearTimeout(timer); loading.value = false; active.value = -1;
    if (restoreFocus) nextTick(() => trigger.value?.focus());
}
async function load(append = false) {
    if (!open.value) return;
    searchField.value?.focus();
    clearTimeout(timer); request?.abort(); const current = ++revision, controller = new AbortController(); request = controller;
    const requestedPage = append ? page.value + 1 : 1;
    loading.value = true; failure.value = ''; retryAppend.value = append;
    if (!append) { page.value = 0; rows.value = []; active.value = -1; hasMore.value = false; }
    try {
        const result = await api(`${props.endpoint}?${queryString({ ...props.params, search: search.value, page: requestedPage, per_page: 20 })}`, { signal: controller.signal });
        if (current !== revision) return;
        if (!Array.isArray(result.data)) throw new Error('Không đọc được danh sách. Vui lòng thử lại.');
        const options = (Array.isArray(result.data) ? result.data : []).map(value => { const row = object(value); return { id: String(row.id), label: String(row.label ?? row.name ?? '') }; });
        rows.value = append ? [...rows.value, ...options] : options;
        const pagination = object(result.pagination);
        page.value = Number(pagination.page ?? requestedPage);
        hasMore.value = result.hasMore === true || page.value < Number(pagination.last_page ?? 1);
        if (!append) active.value = choices.value.findIndex(option => (option?.id ?? '') === props.modelValue);
    } catch (error) {
        if (current === revision && !controller.signal.aborted) failure.value = error instanceof TypeError ? 'Không thể kết nối. Vui lòng thử lại.' : message(error);
    }
    finally { if (current === revision) loading.value = false; }
}
async function show() { open.value = true; search.value = ''; await nextTick(); if (open.value) { searchField.value?.focus(); load(); } }
function choose(option: Option | null) { selected.value = option; emit('update:modelValue', option?.id ?? ''); emit('chosen', option); close(true); }
function key(event: KeyboardEvent) {
    if (event.key === 'Escape' && open.value) { event.preventDefault(); event.stopPropagation(); close(true); return; }
    if (event.target !== searchField.value && event.target !== trigger.value) return;
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (!open.value) { show(); return; }
        searchField.value?.focus();
        const last = choices.value.length - 1;
        if (last < 0) return;
        active.value = event.key === 'ArrowDown' ? Math.min(last, active.value + 1) : active.value < 0 ? last : Math.max(0, active.value - 1);
        nextTick(() => root.value?.querySelector(`[data-option-index="${active.value}"]`)?.scrollIntoView({ block: 'nearest' }));
    }
    if (event.key === 'Enter' && event.target === searchField.value) { event.preventDefault(); if (active.value >= 0 && active.value < choices.value.length) choose(choices.value[active.value] ?? null); }
}
function focusout(event: FocusEvent) { if (!(event.relatedTarget instanceof Node && root.value?.contains(event.relatedTarget))) close(); }
function searchChanged(event: Event) {
    if (event.target instanceof HTMLInputElement) search.value = event.target.value;
    clearTimeout(timer); request?.abort(); revision++; rows.value = []; page.value = 0; active.value = -1; hasMore.value = false; failure.value = ''; retryAppend.value = false;
    if (!open.value) return;
    loading.value = true; timer = setTimeout(() => load(), 200);
}
watch(() => props.initial, value => { selected.value = value ?? null; });
watch(() => props.params, () => { if (open.value) load(); }, { deep: true });
onUnmounted(() => close());
</script>

<template>
    <div ref="root" class="st-select" @keydown="key" @focusout="focusout">
        <button :id="id" ref="trigger" type="button" class="st-select-trigger" :aria-label="label + ': ' + props.label" aria-haspopup="listbox" :aria-expanded="open" :aria-controls="`${id}-options`" @click="open ? close() : show()"><span>{{ label }}</span><span class="st-icon" aria-hidden="true">expand_more</span></button>
        <Transition name="st-pop"><div v-if="open" class="st-select-panel">
            <div class="st-select-search"><span class="st-icon" aria-hidden="true">search</span><input ref="searchField" v-model="search" role="combobox" :aria-label="`Tìm ${props.label}`" :aria-controls="`${id}-options`" :aria-activedescendant="activeId" aria-expanded="true" aria-autocomplete="list" maxlength="100" placeholder="Tìm tên hoặc mã…" @input="searchChanged" /><button type="button" class="st-icon-button" aria-label="Đóng danh sách" @click="close(true)"><span class="st-icon" aria-hidden="true">close</span></button></div>
            <div :id="`${id}-options`" class="st-select-options" role="listbox" :aria-label="props.label" :aria-busy="loading">
                <button v-if="allowClear" :id="`${id}-option-0`" type="button" role="option" tabindex="-1" class="st-select-option" :class="{ 'is-active': active === 0 }" data-option-index="0" :aria-selected="!modelValue" @mousedown.prevent @click="choose(null)">{{ placeholder }}<span v-if="!modelValue" class="st-icon" aria-hidden="true">check</span></button>
                <button v-for="(option,index) in rows" :id="`${id}-option-${index + (allowClear ? 1 : 0)}`" :key="option.id" type="button" role="option" tabindex="-1" class="st-select-option" :class="{ 'is-active': active === index + (allowClear ? 1 : 0) }" :data-option-index="index + (allowClear ? 1 : 0)" :aria-selected="modelValue === option.id" @mousedown.prevent @click="choose(option)">{{ option.label }}<span v-if="modelValue === option.id" class="st-icon" aria-hidden="true">check</span></button>
            </div>
            <p v-if="loading" class="st-select-message" role="status">Đang tìm…</p>
            <div v-else-if="failure" class="st-select-message st-select-error" role="alert">{{ failure }} <button type="button" class="st-inline-link" @click="load(retryAppend)">Thử lại</button></div>
            <p v-else-if="!rows.length" class="st-select-message" role="status">Không có kết quả phù hợp.</p>
            <button v-if="hasMore" type="button" class="st-select-more" :disabled="loading" @click="load(true)">Xem thêm</button>
        </div></Transition>
    </div>
</template>
