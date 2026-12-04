# Ba ảnh demo CRM văn phòng

Ngày 04/12/2026. Tạo bằng built-in `image_gen`, theo hướng **sáng, tinh gọn, xanh trầm** đã chọn. Đây là concept desktop để người dùng đánh giá hình ảnh, chưa phải UI được code hoặc thiết kế đã phê duyệt. Mọi số liệu/tài khoản/chứng từ là mẫu minh họa, không lấy từ database.

## 1. Tổng quan quản lý

Dải số tổng gọn, biểu đồ doanh thu, liên kết hàng chờ duyệt và bảng theo sạp. Bộ lọc sạp ở trong trang.

![Tổng quan quản lý](01-tong-quan.png)

## 2. Tồn kho

Bảng dữ liệu là vùng làm việc chính; phân biệt lượng khả dụng, tạm giữ và đang chuyển, cùng toolbar lọc và mở lịch sử.

![Tồn kho](02-ton-kho.png)

## 3. Duyệt kiểm kê

Số liệu và bằng chứng chỉ đọc ở bên trái, vùng quyết định của quản lý bên phải. Không có nhập số cân hoặc upload tác nghiệp tại sạp.

![Duyệt kiểm kê](03-duyet-kiem-ke.png)

## Phạm vi review

Đánh giá tổng thể về màu, typography, mật độ, cấu trúc màn và cảm giác chuyên nghiệp. Đây là ba màn riêng cùng một hướng thiết kế, không phải ba theme khác nhau. Các ảnh là raster tĩnh 1568×1003; chưa kiểm responsive, state hoặc tương tác thực tế.

Copy, icon và chi tiết control sẽ được đối chiếu với source khi làm bộ mẫu RW01. Dòng file PDF trong concept kiểm kê chỉ minh họa cách bố trí bằng chứng, không bổ sung yêu cầu định dạng/upload mới; dùng định dạng được ứng dụng hỗ trợ khi triển khai. Ảnh không thay baseline hiện hành, kiểm quyền hay nghiệm thu nghiệp vụ.

[Prompt đầy đủ](prompts.json), [manifest kích thước/SHA-256 và giới hạn](manifest.json), [bằng chứng](../../../evidence/CRM-ui-concepts-20261204.md). Checklist RW giữ **3/46**: chưa hoàn thành 5 mẫu, state và breakpoint của RW01.02; chưa khóa `DESIGN.md`.
