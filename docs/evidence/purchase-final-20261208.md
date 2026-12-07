# Kế hoạch và phiếu nhập — kiểm lại phần còn thiếu, 08/12/2026

Yêu cầu: hoàn thiện các giao diện còn lại trong nhóm theo MCP Stitch. Đã đọc lại danh sách screen của project `12100456644064816762` và tải HTML trực tiếp bằng MCP của cả bảy màn Sáng. **Không có frame hoặc router mới còn thiếu trong nhóm**; nội dung cả bảy nguồn khớp bản đã lưu khi bỏ newline cuối. Lần này hoàn thiện trạng thái và phản hồi biểu mẫu trên các màn hiện có, không tính thành bảy màn mới.

## Danh sách giao diện

Checkbox xác nhận có giao diện và router; không thay checkbox nghiệm thu pixel-perfect toàn frame.

| Tên | Giao diện/router | URL |
| --- | --- | --- |
| ST-002 · Kế hoạch & Danh sách phiếu nhập | [x] | `/purchase-plans` |
| ST-003 · Lô chờ giá & Tất cả lô | [x] | `/lot-costs` |
| ST-009 · Tạo phiếu nhập dự kiến | [x] | `/purchase-plans/create` |
| ST-010 · Chi tiết phiếu nhập & Đóng thiếu | [x] | `/purchase-plans/details/:code` |
| ST-011 · Nhập kho trực tiếp | [x] | `/goods-receipts/create` |
| ST-049 · Nhận hàng theo kế hoạch | [x] | `/purchase-plans/receive?code=…` |
| ST-050 · Xem lại & Kết quả nhận hàng | [x] | `/purchase-plans/receive/review?code=…` |

Sidebar và các CTA dùng Vue Router, giữ mã phiếu khi đi từ danh sách → chi tiết → nhận → xem lại/kết quả hoặc chốt giá. [Bảy cặp ảnh nguồn Stitch/CRM và QA trước](purchase-complete-20261208.md), [các nhánh tạo/Direct/chốt giá](purchase-followup-20261208.md). Ảnh nguồn là Chrome render HTML xuất từ MCP vì screenshot asset MCP rỗng. [Manifest kiểm lại nguồn lần này](../design/stitch-source/purchase-final-20261208.manifest.json).

## Hoàn thiện lần này

- [x] Danh sách dùng nhãn **Đã nhận đủ**, thống nhất với chi tiết, bộ lọc và năm trạng thái KH chốt. Nhập trực tiếp giữ nhãn riêng.
- [x] Card chi tiết phân biệt Nháp, Chờ sạp nhận, Nhận thiếu/chờ bù, Đã đóng thiếu và Đã nhận đủ. Phiếu chưa nhận không nhắc đóng thiếu; nháp rỗng không thông báo đã nhận đủ.
- [x] Lỗi dòng nhận trả đúng ID ô lượng/tình trạng/giá vốn. Ô giá vốn có viền lỗi, mô tả accessible và focus đúng ô, kể cả khi các dòng trước không được chọn. Giá trống khác giá 0.
- [x] Giữ bố cục, bảng, card, Inter, full width, component lịch/select và animation của revision Stitch hiện hành; không thay bằng thiết kế mới.

## Kiểm tra trực tiếp Chrome

- [x] Phiếu Chờ sạp nhận PN-0512-04: mở từ danh sách, sửa Khoai tây từ48 lên49,5kg, tổng120→121,5kg; vẫn có thêm/sửa/xóa dòng. Lần tải lại sau đó khôi phục fixture120kg đúng phạm vi phiên.
- [x] ST-049, PN-0312-01: mã lần giao mới `LG-0812-QA-PRICE`, dòng Khoai tây còn4kg. Giá vốn−1 bị chặn tại form và viền/focus hiện đúng ô giá. [Ảnh lỗi](assets/purchase-final-20261208/ST-049-invalid-cost.jpg).
- [x] Đổi giá thành0, bước xem lại hiện0đ/kg và **Chờ xác nhận**, chưa có mã phiếu/lô hoặc kết quả thành công. [Ảnh trước xác nhận](assets/purchase-final-20261208/ST-050-before-confirm.jpg).
- [x] Xác nhận nhận4kg: thực nhận96→100kg, còn thiếu0; kết quả cấp PTN/LO-DEMO và khóa xác nhận lặp. Theo link chi tiết không còn nhận thêm/đóng thiếu/thêm-sửa-xóa sản phẩm; còn cập nhật giá và chốt giá. [Ảnh chi tiết](assets/purchase-final-20261208/ST-010-received-full.jpg).
- [x] Quay về danh sách bằng router: PN-0312-01 có100/100kg, **Đã nhận đủ**, chỉ Xem chi tiết. KPI đã nhận7→8, cần đóng thiếu1→0. [Ảnh danh sách](assets/purchase-final-20261208/ST-002-received-full.jpg).
- [x] Mở lại phiếu Chờ sạp nhận: card hiển thị **Sạp chưa kiểm nhận hàng trên phiếu**, không nhắc đóng thiếu. [Ảnh](assets/purchase-final-20261208/ST-010-waiting.jpg).

Năm ảnh lần này chụp cửa sổ Chrome2560×1409; không coi kích thước cửa sổ là viewport nội dung. [SHA256/kích thước ảnh](assets/purchase-final-20261208/manifest.json). QA desktop1280 và các cặp nguồn đã có ở checkpoint trước; không tuyên bố chạy lại các nhánh đó trong lượt này.

## Kiểm chứng bằng mã và giới hạn

- `npm run ui:check`: typecheck và build đạt trên workspace hiện tại.
- `node --test --test-concurrency=1 tests/Frontend/purchase-plans.test.mjs tests/Frontend/purchase-flow.test.mjs tests/Frontend/purchase-pricing.test.mjs tests/Frontend/purchase-result-context.test.mjs tests/Frontend/crm-router.test.mjs`: **44/44 đạt**, không skip/fail. Gồm trạng thái/quyền sửa-xóa, số lượng, giá trống/0, nhận/chốt thiếu/chốt giá, router/deep link và context Vue.
- Hai regression mới: lỗi giá xác định đúng dòng đã chọn; UI nháp rỗng/chờ nhận/thiếu/đủ không lẫn trạng thái và lỗi giá đưa focus đúng input, không điều hướng hoặc đổi lượng phiếu.

Chỉ state frontend trong phiên, reload khôi phục fixture. Không gọi API, không ghi tồn/lô/FIFO/giá thật, không thay backend/database; không backup SQL. Giữ nguyên WIP sản phẩm, tồn đầu và phần Inertia ngoài phạm vi. Chưa chứng nhận100% mọi trạng thái/frame hoặc QA trực tiếp reduced motion; checklist nghiệm thu tổng giữ mở. Không mở rộng Dark/mobile.
