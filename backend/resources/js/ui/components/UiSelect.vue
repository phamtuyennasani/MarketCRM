<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { searchText, type LocalOption } from '../state';

const props = withDefaults(defineProps<{
    id: string; label: string; modelValue: string; options: LocalOption[];
    icon?: string; placeholder?: string; searchPlaceholder?: string;
    disabled?: boolean; loading?: boolean; error?: string; invalid?: boolean; describedBy?: string;
}>(), { placeholder: 'Chọn…', searchPlaceholder: 'Tìm tên hoặc mã…' });
const emit = defineEmits<{ 'update:modelValue': [value: string]; retry: [] }>();
const root = ref<HTMLElement>(), trigger = ref<HTMLButtonElement>(), input = ref<HTMLInputElement>();
const opened = ref(false), query = ref(''), active = ref(-1);
const selected = computed(() => props.options.find(option => option.id === props.modelValue));
const results = computed(() => props.options.filter(option => searchText(option.label + ' ' + (option.keywords ?? '')).includes(searchText(query.value))));
const activeId = computed(() => opened.value && results.value[active.value] ? `${props.id}-option-${active.value}` : undefined);
async function open(last = false) {
    if (props.disabled) return;
    opened.value = true; query.value = '';
    active.value = Math.max(0, results.value.findIndex(option => option.id === props.modelValue));
    if (last) active.value = results.value.length - 1;
    await nextTick(); input.value?.focus();
}
function close(restore = false) {
    opened.value = false;
    if (restore) nextTick(() => trigger.value?.focus());
}
function choose(option: LocalOption) { emit('update:modelValue', option.id); close(true); }
function key(event: KeyboardEvent) {
    if (event.key === 'Escape' && opened.value) { event.preventDefault(); event.stopPropagation(); close(true); return; }
    if (!['ArrowDown', 'ArrowUp', 'Home', 'End', 'Enter'].includes(event.key)) return;
    if (event.target !== input.value && event.target !== trigger.value) return;
    if (!opened.value) {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') { event.preventDefault(); open(event.key === 'ArrowUp'); }
        return;
    }
    event.preventDefault();
    if (event.key === 'Enter') { const option = results.value[active.value]; if (option && !props.loading && !props.error) choose(option); return; }
    if (event.key === 'Home') active.value = 0;
    else if (event.key === 'End') active.value = results.value.length - 1;
    else active.value = Math.max(0, Math.min(results.value.length - 1, active.value + (event.key === 'ArrowDown' ? 1 : -1)));
    nextTick(() => root.value?.querySelector(`#${activeId.value}`)?.scrollIntoView({ block: 'nearest' }));
}
function blur(event: FocusEvent) { if (!(event.relatedTarget instanceof Node && root.value?.contains(event.relatedTarget))) close(); }
watch(query, () => { active.value = results.value.length ? 0 : -1; });
watch(() => props.disabled, disabled => { if (disabled) close(); });
</script>

<template>
    <div ref="root" class="ui-select" :class="{ 'is-invalid': invalid }" @keydown="key" @focusout="blur">
        <button :id="id" ref="trigger" type="button" class="ui-select__trigger" :disabled="disabled" :aria-label="`${label}: ${selected?.label ?? placeholder}`" :aria-invalid="invalid || undefined" :aria-describedby="describedBy" aria-haspopup="listbox" :aria-expanded="opened" :aria-controls="`${id}-list`" @click="opened ? close() : open()">
            <span v-if="icon" class="material-symbols-outlined ui-select__icon" aria-hidden="true">{{ icon }}</span>
            <span class="ui-select__value">{{ selected?.label ?? placeholder }}</span>
            <span class="material-symbols-outlined ui-select__chevron" aria-hidden="true">expand_more</span>
        </button>
        <Transition name="ui-pop">
            <div v-if="opened" class="ui-select__panel">
                <div class="ui-select__search">
                    <span class="material-symbols-outlined" aria-hidden="true">search</span>
                    <input ref="input" v-model="query" type="search" role="combobox" :aria-label="`Tìm ${label.toLocaleLowerCase('vi')}`" :placeholder="searchPlaceholder" :aria-controls="`${id}-list`" :aria-activedescendant="activeId" aria-expanded="true" aria-autocomplete="list" autocomplete="off" maxlength="120" />
                    <button type="button" class="ui-icon-button" aria-label="Đóng danh sách" @click="close(true)"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
                </div>
                <div :id="`${id}-list`" class="ui-select__list" role="listbox" :aria-label="label" :aria-busy="loading">
                    <template v-if="!loading && !error">
                        <button v-for="(option,index) in results" :id="`${id}-option-${index}`" :key="option.id" type="button" role="option" tabindex="-1" class="ui-select__option" :class="{ 'is-active': index === active }" :aria-selected="option.id === modelValue" @pointerdown.prevent @click="choose(option)">
                            <span>{{ option.label }}</span><span v-if="option.id === modelValue" class="material-symbols-outlined" aria-hidden="true">check</span>
                        </button>
                    </template>
                </div>
                <p v-if="loading" class="ui-select__message" role="status">Đang tải danh sách…</p>
                <div v-else-if="error" class="ui-select__message" role="alert">{{ error }} <button type="button" class="ui-text-button" @click="emit('retry')">Thử lại</button></div>
                <p v-else-if="!results.length" class="ui-select__message" role="status">Không tìm thấy kết quả phù hợp.</p>
            </div>
        </Transition>
    </div>
</template>
