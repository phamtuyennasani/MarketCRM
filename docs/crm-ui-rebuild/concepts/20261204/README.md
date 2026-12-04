# Ba ảnh demo CRM văn phòng

Ngày 04/12/2026. Tạo bằng built-in `image_gen`, theo hướng **sáng, tinh gọn, xanh trầm** đã chọn. Đây là concept desktop để người dùng đánh giá hình ảnh, chưa phải UI được code hoặc thiết kế đã phê duyệt. Mọi số liệu/tài khoản/chứng từ là mẫu minh họa, không lấy từ database.

## 1. Tổng quan quản lý

Dải số tổng gọn, biểu đồ doanh thu, liên kết hàng chờ duyệt và bảng theo sạp. Bộ lọc sạp ở trong trang.

![Tổng quan quản lý](01-tong-quan.png)

## 2. Tồn kho

Bản v2 theo phản hồi người dùng: mỗi sản phẩm tại một sạp chỉ hiện một dòng tổng. Ví dụ Bắp cải ở Sạp A có hai lô 100 kg thì danh sách hiện **Tồn 200 kg**; bấm “Chi tiết” mới xem các lô và lịch sử. Bán được/tạm giữ vẫn là các lượng riêng để đối chiếu, không làm tách dòng.

![Tồn kho gộp theo sản phẩm tại sạp](02-ton-kho-v2.png)

[Ảnh v1 theo lô, chỉ giữ làm lịch sử](02-ton-kho.png); [prompt chỉnh ảnh v2](02-ton-kho-v2.prompt.json). Chưa sửa hành vi danh sách của ứng dụng đang chạy.

## 3. Duyệt kiểm kê

Số liệu và bằng chứng chỉ đọc ở bên trái, vùng quyết định của quản lý bên phải. Không có nhập số cân hoặc upload tác nghiệp tại sạp.

![Duyệt kiểm kê](03-duyet-kiem-ke.png)

## Phạm vi review

Đánh giá tổng thể về màu, typography, mật độ, cấu trúc màn và cảm giác chuyên nghiệp. Đây là ba màn riêng cùng một hướng thiết kế, không phải ba theme khác nhau. Các ảnh là raster tĩnh 1568×1003; chưa kiểm responsive, state hoặc tương tác thực tế.

Copy, icon và chi tiết control sẽ được đối chiếu với source khi làm bộ mẫu RW01. Dòng file PDF trong concept kiểm kê chỉ minh họa cách bố trí bằng chứng, không bổ sung yêu cầu định dạng/upload mới; dùng định dạng được ứng dụng hỗ trợ khi triển khai. Ảnh không thay baseline hiện hành, kiểm quyền hay nghiệm thu nghiệp vụ.

[Prompt đầy đủ](prompts.json), [manifest kích thước/SHA-256 và giới hạn](manifest.json), [bằng chứng](../../../evidence/CRM-ui-concepts-20261204.md). Checklist RW giữ **3/46**: chưa hoàn thành 5 mẫu, state và breakpoint của RW01.02; chưa khóa `DESIGN.md`.
