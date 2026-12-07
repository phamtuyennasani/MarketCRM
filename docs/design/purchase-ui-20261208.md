# Phiếu nhập — cập nhật UI theo KH ngày 08/12/2026

Nguồn đọc trực tiếp qua Stitch MCP: project `12100456644064816762`, ST-009 `node_7552872582893131139` và ST-010 `node_2878547557985552307` (1440×1024). Lưu HTML nguyên bản tại [Tạo phiếu](stitch-source/create-20261208.html) và [Chi tiết](stitch-source/detail-20261208.html). MCP hiện trả screenshot rỗng cho hai frame; ảnh đối chiếu lấy từ bản render HTML xuất bởi MCP, ghi rõ nguồn, không giả là screenshot API.

## Những điều chỉnh KH thay thế bản gốc

- Danh sách chín cột: **Mã phiếu | Ngày giao | Sạp nhận | Dự kiến (kg) | Thực nhận (kg) | Trạng thái | Chốt cước bán | Chốt cước vốn | Thao tác**. Ngày giao là trường ISO riêng, không dùng chuỗi mã lần giao để trình bày ngày. Fixture cũ bổ sung ngày mẫu theo ngày chứng từ; không phải dữ liệu backend.
- Select căn mũi tên về phải. Form tạo dùng danh sách nổi trên bảng cuộn, hỗ trợ tìm kiếm/phím/focus/đóng ngoài vùng và thu hồi listener khi rời màn.
- Form giữ card/header/chia trường/bảng/ghi chú/footer và bước xem lại theo ST-009. Nhà cung cấp chuyển xuống từng sản phẩm theo KH; một phiếu thuộc một sạp, có 1–200 dòng. Hai giá ban đầu trống, chỉ cập nhật sau nhận hàng. Ngày dùng Vue Datepicker đã có; mã phiếu mock tự chọn mã chưa tồn tại khi lưu, không tuyên bố backend có auto-number.
- Chi tiết giữ bốn card tiến độ của ST-010, thông tin phiếu và bảng sáu cột KH đã chốt. Card nhà cung cấp thay card FIFO vì fixture chưa có lô thật. Không dựng lịch sử nhận/lô giả. Panel đóng thiếu dựa form bên phải ST-010, ở desktop hẹp xếp dưới bảng để giữ cột dễ đọc.
- Inter cho chữ/số và full width theo yêu cầu hiện hành. Màn sáng desktop; không mở phạm vi mobile/tối.

## Trạng thái và thao tác

| Trạng thái | Danh sách | Chi tiết |
| --- | --- | --- |
| Nháp - Chưa áp dụng | Xem chi tiết, Xóa (xác nhận) | Thêm/sửa/xóa sản phẩm, NCC, số lượng, ghi chú dòng |
| Admin nhập trực tiếp | Chỉ xem chi tiết | Khóa sản phẩm/NCC/số lượng/ghi chú; sửa giá vốn và giá bán |
| Nhận thiếu … kg | Xem chi tiết, Đóng thiếu nếu chưa đóng | Khóa cấu trúc; sửa giá, lý do + căn cứ đóng thiếu |
| Chờ sạp nhận | Xem chi tiết, Xóa (xác nhận) | Thêm/sửa/xóa sản phẩm, NCC, số lượng, ghi chú dòng |
| Đã nhận đủ | Chỉ xem chi tiết | Khóa cấu trúc; sửa giá vốn và giá bán |

Sau đóng thiếu, giữ nhãn **Nhận thiếu … kg**, bổ sung **Đã đóng thiếu**, bỏ nút đóng. Không đổi dự kiến/thực nhận/chênh lệch/giá/cước, không sinh hao hụt hay nhận bù. KPI cần đóng chỉ đếm phiếu chưa đóng. Form lưu giá không bị reset bản nháp giá khi đóng thiếu.

## Phạm vi và kiểm chứng

Chỉ state phiên trong frontend, refresh khôi phục fixture. Tạo nháp/phát hành chỉ thêm phiếu mock, điều hướng sang đúng chi tiết và hiện ở danh sách. Không gọi backend/API, không ghi tồn/DB. Giá null khác 0, lượng nguyên gram; guard nằm cả ở hàm xử lý, không chỉ ẩn nút.

Build/typecheck và 24 test dữ liệu/router/render đạt. Browser và ảnh đối chiếu được cập nhật riêng sau lượt kiểm thực tế. Chỉ tick tiến độ source, chưa chứng nhận khớp 100% toàn frame hoặc workflow backend.

