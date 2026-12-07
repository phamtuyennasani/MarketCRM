# Chi tiết phiếu nhập — yêu cầu UI mới

KH ngày07/12/2026 yêu cầu bỏ bung Dòng hàng khỏi ST-002, chuyển danh sách sản phẩm vào trang chi tiết. Route frontend `/purchase-plans/details/:code`, giữ active sidebar Kế hoạch & Phiếu nhập và nút về danh sách. Chọn đúng phiếu theo code, code không tồn tại/thiếu có trạng thái rõ ràng, không hiển thị phiếu mẫu khác thay thế.

Bảng full width sáu cột theo đúng thứ tự:

| Cột | Quy tắc |
|---|---|
| Tên sản phẩm | Tên và SKU từ dòng của đúng phiếu |
| Số lượng nhập | Kg ba số lẻ, có tổng cộng; caption phân biệt số dự kiến của phiếu mới tạo và số thực nhận của phiếu đã nhận |
| Nhà cung cấp | Nhà cung cấp của từng dòng, một phiếu có thể nhiều NCC |
| Giá vốn | Ban đầu trống; chỉ phiếu đã nhận được nhập/lưu, không suy từ cước vốn |
| Giá bán | Ban đầu trống; chỉ phiếu đã nhận được nhập/lưu, không suy từ cước bán |
| Ghi chú | Ghi chú dòng nếu có, còn lại trống |

Thông tin phiếu gồm mã, sạp nhận, tham chiếu giao/kế hoạch và một trong hai trạng thái Mới tạo/Đã nhận hàng.

## Thao tác KH chốt tiếp

| Trạng thái | Danh sách phiếu | Trong chi tiết |
|---|---|---|
| Mới tạo, chưa nhận | Xem chi tiết / Xóa phiếu có xác nhận | Thêm/sửa/xóa sản phẩm qua form sản phẩm, NCC, số lượng, ghi chú; giá để trống |
| Đã nhận, gồm nhận thiếu | Chỉ Xem chi tiết | Khóa sản phẩm/NCC/số lượng/ghi chú; chỉ nhập và lưu giá vốn/giá bán |

Không còn Sửa/Phát hành hoặc Đóng thiếu trong cột thao tác. Các hàm cập nhật phiên minh họa kiểm tra trạng thái trước mỗi lệnh, không chỉ ẩn nút; đã nhận một phần cũng khóa cả cấu trúc phiếu. Thêm/sửa dòng giữ nhiều NCC; xóa sản phẩm có xác nhận, phiếu rỗng có Thêm sản phẩm. Xóa phiếu cập nhật danh sách/KPI/phân trang.

Số lượng kg dương tối đa3lẻ (UI giới hạn9chữ số nguyên để lưu gram an toàn). Giá đồng/kg không âm, tối đa14chữ số nguyên/4lẻ, lưu chuỗi decimal; trống=null khác giá0. Giá được kiểm toàn bộ trước khi lưu, không cập nhật nửa phiếu nếu một ô lỗi hoặc danh sách dòng không còn khớp. Lưu giá giữ nguyên sản phẩm/NCC/số lượng/ghi chú/các cờ chốt cước. Form lỗi có một toast Việt, focus và viền lỗi; select sản phẩm/NCC có tìm kiếm.

Tất cả là trạng thái bộ nhớ phục vụ UI review; tải lại trang khôi phục fixture. Không gọi API hoặc ghi tồn/giá/database. Backend phải kiểm quyền và trạng thái thực tế khi nối sau; hạng mục không thay contract/writer native hoặc chứng nhận toàn frame ST-010/ghi nhiều NCC/close-short.
