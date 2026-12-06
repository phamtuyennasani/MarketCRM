<script setup lang="ts">
import { nextTick, onUnmounted, ref, watch } from 'vue';
import { PhCaretDown, PhMagnifyingGlass, PhCheck, PhX } from '@phosphor-icons/vue';
export type SiteOption = { id: string; code: string; name: string };
defineProps<{ selected: SiteOption | null }>();
const emit = defineEmits<{ select: [value: SiteOption | null] }>();
const open = ref(false), search = ref(''), sites = ref<SiteOption[]>([]), loading = ref(false), error = ref(''), hasMore = ref(false), page = ref(1), active = ref(-1);
const input = ref<HTMLInputElement>(), trigger = ref<HTMLButtonElement>(), root = ref<HTMLElement>();
let request: AbortController | undefined;
let timer: ReturnType<typeof setTimeout> | undefined;
let generation = 0;
let blurFrame = 0;
async function load(append = false) {
    request?.abort();
    const current = ++generation;
    request = new AbortController(); loading.value = true; error.value = '';
    if (!append) { page.value = 1; sites.value = []; active.value = -1; }
    try {
        const query = new URLSearchParams({ search: search.value, page: String(page.value) });
        const response = await fetch(`/crm/inventory/sites?${query}`, { signal: request.signal, headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!response.ok || response.redirected) throw new Error('lookup failed');
        const result = await response.json();
        if (current !== generation) return;
        sites.value = append ? [...sites.value, ...result.data] : result.data; hasMore.value = result.hasMore;
    } catch (failure) {
        if (current === generation && !(failure instanceof DOMException && failure.name === 'AbortError')) error.value = 'Không tải được danh sách sạp. Vui lòng thử lại.';
    } finally { if (current === generation) loading.value = false; }
}
async function show() { open.value = true; search.value = ''; load(); await nextTick(); input.value?.focus(); }
function close() { open.value = false; request?.abort(); generation++; clearTimeout(timer); }
function choose(site: SiteOption | null) { emit('select', site); close(); trigger.value?.focus(); }
function keydown(event: KeyboardEvent) {
    if (event.key === 'Escape') { event.preventDefault(); close(); trigger.value?.focus(); }
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        active.value = Math.max(-1, Math.min(sites.value.length - 1, active.value + (event.key === 'ArrowDown' ? 1 : -1)));
        nextTick(() => root.value?.querySelector(`#site-option-${active.value}`)?.scrollIntoView({ block: 'nearest' }));
    }
    if (event.key === 'Enter' && event.target === input.value) { event.preventDefault(); choose(active.value < 0 ? null : sites.value[active.value] ?? null); }
}
watch(search, () => { request?.abort(); generation++; clearTimeout(timer); sites.value = []; active.value = -1; loading.value = true; timer = setTimeout(() => load(), 250); });
function focusout(event: FocusEvent) {
    if (event.relatedTarget instanceof Node && root.value?.contains(event.relatedTarget)) return;
    cancelAnimationFrame(blurFrame);
    blurFrame = requestAnimationFrame(() => { if (!root.value?.contains(document.activeElement)) close(); });
}
function more() { page.value++; load(true); }
onUnmounted(() => { clearTimeout(timer); cancelAnimationFrame(blurFrame); request?.abort(); generation++; });
</script>

<template>
    <div ref="root" class="office-picker" @keydown="keydown" @focusout="focusout">
        <span id="site-filter-label" class="office-filter-label">Sạp</span>
        <button ref="trigger" type="button" class="office-picker-trigger" aria-haspopup="listbox" :aria-expanded="open" aria-controls="site-options" aria-labelledby="site-filter-label site-filter-value" @click="open ? close() : show()"><span id="site-filter-value">{{ selected ? `${selected.code} · ${selected.name}` : 'Tất cả sạp trong quyền' }}</span><PhCaretDown :size="16" aria-hidden="true" /></button>
        <div v-if="open" class="office-picker-panel">
            <div class="office-picker-search"><PhMagnifyingGlass :size="18" aria-hidden="true" /><input ref="input" v-model="search" role="combobox" aria-label="Tìm sạp theo tên hoặc mã" placeholder="Tìm tên hoặc mã sạp…" maxlength="100" aria-autocomplete="list" aria-expanded="true" aria-controls="site-options" :aria-activedescendant="`site-option-${active}`" /><button type="button" class="office-icon-button" aria-label="Đóng chọn sạp" @click="close(); trigger?.focus()"><PhX :size="18" aria-hidden="true" /></button></div>
            <div id="site-options" role="listbox" aria-label="Sạp trong quyền" class="office-picker-options" :aria-busy="loading">
                <button id="site-option--1" type="button" role="option" :aria-selected="!selected" :class="{ 'is-active': active === -1 }" @click="choose(null)">Tất cả sạp trong quyền<PhCheck v-if="!selected" :size="18" aria-hidden="true" /></button>
                <button v-for="(site, index) in sites" :id="`site-option-${index}`" :key="site.id" type="button" role="option" :aria-selected="selected?.id === site.id" :class="{ 'is-active': active === index }" @click="choose(site)"><span><strong>{{ site.code }}</strong>{{ site.name }}</span><PhCheck v-if="selected?.id === site.id" :size="18" aria-hidden="true" /></button>
            </div>
            <p v-if="loading" class="office-picker-message" role="status">Đang tìm sạp…</p>
            <div v-else-if="error" class="office-picker-message" role="alert">{{ error }}<button type="button" class="text-link" @click="load()">Thử lại</button></div>
            <p v-else-if="!sites.length" class="office-picker-message" role="status">Không tìm thấy sạp phù hợp.</p>
            <button v-if="hasMore && !error" type="button" class="office-picker-more" :disabled="loading" @click="more">Xem thêm sạp</button>
        </div>
    </div>
</template>
