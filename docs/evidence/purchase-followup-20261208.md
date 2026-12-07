# Kế hoạch và phiếu nhập — bổ sung kiểm tra các nhánh còn lại

Phạm vi UI-only, bản Sáng desktop, không gọi API hoặc thay đổi database. Đọc danh sách hiện tại qua MCP Stitch và tải lại HTML của cả bảy màn ngày08/12/2026: ST-002/003/009/010/011/049/050. Nội dung cả bảy trùng nguồn đã lưu khi bỏ newline cuối file. Không có frame Sáng mới trong nhóm cần thêm route; giữ [bảy URL và cặp ảnh đối chiếu](purchase-complete-20261208.md).

## Checklist bổ sung

- [x] Phiếu nháp KH-0512-06: sửa Su su từ72 lên73,5kg và ghi chú, tổng181,5kg; thêm Khoai tây12,5kg với NCC riêng, tổng194kg; xóa dòng mới qua dialog xác nhận, tổng trở lại181,5kg. [Ảnh sau thêm/sửa](assets/purchase-complete-20261208/ST-010-draft-products.jpg).
- [x] Phát hành phiếu nháp qua bước xác nhận: giữ mã, dòng hàng và tổng181,5kg, chuyển Chờ sạp nhận; link nhận hàng giữ đúng mã. Thêm/sửa sản phẩm vẫn mở khi chưa nhận.
- [x] ST-003: chọn hai dòng của PN-0512-05, nhập vốn/bán8.000/12.000 và9.000/13.000; xác nhận chỉ chốt hai dòng, còn dòng thứ ba, có hai lịch sử đúng giá. [Ảnh kết quả](assets/purchase-complete-20261208/ST-003-bulk-closed.jpg).
- [x] ST-011: từ sidebar chọn Nhập kho trực tiếp, mã lần giao mới, sạp1 sẵn sàng, ngày08/12, Su su25,5kg và NCC; để trống hai giá. Xem lại chưa tạo phiếu; xác nhận điều hướng chi tiết PN-0812-01, có lô DEMO, nhận25,5kg, không còn thêm/sửa/xóa sản phẩm và lượng. [Ảnh kết quả](assets/purchase-complete-20261208/ST-011-direct-created.jpg).
- [x] Bổ sung bước xem lại chốt giá: tên sản phẩm, mã phiếu/sạp, NCC, kg, giá vốn và giá bán từng dòng; dùng cùng style dialog/Inter, giữ bố cục màn Stitch. Chụp [dialog mới](assets/purchase-complete-20261208/ST-003-price-review.jpg). Escape hủy không ghi, mở lại xác nhận ghi đúng8.000/12.000, khóa lặp.
- [x] Giá xác nhận được sao chép khi mở bước xem lại; không lấy lại giá có thể đã thay đổi phía sau. Đổi mã phiếu/tab/bộ lọc đóng và xóa bước xem lại, không áp dụng vào phiếu khác. Guard snapshot nghiệp vụ hiện có vẫn kiểm lúc chốt.

## Kiểm chứng

- `npm run ui:check`: typecheck và production build đạt.
- Bộ kiểm tra phiếu nhập gồm31kiểm tra: domain về trạng thái/lượng/giá/nhận/chốt thiếu và hai kiểm tra setup Vue với router sống. Regression mới kiểm giá đã xem khác draft sửa phía sau, xác nhận lặp, đổi bộ lọc và đổi mã phiếu.
- Lượt đầu regression mới sai kỳ vọng định dạng giá (`12000` so với dạng chuẩn `12000.0000`); đã sửa kỳ vọng theo contract, không đổi quy tắc giá.
- SHA256 và kích thước ảnh ở [manifest](assets/purchase-complete-20261208/manifest.json). Ảnh nguồn là Chrome render HTML xuất từ MCP Stitch; MCP hiện không có screenshot asset cho bảy frame.

Các thao tác là state minh họa trong phiên, không ghi tồn/giá/quỹ thực tế. Nghiệm thu100% mọi trạng thái/frame và giảm chuyển động trực tiếp vẫn để mở; không nâng tick tổng từ việc có source. Không làm Dark/mobile, không sửa backend hoặc backup SQL. WIP sản phẩm/quỹ và WIP ngoài phạm vi giữ nguyên.
