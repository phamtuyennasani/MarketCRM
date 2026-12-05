# UI-AUTH — Laravel Inertia Vue, 05/12/2026

Kiểm chứng working diff từ `94c20d0794d64aec9ba7cc8125b358fc39889b00`. Hoàn thành UI-AUTH01–04; giữ B210/278, RW13/46, Flutter0/68 và ALIGN8/8. Đây là giao diện xác thực mới; chưa triển khai dashboard hoặc module quản lý CRM.

## Giao diện và runtime

- Laravel adapter `inertiajs/inertia-laravel` v3.8.0; Vue3.5.47, `@inertiajs/vue3`3.11.0, Vite8.4.1 và TypeScript6.0.3. Lockfile Composer/npm được lưu; không nâng các package backend hiện có.
- Dựng lại login theo bố cục màn iPad trong [Stitch](https://stitch.google.com/projects/12100456644064816762): ảnh chợ bên trái, form bên phải, nền sáng/xanh trầm và theme tối. Asset ảnh WebP250.380 byte được tạo riêng; font Be Vietnam Pro tự phục vụ từ build. Quên mật khẩu/đặt lại mật khẩu dùng cùng layout; điện thoại thu gọn thành một cột. Không thêm POS, kỳ/ca hoặc sinh trắc học vào CRM.
- Root Blade chỉ nạp Inertia; Laravel sở hữu route/controller, Vue dùng `useForm`, validation và flash. Không khôi phục Livewire/Flux/Fortify hoặc UI cũ, không thêm UI kit/router/store riêng.
- `/login`, `/forgot-password`, `/reset-password/{token}` và các POST tương ứng; `/` xác nhận phiên, POST `/logout` đăng xuất. Session `web`/CSRF, username chuẩn hóa, remember, kiểm active/2FA giữ theo Office. Không cấp PAT/AuthDevice cho web.
- Laravel password broker gửi liên kết email, giới hạn yêu cầu, phản hồi chung cho tài khoản tồn tại/không tồn tại/khóa; lỗi mail chỉ log loại exception. Reset mật khẩu tối thiểu12/tối đa255 ký tự, có xác nhận; token dùng một lần và lưu qua User model để thu hồi session/token/device cũ. Không tự đăng nhập sau reset.
- Trang auth và redirect dùng `Cache-Control: private, no-store`, `Referrer-Policy: no-referrer`. Hết phiên419/giới hạn429 có thông báo tiếng Việt; redirect lỗi chỉ trở về cùng origin hoặc route nội bộ. Office/mobile tiếp tục JSON và guard riêng.

## Kiểm tra đã chạy

| Phạm vi | Kết quả |
|---|---|
| `npm run check` trong backend | Vue TypeScript đạt, production build đạt; CSS10,57kB, entry JS199,15kB (gzip66,95kB), các page tách chunk |
| Composer validate/platform qua `scripts/php.sh` | Đạt trên PHP8.4.27 |
| PHPStan toàn bộ cấu hình level7 | 0 lỗi |
| Pint toàn bộ source | Đạt |
| `scripts/check-openapi.php` | Mobile210/210, Office177/177; cấu trúc/ref/route đạt, database access bị chặn trong kiểm tra |
| Web auth mới | 10/10,207 assertions |
| OfficeSpaApiTest hồi quy | 7/7,309 assertions |
| Identity AuthenticationTest hồi quy | 17/17,103 assertions |
| Tổng lượt cuối | **34/34,619 assertions**,0 lỗi/failure/skipped |
| Workflow YAML | Parse đạt; thêm job npm ci/typecheck/build, giữ chỉ `workflow_dispatch` |

Các test chạy PHP8.4.27 trên MySQL9.6.0 native FK ON, schema đầy đủ trong database test biệt lập `crm96_b14_commands_test`, cổng13316. Launcher private chỉ cung cấp credential test; không sửa `.env*`. Lệnh PHPUnit gồm ba file `tests/Feature/Core/Web/InertiaAuthenticationTest.php`, `tests/Feature/Core/Office/OfficeSpaApiTest.php`, `tests/Feature/Core/Identity/AuthenticationTest.php`, cùng `--log-junit=storage/logs/inertia-auth-20261205-junit.xml`. [Kết quả từng ca đã loại đường dẫn máy](UI-AUTH-inertia-vue-20261205-results.json) lưu checksum JUnit.

Lượt đầu bị chặn vì instance test cấu hình cổng13306 chưa chạy, chưa tới assertions; chuyển sang sandbox test13316 có sẵn. Lượt siết assertions phát hiện redirect419/429 thiếu no-store do tạo ngoài middleware Inertia; đã sửa bootstrap và lượt cuối34/619 đạt, gồm chặn external Referer. Lệnh Composer trực tiếp ban đầu dùng launcher PHP8.5 nên platform check không đạt; chạy lại đúng helper PHP8.4 đạt. Build đầu lỗi resolve URL ảnh tuyệt đối; cấu hình Vue `transformAssetUrls.includeAbsolute=false` đã sửa và build/browser đạt.

## Kiểm tra giao diện thực

Mở bản build local bằng Chrome qua giao diện máy: login sáng/tối và chuyển theme, link quên mật khẩu/đăng nhập, trang reset với email/token minh họa; icon hiện/ẩn mật khẩu, checkbox remember, Tab từ username qua link quên mật khẩu tới password, native required validation khi submit form trống. Form trống bị trình duyệt chặn trước request. Đã xem login trên desktop và khung iPad768×1024,1024×768; login/quên mật khẩu trên điện thoại440×956; không thấy tràn ngang hoặc che nút chính. Console panel hiện0 messages/no errors khi kiểm; không thực thi JavaScript trong DevTools. Đây là kiểm thủ công, không có bộ browser automation hoặc ảnh nghiệm thu lưu trong repository.

Preview dùng file session, array cache và tắt Debugbar; không nhập credential hoặc gửi yêu cầu reset tài khoản thật. Backend test kiểm trạng thái lỗi/confirmation, CSRF thật, reset/revocation và token hết hạn; thao tác end-to-end trên browser với tài khoản thật và SMTP thật chưa chạy. Notification fake kiểm token broker và URL email, không chứng minh thư đã tới hộp thư. Production cần SMTP/APP_URL/cookie/HTTPS cùng kiểm deploy riêng; chưa chạy CI remote hoặc toàn bộ regression nghiệp vụ trong mốc này.

## Database và lưu mốc

Không chạy migration, seed hoặc mutation vào database ứng dụng nguồn. Chỉ database kiểm thử biệt lập có fixture; preview tạo file session và dùng array cache. Database nguồn không thay đổi, bỏ qua backup SQL và dọn backup cũ theo Agent.md. README/kiến trúc/đặc tả/checklist/tiến độ cập nhật cho runtime mới; yêu cầu vẽ trên Stitch không được thêm vào plan.
