# Chi tiết phiếu nhập — yêu cầu UI mới

KH ngày07/12/2026 yêu cầu bỏ bung Dòng hàng khỏi ST-002, chuyển danh sách sản phẩm vào trang chi tiết. Route frontend `/purchase-plans/details/:code`, giữ active sidebar Kế hoạch & Phiếu nhập và nút về danh sách. Chọn đúng phiếu theo code, code không tồn tại/thiếu có trạng thái rõ ràng, không hiển thị phiếu mẫu khác thay thế.

Bảng full width sáu cột theo đúng thứ tự:

| Cột | Quy tắc |
|---|---|
| Tên sản phẩm | Tên và SKU từ dòng của đúng phiếu |
| Số lượng nhập | Kg ba số lẻ, có tổng cộng; caption phân biệt số dự kiến của phiếu mới tạo và số thực nhận của phiếu đã nhận |
| Nhà cung cấp | Nhà cung cấp của từng dòng, một phiếu có thể nhiều NCC |
| Giá nhập | Để trống theo yêu cầu, không giả0 hoặc suy từ cước vốn |
| Giá bán | Để trống theo yêu cầu, không suy từ cước bán |
| Ghi chú | Ghi chú dòng nếu có, còn lại trống |

Thông tin phiếu gồm mã, sạp nhận, tham chiếu giao/kế hoạch và một trong hai trạng thái Mới tạo/Đã nhận hàng. Các ô giá hiện tại là hiển thị trống, chưa thêm luồng nhập/chốt/sửa giá. Trang chỉ đọc fixture, không xử lý lệnh Đóng thiếu dù link cũ giữ action trong query; workflow ghi vẫn chưa triển khai ở vòng UI này. Không dùng source này để chứng nhận toàn frame ST-010/close-short hoặc ghi nhiều NCC trên backend đã hoàn thành.
