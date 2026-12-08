# Thông báo CRM theo Stitch MCP

Ngày 08/12/2026. Đọc mới danh sách màn, metadata và HTML qua Stitch MCP. [Manifest11nguồn raw SHA256](stitch-source/notifications-20261208.manifest.json). ST-038 là bộ trạng thái hệ thống riêng, chưa thuộc mốc này. ST-035 và ST-071 dùng cùng bố cục8checkbox; các màn khác dựng component riêng theo nội dung nguồn.

| Màn | URL | Component |
| --- | --- | --- |
| ST-034 · Hộp thư | `/notifications` | NotificationInbox |
| ST-072 · Hộp thư và chi tiết mở | `/notifications/details?id=…` | NotificationInbox, bố cục5/7 |
| ST-035/071 · Tùy chọn push | `/notifications/preferences`, `/notifications/preferences/preview` | NotificationPreferences |
| ST-036 · Trạng thái gửi hệ thống | `/broadcasts` | NotificationDelivery |
| ST-037 · Kết nối và trống thông báo | `/notifications/status` | NotificationConnection |
| ST-066 · Danh sách thông báo tổng | `/broadcasts/list-preview` | BroadcastList |
| ST-067 · Soạn | `/broadcasts/create` | BroadcastCompose |
| ST-068 · Xem lại và gửi | `/broadcasts/review?request=…` | BroadcastReview |
| ST-069 · Chi tiết đã gửi | `/broadcasts/details?code=…` | BroadcastDetails |
| ST-070 · Cấu hình thông báo | `/notifications/status/admin` | NotificationStatus |

MCP đặt tên ST-036 là “NTF03 Thông báo tổng Admin”, nhưng nội dung main là “Trạng thái gửi thông báo hệ thống”. Giữ URL đã có, dựng theo nội dung main; danh sách/soạn/xem lại/chi tiết bản tin dùng ST-066–069. Sidebar có riêng Hộp thư, Push, Thông báo tổng, Lượt gửi và Cấu hình; route con giữ đúng mục cha active.

## Trạng thái và hành vi

- Hộp thư chỉ có thông báo của người đang xem và sạp trong quyền. Bộ lọc danh mục/sạp/đã đọc, tải thêm và ID chi tiết nằm trong URL. ID lạ/query array không mở thông báo khác. Mở chi tiết đánh dấu đọc ở frontend; đọc tất cả chụp mốc hiện tại trước khi áp dụng, không tự đọc các thông báo phát sinh sau mốc đó.
- Header dùng cùng nguồn hộp thư, số chưa đọc tính toàn bộ phạm vi; popover hiện tối đa5mục. Đánh dấu đọc không duyệt kiểm quỹ/kiểm kê hoặc thay trạng thái push. Link header giữ `id` khi mở chi tiết.
- Tám tùy chọn chỉ đổi push ứng dụng. Hộp thư và cập nhật web giữ độc lập. Lưu kiểm snapshot để không ghi đè thay đổi mới; lỗi giữ lựa chọn trên màn hình và có tải lại. Không gọi browser Notification API hoặc thay đăng ký push thật.
- Soạn văn bản thuần, Unicode3–160ký tự tiêu đề/3–4000nội dung; TTL nguyên1–168giờ. Chọn sạp/người bằng select có tìm kiếm và chip xóa; loại người đã nghỉ và ngoài quyền. Không có ước tính số nhận giả trước khi phát hành.
- Xem lại giữ nội dung/phạm vi đã chụp, kiểm lại quyền và người đang hoạt động trước khi áp dụng. Chặn bấm trùng. Bấm gửi mô phỏng phản hồi gián đoạn sau khi đã tạo dữ liệu phiên; chuyển trạng thái chưa rõ kết quả. Chỉ kiểm tra cùng mã yêu cầu, không cho soạn/gửi yêu cầu mới khi chưa xác định. Kiểm tra lại nhiều lần không tạo bản tin/hộp thư/lượt push trùng.
- Chi tiết đã gửi chỉ đọc, không sửa/xóa/thu hồi. Người nhận được chốt tại lúc phát hành; số đã đọc theo người/bản tin, số lượt push theo lần gửi nên có thể lớn hơn số người. Hết hạn push không xóa hộp thư. Push tắt vẫn tạo hộp thư.
- Gửi lại lỗi cấu hình phải xác nhận đúng snapshot; chỉ lượt lỗi cấu hình còn hạn trong quyền chuyển sang queued. Không gửi lại lỗi mạng/đã chấp nhận/hết hạn; không tự tăng “đã đọc” hoặc chứng minh thiết bị đã nhận. Không hiển thị secret hoặc đọc `.env`.
- ST-037 là bộ ví dụ trạng thái, không chẩn đoán kết nối thật. Nút kết nối lại đổi trạng thái minh họa, không xóa hộp thư đang có.

## Fixture và đối soát

Hộp thư12mục,3chưa đọc. Ba bản tin mẫu có48/14/5người nhận và31/14/5đã đọc. Snapshot push dùng chung86lượt:75nhà cung cấp chấp nhận,6đang chờ,3lỗi cấu hình,2lỗi mạng. Bản tin đầu có60lượt =51chấp nhận+6chờ+3lỗi. Gửi lại3lỗi cấu hình đổi tổng chờ thành9, giữ75chấp nhận/2lỗi mạng và số đã đọc. Những thống kê này lấy từ record, không phải số cố định trong template.

ST-036 nguồn cũ có84/86“đã nhận” và71lượt mở; không thể đồng thời khớp6queued+3configerror của frame mới ST-070 và trạng thái chi tiết ST-069. Triển khai dùng cùng86attempt thực trong fixture, giữ thuật ngữ chấp nhận/queued/lỗi và đọc riêng, không ép các số mâu thuẫn. Danh sách source có3dòng nhưng footer18; frontend hiện3/3 và chỉ bật phân trang khi có thêm bản tin.

Nguồn kiểm quỹ KQ-0512-03/KQ-0512-02 tồn tại trong fixture kiểm quỹ; link giữ đúng code/sạp và báo hồ sơ đã xử lý nếu cần. Phiếu kiểm kê KK-0512-03 chưa có trong fixture kỳ hiện tại: chi tiết thông báo báo rõ và khóa mở nguồn, không tự chọn một kỳ/phiếu khác. Đây là điểm còn thiếu dữ liệu mẫu để đối chiếu toàn luồng.

Các danh sách người nhận và quyền là fixture riêng của nhóm UI; chưa liên kết Admin employee/backend. State không tồn tại sau reload. Font Inter, desktop full width, select tìm kiếm/floating, checkbox/radio/input CSS riêng, focus và reduced-motion theo chuẩn CRM. [QA và giới hạn](../evidence/notifications-ui-20261208.md).
