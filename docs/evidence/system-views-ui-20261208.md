# Tài khoản, trạng thái và Header — source/router

Ngày08/12/2026. Đối chiếu5HTML mới qua MCP Stitch; [manifest](../design/stitch-source/system-20261208.manifest.json), [thiết kế/giới hạn](../design/system-views-20261208.md).

| Màn | Source/router | QA native và ảnh mới |
| --- | --- | --- |
| ST-023 · Tài khoản | [x] | [ ] |
| ST-047 · Đổi mật khẩu | [x] | [ ] |
| ST-038 · Bộ trạng thái UI | [x] | [ ] |
| ST-090 · Header tìm chức năng | [x] | [ ] |
| ST-091 · Header thông báo và tạo mới | [x] | [ ] |

## Đã kiểm

- [x] Typecheck/build `npm run ui:check` đạt ở bản cuối,1159modules, entry508,16kB. Vite còn cảnh báo chunk>500kB như mốc trước; chưa đổi ngưỡng cảnh báo. Worktree có WIP Sản phẩm/Inertia riêng, không đưa vào mốc này.
- [x] **53/53 kiểm tra đạt**: `system-views`, `notifications`, `reports-financial`, `reports-operations`, `crm-router`. Sau thêm guard bản review CSV và các cột phạm vi/mốc, chạy lại **7/7 system-views** đạt; build lại đạt.
- [x] Password required/12–255Unicode/confirmation, không mutate draft ở validator hoặc echo giá trị lỗi. Setup component: submit hợp lệ xóa3input, không đổi world/session/URL; đổi route xóa dữ liệu nhập.
- [x] SSR cả5route là component thật. SSR App đầy đủ chứng minh2route Header chỉ có1shellheader/1main, đúng popover search/notification, từ khóa tồn, link kho và chi tiết thông báo, badge3chưa đọc. Rời preview về Dashboard đóng panel và bỏ mẫu menu. Main Dashboard giữ các chỉnh sửa KH trước đó.
- [x] Sáu card SYS đọc report engine hiện tại: doanh thu4,55triệu, Số gốc thiếu cơ sở, thực giữ4,95triệu, nợ chưa đủ tổng, hoàn200k/chi150k/còn50k, tồn314kg/vốn2,94triệu, hao10kg. Đổi cutoff10h cho tồn400kg/hao0. Không thay bằng số prototype mâu thuẫn cohort.
- [x] Bộ lọc sai/future/ngoài quyền bị chặn. CSV6card khớp màn hình, giữ BOM/CRLF/mốc/phạm vi; mất quyền/đổi owner/sạp/giá nguồn/sửa review chặn xuất. Nội dung bắt đầu bằng công thức được escape.
- [x] Kiểm kê component hiện **87/91 source**, **4 pending**, **0 nghiệm thu toàn frame**. Còn ST-031/041/042/081 thuộc Chuyển sổ/Quản lý tiền. Audit cập nhật note2frame Header đã có source, không còn ghi pending mâu thuẫn với component.

## Còn chờ

- [ ] Chưa QA native hoặc chụp5cặp ảnh mới. CUA các lượt trước dừng do không xác định được URL Chrome đủ chắc chắn; SSR không thay bằng chứng thao tác hoặc ảnh.
- [ ] Chưa kiểm trực tiếp desktop rộng/hẹp, search keyboard/CtrlK/Escape/focus, popover z-index, slot mẫu, mật khẩu Hủy/lỗi, toast5giây, tải CSV thực và reduced-motion. Không nhập mật khẩu thật vào UI-only.
- [ ] Chưa chứng nhận giống100% toàn frame. Inter/ngày ca và Dashboard mới theo quyết định KH thay token/nội dung cũ. Tối/Theo thiết bị khóa để làm sau. Search tồn cho kết quả thật, không ép4gợi ý mẫu không cùng từ khóa.
- [ ] SYS038 dùng cùng cohort thật của fixture báo cáo và bổ sung phạm vi/mốc/hướng dẫn, khác số/nhãn prototype; dùng4mode chung từ ST-063 thay selector3mode cũ. Không giả định có số gốc hoặc số trả/cấn khi thiếu nguồn. Các trạng thái mẫu ghi rõ không phải kết quả thật. Form tài khoản chỉ kiểm constraint, chưa xác thực/đổi mật khẩu hoặc chuyển phiên đăng nhập.

MCP không trả screenshot asset. HTML/cache giữ raw SHA256; hai nguồn Header có ảnh nhúng nên lớn, không import chúng vào bundle ứng dụng. Không truy cập/thay database; không backend/API/SQL backup. Giữ WIP ngoài nhóm; mục tiêu toàn CRM vẫn mở vì4frame chưa triển khai và QA chưa hoàn tất.
