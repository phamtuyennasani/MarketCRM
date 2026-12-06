<script setup lang="ts">
import type { Data, Field, Option } from '../../crm/types';
import LookupSelect from './LookupSelect.vue';
const props = defineProps<{ fields: Field[]; model: Data; errors?: Record<string,string>; disabled?: boolean; initial?: Record<string,Option[]>; prefix?: string; siteId?: unknown }>();
const emit = defineEmits<{ chosen: [key: string, options: Option[]] }>();
function name(field: Field) { return `${props.prefix ?? ''}${field.key}`; }
function id(field: Field) { return `field-${name(field).replaceAll('.', '-')}`; }
</script>
<template>
    <div class="crm-fields"><div v-for="field in fields" :key="field.key" :class="['crm-field', { 'crm-field--wide': field.type === 'textarea' || field.multiple, 'crm-field--error': errors?.[name(field)] }]">
        <label :for="id(field)">{{ field.label }}<span v-if="field.required" aria-hidden="true"> *</span></label>
        <LookupSelect v-if="field.type === 'lookup'" :id="id(field)" v-model="model[field.key]" :name="name(field)" :label="field.label" :source="field.lookup!" :required="field.required" :multiple="field.multiple" :max-choices="field.maxChoices" :disabled="disabled" :initial="initial?.[field.key]" :params="siteId && !['sites','assigned-sites','roles','users','permissions'].includes(field.lookup!) ? { site_id: siteId } : undefined" @chosen="emit('chosen',field.key,$event)" />
        <label v-else-if="field.type === 'boolean'" class="crm-switch"><input :id="id(field)" v-model="model[field.key]" :name="name(field)" type="checkbox" :disabled="disabled" /><span aria-hidden="true"></span><span>{{ model[field.key] ? 'Bật' : 'Tắt' }}</span></label>
        <select v-else-if="field.type === 'select'" :id="id(field)" v-model="model[field.key]" :name="name(field)" :required="field.required" :disabled="disabled" :aria-invalid="Boolean(errors?.[name(field)])" :aria-describedby="`${id(field)}-description`"><option v-if="!field.required" value="">Không chọn</option><option v-for="option in field.options" :key="option.id" :value="option.id">{{ option.label }}</option></select>
        <textarea v-else-if="field.type === 'textarea'" :id="id(field)" v-model="model[field.key] as string" :name="name(field)" :required="field.required" :maxlength="field.max" :minlength="field.min" :disabled="disabled" rows="3" :aria-invalid="Boolean(errors?.[name(field)])" :aria-describedby="`${id(field)}-description`"></textarea>
        <input v-else :id="id(field)" v-model="model[field.key]" :name="name(field)" :type="field.type === 'decimal' ? 'text' : field.type ?? 'text'" :inputmode="field.type === 'decimal' ? 'decimal' : undefined" :pattern="field.type === 'decimal' ? '-?[0-9]+([.][0-9]{1,4})?' : undefined" :required="field.required" :maxlength="field.max" :minlength="field.type === 'password' ? field.min : undefined" :min="field.type === 'number' ? field.min : undefined" :disabled="disabled" :autocomplete="field.type === 'password' ? 'new-password' : 'off'" :aria-invalid="Boolean(errors?.[name(field)])" :aria-describedby="`${id(field)}-description`" />
        <p :id="`${id(field)}-description`" class="crm-field-description"><span v-if="field.help">{{ field.help }}</span><span v-if="errors?.[name(field)]" class="sr-only">{{ errors[name(field)] }}</span></p>
    </div></div>
</template>
