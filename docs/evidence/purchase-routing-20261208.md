# Kế hoạch và phiếu nhập — hoàn thiện nhóm theo Stitch MCP

Ngày 08/12/2026. Đọc mới danh sách, metadata và HTML của đủ **7 frame Sáng** trong project `12100456644064816762` bằng Stitch MCP. Nhóm đã có đủ component/router trước lượt này; không phát hiện frame mới để cộng thêm. SHA256 của cả 7 nguồn mới khớp HTML đã lưu và cache render: [manifest nguồn](../design/stitch-source/purchase-routing-20261208.manifest.json).

## Checklist UI và router

| Tên màn hình | Triển khai UI/router | URL |
| --- | --- | --- |
| ST-002 · Kế hoạch & Danh sách phiếu nhập | [x] | `/purchase-plans` |
| ST-009 · Tạo phiếu nhập dự kiến | [x] | `/purchase-plans/create` |
| ST-010 · Chi tiết phiếu nhập & Đóng thiếu | [x] | `/purchase-plans/details/:code` |
| ST-011 · Nhập kho trực tiếp | [x] | `/goods-receipts/create` |
| ST-049 · Nhận hàng theo kế hoạch | [x] | `/purchase-plans/receive?code=…` |
| ST-050 · Xem lại & Kết quả nhận hàng | [x] | `/purchase-plans/receive/review?code=…` |
| ST-003 · Chờ chốt giá phiếu nhập | [x] | `/lot-costs?code=…` |

Tick xác nhận đã có giao diện và điều hướng, không chứng nhận nghiệm thu 100% toàn frame. [Bảy cặp ảnh nền](purchase-complete-20261208.md), [căn chỉnh danh sách/chi tiết](purchase-stitch-alignment-20261208.md), [tạo/Direct/chốt giá nhiều NCC](purchase-remaining-20261208.md). Audit tổng giữ 53/91 có source, 38 màn chờ, 0 frame được nghiệm thu toàn bộ; phần Bàn giao đang làm dở không thuộc commit này.

## Hoàn thiện màn chốt giá

- [x] Tab Còn thiếu giá/Đã chốt tính trong phạm vi phiếu, sạp và NCC đang xem; trước đây hai số đếm vẫn lấy toàn bộ danh sách.
- [x] Lịch sử chốt giá cùng phạm vi phiếu/sạp/NCC, không hiện sự kiện của NCC khác khi bảng đã được lọc.
- [x] `tab/site/supplier/missing/code` nằm trong query URL. Reload/Back/Forward khôi phục bộ lọc. Link Xem tất cả phiếu chỉ bỏ `code`, giữ các bộ lọc khác.
- [x] Đổi control lọc đóng ngay hộp xác nhận cũ, trước khi router hoàn tất chuyển query; không thể áp dụng review cũ sau khi đổi phạm vi. Đổi query từ ngoài cũng xóa review.
- [x] Mã phiếu lặp dạng query array không mở rộng thành toàn bộ dữ liệu. Mã không tồn tại, sạp không khớp và tab không hợp lệ cho kết quả rỗng.
- [x] Giữ bố cục bảng/tab/form theo Stitch, Inter cho chữ/số, select tìm kiếm, desktop full width và state phiên. Không thay schema, backend hoặc Office/Inertia.

## Kiểm tra trực tiếp Chrome

- [x] Danh sách có 14 phiếu và các liên kết tạo, Direct, chi tiết, đóng thiếu bằng URL thật. Bấm Lập kế hoạch nhập mở ST-009; form NCC theo từng dòng, sản phẩm, lượng, hai giá trống và ghi chú hiện đủ.
- [x] ST-003 mở `code=PN-0512-05`: tab còn thiếu 1, đã chốt 1, dòng Cà rốt thiếu bán; tab đã chốt hiện Su su. Bấm tab cập nhật `tab=closed` trên URL.
- [x] Select Sạp tìm “Sạp 2”, Enter chọn: URL có `site=2`, cả hai số đếm về 0 và bảng rỗng vì phiếu thuộc Sạp 1. Back khôi phục đúng tab và Sạp trước đó. Sau Reload, link Xem tất cả phiếu giữ `tab=closed`.
- [x] Chi tiết PN-0312-01 có Su su 60/56 kg và Cà rốt 40/40 kg, vốn/bán 1/2 · 2/2, link nhận/chốt giá giữ đúng mã phiếu; có panel đóng thiếu. Không thêm/sửa/xóa sản phẩm đã nhận.
- [x] Nhận hàng dùng `LG-DEMO-FINAL-08`, chọn Su su còn thiếu 4 kg; Cà rốt đủ hàng không chọn, input khóa. Xem lại chưa có kết quả/mã lô. Xác nhận sinh PTN-DEMO-009 và LO-DEMO-9-1, chuyển Đã nhận đủ, nút xác nhận khóa. Đây là state phiên mô phỏng.
- [x] Màn Direct mở đúng URL và có form sản phẩm/NCC, sạp sẵn sàng, ngày giao và mã lần giao. Không chạy lại nhánh Direct thành công trong lượt này; dùng bằng chứng trước đã liên kết.
- [x] Kết thúc tại `/purchase-plans`, tải trang mới đã khôi phục fixture ban đầu.

## Ảnh đối chiếu

MCP không cung cấp screenshot asset. Ảnh nguồn là **Chrome render HTML xuất từ Stitch MCP**, không phải ảnh chụp trực tiếp canvas Stitch. Cửa sổ Chrome 2560×1409, không suy thành viewport. [Manifest 8 ảnh đã kiểm PNG/kích thước/SHA256](assets/purchase-routing-20261208/manifest.json).

| Màn | HTML Stitch MCP | CRM |
| --- | --- | --- |
| ST-009 · Tạo phiếu | [Nguồn](assets/purchase-routing-20261208/ST-009-stitch-html.png) | [CRM](assets/purchase-routing-20261208/ST-009-crm.png) |
| ST-003 · Chốt giá | [Nguồn](assets/purchase-routing-20261208/ST-003-stitch-html.png) | [CRM theo phiếu](assets/purchase-routing-20261208/ST-003-crm.png) |
| ST-050 · Xem lại/Kết quả | [Nguồn](assets/purchase-routing-20261208/ST-050-stitch-html.png) | [CRM sau xác nhận](assets/purchase-routing-20261208/ST-050-crm.png) |

[Bộ lọc không có dòng phù hợp](assets/purchase-routing-20261208/ST-003-filter-empty.png) · [Xem lại chưa xác nhận](assets/purchase-routing-20261208/ST-050-before-confirm.png).

## Kiểm tra và giới hạn

- [x] `npm run ui:check`: Vue/TypeScript và production build đạt.
- [x] `node --test --test-concurrency=1` với purchase-plans, purchase-flow, purchase-pricing, purchase-result-context, purchase-price-input, purchase-pricing-context, crm-router: **47/47 đạt**. Lượt đầu 46/47 phát hiện review chỉ đóng sau điều hướng; sửa để đóng ngay khi đổi control, chạy lại đủ 47 đạt.
- [x] Test mới thực thi setup component cùng router sống: phạm vi số đếm/lịch sử, chốt giá 4 số lẻ, review cũ không áp dụng sau đổi bộ lọc, giữ query khi bỏ mã phiếu, Back và URL lỗi.
- [ ] Nghiệm thu giống 100% mọi trạng thái vẫn mở. Nguồn ST-009 điền sẵn 2 dòng/180 kg, ảnh CRM là form mới rỗng; nguồn ST-003 có 4 dòng/3 phiếu, CRM chụp riêng 1 phiếu. ST-050 nguồn và chi tiết gốc không cùng snapshot lượng nhận; CRM giữ dữ liệu phiếu xuyên suốt, không ép snapshot mâu thuẫn.
- [ ] Các khác biệt đã ghi trước vẫn còn: Inter thay monospace, SKU danh mục dùng chung, link quay lại/context bổ sung, hướng dẫn nhập giá, mã DEMO, lý do đóng thiếu ban đầu rỗng. Chưa kiểm lại desktop hẹp, toàn bộ keyboard/reduced motion hoặc mọi nhánh của bảy frame trong lượt này.

Không gọi backend/API hoặc thay database; không backup/dọn SQL. Chỉ commit source chốt giá, test, checklist và bằng chứng của nhóm; giữ WIP Sản phẩm/Inertia/Bàn giao ngoài phạm vi.
