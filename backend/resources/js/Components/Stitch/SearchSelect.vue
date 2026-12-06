<script setup lang="ts">
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import { api, message, queryString } from '../../crm/api';
import { object, type Option } from '../../crm/types';

const props = defineProps<{ id: string; label: string; endpoint: string; modelValue: string; placeholder: string; initial?: Option | null; allowClear?: boolean; params?: Record<string, string> }>();
const emit = defineEmits<{ 'update:modelValue': [value: string]; chosen: [option: Option | null] }>();
const root = ref<HTMLElement>(), trigger = ref<HTMLButtonElement>(), searchField = ref<HTMLInputElement>();
const open = ref(false), search = ref(''), rows = ref<Option[]>([]), selected = ref(props.initial ?? null);
const loading = ref(false), failure = ref(''), page = ref(1), hasMore = ref(false), active = ref(-1);
const label = computed(() => props.modelValue ? selected.value?.label ?? props.initial?.label ?? 'Đã chọn' : props.placeholder);
let request: AbortController | undefined, timer: ReturnType<typeof setTimeout> | undefined, revision = 0;
function close(restoreFocus = false) {
    open.value = false; request?.abort(); revision++; clearTimeout(timer);
    if (restoreFocus) nextTick(() => trigger.value?.focus());
}
async function load(append = false) {
    request?.abort(); const current = ++revision; request = new AbortController(); loading.value = true; failure.value = '';
    if (!append) { page.value = 1; rows.value = []; active.value = -1; }
    try {
        const result = await api(`${props.endpoint}?${queryString({ ...props.params, search: search.value, page: page.value, per_page: 20 })}`, { signal: request.signal });
        if (current !== revision) return;
        const options = (Array.isArray(result.data) ? result.data : []).map(value => { const row = object(value); return { id: String(row.id), label: String(row.label ?? row.name ?? '') }; });
        rows.value = append ? [...rows.value, ...options] : options;
        const pagination = object(result.pagination);
        hasMore.value = result.hasMore === true || Number(pagination.page ?? 1) < Number(pagination.last_page ?? 1);
    } catch (error) { if (current === revision && !(error instanceof DOMException && error.name === 'AbortError')) failure.value = message(error); }
    finally { if (current === revision) loading.value = false; }
}
async function show() { open.value = true; search.value = ''; await nextTick(); searchField.value?.focus(); load(); }
function choose(option: Option | null) { selected.value = option; emit('update:modelValue', option?.id ?? ''); emit('chosen', option); close(true); }
function key(event: KeyboardEvent) {
    if (event.key === 'Escape') { event.stopPropagation(); close(true); }
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (!open.value) { show(); return; }
        active.value = Math.max(-1, Math.min(rows.value.length - 1, active.value + (event.key === 'ArrowDown' ? 1 : -1)));
        nextTick(() => root.value?.querySelector(`[data-option-index="${active.value}"]`)?.scrollIntoView({ block: 'nearest' }));
    }
    if (event.key === 'Enter' && event.target === searchField.value) { event.preventDefault(); const option = rows.value[active.value]; if (option) choose(option); }
}
function focusout(event: FocusEvent) { if (!(event.relatedTarget instanceof Node && root.value?.contains(event.relatedTarget))) close(); }
watch(search, () => { clearTimeout(timer); request?.abort(); revision++; rows.value = []; loading.value = true; timer = setTimeout(load, 200); });
watch(() => props.initial, value => { selected.value = value ?? null; });
watch(() => props.params, () => { if (open.value) load(); }, { deep: true });
onUnmounted(() => { clearTimeout(timer); request?.abort(); revision++; });
</script>

<template>
    <div ref="root" class="st-select" @keydown="key" @focusout="focusout">
        <button :id="id" ref="trigger" type="button" class="st-select-trigger" :aria-label="label + ': ' + props.label" aria-haspopup="listbox" :aria-expanded="open" :aria-controls="`${id}-options`" @click="open ? close() : show()"><span>{{ label }}</span><span class="st-icon" aria-hidden="true">expand_more</span></button>
        <Transition name="st-pop"><div v-if="open" class="st-select-panel">
            <div class="st-select-search"><span class="st-icon" aria-hidden="true">search</span><input ref="searchField" v-model="search" role="combobox" :aria-label="`Tìm ${props.label}`" :aria-controls="`${id}-options`" :aria-activedescendant="active >= 0 ? `${id}-option-${active}` : undefined" aria-expanded="true" aria-autocomplete="list" maxlength="100" placeholder="Tìm tên hoặc mã…" /><button type="button" class="st-icon-button" aria-label="Đóng danh sách" @click="close(true)"><span class="st-icon" aria-hidden="true">close</span></button></div>
            <div :id="`${id}-options`" class="st-select-options" role="listbox" :aria-label="props.label" :aria-busy="loading">
                <button v-if="allowClear" type="button" role="option" class="st-select-option" :aria-selected="!modelValue" @click="choose(null)">{{ placeholder }}<span v-if="!modelValue" class="st-icon" aria-hidden="true">check</span></button>
                <button v-for="(option,index) in rows" :id="`${id}-option-${index}`" :key="option.id" type="button" role="option" class="st-select-option" :class="{ 'is-active': active === index }" :data-option-index="index" :aria-selected="modelValue === option.id" @click="choose(option)">{{ option.label }}<span v-if="modelValue === option.id" class="st-icon" aria-hidden="true">check</span></button>
            </div>
            <p v-if="loading" class="st-select-message" role="status">Đang tìm…</p>
            <div v-else-if="failure" class="st-select-message st-select-error" role="alert">{{ failure }} <button type="button" class="st-inline-link" @click="load()">Thử lại</button></div>
            <p v-else-if="!rows.length" class="st-select-message" role="status">Không có kết quả phù hợp.</p>
            <button v-if="hasMore" type="button" class="st-select-more" :disabled="loading" @click="page++; load(true)">Xem thêm</button>
        </div></Transition>
    </div>
</template>
