# Giao diện đăng nhập cho người quản lý sạp chợ, 04/12/2026

## Sửa mô tả quyền truy cập hệ thống, 04/12/2026

Theo xác nhận của người dùng, CRM chỉ dành cho tài khoản được cấp quyền truy cập hệ thống. Footer trong layout auth chung đã đổi thành **“Chỉ tài khoản được cấp quyền mới có thể truy cập hệ thống.”** trên cả `/login` và `/forgot-password`. Hướng dẫn xin tài khoản tại đăng nhập đổi thành liên hệ quản trị viên để cấp quyền truy cập. Đây là điều chỉnh nội dung hiển thị; không sửa cơ chế xác thực/phân quyền hoặc database.

Pint kiểm tra hai file Blade đạt; kiểm tra source xác nhận hai câu mới và không còn mô tả cũ trong các view liên quan. Không chạy lại build/test chức năng cho thay đổi chỉ có chữ. Các ảnh ở phần dưới lưu bằng chứng của những checkpoint trước chỉnh nội dung này. Database không thay đổi, không backup SQL.

## Phạm vi và thiết kế

Màn `/login` trước đây dùng layout auth mẫu: logo giữa trang, form hẹp, màu trung tính và mô tả hệ thống nội bộ. Luồng hiện hành gồm username, mật khẩu, ghi nhớ đăng nhập và khôi phục mật khẩu; giữ nguyên thứ tự trường, tên field, route POST và selector `login-button`. Logo cửa hàng và font Instrument Sans đang có được giữ lại.

Thiết kế mới dùng layout riêng `layouts/auth/market.blade.php`, CSS giới hạn trong `.market-auth`, không thay bố cục các màn khôi phục mật khẩu/cài đặt/CRM. Desktop chia hai phần: giới thiệu công việc tại sạp và form. Điện thoại/tablet dọc ẩn phần minh họa, ưu tiên đăng nhập. Theo điều chỉnh của người dùng, bỏ mọi thuộc tính CSS `max-width` trên màn này; giữ media query theo chiều rộng màn hình.

Màu nhấn xanh lá `#286047`, nền nhạt `#edf2e9`, nút và ô nhập cao 52px. Có theme tối, focus bàn phím, trạng thái đang gửi/chặn bấm lặp và khôi phục nút khi quay lại bằng trình duyệt. Lỗi dưới ô nhập giữ username, xóa mật khẩu; thêm bản dịch `vi/auth.php` và nhãn hiện/ẩn mật khẩu.

## Kiểm tra đã chạy

- Build frontend: `npm run build` thành công với Node26.13.1. Cảnh báo `fontaine` tùy chọn có sẵn, không làm lỗi build.
- Feature `tests/Feature/Core/Bootstrap/AuthenticationTest.php`: **13 tests, 77 assertions**, không lỗi/failure/skip.
- Dusk `tests/Browser/Core/UsernameLoginTest.php`: **3 tests, 32 assertions**, không lỗi/failure/skip. Kiểm tra đăng nhập/logout, sai mật khẩu và tài khoản bị khóa bằng native WebDriver input/click.
- UI WebDriver: **7 kích thước từ320 đến2560px**, kiểm tra bố cục toàn chiều rộng, ảnh tải thành công, không tràn ngang, CTA cao ít nhất48px và xuất hiện trong viewport đầu; kiểm tra thứ tự Tab, hiện/ẩn mật khẩu, ghi nhớ đăng nhập, liên kết khôi phục và trạng thái sai thông tin.
- Đo tương phản nút trực tiếp từ style trình duyệt: sáng **7.36:1**, tối **9.38:1**. Kiểm tra không xuống dòng nội dung nút.
- Pint kiểm tra các file Blade/PHP được chỉnh sửa.

Kết quả UI và kích thước viewport thực tế trong [checks.json](assets/login-redesign-20261204/checks.json). Ảnh: [desktop](assets/login-redesign-20261204/desktop.png), [laptop](assets/login-redesign-20261204/laptop.png), [tablet](assets/login-redesign-20261204/tablet.png), [điện thoại](assets/login-redesign-20261204/mobile.png), [điện thoại nhỏ](assets/login-redesign-20261204/small-mobile.png), [theme tối](assets/login-redesign-20261204/desktop-dark.png), [lỗi đăng nhập](assets/login-redesign-20261204/invalid-login.png).

Môi trường kiểm tra dùng database và tài khoản MySQL thử riêng, có guard và kiểm tra tài khoản thử bị từ chối đọc `marketcrm_dev`. Không migrate/seed/ghi dữ liệu vào database ứng dụng; **không tạo backup SQL** cho hạng mục giao diện này. Các kết quả xác nhận local, không thay bằng chứng nghiệm thu B19 trước đó.

## Tài nguyên minh họa

Ảnh tạo bằng công cụ `image_gen` tích hợp, lưu bản dùng trong project tại `backend/public/images/auth/market-stall.webp`. Prompt gốc: minh họa gouache quầy chợ Việt Nam gọn gàng, mái hiên sọc xanh/trắng, giỏ rau củ, cân và sổ ghi chép; xanh lá/sage, nền sáng, không người, không chữ/logo/watermark. Bản chỉnh sửa yêu cầu xóa nền giấy, giữ nguyên quầy hàng và các chi tiết, tạo alpha trong suốt cả khoảng trống dưới mái hiên. Ảnh WebP giữ alpha; dùng `mix-blend-mode: multiply` ở theme sáng, alpha compositing ở theme tối để không lộ khung nền chữ nhật.

## Điều chỉnh kích thước theo ảnh phản hồi, 04/12/2026

Sau commit `6e2a438`, người dùng yêu cầu form nhỏ lại, minh họa lớn tương xứng và bỏ ba mục bên dưới ảnh. Trang vẫn dùng hết chiều rộng; riêng form và dòng quyền truy cập dùng `width: min(100%, 420px)` để vừa gọn trên desktop, vừa co theo điện thoại. Xóa toàn bộ markup/CSS của ba mục tính năng. Ảnh giữ asset trong suốt hiện hành, bỏ giới hạn chiều cao210/320px; `object-fit: contain` trong phần trống còn lại giúp ảnh tăng theo màn hình và không đè tiêu đề. Kích thước nội tại sửa đúng1200×800.

Kiểm tra sau điều chỉnh:

- Build và Pint cho layout Blade: PASS.
- WebDriver7 viewport từ320×640 tới2560×1440: PASS. Form desktop/tablet420px; điện thoại không tràn ngang. Desktop/laptop từ1024×768 và1280×720 trở lên nằm trọn viewport.
- Minh họa chiếm ít nhất65% chiều rộng phần giới thiệu trên desktop, giữ tỷ lệ; không còn `.market-auth-features` trong DOM.
- Tab username→password, hiện/ẩn mật khẩu, checkbox ghi nhớ và điều hướng khôi phục: PASS. Nút đăng nhập vẫn cao52px, không xuống dòng, hiển thị ngay trong viewport đầu.
- Theme sáng/tối và ảnh desktop/laptop/mobile đã xem trực tiếp. [Kết quả đo](assets/login-layout-20261204/checks.json), [desktop](assets/login-layout-20261204/desktop.png), [màn hình lớn](assets/login-layout-20261204/ultrawide.png), [laptop](assets/login-layout-20261204/laptop.png), [điện thoại](assets/login-layout-20261204/mobile.png), [theme tối](assets/login-layout-20261204/desktop-dark.png).

Runner giao diện dùng SQLite `:memory:`, session/cache file riêng và không gửi POST đăng nhập; không kết nối database MySQL ứng dụng. Không chạy lại các test xác thực13/3 ca ở phần trước vì lần này chỉ đổi CSS và bỏ nội dung trình bày. Database ứng dụng không thay đổi, không backup SQL.
