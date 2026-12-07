# Bằng chứng ST-006 và ST-019 — 08/12/2026

Ảnh nguồn là Chrome render HTML xuất MCP Stitch, không phải screenshot API. Ảnh CRM chụp ứng dụng Vue thực bằng Computer Use. [Nguồn và phạm vi](../design/customers-20261208.md), [manifest ảnh](assets/customers-20261208/manifest.json).

| Màn | Đã triển khai và nối router | Stitch HTML | CRM |
| --- | --- | --- | --- |
| ST-006 · Khách sỉ & Công nợ | [x] `/customers` | [Nguồn](assets/customers-20261208/ST-006-stitch-html.jpg) | [CRM](assets/customers-20261208/ST-006-crm.jpg) |
| ST-019 · Hồ sơ & Form Khách hàng | [x] `/customers/details/:id?` | [Nguồn](assets/customers-20261208/ST-019-stitch-html.jpg) | [CRM — cảnh báo trùng](assets/customers-20261208/ST-019-crm.jpg) |

## Chrome thực kiểm

- [x] URL trực tiếp và sidebar active; danh sách18khách,3khách/trang và KPI đúng nguồn. Hai panel/ba cột danh sách/sáu cột phân rã; sau đối chiếu đã thu gọn Mua/Đã thu và chiều cao hàng theo Stitch.
- [x] Chọn Sạp2 qua searchable select và tìm `binh duong` không dấu; bảng chỉ còn khách Bình Dương với dư nợ5.200.000đ. KPI là toàn Sạp2, không bị tìm kiếm thu hẹp sai. Link hồ sơ giữ `customer-1?site=2`, chỉ có số dư và chứng từ Sạp2. [Ảnh lọc](assets/customers-20261208/ST-006-site-filter.jpg).
- [x] Mở KH-0108: nợ4.250.000đ/Sạp1,0đ/Sạp2, Chưa khởi tạo ở sạp khác. Nhập số0908112233 hiện cảnh báo, link Chọn khách đã có mở đúng KH-0042/nợ2.400.000đ.
- [x] Tạo mới thiếu mã bị chặn bằng toast tiếng Việt. Tạo khách trùng số `+84 908 112 233` khi chưa xác nhận bị chặn; sau Xác nhận khác người mới tạo ID riêng, công nợ Chưa khởi tạo. Không tự gộp nợ của hồ sơ cũ.
- [x] Chạy lại tạo trùng sau sửa CSS/trạng thái: nút xác nhận xanh đậm rõ chữ; sau tạo đã xác nhận không trở về cảnh báo lỗi đỏ. Sửa ghi chú lưu được mà không phải xác nhận lại cùng số, Hủy tên chưa lưu phục hồi đúng tên đã lưu; danh sách tăng19khách, nợ tổng không đổi. [Ảnh sau tạo và lưu](assets/customers-20261208/ST-019-created.jpg).
- [x] Desktop1280px: form và ledger xếp dọc, trường/control/bảng vẫn đọc được. [Ảnh](assets/customers-20261208/ST-019-desktop-1280.jpg).

## Kiểm bằng mã

- [x] `npm run ui:check` — TypeScript và Vite production build đạt; entry vẫn dưới500kB, hai màn lazy load.
- [x] 23kiểm tra dữ liệu/customer/route/render/dev-fallback đạt. Sau sửa cuối chạy lại12kiểm tra nhóm khách: đối soát KPI/công nợ, nullkhác0, tìm không dấu/chuẩn hóa SĐT, duplicate/stale/immutable, render/sourcefields/querysite/unknown/new và thực thi setup tạo/lưu/Hủy với router.
- [x] Audit đủ91route↔91frame Sáng:16source,75pending,0nghiệm thu toàn frame. Hai màn mới không còn PendingScreen. [JSON kiểm kê](CRM-current-ui-audit-20261208.json).

Đây là bằng chứng của phạm vi đã nêu; chưa chứng nhận pixel-perfect100% mọi trạng thái, mọi đường focus, nhánh ngừng hoạt động/retail/stale trên Chrome hoặc cài đặt hệ điều hành giảm chuyển động. Hai nhánh sau có guard/test, CSS tôn trọng reduced motion. Backend/API/DB không thay đổi, không backup SQL.
