# UI14 — Công việc, tài khoản và xác thực

Ngày04/12/2026, tiếp tục từ UI13 `b1f3a41` và bản sửa hồ sơ/xác nhận mật khẩu riêng 9daafda.

Đồng bộ10 Blade: hộp thư/detail/preferences, layout cài đặt/profile/appearance/security/header, reset-password và confirm-password. Hộp thư dùng trạng thái chưa đọc và vùng nội dung có thể ngắt dòng. Cài đặt có ba mục Thông tin tài khoản/Giao diện/Bảo mật; nội dung nhập gọn520px bên trong vùng làm việc toàn chiều rộng. Form reset/confirm dùng khung đăng nhập420px, minh họa quầy chợ đang dùng và nội dung tiếng Việt; khóa nút khi đang gửi và khôi phục khi quay lại trang. Các hook, dữ liệu command và PHP của single-file component giữ nguyên; bổ sung nhãn nút xóa passkey ở nhánh conditional, không bật tính năng.

## Kiểm tra thực chạy

- [JUnit tổng hợp và toàn bộ lượt thử](assets/crm-ui-accounts-tests-20261204.json):44 ca cuối/550 assertions, không error/failure/skipped. Bao gồm37 ca hộp thư/auth hiện có,5 ca AuthUiTest/ProfileUpdateTest bảo vệ hồ sơ, broker context, confirm-password/JSON status và fallback lỗi không phụ thuộc assets; ca browser công khai CostsReportsInbox giữ nguyên nghiệp vụ và ma trận riêng.
- Native ma trận: đăng nhập sai/đúng, đổi tên hồ sơ, đọc thông báo rồi lọc chưa đọc rỗng, tắt nhóm nhận push và lưu, nhập sai/đúng mật khẩu xác nhận, gửi liên kết khôi phục, nhập mật khẩu mới không khớp rồi đặt lại thành công và dùng mật khẩu mới đăng nhập. Hộp thư/preferences không thay stock_events hoặc audit_logs; feature hiện có kiểm thêm request_results/quyền và watermark. Mailer=array trên sandbox, không gửi thư thật.
-404 là route thiếu thực;403 sau thu hồi role trên tài khoản thử;500 từ route abort chỉ có ở router private;503 qua maintenance trong storage riêng, luôn up trong finally. AuthUiTest kiểm mã HTTP403/404/500/503 và HTML không tải Vite/Livewire. Không thêm dependency assets vào fallback.
- [49 ảnh ma trận](assets/crm-ui-accounts-20261204/screens.json): sáng1440×900/tối390×844, bổ sung320×640,768×1024,1280×720,1024×768,2560×1440. Trạng thái hợp lệ/lỗi/đã lưu/đã gửi; mọi ảnh đạt `scrollWidth <= clientWidth`. Đã xem bố cục profile mobile và preferences desktop.
- Lượt đầu harness gọi helper không kế thừa, đã sửa riêng harness. Lượt tiếp theo phát hiện lỗi ID hồ sơ và route passkey thật; bản sửa và regression tách [bằng chứng riêng](AUTH-account-guards-20261204.md). JSON giữ cả lượt cũ. Lượt sau dừng ở selector trỏ ô email không có lỗi trong khi lỗi mật khẩu đã hiện; sửa selector đúng field, không bỏ assertion lưu/reset. Lượt tiếp theo hoàn tất reset nhưng dừng khi WebDriver hiểu key metric error như lỗi giao thức; đổi tên metric thành errorCode rồi chạy lại.
- Build staging/manifest cuối, Pint, PHPStan vùng settings và trait, hook155 view/diff-check và22 cặp màu đạt. UI14 đạt local; UI15–UI16, CI/production còn chờ.

## Các nhánh đang tắt

`config/fortify.php` chỉ bật resetPasswords. GET/POST register không được cung cấp; view register và các layout auth simple/card/split còn là template, không mở route mới. Email verification, two-factor authentication và passkeys đang tắt; verify-email/two-factor-challenge, setup modal, recovery-codes và passkey components giữ conditional hiện có. Không tạo tài khoản công khai, QR/secret/recovery code để chụp ảnh. `/user/confirmed-password-status` vẫn JSON hỗ trợ, đã kiểm false→true sau xác nhận.10 route màn hình UI14 và1 endpoint hỗ trợ được đối chiếu.

Database nguồn không thay đổi; chỉ dữ liệu/phiên/storage thử riêng, không backup SQL.
