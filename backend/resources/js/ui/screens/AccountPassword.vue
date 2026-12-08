<script setup lang="ts">
import { nextTick,onBeforeUnmount,ref,watch } from 'vue';
import { useRoute } from 'vue-router';
import { demoUser } from '../navigation';
import { validatePasswordDraft,PasswordFieldError,type PasswordDraft,type PasswordField } from '../account-form';
import { notify } from '../state';
const route=useRoute();
const blank=():PasswordDraft=>({current:'',password:'',confirmation:''});
const draft=ref(blank()),field=ref<PasswordField|''>(''),error=ref(''),checking=ref(false),checked=ref(false);
const fields:{key:PasswordField;label:string;placeholder:string;autocomplete:string}[]=[
    {key:'current',label:'Mật khẩu hiện tại *',placeholder:'Nhập mật khẩu hiện tại…',autocomplete:'current-password'},
    {key:'password',label:'Mật khẩu mới (12–255 ký tự) *',placeholder:'Nhập mật khẩu mới tối thiểu 12 ký tự…',autocomplete:'new-password'},
    {key:'confirmation',label:'Xác nhận mật khẩu mới *',placeholder:'Nhập lại mật khẩu mới…',autocomplete:'new-password'},
];
function clear(){draft.value=blank();field.value='';error.value='';checked.value=false;}
watch(()=>route.path,clear);
onBeforeUnmount(clear);
async function cancel(){clear();await nextTick();document.getElementById('account-current')?.focus();}
async function submit(){
    if(checking.value)return;checking.value=true;checked.value=false;
    try{validatePasswordDraft(draft.value);await nextTick();clear();checked.value=true;notify('Biểu mẫu hợp lệ. Chưa xác thực hoặc đổi mật khẩu vì chưa nối backend.');}
    catch(e){field.value=e instanceof PasswordFieldError?e.field:'current';error.value=e instanceof Error?e.message:'Vui lòng kiểm tra lại thông tin.';notify(error.value,'error');await nextTick();document.getElementById('account-'+field.value)?.focus();}
    finally{checking.value=false;}
}
</script>
<template><main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main sy-ui"><header class="sy-heading dash-reveal"><h1>Tài khoản cá nhân · Đổi mật khẩu</h1><p>Cập nhật mật khẩu đăng nhập của tài khoản hiện tại ({{ demoUser.name }} · {{ demoUser.role }}). Yêu cầu mật khẩu mới dài từ 12 đến 255 ký tự.</p></header><form class="sy-card sy-account dash-reveal dash-delay-1" novalidate @submit.prevent="submit"><h2>Đổi mật khẩu đăng nhập</h2><p v-if="error" id="account-error" class="ui-sr-only">{{ error }}</p><label v-for="input in fields" :key="input.key" class="sy-field" :for="'account-'+input.key"><span>{{ input.label }}</span><input :id="'account-'+input.key" v-model="draft[input.key]" type="password" class="sy-input" :placeholder="input.placeholder" :autocomplete="input.autocomplete" :maxlength="input.key==='current'?512:510" :disabled="checking" :aria-invalid="field===input.key||undefined" :aria-describedby="error?'account-error':undefined" aria-required="true" /></label><div class="sy-info"><span class="material-symbols-outlined" aria-hidden="true">info</span><p>Sau khi đổi mật khẩu thành công, hệ thống sẽ kết thúc phiên hiện tại và yêu cầu <strong>đăng nhập lại</strong>.</p></div><p v-if="checked" class="sy-validation" role="status">Đã kiểm tra định dạng biểu mẫu. Chưa xác thực mật khẩu hiện tại, chưa đổi thông tin đăng nhập hoặc kết thúc phiên.</p><footer><button type="button" class="sy-button" :disabled="checking" @click="cancel"><span class="material-symbols-outlined" aria-hidden="true">close</span>Hủy</button><button type="submit" class="sy-button sy-primary" :disabled="checking"><span class="material-symbols-outlined" aria-hidden="true">lock_reset</span>{{ checking?'Đang kiểm tra…':'Cập nhật mật khẩu' }}</button></footer></form><p class="sy-demo">Phiên giao diện minh họa · Chưa nối backend · Không lưu mật khẩu vào URL hoặc bộ nhớ dùng chung.</p></main></template>
