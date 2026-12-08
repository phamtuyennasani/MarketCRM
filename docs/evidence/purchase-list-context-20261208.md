# Kế hoạch và phiếu nhập — đối chiếu Stitch và hoàn thiện điều hướng

Ngày 08/12/2026. Theo yêu cầu tiếp tục các giao diện còn lại trong nhóm, đã đọc mới danh sách, metadata và HTML bằng MCP Stitch. Nhóm có **7 frame Sáng, cả 7 đã có UI và router**. Không có frame mới chưa dựng; SHA256 của cả 7 nguồn khớp bản đã lưu và HTML cache. [Manifest lượt này](../design/stitch-source/purchase-list-context-20261208.manifest.json).

## Danh sách màn hình

| Tên | UI và router | URL |
| --- | --- | --- |
| ST-002 · Kế hoạch & Danh sách phiếu nhập | [x] | `/purchase-plans` |
| ST-009 · Tạo phiếu nhập dự kiến | [x] | `/purchase-plans/create` |
| ST-010 · Chi tiết phiếu nhập & Đóng thiếu | [x] | `/purchase-plans/details/:code` |
| ST-011 · Nhập kho trực tiếp | [x] | `/goods-receipts/create` |
| ST-049 · Nhận hàng theo kế hoạch | [x] | `/purchase-plans/receive?code=…` |
| ST-050 · Xem lại & Kết quả nhận hàng | [x] | `/purchase-plans/receive/review?code=…` |
| ST-003 · Chờ chốt giá phiếu nhập | [x] | `/lot-costs?code=…` |

Tick xác nhận source/router, không phải nghiệm thu giống 100% toàn frame. Tổng CRM giữ **87/91 route có source, 4 còn chờ, 0 nghiệm thu toàn frame**. Không dựng trùng hoặc cộng thêm màn khi nguồn đã có đủ.

## Đối chiếu MCP

- [x] Tải mới đủ 7 HTML qua `list_screens`, `get_screen`, `download_file`; cả 7 checksum `trimEnd` không đổi so với [lượt lịch sử thực nhận](purchase-history-20261208.md).
- [x] Giữ bố cục nguồn: danh sách 4 KPI và bảng 7 cột; tạo/Direct nhiều sản phẩm, mỗi dòng một NCC; chi tiết có tiến độ, mặt hàng, lịch sử và xử lý thiếu; nhận hàng, xem lại/kết quả và chốt giá riêng.
- [x] Giữ năm trạng thái và quy tắc sửa/xóa theo KH: nháp/chờ nhận chưa có thực nhận được sửa/xóa; Direct/đã đủ/nhận thiếu khóa cấu trúc sản phẩm và lượng, còn cập nhật giá; nhận thiếu có quyết định đóng riêng, không tính hao hụt.

## Hoàn thiện router danh sách

- [x] ST-002 lưu `q/site/status/page` vào URL. Ví dụ `/purchase-plans?site=1&status=short&q=PN-0312` mở đúng phạm vi ngay từ URL.
- [x] Back từ chi tiết, Forward và tải lại giữ bộ lọc/trang. Tìm kiếm dùng `replace` để không thêm một mục lịch sử cho mỗi ký tự; đổi sạp/trạng thái/trang dùng `push`.
- [x] Đổi bộ lọc trở về trang 1; trang vượt số kết quả hiển thị trang cuối. Xóa phiếu làm giảm số trang vẫn không tạo trang trắng giả.
- [x] Query lặp, sạp/trạng thái không tồn tại, tìm kiếm quá dài hoặc trang sai định dạng hiện trạng thái URL không hợp lệ và nút Xóa bộ lọc, không tự mở rộng sang toàn bộ phiếu.
- [x] Chuyển URL đóng xác nhận xóa đang mở, tránh giữ thao tác của phạm vi trước. Chưa có thay đổi thao tác ghi hoặc backend.

## Kiểm tra source

- [x] `npm run ui:check`: Vue/TypeScript và build đạt sau thay đổi cuối; 1159 modules. Entry 508,96 kB có cảnh báo Vite vượt 500 kB đã tồn tại; không đổi ngưỡng cảnh báo.
- [x] **51/51 kiểm tra đạt**, 0 lỗi, qua `node --test --test-concurrency=1`: purchase-plans, purchase-flow, purchase-pricing, purchase-result-context, purchase-price-input, purchase-pricing-context, purchase-history, purchase-list-context, crm-router.
- [x] Hai kiểm tra mới thực thi setup/router thực: mở trang 2 → chi tiết → Back; đổi sạp/trạng thái/tìm kiếm; mở URL trong router mới; Back/Forward; URL lỗi và xóa bộ lọc. Thao tác điều hướng không đổi phiếu hay chứng từ thực nhận.
- [x] Hồi quy giữ các nhánh tạo/Direct/nhiều NCC, giá trống khác 0, nhận nhiều đợt, quá lượng cần giải trình, lịch sử theo đúng chứng từ, chốt giá và khóa cấu trúc sau nhận.

## QA trình duyệt và ảnh đối chiếu

- [ ] Chưa có ảnh mới hoặc nghiệm thu toàn frame cho lượt này. Computer Use ở các lượt trước dừng vì không xác định được URL Chrome đủ chắc chắn; phải có kiểm tra trực tiếp và ảnh mới trước khi tick nghiệm thu.
- [ ] Chưa kiểm mới mọi trạng thái trên desktop rộng/hẹp, focus bàn phím và reduced motion. Các kiểm tra source/router không thay thế QA hình ảnh.

[Bảy cặp ảnh nền](purchase-complete-20261208.md), [tạo/Direct/chốt giá](purchase-remaining-20261208.md), [nhận hàng và lịch sử](purchase-history-20261208.md) là bằng chứng lịch sử, không phải ảnh mới của thay đổi URL. MCP không trả screenshot asset; ảnh nguồn trong các lượt trước là Chrome render HTML MCP. Các khác biệt đã ghi ở đó tiếp tục được theo dõi.

Không gọi backend/API, không truy cập hoặc thay database, không backup/dọn SQL. Các WIP Sản phẩm/Inertia ngoài phạm vi giữ nguyên và không đưa vào commit.
