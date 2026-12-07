# Kế hoạch và phiếu nhập — đối chiếu lại MCP

Ngày 08/12/2026, đọc lại danh sách screen và tải HTML trực tiếp qua MCP Stitch của cả bảy frame Sáng trong nhóm. Cả bảy nguồn vẫn khớp bản đã triển khai khi bỏ whitespace cuối file; [manifest SHA256](../design/stitch-source/purchase-recheck-20261208.manifest.json). Không có màn mới còn thiếu trong nhóm, không tính các màn hiện có thành số lượng triển khai mới.

| Màn | Giao diện và router |
| --- | --- |
| ST-002 · Kế hoạch & Danh sách phiếu nhập | [x] `/purchase-plans` |
| ST-003 · Lô chờ giá & Tất cả lô | [x] `/lot-costs` |
| ST-009 · Tạo phiếu nhập dự kiến | [x] `/purchase-plans/create` |
| ST-010 · Chi tiết phiếu nhập & Đóng thiếu | [x] `/purchase-plans/details/:code` |
| ST-011 · Nhập kho trực tiếp | [x] `/goods-receipts/create` |
| ST-049 · Nhận hàng theo kế hoạch | [x] `/purchase-plans/receive?code=…` |
| ST-050 · Xem lại & Kết quả nhận hàng | [x] `/purchase-plans/receive/review?code=…` |

## Chỉnh giao diện trong lượt này

- [x] Tiêu đề danh sách sản phẩm trong form tạo/nhập trực tiếp dùng token `title-md` của Stitch: Inter600,15px/20px; mô tả sát tiêu đề như nguồn. Trước đó dùng18px/24px và thêm4px khoảng cách.
- [x] Tiêu đề bảng/lịch sử/panel đóng thiếu trong chi tiết dùng `headline-md`: Inter700,20px/26px, letter-spacing−0,1px. Trước đó dùng18px/24px,600.
- [x] Giữ bố cục full width và control đang có; không đổi trạng thái, quyền sửa/xóa hay dữ liệu phiếu.

## Kiểm chứng

- [x] 44/44 kiểm tra đạt: purchase-plans, purchase-flow, purchase-pricing, purchase-result-context và crm-router. Gồm năm trạng thái, xóa/sửa theo tình trạng nhận, nhận một phần/đủ/thừa, trùng mã, stale, giá trống/0, chốt giá và điều hướng đúng chứng từ.
- [x] `npm run ui:check`: typecheck và build đạt trên workspace hiện tại. Các thay đổi nhóm Quản trị và WIP khác đang tồn tại được giữ ngoài commit này.
- [x] Chrome: mở danh sách bằng URL, kiểm CTA và bảng; từ nút Lập kế hoạch nhập mở đúng route tạo. Mở chi tiết PN-0312-01 thấy ba mặt hàng,96/100kg, panel đóng thiếu và link nhận/chốt giá giữ đúng mã; không có nút sửa/xóa cấu trúc sau nhận.
- [x] Chụp lại form tạo và chi tiết sau chỉnh CSS, đối chiếu HTML nguồn xuất MCP. Screenshot asset MCP rỗng; ảnh nguồn dưới đây là Chrome render HTML, không phải ảnh thiết kế gốc tải từ Stitch.

| Màn | Nguồn Stitch HTML | CRM sau chỉnh |
| --- | --- | --- |
| ST-009 | [Ảnh nguồn](assets/purchase-recheck-20261208/ST-009-stitch-html.png) | [Ảnh CRM](assets/purchase-recheck-20261208/ST-009-crm.png) |
| ST-010 | [Ảnh nguồn](assets/purchase-recheck-20261208/ST-010-stitch-html.png) | [Ảnh CRM](assets/purchase-recheck-20261208/ST-010-crm.png) |

Bốn ảnh2543×1405 là kích thước ảnh cửa sổ, không suy thành viewport nội dung; [SHA256 và kích thước](assets/purchase-recheck-20261208/manifest.json). Form CRM khởi tạo trống thay các giá trị mẫu của Stitch; chi tiết dùng fixture ba mặt hàng thay hai mặt hàng của mẫu. Số dòng, chiều cao bảng, nội dung lịch sử và CTA bổ sung vì vậy khác nhau. Các số dùng Inter theo quyết định KH, thay font mono trong HTML mẫu. Không dùng hai cặp ảnh này để chứng nhận100% toàn frame.

Bảy cặp ảnh và kiểm luồng đầy đủ trước đó ở [purchase-complete](purchase-complete-20261208.md), các nhánh nhận đủ tại [purchase-final](purchase-final-20261208.md). Lượt này không chạy lại QA desktop hẹp hoặc trực tiếp reduced motion, Dark/mobile. Checklist nghiệm thu toàn frame vẫn mở. Chỉ giao diện/state phiên, chưa nối backend/API/database; không phát sinh backup SQL.
