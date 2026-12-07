# QA giao diện nhóm kỳ vận hành — 08/12/2026

Source checkpoint2dd850f; sau QA sửa nhãn readonly/đã đóng, format ngày2chữ số và breadcrumb dễ hiểu. Không có API/database/writer ca. Browser native Chrome window11142014, giao diện Sáng, Inter. Thực kiểm desktop rộng2543px và cửa sổ1280px (kích thước ảnh gồm thanh trình duyệt), không kiểm mobile.

## Ảnh đối chiếu

Ảnh nguồn là **render HTML tải bằng MCP Stitch**, không phải screenshot từ API (API không trả ảnh). Các bản HTML và checksum giữ nguyên trong docs/design/stitch-source. Ảnh đều lấy qua Computer Use; không dựng lại ảnh bằng code.

| Frame | Nguồn Stitch HTML | CRM |
| --- | --- | --- |
| ST-004 · Danh sách/form nháp/sạp | [Nguồn](assets/business-periods-20261208/ST-004-stitch-html.jpg) | [CRM](assets/business-periods-20261208/ST-004-crm.jpg) |
| ST-045 · Bốn card thao tác | [Nguồn](assets/business-periods-20261208/ST-045-stitch-html.jpg) | [CRM](assets/business-periods-20261208/ST-045-crm.jpg) |
| ST-087 · Xem kỳ/ca | [Nguồn](assets/business-periods-20261208/ST-087-stitch-html.jpg) | [CRM rộng](assets/business-periods-20261208/ST-087-crm-readonly.jpg), [CRM1280px](assets/business-periods-20261208/ST-087-crm-narrow.jpg) |

ST-004/ST-087 main nguồn giống nhau, component chung, context kỳ/sạp làm thay đổi roster/panel chỉ đọc. Nhãn ngày ca/Inter/shell mở nhóm Kho theo KH ưu tiên hơn text/mono/shell cũ của source. Mẫu số lấy dữ liệu participant nên active3/4 thay con số minh họa3/5 không khớp bốn dòng nguồn.

Ảnh ST-004 đã được chụp lại với format ngày2chữ số/breadcrumb mới và kiểm tra từ file sau khi runtime ngắt; ảnh ST-045/ST-087 rộng ban đầu có trước thay nhãn nhỏ, còn ảnh1280px và ảnh hoàn tất đã thể hiện bản sửa. Đợt chụp lại đồng loạt cuối chỉ hoàn tất ST-004 rồi báo `input_required did not complete within 10 MRTR rounds`; lần đọc tiếp theo runtime đã mất biến periodQA sau thời gian chờ dài. Không coi toàn batch là thành công. ST-004 có chuyển động entry ở mốc chụp, không dùng ảnh này để khẳng định pixel100%.

## Đã thực kiểm

- [x] Trang thật mở qua URL sạch; sidebar/breadcrumb và liên kết kỳ/sạp đúng context, không trang PendingScreen.
- [x] Danh sách năm trạng thái, form5/12/roster7/12; cửa sổ1280px vẫn đọc và thao tác được, bảng không đè form/roster; ảnh1280px bên trên.
- [x] Dropdown sạp có tìm kiếm, menu hiển thị trên nội dung; Down/Enter chọn Sạp2. Submit thiếu lý do báo toast, không đổi trạng thái; thêm lý do thì cập nhật tiến độ3/3 và lý do ở roster.
- [x] Nút đóng khóa khi còn sạp, mở khi đủ điều kiện. Xác nhận làm kỳ Đã đóng, các nút ghi khóa, nhãn cuối đúng Đã đóng kỳ/Kỳ đã đóng. [Ảnh cuối](assets/business-periods-20261208/ST-045-closed.jpg).
- [x] Lịch chọn đúng trường ngày. Cho kết thúc bằng bắt đầu bị chặn; sửa sang ngày kế tiếp thì lưu nháp. Tạo KY-DEMO-20261208-1 chuyển route đúng mã và không tự mở ca.
- [x] Kích hoạt nháp mới thành Active, KY-0412 Active cũ thành Closing, giữ dữ liệu participant; [ảnh sau kích hoạt](assets/business-periods-20261208/ST-004-created-active.jpg). Danh sách6kỳ hiện phân trang1/2, không mất kỳ cũ.
- [x] Hủy nháp KY-0512 giữ mã và trạng thái Đã hủy, nút kích hoạt/hủy/đóng đều khóa; không xóa lịch sử.
- [x] Xem KY-0312/Sạp3 hiện CA-0312-S3/Chờ duyệt kiểm quỹ, chỉ đọc; không có lệnh chốt ca hoặc nhập kiểm kê.
- [x] Sau QA sửa card đã đóng không còn báo Còn sạp chưa chốt; card kích hoạt/hủy của kỳ không còn Nháp hiển thị trạng thái chỉ đọc. Build/typecheck đạt;52test trước QA,17router/render sau sửa nhãn,6period-render sau tinh chỉnh readonly đều đạt.
- [ ] Chưa chứng nhận100% hình thức cho mọi trạng thái/modal/loading/lỗi và toàn bộ đích duyệt kiểm kê liên quan. Chưa kiểm đủ keyboard/focus/reduced-motion trực tiếp; có CSS/logic và kiểm source, không thay bằng chứng native. Các tick nguồn không nâng thành nghiệm thu toàn frame.

Manifest ảnh chứa SHA256/kích thước tại [JSON](assets/business-periods-20261208/manifest.json). Không lưu AX đầy đủ của trình duyệt vì ngoài nội dung CRM có phần mở rộng không thuộc phạm vi. Database nguồn không đổi, không backup SQL.
