import { computed,ref } from 'vue';
import { notificationActor,notificationFixture } from './fixtures/notifications';
import { visibleNotices,noticeStamp,siteLabel } from './notifications';
import type { CrmNotification } from './navigation';
export const notificationWorld=ref(notificationFixture());
export const currentNoticeActor=ref(structuredClone(notificationActor));
export const notificationDraft=ref({title:'',body:'',scope:'sites' as 'all'|'sites'|'people',sites:[] as string[],people:[] as string[],hours:'24'});
export const headerNotices=computed<CrmNotification[]>(()=>{
    try{return visibleNotices(notificationWorld.value,currentNoticeActor.value).map(n=>({id:n.id,title:n.title,description:n.sites.map(siteLabel).join(', '),time:noticeStamp(n.at),group:n.category==='finance'?'Tài chính':n.category==='broadcast'?'Thông báo tổng':'Kho & Kiểm kê',icon:n.icon,tone:n.readAt?'success':'warning',screenId:'ST-072',query:{id:n.id},unread:!n.readAt}));}catch{return[];}
});
