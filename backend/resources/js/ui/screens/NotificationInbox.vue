<script setup lang="ts">
import { computed,watch } from 'vue';
import { RouterLink,useRoute,useRouter } from 'vue-router';
import UiSelect from '../components/UiSelect.vue';
import { notificationWorld,currentNoticeActor } from '../notification-review';
import { filterNotices,visibleNotices,markNoticesRead,noticeStamp,siteLabel } from '../notifications';
import { cashCountRecords } from '../cash-review';
import { notify } from '../state';
const route=useRoute(),router=useRouter(),world=notificationWorld,actor=currentNoticeActor;
const detailMode=computed(()=>route.name==='ST-072');
const value=(key:string,fallback:string)=>route.query[key]==null?fallback:typeof route.query[key]==='string'?route.query[key] as string:'__invalid__';
const filters=computed(()=>({category:value('category','all'),site:value('site','all'),read:value('read','all')}));
const selectedId=computed(()=>value('id',''));
const error=computed(()=>{try{filterNotices(world.value,actor.value,filters.value);return '';}catch(e){return(e as Error).message;}});
const all=computed(()=>{try{return visibleNotices(world.value,actor.value);}catch{return[];}});
const matches=computed(()=>error.value?[]:filterNotices(world.value,actor.value,filters.value));
const limit=computed(()=>Math.max(4,Math.min(200,Number(value('limit',detailMode.value?'8':'4'))||8)));
const selected=computed(()=>all.value.find(n=>n.id===selectedId.value));
const sites=computed(()=>[{id:'all',label:'Tất cả sạp'},...actor.value.sites.map(id=>({id,label:siteLabel(id)}))]);
const categories=[{id:'all',label:'Tất cả danh mục'},{id:'warehouse',label:'Kho & Kiểm kê'},{id:'finance',label:'Tài chính'},{id:'broadcast',label:'Thông báo tổng'}];
const readOptions=[{id:'all',label:'Tất cả (Chưa đọc & Đã đọc)'},{id:'unread',label:'Chưa đọc'},{id:'read',label:'Đã đọc'}];
function update(patch:Record<string,string>){router.replace({name:route.name!,query:{...route.query,...patch,limit:undefined}});}
function readAll(){try{const boundary=world.value.now;markNoticesRead(world.value,actor.value,boundary);notify('Đã đọc các thông báo trước '+noticeStamp(boundary)+' trong phiên.');}catch(e){notify((e as Error).message,'error');}}
watch(selectedId,id=>{if(id&&typeof window!=='undefined')try{markNoticesRead(world.value,actor.value,world.value.now,id);}catch{/* Missing notices have an explicit empty state. */}},{immediate:true});
const source=computed(()=>{
    const n=selected.value;if(!n?.source)return{message:'Thông báo này không có hồ sơ nguồn liên kết.'};
    if(n.source.kind==='stock')return{message:'Phiếu kiểm kê này chưa có trong fixture đang xem. Không tự mở một phiếu khác.'};
    if(n.source.kind==='count'){
        const c=cashCountRecords.value.find(c=>c.code===n.source!.code&&n.sites.includes(c.siteId));
        if(!c||!actor.value.sites.includes(c.siteId))return{message:'Hồ sơ nguồn không tồn tại hoặc không còn trong quyền.'};
        return{message:c.status==='pending'?'Hồ sơ đang chờ xử lý. Đọc thông báo không duyệt phiếu.':'Hồ sơ đã được xử lý; chỉ mở để đối chiếu trạng thái hiện tại.',to:{name:'ST-027',query:{code:c.code,site:c.siteId}}};
    }
    if(n.source.kind==='broadcast')return actor.value.broadcast?{to:{name:'ST-069',query:{code:n.source.code}},message:'Bản tin đã phát hành, không sửa hoặc thu hồi.'}:{message:'Không có quyền xem thống kê Admin của thông báo tổng.'};
    return{to:{name:'ST-003'},message:'Mở danh sách chờ giá để kiểm tra dữ liệu hiện tại.'};
});
</script>
<template><main id="crm-main" tabindex="-1" class="flex-1 p-xl flex flex-col gap-lg ui-main nt-ui">
    <header class="nt-heading dash-reveal"><div><h1>Hộp thư thông báo</h1><p>{{ detailMode?'Đánh dấu đã đọc theo mốc hiện tại. Đọc thông báo không tự duyệt chứng từ.':'Cảnh báo vận hành về lô chờ giá, phiếu kiểm kê/kiểm quỹ cần duyệt, đơn hủy và công nợ quá hạn.' }}</p></div><div class="nt-actions"><button class="nt-button" type="button" @click="readAll"><span class="material-symbols-outlined" aria-hidden="true">done_all</span>Đánh dấu đã đọc tất cả</button><RouterLink class="nt-button nt-primary" :to="{name:'ST-035'}">Cài đặt Push</RouterLink></div></header>
    <nav v-if="!detailMode" class="nt-tabs" aria-label="Lọc thông báo"><button class="nt-button" :class="{'is-active':filters.category==='all'&&filters.read==='all'}" @click="update({category:'all',read:'all'})">Tất cả ({{ all.length }})</button><button class="nt-button" :class="{'is-active':filters.read==='unread'}" @click="update({read:'unread'})">Chưa đọc ({{ all.filter(n=>!n.readAt).length }})</button><button class="nt-button" @click="update({category:'warehouse',read:'all'})">Kho &amp; Kiểm kê</button><button class="nt-button" @click="update({category:'finance',read:'all'})">Quỹ &amp; Công nợ</button></nav>
    <section v-else class="nt-card nt-filters" aria-label="Bộ lọc hộp thư"><UiSelect id="notice-category" :model-value="filters.category" :options="categories" label="Lọc danh mục" floating @update:model-value="update({category:$event})" /><UiSelect id="notice-site" :model-value="filters.site" :options="sites" label="Lọc sạp" floating @update:model-value="update({site:$event})" /><UiSelect id="notice-read" :model-value="filters.read" :options="readOptions" label="Trạng thái đọc" floating @update:model-value="update({read:$event})" /></section>
    <p v-if="error" class="nt-alert nt-error" role="status">{{ error }}</p>
    <section v-else :class="detailMode?'nt-inbox-grid':'nt-inbox-list nt-card'" aria-label="Danh sách thông báo">
        <div v-if="detailMode" class="nt-card nt-inbox-selector"><RouterLink v-for="n in matches.slice(0,limit)" :key="n.id" class="nt-inbox-item" :class="{'is-selected':n.id===selectedId}" :to="{name:'ST-072',query:{...route.query,id:n.id}}"><div><strong>{{ n.title }}</strong><span class="nt-badge" :class="!n.readAt?'nt-unread':''">{{ n.readAt?'Đã đọc':'Chưa đọc' }}</span></div><small>{{ n.sites.map(siteLabel).join(', ') }} · {{ noticeStamp(n.at) }}</small></RouterLink><p v-if="!matches.length" class="nt-empty">Không có thông báo phù hợp.</p><button v-if="matches.length>limit" class="nt-button" @click="router.replace({name:'ST-072',query:{...route.query,limit:String(limit+8)}})">Tải thêm thông báo cũ</button></div>
        <template v-else><article v-for="n in matches.slice(0,limit)" :key="n.id" class="nt-notice" :class="{'is-unread':!n.readAt}"><span class="material-symbols-outlined nt-notice-icon" aria-hidden="true">{{ n.icon }}</span><div><div class="nt-notice-title"><h2>{{ n.title }}</h2><span v-if="!n.readAt" class="nt-badge nt-unread">Mới</span></div><p>{{ n.body }}</p><time :datetime="n.at">{{ noticeStamp(n.at) }}</time></div><RouterLink class="nt-button" :to="{name:'ST-072',query:{id:n.id}}">Xem thông báo<span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></RouterLink></article><p v-if="!matches.length" class="nt-empty">Không có thông báo phù hợp.</p></template>
        <article v-if="detailMode" class="nt-card nt-notice-detail"><template v-if="selected"><header><div><h2>{{ selected.title }}</h2><small>{{ selected.sites.map(siteLabel).join(', ') }} · {{ noticeStamp(selected.at) }}</small></div><span class="nt-badge">{{ selected.readAt?'Đã đọc':'Chưa đọc' }}</span></header><p class="nt-preserve">{{ selected.body }}</p><p class="nt-alert">{{ source.message }}</p><footer><RouterLink v-if="source.to" class="nt-button nt-primary" :to="source.to">Xem hồ sơ nguồn<span class="material-symbols-outlined" aria-hidden="true">open_in_new</span></RouterLink><button v-else class="nt-button" disabled>Xem hồ sơ nguồn</button></footer></template><p v-else class="nt-empty">{{ selectedId?'Không tìm thấy thông báo trong quyền.':'Chọn một thông báo để xem chi tiết.' }}</p></article>
    </section>
    <button v-if="!detailMode&&matches.length>limit" class="nt-button nt-load" @click="router.replace({name:'ST-034',query:{...route.query,limit:String(limit+8)}})">Tải thêm thông báo cũ</button><nav class="nt-actions nt-secondary-nav" aria-label="Thông báo và trạng thái"><RouterLink class="nt-link" :to="{name:'ST-066'}">Thông báo tổng</RouterLink><RouterLink class="nt-link" :to="{name:'ST-037'}">Trạng thái kết nối</RouterLink><RouterLink v-if="actor.status" class="nt-link" :to="{name:'ST-070'}">Cấu hình thông báo</RouterLink></nav><p class="nt-demo">Dữ liệu minh họa trong phiên · Chưa nối backend hoặc gửi thông báo thật.</p>
</main></template>
