# Giao diện quên mật khẩu, 04/12/2026

## Kết quả

Màn `/forgot-password` chuyển từ layout auth mẫu sang `layouts/auth/market.blade.php`, đồng bộ với đăng nhập tại checkpoint `e22a61c`: form420px, nền sáng và xanh sage, minh họa quầy chợ lớn có alpha, theme tối và chế độ điện thoại ưu tiên form. Không thêm ảnh hay dependency mới.

Giao diện có biểu tượng chìa khóa, nhãn **Email tài khoản**, nút **Gửi liên kết**, liên kết **Quay lại đăng nhập** và hướng dẫn khi không truy cập được email. Ô email giữ giá trị khi có lỗi, có autocomplete/inputmode phù hợp. Nút có trạng thái đang gửi, tạm khóa khi submit và mở lại khi quay về bằng trình duyệt. Thông báo thành công có `role=status`/`aria-live=polite`, nhắc kiểm tra thư rác.

Giữ `POST password.email`, field `email`, CSRF và selector `data-test=email-password-reset-link-button`. Không sửa controller/broker hoặc quy tắc xác thực. Bổ sung `lang/vi/passwords.php` để các thông báo gửi liên kết, email không tồn tại, chờ gửi lại và token/mật khẩu dùng tiếng Việt. Nhãn vùng form trong layout lấy từ tiêu đề từng màn, thay vì luôn ghi đăng nhập.

## Kiểm tra thực chạy

- `npm run build`: PASS, Node26.13.1. Cảnh báo `fontaine` tùy chọn đã có trước đó, build exit0.
- `vendor/bin/pint --test lang/vi/passwords.php resources/views/pages/auth/forgot-password.blade.php resources/views/layouts/auth/market.blade.php`: PASS.
- Native WebDriver với Chrome Headless Shell/ChromeDriver153: **7 viewport**320×640,390×844,768×1024,1024×768,1280×720,1440×900,2560×1440. Không tràn ngang; form không vượt420px; nút cao52px nằm trong viewport đầu; laptop/desktop không cần cuộn dọc. Đã xem ảnh sáng/tối và điện thoại.
- **8 kiểm tra tương tác**: chặn email sai định dạng trên trình duyệt; Tab từ email tới nút gửi; giữ email khi lỗi; thông báo email không tồn tại tiếng Việt; POST gửi liên kết thành công; chặn gửi lại trong thời gian chờ; quay lại đăng nhập; đi từ đăng nhập sang quên mật khẩu.
- Sau POST hợp lệ, xác minh có đúng1 token trong fixture. Lượt thử gửi lại nhận thông báo chờ và không tạo thêm token.

[Kết quả đo và tương tác](assets/forgot-password-20261204/checks.json). Ảnh [desktop](assets/forgot-password-20261204/desktop.png), [điện thoại](assets/forgot-password-20261204/mobile.png), [theme tối](assets/forgot-password-20261204/desktop-dark.png), [thành công](assets/forgot-password-20261204/success.png), [email không tồn tại](assets/forgot-password-20261204/email-error.png), [gửi lại quá nhanh](assets/forgot-password-20261204/throttled.png).

## Môi trường và dữ liệu

Runner dùng SQLite file tạm riêng, fixture tối thiểu `users`/`password_reset_tokens`, session/cache/storage riêng, chỉ email `example.test`. Mailer `array` xử lý thông báo trong bộ nhớ; **không gửi email thực tế**. Sau kiểm tra đã dừng HTTP/driver do runner tạo và xóa file SQLite. Cấu hình kết nối MySQL ứng dụng không được sử dụng.

Đây là xác minh giao diện và tuyến Fortify local trên fixture, không phải lần chạy lại bộ MySQL118 bảng hoặc kiểm chứng giao thư production. Database ứng dụng không thay đổi schema/dữ liệu, không cần backup SQL. Checklist B03.02 bổ sung bằng chứng, tổng210/278 giữ nguyên.
