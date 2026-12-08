import type { NotificationWorld,NoticeActor,Notice,PushAttempt } from '../notifications';
export const notificationActor:NoticeActor={id:'owner-1',name:'Chú Tư',sites:['1','2','3','4','5','6'],inbox:true,broadcast:true,status:true};
export function notificationFixture():NotificationWorld{
    let sequence=0;
    const people=[7,7,6,10,9,9].flatMap((count,i)=>Array.from({length:count},(_,j)=>({id:++sequence===1?'owner-1':'person-'+sequence,name:sequence===1?'Chú Tư':`Nhân viên ${sequence}`,site:String(i+1),active:true})));
    people.push({id:'inactive',name:'Nhân viên đã nghỉ',site:'1',active:false});
    const at=(time:string)=>'2026-12-05T'+time+':00+07:00';
    const notice=(id:string,title:string,body:string,time:string,category:Notice['category'],sites:string[],source?:Notice['source'],read=false):Notice=>({id,owner:'owner-1',title,body,at:at(time),readAt:read?at('08:00'):null,category,sites,source,icon:category==='finance'?'fact_check':category==='broadcast'?'campaign':'inventory_2'});
    const body='Đề nghị các sạp hoàn tất cân kiểm kê kho cuối phiên và gửi phiếu kiểm quỹ trước 08:30 sáng nay để kế toán kịp đối soát chuyển sổ.';
    const broadcasts=[
        {code:'TB-0512-03',title:'Nhắc kiểm kê kho và chốt tiền mặt trước 08:30',body,scope:'all' as const,sites:['1','2','3','4','5','6'],recipients:people.filter(p=>p.active).map(p=>p.id),readBy:people.filter(p=>p.active).slice(0,31).map(p=>p.id),sender:'Chú Tư',at:at('07:45'),hours:24,request:'REQ-OLD-03'},
        {code:'TB-0512-02',title:'Lịch cúp điện bảo trì khu A từ 11:00 đến 13:00',body:'Khu A tạm ngưng điện để bảo trì. Các sạp sắp xếp bảo quản hàng và kiểm tra thiết bị trước khi mở lại.',scope:'sites' as const,sites:['1','2'],recipients:people.filter(p=>['1','2'].includes(p.site)&&p.active).map(p=>p.id),readBy:people.filter(p=>['1','2'].includes(p.site)&&p.active).map(p=>p.id),sender:'Chú Tư',at:at('06:20'),hours:24,request:'REQ-OLD-02'},
        {code:'TB-0412-09',title:'Thông báo cập nhật giá bán su su loại 1 đầu phiên',body:'Kiểm tra giá bán mới trước khi mở bán. Nếu chưa chốt giá, liên hệ quản lý để xác nhận.',scope:'people' as const,sites:['1'],recipients:people.slice(0,5).map(p=>p.id),readBy:people.slice(0,5).map(p=>p.id),sender:'Kế toán Lan',at:'2026-12-04T17:50:00+07:00',hours:24,request:'REQ-OLD-09'},
    ];
    const attempts:PushAttempt[]=Array.from({length:86},(_,i)=>{
        const b=broadcasts[i<60?0:i<74?1:2]!,person=people.find(p=>p.id===b.recipients[i%b.recipients.length])!;
        return{id:'PUSH-'+(i+1),broadcast:b.code,site:person.site,recipient:person.id,at:b.at,expires:new Date(Date.parse(b.at)+86400000).toISOString(),status:i<51||i>=60&&i<84?'accepted':i<57?'queued':i<60?'config-error':'network-error',version:1};
    });
    // Extra service attempts belong to separate system alerts, not the sent broadcast's recipients.
    attempts.slice(79).forEach(a=>a.broadcast='SYSTEM-ALERT');
    const notices=[
        notice('costs','4 lô hàng đang chờ cập nhật giá bán quá 4 giờ','Sạp 1 và Sạp 2 có lô mới nhập chưa chốt giá bán chính thức. Vui lòng cập nhật để quầy bán theo đúng giá mới.','08:20','warehouse',['1','2'],{kind:'costs',code:'queue'}),
        notice('cash','Phiếu kiểm quỹ KQ-0512-03 (Sạp 3) lệch -50.000đ chờ duyệt','Thu Hà vừa gửi phiếu kiểm quỹ cuối ca kèm giải trình thiếu tiền lẻ.','08:15','finance',['3'],{kind:'count',code:'KQ-0512-03'}),
        notice('stock','Phiếu kiểm kê KK-0512-03 chờ duyệt','Nhân viên Thu Hà vừa gửi phiếu kiểm kê kho KK-0512-03 tại Sạp 3 với chênh lệch -1 kg bắp cải trắng (lô BC-031226-002). Vui lòng mở hồ sơ nguồn để xem chi tiết và quyết định duyệt hoặc trả sửa.','08:12','warehouse',['3'],{kind:'stock',code:'KK-0512-03'}),
        notice('cash-approved','Phiếu kiểm quỹ KQ-0512-02 đã khớp','Phiếu kiểm quỹ Sạp 4 đã được xử lý. Đọc thông báo không duyệt lại chứng từ.','07:50','finance',['4'],{kind:'count',code:'KQ-0512-02'},true),
        ...broadcasts.map(b=>notice(b.code,b.title,b.body,b.at.slice(11,16),'broadcast',['1'],{kind:'broadcast',code:b.code},true)),
        ...Array.from({length:5},(_,i)=>notice('OLD-'+i,['Phiếu nộp tiền đã được ghi nhận','Giá vốn lô hàng đã cập nhật','Ca ngày 04/12 đã chốt','Đối soát công nợ hoàn tất','Phiếu nhập đã nhận đủ'][i]!, 'Thông báo lịch sử minh họa. Mở hồ sơ nguồn để kiểm tra trạng thái hiện tại nếu có.','04:'+String(30-i).padStart(2,'0'),i%2?'warehouse':'finance',[String(i+1)],undefined,true)),
    ];
    // Keep the original publication time (including the previous day), not only the time-of-day.
    for(const b of broadcasts)notices.find(n=>n.id===b.code)!.at=b.at;
    return{now:at('08:25'),people,notices,broadcasts,attempts,requests:[],preferences:{'owner-1':[true,false,true,true,true,true,true,true]},version:100};
}
