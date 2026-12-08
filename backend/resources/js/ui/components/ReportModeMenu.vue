<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { reportModeOptions, type ReportMode } from '../report-time';
const props=withDefaults(defineProps<{id:string;modelValue:ReportMode;inline?:boolean;initialOpen?:boolean}>(),{inline:false,initialOpen:false});
const emit=defineEmits<{'update:modelValue':[value:ReportMode]}>();
const root=ref<HTMLElement>(),trigger=ref<HTMLButtonElement>(),panel=ref<HTMLElement>(),open=ref(props.initialOpen),active=ref(Math.max(0,reportModeOptions.findIndex(item=>item.id===props.modelValue)));
function outside(event:PointerEvent){if(event.target instanceof Node&&!root.value?.contains(event.target))open.value=false;}
function close(){open.value=false;nextTick(()=>trigger.value?.focus({preventScroll:true}));}
function show(){open.value=true;active.value=Math.max(0,reportModeOptions.findIndex(item=>item.id===props.modelValue));nextTick(()=>panel.value?.focus({preventScroll:true}));}
function select(index:number){const value=reportModeOptions[index];if(!value)return;emit('update:modelValue',value.id as ReportMode);close();}
function key(event:KeyboardEvent){
    if(event.key==='Escape'){event.preventDefault();close();return;}
    if(event.key==='Tab'){open.value=false;return;}
    if(['ArrowDown','ArrowUp','Home','End'].includes(event.key)){event.preventDefault();if(!open.value){show();return;}active.value=event.key==='Home'?0:event.key==='End'?3:(active.value+(event.key==='ArrowDown'?1:3))%4;}
    if(event.key==='Enter'||event.key===' '){event.preventDefault();open.value?select(active.value):show();}
}
onMounted(()=>document.addEventListener('pointerdown',outside,true));onBeforeUnmount(()=>document.removeEventListener('pointerdown',outside,true));
</script>
<template><div ref="root" class="rp-mode" :class="{'rp-mode--inline':inline,'is-open':open}" @keydown="key"><button :id="id" ref="trigger" type="button" class="rp-control rp-mode-trigger" :aria-expanded="open" aria-haspopup="listbox" :aria-controls="id+'-menu'" @click="open?close():show()"><span>{{ reportModeOptions.find(item=>item.id===modelValue)?.label??'Kiểu thời gian không hợp lệ' }}</span><span class="material-symbols-outlined" aria-hidden="true">{{ open?'expand_less':'expand_more' }}</span></button><div v-if="open" :id="id+'-menu'" ref="panel" class="rp-mode-panel" role="listbox" aria-label="Kiểu thời gian" tabindex="-1" :aria-activedescendant="id+'-option-'+active"><button v-for="(item,index) in reportModeOptions" :id="id+'-option-'+index" :key="item.id" type="button" role="option" tabindex="-1" :aria-selected="item.id===modelValue" :class="{'is-selected':item.id===modelValue,'is-focused':index===active}" @pointerenter="active=index" @click="select(index)"><span><strong><span v-if="item.id===modelValue" class="material-symbols-outlined" aria-hidden="true">check</span>{{ item.label }}</strong><small>{{ item.detail }}</small></span><span class="rp-mode-code">{{ item.code }}</span></button></div></div></template>
