# Kế hoạch và phiếu nhập — đối chiếu Stitch, 08/12/2026

Phạm vi: bảy màn Sáng desktop, state minh họa trong Vue Router; không gọi backend/API hoặc thay đổi database. Đã đọc lại cả bảy nguồn bằng MCP Stitch trong project `12100456644064816762`. Sáu nguồn trùng bản đã lưu sau khi bỏ khác biệt newline cuối file; ST-002 lưu lại bản danh sách mới. [Manifest nguồn](../design/stitch-source/purchase-complete-20261208.manifest.json).

## Checklist triển khai và ảnh đối chiếu

Ảnh nguồn dưới đây là **Chrome render HTML xuất từ MCP Stitch**, vì MCP không cung cấp screenshot của các frame này. Ảnh CRM chụp ứng dụng đang chạy bằng Computer Use, không phải ảnh dựng. Dữ liệu fixture có thể khác tên/số dòng của thiết kế; Inter và full width theo yêu cầu KH thay font mono/giới hạn frame cũ.

| Màn | Giao diện và router | Ảnh nguồn Stitch | Ảnh CRM |
| --- | --- | --- | --- |
| ST-002 · Kế hoạch & Danh sách phiếu nhập | [x] `/purchase-plans` | [Nguồn](assets/purchase-complete-20261208/ST-002-stitch-html.jpg) | [CRM](assets/purchase-complete-20261208/ST-002-crm.jpg) |
| ST-003 · Chờ chốt giá phiếu nhập | [x] `/lot-costs?code=PN-0512-05` | [Nguồn](assets/purchase-complete-20261208/ST-003-stitch-html.jpg) | [CRM](assets/purchase-complete-20261208/ST-003-crm.jpg) |
| ST-009 · Tạo kế hoạch nhập | [x] `/purchase-plans/create` | [Nguồn](assets/purchase-complete-20261208/ST-009-stitch-html.jpg) | [CRM](assets/purchase-complete-20261208/ST-009-crm.jpg) |
| ST-010 · Chi tiết & Đóng thiếu | [x] `/purchase-plans/details/PN-0312-01` | [Nguồn](assets/purchase-complete-20261208/ST-010-stitch-html.jpg) | [CRM](assets/purchase-complete-20261208/ST-010-crm.jpg) |
| ST-011 · Nhập kho trực tiếp | [x] `/goods-receipts/create` | [Nguồn](assets/purchase-complete-20261208/ST-011-stitch-html.jpg) | [CRM — trùng lần giao](assets/purchase-complete-20261208/ST-011-crm.jpg) |
| ST-049 · Nhận hàng theo kế hoạch | [x] `/purchase-plans/receive?code=PN-0312-01` | [Nguồn](assets/purchase-complete-20261208/ST-049-stitch-html.jpg) | [CRM](assets/purchase-complete-20261208/ST-049-crm.jpg) |
| ST-050 · Xem lại & Kết quả | [x] `/purchase-plans/receive/review?code=PN-0312-01` | [Nguồn](assets/purchase-complete-20261208/ST-050-stitch-html.jpg) | [CRM — sau xác nhận](assets/purchase-complete-20261208/ST-050-crm.jpg) |

## Đã kiểm trực tiếp trong Chrome

- [x] Danh sách mở bằng URL thật; nút tạo, chi tiết và nhận hàng dẫn đúng màn, giữ mã phiếu. Sidebar có Kế hoạch & Phiếu nhập, Nhập kho trực tiếp và Chờ chốt giá.
- [x] Form tạo gồm ba trường đầu, bảng NCC theo từng sản phẩm, hai giá trống, tổng và lưu nháp/xem lại. Lưu khi thiếu mã hiện toast và chuyển focus tới trường mã.
- [x] Nhận phiếu PN-0312-01: chọn dòng Khoai tây còn thiếu 4 kg, nhập lần giao mới và nhận thêm 2 kg; xem lại chưa hiển thị thành công; xác nhận mới sinh PTN/LO-DEMO, còn chờ 2 kg, khóa nút xác nhận lặp.
- [x] Nhập trực tiếp với `LG-0512-A2` hiện cảnh báo trùng, link đúng PN-0512-05 và khóa xác nhận.
- [x] Chi tiết phiếu đã nhận khóa cấu trúc và có cập nhật giá/chốt giá; lý do đóng thiếu dùng select tìm kiếm, chọn bằng bàn phím. Xác nhận đóng thiếu giữ dự kiến 100 kg, thực nhận 96 kg và chênh lệch 4 kg, lưu căn cứ. [Ảnh kết quả](assets/purchase-complete-20261208/ST-010-closed-short.jpg).
- [x] Desktop rộng và cửa sổ 1280 px: panel đóng thiếu chuyển xuống dưới, bảng chi tiết vẫn đọc được. [Ảnh 1280 px](assets/purchase-complete-20261208/ST-010-desktop-narrow.jpg).
- [x] Bảng nhận đã căn ô lượng/giá thẳng tiêu đề; cột tình trạng và sản phẩm có tỷ lệ rõ; tiêu đề tách mã phiếu. Panel đóng thiếu dùng tỷ lệ 2:1 theo Stitch thay vì khóa cứng chiều rộng 380 px.

## Kiểm chứng bằng mã

- [x] `npm run ui:check`: typecheck và production build đạt.
- [x] 64 kiểm tra hiện có đạt trong lượt chạy workspace; kiểm tra mới về context kết quả nhận hàng đạt sau khi sửa test harness cung cấp SSR context. Tổng 65 kiểm tra đạt qua hai lượt; không coi lượt đầu có test harness lỗi là đạt toàn bộ.
- [x] Test mới thực thi setup của màn ST-050 với router sống: xác nhận không cộng đôi, review mới không giữ kết quả cũ, URL phiếu khác không lộ kết quả trước đó, lỗi cũ xóa khi đổi review.
- [x] Toast chung theo native dialog, ở trên backdrop và vẫn đóng được; timer 5 giây, thay thông báo và dialog lồng nhau có kiểm tra. Thông báo lưu phiếu phát sau điều hướng để không bị watcher chuyển route xóa ngay.
- [x] WIP ngoài phạm vi giữ nguyên, kiểm SHA256 theo danh sách pin trước khi commit; database nguồn không thay đổi, không backup SQL.

Các checkbox ở đây xác nhận phạm vi triển khai/kiểm tra đã nêu. Chưa chứng nhận pixel-perfect 100% tất cả trạng thái của bảy frame; chưa kiểm trực tiếp mọi nhánh sửa/xóa/Direct thành công/chốt hàng loạt, mọi đường focus và cài đặt giảm chuyển động trong lượt này. Các guard mock có test; nghiệm thu toàn frame trong checklist tổng vẫn để mở. Dark/mobile/backend không nằm trong đợt này.
