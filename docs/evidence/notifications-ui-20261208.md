# Thông báo — source và router, chờ QA native

Ngày 08/12/2026. Đối chiếu mới Stitch MCP; [11nguồn HTML và checksum](../design/stitch-source/notifications-20261208.manifest.json), [đặc tả/phạm vi](../design/notifications-20261208.md). MCP không có screenshot asset. Source/cache giữ raw UTF-8, không thay whitespace để tránh sai SHA256.

| Tên màn | Source/router | QA native và ảnh đối chiếu |
| --- | --- | --- |
| ST-034 · Hộp thư thông báo | [x] | [ ] |
| ST-035 · Tùy chọn push | [x] | [ ] |
| ST-036 · Trạng thái gửi hệ thống | [x] | [ ] |
| ST-037 · Kết nối và trống thông báo | [x] | [ ] |
| ST-066 · Thông báo tổng — Danh sách | [x] | [ ] |
| ST-067 · Soạn | [x] | [ ] |
| ST-068 · Xem lại và gửi | [x] | [ ] |
| ST-069 · Chi tiết đã gửi | [x] | [ ] |
| ST-070 · Cấu hình thông báo | [x] | [ ] |
| ST-071 · Tám tùy chọn push | [x] | [ ] |
| ST-072 · Hộp thư và chi tiết mở | [x] | [ ] |

## Kiểm tra đã thực hiện

- [x] Typecheck/build `npm run ui:check` đạt,1146modules, entry506,50kB. Vite có cảnh báo chunk vượt500kB; chưa tối ưu tách bundle trong mốc này. Build worktree có WIP Sản phẩm riêng, không chứng nhận/commit phần đó.
- [x] **22/22 kiểm tra** `notifications` và `crm-router` đạt. Sau bổ sung guard quyền sạp tại request và khóa bấm trùng, chạy lại **11/11 notifications** đạt. Bộ test đầu có một lỗi harness do unmount ứng dụng cuối làm router reset; phục hồi đúng route quan sát được trước khi mount màn review và chạy lại đạt.
- [x] Kiểm bằng domain + SSR11route + setup component/router sống:12thông báo/3chưa đọc; snapshot48/14/5người nhận;60lượt bản tin đầu;86lượt tổng khớp75/6/3/2. Read-all giữ boundary và owner/quyền; badge cùng nguồn; đọc không thay push hoặc duyệt chứng từ.
- [x] Tám preferences không đổi inbox/web; stale save giữ lựa chọn. Broadcast validation độ dài Unicode/TTL/phạm vi/người đã nghỉ/quyền; stale nội dung/đối tượng không phát hành một phần. Văn bản chứa thẻ script hiển thị escaped trong SSR.
- [x] Submit bằng reactive component state → unknown → kiểm tra cùng request → detail; bấm lặp/kiểm tra lặp không tạo trùng. Người tắt push vẫn có hộp thư; hết hạn không xóa inbox. Retry chỉ3configerror còn hạn →queued; mạng/accepted/read không đổi.
- [x] ID/request/code lạ hoặc query array không hiện nhầm hồ sơ. Nguồn kiểm quỹ đã xử lý báo trạng thái; nguồn kiểm kê thiếu fixture bị khóa rõ ràng. Phạm vi/role bị thu hồi chặn đọc/phát hành/xem cấu hình.
- [x] Audit component/catalog hiện **82/91 source**, **9 pending**, **0 nghiệm thu toàn frame**. Các tick source không thay tick nghiệm thu.

## Phần còn chờ

- [ ] QA trình duyệt/ảnh11cặp, desktop rộng/hẹp, sticky/cuộn, search selects, radio/checkbox, form/toast/focus, keyboard, Back/Reload và reduced-motion chưa thực hiện. Các lượt CUA trước bị dừng vì không xác định được URL Chrome đủ chắc chắn; không dùng SSR hoặc HTML cache làm ảnh/chứng nhận native.
- [ ] Chưa chứng nhận100% từng frame. Khác biệt có chủ đích: Inter thay monospace theo KH; form khởi tạo rỗng thay nội dung điền sẵn; trạng thái loading/saved/error/unknown hiển thị theo nhánh thực thay vì đồng thời như bảng mẫu. Màn chi tiết cần `id/code/request` hợp lệ, không tự mở hồ sơ mặc định.
- [ ] Source ST-036 có số và thuật ngữ cũ không đồng nhất với ST-069/ST-070. Dùng record fixture chung và thuật ngữ chấp nhận, không nói thiết bị đã nhận. Footer danh sách tính số thật3/3 thay số18của prototype. Nguồn kiểm kê còn thiếu trong fixture nên khóa mở; không tự phục hồi writer tại sạp.
- [ ] Chưa nối danh sách người nhận/quyền với các màn Admin hoặc backend. Chưa có push/websocket/email/dịch vụ gửi thật, không thay cấu hình/đăng ký thông báo thật. Request và preferences chỉ giữ trong phiên; reload khôi phục fixture.

Không truy cập/thay database; không backup/dọn SQL. Giữ WIP Inertia/Sản phẩm ngoài commit. Mục tiêu toàn CRM vẫn mở: còn9frame chưa triển khai và các gate QA chưa hoàn tất.
