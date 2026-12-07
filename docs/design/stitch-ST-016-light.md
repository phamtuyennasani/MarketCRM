# ST-016 Sáng · ADM02 Quản lý Nhân viên

Nguồn [Stitch project12100456644064816762](https://stitch.google.com/projects/12100456644064816762): Sáng node_18111355230430897674, Tối node_2187474737269589353, desktop1280×1024. HTML MCP nguyên bản35761bytes/SHA256 29e0b7b8111b06ac068a6cde2f078acd4317f48a61b9b08a3835e1db683ef8bc đã render/xem trong browser. [41 vùng nguồn](../evidence/ST-016-source-20261207.json) là mốc đối chiếu, không phải bằng chứng implementation đạt100%.

## Bố cục nguồn

Đây là màn **Sửa tài khoản & Đổi sạp**, không phải bảng danh bạ hoặc màn tạo tài khoản QA23. Shell sidebar240/topbar56, nhóm Quản trị mở, Nhân viên được chọn. Mainpadding24/gap16, H1 Jakarta70024/30 và mô tả BeVietnam13/18, nút trở về Tạo tài khoản40 bên phải. Grid12track: form7 bên trái và lịch sử5 bên phải. Tại1280, form572×444 từ264,166; lịch sử404×174 từ852,166.

Form tên Thông tin tài khoản, sáu trường theo grid2cột: Họ tên, Email, Tên đăng nhập, Mật khẩu mới, Trạng thái và Sạp mới. Field58/control40, gap12. Các trường mono dùng SourceCodePro50012/16. Vai trò là nhiều checkbox chip24px, tiếp theo ghi chú đổi sạp tối đa1000 và footer Hủy/Lưu thay đổi & Thu hồi phiên cũ40px. Vai trò/sạp chọn danh mục có tìm kiếm, phân trang, keyboard/Escape; không tải toàn bộ danh mục. Chip thêm vai trò nhỏ nằm cùng dòng các lựa chọn.

Lịch sử hiển thị sạp cũ→mới hoặc Khởi tạo, thời điểm/người thực hiện/ghi chú; hai dòng mỗi trang khi có nhiều lịch sử. Bản mẫu có nhãn tên ngắn trên H1 nhưng tên đầy đủ trong ô nhập, sạp mới và ghi chú đang chỉnh. Khi dùng dữ liệu thật, H1 giữ đúng tên bản ghi hiện hành và form giữ bản nhập riêng; không sáng tạo nickname hoặc lịch sử vai trò không có nguồn.

Desktop dùng toàn bộ chiều rộng khả dụng, không max-width1280. Tên, form, ghi chú và nhãn lịch sử được ưu tiên giãn; username/password/trạng thái/ngày/nút có giới hạn hợp lý. Giữ tỷ lệ7/5 và khoảng đệm; nội dung dài wrap hoặc cuộn cục bộ trong control, không làm tràn document. Chưa triển khai hoặc QA mobile CRM. Bản Tối và nghiệm thu whole-frame100% có gate riêng.

## Contract backend

Global identity.manage quản lý toàn bộ tài khoản/role/sạp, kể cả0phân công và sạp inactive. Danh mục sạp dùng endpoint toàn cục riêng, không dùng lookup chỉ các sạp actor được giao. Trạng thái tài khoản, role_ids và site_ids là giá trị thật; không thêm phone/chức vụ hoặc cờ role active.

Native PUT Office user giữ nguyên quyền, version, idempotency, transaction và audit. Staff/leader luôn cần một sạp khi sửa tài khoản active, kể cả kèm Admin. Custom role có quyền tác nghiệp sạp chỉ bị ràng buộc một sạp nếu không có identity.manage. Tài khoản inactive hiện có giữ được ngoại lệ0/nhiều phân công; không tự xóa các ID khi đổi vai trò/trạng thái. Phân công inactive cũ được giữ, phân công staff mới cần sạp active, không cần READY. Tạo tài khoản thuộc QA23, không mở form tạo ở màn này.

Email bắt buộc lowercase; username tùy chọn, để trống khi sửa thì không gửi để giữ giá trị cũ. Mật khẩu mới tùy chọn12–255, frontend không trim/prefill/tự hash; trống thì omit, backend vẫn hash khi lưu. Danh sách role/site gửi đầy đủ, ghi chú tùy chọn và version bắt buộc. Khi đổi sạp lưu lịch sử IDs cũ/mới, actor/time/note. Khóa/đổi mật khẩu/giảm role hoặc site thu hồi auth theo native; sửa tên/email đơn thuần không tự áp thêm tác động thu hồi.

POST prepare chỉ đọc nhận native fields ở top-level để giữ đúng miễn trim password của middleware. Chuẩn hóa/sắp xếp IDs bằng Laravel, tính native input hash và trả proof mã hóa có xác thực. Journal chỉ chứa body bỏ password, cờ có password, key và proof opaque; không lưu plaintext password hoặc native hash dẫn xuất từ password. Tra cứu POST chỉ đọc gửi key/proof trong body, tránh proof chứa credential mã hóa trên URL. Backend giải mã trong memory, so hash claim và projection audit an toàn, trả ACK7 gốc với site_id globalnull và site_ids/single_site_required nguyên bản.

Audit native đã che email, không lưu password hoặc single_site_required; không thể tuyên bố phục dựng toàn input/bool từ audit. Proof mã hóa ràng buộc input đã chuẩn bị với claim; bool gốc lấy từ native result có type, không suy lại theo role hiện tại. Không thay ACK gốc bằng dữ liệu tài khoản đã sửa sau đó. Quyền hiện tại kiểm lại trước mọi kết quả.

Unknown khóa chỉnh sửa/chuyển ngữ cảnh, tra cứu trước retry;202 không ghi.404 chỉ mở retry chủ động cùng key/body sau prepare lại. Nếu mất password trong memory sau reload, cần nhập lại đúng password đã gửi. Prepare lại kèm proof cũ trong header, backend so full native hash và chỉ trả lại cùng proof khi khớp; sai password/nội dung không phát sinh writer. Không tự tạo key mới hoặc tự writer khi reload. Lỗi version giữ input, cho tải lại/Hủy; validation một toast tiếng Việt/focus. Các dữ liệu nhạy cảm không xuất hiện trong lỗi hoặc kết quả recovery.

401/403/419 che toàn bộ ngữ cảnh cũ và hủy/invalidate mọi request đọc, prepare và lookup đang chờ. Bản nhập chưa gửi cùng baseline được xóa để nút Thử lại có thể tải lại quyền/dữ liệu, không bị chặn bởi form/Hủy đã ẩn. Yêu cầu native đã có journal vẫn giữ nguyên, chuyển unknown; ACK đến muộn sau khi mất quyền không được xóa journal hoặc hiển thị lại dữ liệu. Chỉ thao tác tra cứu/lưu tiếp sau bước khôi phục quyền chủ động; không tự suy lệnh native đang bay đã rollback.

Lịch sử dùng đúng IDs/actor/time/note đã lưu, nhãn sạp giải từ danh mục hiện hành; không suy vai trò lịch sử từ vai trò hiện tại. Tên/ID bị thiếu dùng fallback trung tính thay vì bịa dữ liệu. Kiểm snapshot nhất quán và fresh ACL trên primary; guard20.000 là giới hạn truy vấn, không phải chứng nhận quy mô production.
