# Nhóm Tồn kho — bằng chứng giao diện

Phạm vi ST-008/012/013/065 Sáng desktop theo MCP mới; fixture phiên, không backend/API/DB. [Thiết kế/quy tắc và các số liệu mẫu khác nhau](../design/inventory-20261208.md).

## Checklist source và ảnh đối chiếu

Ảnh nguồn là **Chrome render HTML xuất từ MCP Stitch**, vì MCP không có screenshot asset của4frame. Ảnh CRM chụp ứng dụng chạy thật qua Computer Use. Inter thay mono và full width theo KH.

| Màn | Giao diện + router | Nguồn Stitch | CRM |
| --- | --- | --- | --- |
| ST-008 · Tồn kho toàn chợ | [x] `/inventory` | [Nguồn](assets/inventory-20261208/ST-008-stitch-html.jpg) | [CRM](assets/inventory-20261208/ST-008-crm.jpg) |
| ST-012 · Điều chỉnh tồn | [x] `/inventory/adjustments/create` | [Nguồn](assets/inventory-20261208/ST-012-stitch-html.jpg) | [CRM](assets/inventory-20261208/ST-012-crm.jpg) |
| ST-013 · Lịch sử điều chỉnh | [x] `/inventory/adjustments` | [Nguồn](assets/inventory-20261208/ST-013-stitch-html.jpg) | [CRM](assets/inventory-20261208/ST-013-crm.jpg) |
| ST-065 · Biến động lô | [x] `/inventory/lots/movements` | [Nguồn](assets/inventory-20261208/ST-065-stitch-html.jpg) | [CRM](assets/inventory-20261208/ST-065-crm.jpg) |

## Đã kiểm trực tiếp trong Chrome

- [x] Tổng quan đúng1.797,5/1.760/37,5kg,12dòng,17lô theo fixture; Cà rốt Sạp2 có đủ3lô. Click lô CR-041226-002 mở đúng ST-065, tồn cuối22,5kg và link quay lại đúng cặp sản phẩm/sạp.
- [x] Select tìm“cai thao”không dấu chọn Cải thảo, KPI còn114kg và1dòng; kết hợp Sạp6 hiện0kg/rỗng, hai nút trang khóa, không giữ chi tiết lô cũ. [Ảnh rỗng](assets/inventory-20261208/ST-008-filter-empty.jpg).
- [x] Form điều chỉnh thiếu lý do hiện toast; select lý do có tìm kiếm; Sạp3 đang kiểm kê là lựa chọn disabled. Nhập tồn đúng18kg, phân bổ−4,5kg lô HOLD22,5kg, điền lý do/ghi chú. [Bước xem lại](assets/inventory-20261208/ST-012-review.jpg) chưa tạo chứng từ.
- [x] Xác nhận tạo DC-DEMO-0001, điều hướng lịch sử, trước22,5/chênh−4,5/sau18, chỉ đọc và có link sổ kho/phiếu tham chiếu. [Ảnh kết quả](assets/inventory-20261208/ST-013-posted.jpg).
- [x] Từ phiếu mới bấm sửa sai tham chiếu: form giữ reference đúng, lấy tồn hiện tại18. Chọn cách nhập chênh+4,5 và phân bổ+4,5; thiếu căn cứ bị toast. Thêm căn cứ mới xem lại/xác nhận được; DC-DEMO-0002 có trước18/sau22,5, link phiếu gốc và giữ cả hai chứng từ. [Ảnh phiếu bù](assets/inventory-20261208/ST-013-correction.jpg).
- [x] Desktop1280px: lịch sử và chi tiết xếp xuống hàng, thông tin/phiếu gốc đọc được. [Ảnh1280](assets/inventory-20261208/ST-013-desktop-1280.jpg). Ảnh này và ảnh luồng xem lại/kết quả được chụp trước lượt tinh chỉnh spacing cuối, không dùng làm chứng nhận pixel-perfect của CSS cuối.
- [x] ST-065 mẫu LOT-CT-01 đúng tồn trước100, tồn đầu ghi sổ0, dịch chuyển+14, cuối114kg và14nhóm; sau đối chiếu chỉnh lại độ cao dòng/khối KPI để sát nguồn hơn. Chụp lại4ảnh baseline sau chỉnh CSS cuối.

## Kiểm chứng source

- [x] `npm run ui:check`: typecheck + production build đạt,1006modules. Đã sửa3lỗi TypeScript narrowing trong callback template trước lượt đạt.
- [x]24kiểm tra đạt gồm domain/route/render/setup tồn kho và hồi quy router; sau chỉnh template pill/CSS cuối,13kiểm tra tồn kho chạy lại đều đạt. Domain kiểm gram chính xác, tổng theo sạp/tình trạng, phân bổ/snapshot/quyền/lý do/căn cứ, bù giữ phiếu gốc và không xác nhận lặp. Setup Vue với router sống kiểm xem lại chưa ghi, xác nhận một lần, đổi context/tải lại tồn.
- [x] Audit component thật:25source/91route Sáng,66chờ triển khai,0nghiệm thu toàn frame. [Danh sách hiện tại](../../DANH_SACH_CRM_HIEN_TAI.md).
- [x]13ảnh được xác minh đọc được/kích thước/SHA: [manifest ảnh](assets/inventory-20261208/manifest.json). [Manifest nguồn MCP](../design/stitch-source/inventory-20261208.manifest.json).

Chưa chứng nhận100% toàn bộ trạng thái4frame, chưa trực tiếp kiểm mọi phân bổ nhiều lô và nhánh lỗi; những guard có test không thay thế QA hình thức. CSS có reduced motion/focus/forced colors; cài đặt giảm chuyển động trực tiếp và mọi đường bàn phím chưa kiểm đầy đủ. Dark/mobile, backend, tồn đầu và các màn báo cáo/liên kết còn lại theo checklist riêng. Không đổi database nguồn hoặc backup SQL; WIP ngoài phạm vi được giữ nguyên theo SHA pin.
