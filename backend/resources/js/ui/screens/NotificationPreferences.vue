<script setup lang="ts">
import { computed,nextTick,ref } from 'vue';
import { RouterLink } from 'vue-router';
import { notificationWorld,currentNoticeActor } from '../notification-review';
import { pushLabels,savePushPreferences } from '../notifications';
import { notify } from '../state';
const actor=currentNoticeActor,world=notificationWorld;
const snapshot=ref(JSON.stringify(world.value.preferences[actor.value.id]));
const values=ref([...(world.value.preferences[actor.value.id]??[true,false,true,true,true,true,true,true])]);
const status=ref<'idle'|'saving'|'saved'|'error'>('idle');
const dirty=computed(()=>JSON.stringify(values.value)!==snapshot.value);
async function save(){if(status.value==='saving')return;status.value='saving';await nextTick();try{savePushPreferences(world.value,actor.value,values.value,snapshot.value);snapshot.value=JSON.stringify(values.value);status.value='saved';notify('Đã lưu 8 tùy chọn push trong phiên minh họa.');}catch(e){status.value='error';notify((e as Error).message,'error');}}
function reload(){values.value=[...(world.value.preferences[actor.value.id]??[true,false,true,true,true,true,true,true])];snapshot.value=JSON.stringify(world.value.preferences[actor.value.id]);status.value='idle';}
</script>
<template><main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main nt-ui"><header class="nt-heading dash-reveal"><div><h1>Tùy chọn thông báo đẩy ứng dụng</h1><p>Chỉ điều khiển thông báo đẩy trên ứng dụng di động. Hộp thư thông báo vẫn lưu đầy đủ và thông báo nhanh trên web không bị tắt.</p></div><RouterLink class="nt-button" :to="{name:'ST-034'}">Về Hộp thư thông báo</RouterLink></header><section class="nt-card nt-preferences dash-reveal dash-delay-1" aria-label="8 tùy chọn push"><div class="nt-preference-grid"><label v-for="(label,i) in pushLabels" :key="label"><span>{{ i+1 }}. {{ label }}</span><input v-model="values[i]" type="checkbox" :disabled="status==='saving'||!actor.inbox" :aria-label="label" /></label></div><p class="nt-alert" :class="status==='error'?'nt-error':status==='saved'?'nt-success':''" role="status">{{ status==='saving'?'Đang cập nhật lựa chọn…':status==='saved'?'Đã lưu 8 tùy chọn push.':status==='error'?'Lỗi lưu: Giữ nguyên lựa chọn trên màn hình để thử lại.':'Thay đổi lựa chọn rồi bấm Lưu tùy chọn.' }}</p><footer><button v-if="status==='error'" class="nt-button" @click="reload">Tải lại lựa chọn đã lưu</button><button class="nt-button nt-primary" :disabled="status==='saving'||!actor.inbox||!dirty" @click="save">{{ status==='saving'?'Đang lưu…':'Lưu tùy chọn' }}</button></footer></section><p class="nt-demo">Chỉ lưu state phiên minh họa · Chưa thay đổi đăng ký push thật.</p></main></template>
