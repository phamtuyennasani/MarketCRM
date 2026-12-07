# Kế hoạch và phiếu nhập — rà các giao diện còn lại

Ngày 08/12/2026, gọi mới `list_screens` và `download_file` qua MCP Stitch. Nhóm hiện có bảy frame Sáng; cả bảy đã có component và router trước lượt này. HTML mới khớp bảy nguồn đã lưu sau bỏ whitespace cuối file. Không có frame mới để triển khai thêm; không tăng số màn đã làm từ lần rà này. [Manifest đối chiếu nguồn](../design/stitch-source/purchase-group-review-20261208.manifest.json).

## Checklist giao diện và router

| Màn | UI và router | URL |
| --- | --- | --- |
| ST-002 · Kế hoạch & Danh sách phiếu nhập | [x] | `/purchase-plans` |
| ST-003 · Chờ chốt giá phiếu nhập | [x] | `/lot-costs` |
| ST-009 · Tạo phiếu nhập dự kiến | [x] | `/purchase-plans/create` |
| ST-010 · Chi tiết phiếu nhập & Đóng thiếu | [x] | `/purchase-plans/details/:code` |
| ST-011 · Nhập kho trực tiếp | [x] | `/goods-receipts/create` |
| ST-049 · Nhận hàng theo kế hoạch | [x] | `/purchase-plans/receive?code=…` |
| ST-050 · Xem lại & Kết quả nhận hàng | [x] | `/purchase-plans/receive/review?code=…` |

Checkbox xác nhận đã có UI/router. Nghiệm thu giống100% toàn frame vẫn để mở theo [checklist hiện hành](../../DANH_SACH_CRM_HIEN_TAI.md). Bảy cặp ảnh và QA trước ở [purchase-complete](purchase-complete-20261208.md); các nhánh sửa sản phẩm, giá và nhận đủ đã có [purchase-final](purchase-final-20261208.md).

## Chỉnh giao diện

- [x] Bỏ override18px của tiêu đề panel Đóng thiếu; dùng đúng `headline-md` của MCP: Inter700,20px/26px, letter-spacing−0,1px, đồng bộ với tiêu đề bảng và lịch sử.
- [x] Giữ nguyên bố cục full width và khoảng cách hai cột Dự kiến/Nhận–Chốt cước; giữ năm trạng thái và quy tắc sửa/xóa đã chốt.

## Kiểm tra trực tiếp Chrome

- [x] Danh sách→Lập kế hoạch nhập→Nhập kho trực tiếp→Danh sách mở đúng URL, có form nhiều sản phẩm/NCC, giá trống và lịch thư viện.
- [x] Nút Đóng thiếu mở đúng PN-0312-01, số liệu96/100kg, panel lý do/căn cứ và các liên kết nhận/chốt giá giữ mã phiếu. Không có thêm/sửa/xóa sản phẩm sau nhận.
- [x] Từ chi tiết→nhận nốt4kg Khoai tây vàng, mã lần giao mới `LG-DEMO-0812-REVIEW`, giá vốn để trống. Màn xem lại chưa có kết quả thành công; xác nhận mới sinh PTN/LO-DEMO và nút xác nhận bị khóa.
- [x] Kết quả→Chi tiết chuyển Đã nhận đủ100kg, thiếu0kg, hai lần kiểm nhận; hết nút nhận/đóng thiếu, giữ cập nhật giá vốn/bán. Liên kết Chốt giá mở `/lot-costs?code=PN-0312-01`, đúng ba mặt hàng và số lượng sau nhận.
- [x] Kết thúc trở về danh sách, tải lại fixture ban đầu. Tất cả thao tác trên state phiên UI-only.

## Kiểm tra source

- [x] 44/44 kiểm tra đạt: `purchase-plans`, `purchase-flow`, `purchase-pricing`, `purchase-result-context`, `crm-router`, chạy `node --test --test-concurrency=1`.
- [x] `npm run ui:check` đạt: TypeScript/Vue và Vite build. Kết quả chạy trên workspace hiện tại có WIP Sales/Sản phẩm/Inertia ngoài phạm vi; các file đó không đưa vào commit này.
- [x] Fingerprint35file WIP bên ngoài không đổi.

## Ảnh đối chiếu

| Trạng thái | Ảnh |
| --- | --- |
| ST-010 nguồn HTML MCP | [Nguồn](assets/purchase-group-review-20261208/ST-010-stitch-html.png) |
| ST-010 CRM sau chỉnh | [CRM](assets/purchase-group-review-20261208/ST-010-crm.png) |
| ST-050 chưa xác nhận | [Xem lại](assets/purchase-group-review-20261208/ST-050-review-crm.png) |
| ST-050 đã xác nhận mock | [Kết quả](assets/purchase-group-review-20261208/ST-050-result-crm.png) |

MCP không trả screenshot asset; ảnh nguồn là Chrome render HTML xuất từ MCP. [Kích thước và SHA256 ảnh](assets/purchase-group-review-20261208/manifest.json) là kích thước cửa sổ, không suy thành viewport. CRM dùng ba mặt hàng/ba NCC, Inter cho số và các CTA nghiệp vụ theo yêu cầu KH; mẫu ST-010 có hai mặt hàng/hai NCC, số mono. Không dùng cặp ảnh này để tuyên bố100% toàn frame. Lượt này chưa chạy lại desktop hẹp, reduced motion hoặc mọi trạng thái form; Dark/mobile vẫn ngoài phạm vi. Backend/API/database không đổi, không backup SQL.
