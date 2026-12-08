# Chuyển sang quản lý tiền — source và router

Ngày 08/12/2026. Đối chiếu bốn frame Sáng mới bằng MCP Stitch. [Đặc tả và các khác biệt có căn cứ](../design/cutover-20261208.md), [manifest raw HTML](../design/stitch-source/cutover-20261208.manifest.json).

## Checklist màn hình

| Tên | Source và router | URL | QA ảnh toàn frame |
| --- | --- | --- | --- |
| ST-031 · FIN09 Chuyển sổ kỳ kế toán | [x] | `/accounting-periods` | [ ] |
| ST-041 · Bước 1: Chuẩn bị | [x] | `/accounting-periods/prepare` | [ ] |
| ST-042 · Bước 2: Đóng băng cơ sở cũ | [x] | `/accounting-periods/freeze?code=…&site=…` | [ ] |
| ST-081 · QA16 Chuyển sang quản lý tiền | [x] | `/accounting-periods/wizard?code=…&site=…` | [ ] |

Hai main ST-031/081 giống nhau, dùng chung Cutover theo phase route. Mỗi URL giữ đúng mã đợt/sạp, tất cả active sidebar ST-031. Mã lạ, query lặp, sai sạp hoặc ngoài quyền có trạng thái rõ, không tự mở đợt khác. Không có tiền tố `/crm`.

## Luồng đã kiểm trong source/router

- [x] Lưu chuẩn bị giữ nguyên tồn/nợ/quỹ và mode tiền, chỉ tạo đợt PREPARING; không tạo thêm đợt thứ hai cho cùng sạp.
- [x] Đóng băng yêu cầu sạp ready, không ca mở/kiểm kê, cơ sở hợp lệ và ngày dự kiến đã tới. Preview không ghi; confirm kiểm snapshot/version/quyền, tự ghi thời điểm chính thức một lần.
- [x] Kỳ đang hoạt động theo ngày bắt đầu sau kỳ cũ, chưa có ca/không bị bỏ qua. Kỳ thay đổi sau review bị chặn, không ghi một phần.
- [x] Tạo Sạp 4 → đóng băng → bị chặn vì kỳ hiện hành bỏ qua sạp → kích hoạt KY-0512 tại state Quản lý kỳ → xem lại → bật tiền một lần. Không tạo quỹ/ca/nợ đầu hoặc thay lượng hàng.
- [x] Link nợ đầu ST-079 đúng đợt/sạp: trước kích hoạt, ghi 0đ cho một khách chưa khởi tạo, tiến độ 8/12 → 9/12, ba khách còn lại giữ null. Có quyền khởi tạo độc lập với quản lý đợt; chặn sai ngữ cảnh, sai sạp, ngoài quyền, ghi đè/ghi lặp.
- [x] Kết quả kích hoạt và cơ sở đóng băng chỉ xem. Route thay đổi bỏ review đang mở; không xác nhận sang đợt khác. Dữ liệu quỹ/Sổ nợ/Phiếu thu độc lập giữ nguyên.
- [x] Mandatory thiếu chuyển focus đúng control; các control dùng UiSelect tìm kiếm/DateField/UiDialog và toast hiện có. Đây là kiểm source/setup, không chứng nhận native keyboard hoặc lịch.

## Kiểm tra build và hồi quy

- [x] Typecheck/build đạt: 1165 modules; entry 509,25 kB. Vite còn cảnh báo chunk lớn hơn 500 kB; không đổi ngưỡng.
- [x] 25 kiểm tra domain cutover/debt-funds/crm-router đạt; 4 kiểm tra router/setup mới đạt. Phân biệt cơ sở lịch sử, ngày ca và mốc đóng băng; 0đ khác null; các lần confirm kiểm lại snapshot/quyền.
- [x] **268/268 kiểm tra toàn frontend đạt**, 0 fail/skip, chạy mọi `tests/Frontend/*.test.mjs` bằng Node với `--test-concurrency=1`; danh sách file được Python truyền thành argv trên Windows. Lệnh truyền nguyên thư mục lúc đầu không được Node nhận là module, đã sửa cách truyền file; đây là lỗi gọi runner, không phải lỗi assertion. Sau chỉnh typography CSS cuối, chạy lại typecheck/build đạt.
- [x] Audit component/router: **91/91 có source, 0 pending, 0 nghiệm thu toàn frame**, đối chiếu catalog MCP mới vẫn244screen. [Audit máy đọc](CRM-current-ui-audit-20261208.json) và [danh sách hiện tại](../../DANH_SACH_CRM_HIEN_TAI.md).
- [x] Raw SHA256 của cả bốn HTML và bản render cache khớp nội dung MCP, không thêm newline vào nguồn.

## QA trực tiếp và ảnh

- [ ] Chưa có bốn cặp ảnh native mới Stitch/CRM, chưa kiểm toàn bộ desktop rộng/hẹp, mouse/keyboard/focus hoặc reduced motion. Các lượt Computer Use trước dừng vì không xác định được URL Chrome; không dùng SSR/test để tick nghiệm thu hình ảnh.
- [ ] Chưa chứng nhận giống 100% mọi trạng thái toàn frame. Checkbox source không phải checkbox nghiệm thu; mọi khác biệt của prototype được ghi trong đặc tả.

Không gọi backend/API hoặc truy cập/thay database; không backup/dọn SQL. Không đưa WIP Sản phẩm/Inertia ngoài nhóm vào commit.
