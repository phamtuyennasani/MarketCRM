# Sửa lưu hồ sơ và xác nhận mật khẩu

Phát hiện trong kiểm tra UI14 ngày04/12/2026, tách khỏi thay đổi trình bày.

## Hai lỗi trước sửa

1. Form profile truyền `User.id` dạng chuỗi tới `ProfileValidationRules::profileRules(?int)`/`emailRules(?int)`, gây TypeError trước khi kiểm tra/lưu. Native POST Livewire nhận419 theo error handler hiện hành, log server ghi TypeError và UI không báo lưu thành công. Đây là lỗi kiểu ID trong source cũ, không phải lỗi CSS.
2. Form confirm-password gọi `passkey-verify` khi passkey đang tắt. Component vẫn dựng URL `passkey.confirm-options` không tồn tại, trả500. AuthUiTest đã tái hiện route view thất bại, trong khi reset-password và các fallback lỗi đạt.

Đổi hai tham số validator thành `?string`, khớp ID tài khoản hiện hành; vẫn ignore đúng tài khoản đang sửa và kiểm unique với tài khoản khác. Bọc cả assets và markup passkey-verify bằng `Features::canManagePasskeys()`, không bật feature/đăng ký công khai hoặc thêm route giả. Nhánh tính năng được bật giữ markup và command cũ; chưa kiểm thiết bị WebAuthn vì cấu hình CRM đang tắt tính năng này.

## Bằng chứng

- [Toàn bộ lượt feature và kết quả cuối](assets/crm-auth-account-guards-tests-20261204.json):5 test/57 assertions đạt, không failure/error/skipped ở kết quả cuối. Giữ lượt trước sửa có RouteNotFoundException.
- ProfileUpdateTest: tài khoản ID chuỗi sửa tên và giữ email của chính mình; email đã thuộc người khác vẫn bị từ chối và không sửa hai tài khoản.
- AuthUiTest: giữ token/email sau lỗi xác nhận mật khẩu mới rồi reset thành công; route security yêu cầu xác nhận, mật khẩu sai bị chặn, đúng cho tiếp tục và JSON status false→true; các tính năng tùy chọn vẫn tắt. HTTP403/404/500/503 giữ mã và HTML không cần Vite/Livewire.
- Pint, PHPStan trait và diff-check đạt. Test dùng database/phiên riêng. Native ma trận tiếp tục ở UI14, không coi bản sửa này là nghiệm thu toàn bộ UI14.

Database ứng dụng nguồn không thay đổi; không backup SQL. Không thay schema, dữ liệu, guard, quyền, rate limit hay policy.
