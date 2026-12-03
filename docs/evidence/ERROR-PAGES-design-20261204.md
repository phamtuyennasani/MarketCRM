# Trang lỗi 404, 403, 500 và 503, 04/12/2026

## Kết quả

Thêm bốn view chuẩn tại `backend/resources/views/errors/`, dùng chung `layout.blade.php`. Laravel tự chọn view theo status; không sửa exception handler, route nghiệp vụ hoặc cấu hình debug. Thiết kế tiếp nối giao diện đăng nhập: xanh lá/sage, logo và minh họa quầy chợ đã có, chữ rõ ràng, nút bo góc nhẹ và bố cục thoáng. Desktop hiển thị ảnh bên cạnh thông báo, điện thoại ưu tiên mã lỗi và thao tác.

| Trang | Nội dung và thao tác |
|---|---|
| 404 | Không tìm thấy trang, hướng dẫn kiểm tra đường dẫn, nút về trang chủ |
| 403 | Chưa có quyền truy cập, hướng dẫn liên hệ quản trị viên, nút về trang chủ |
| 500 | Sự cố xử lý yêu cầu, hướng dẫn quay về trang chủ và cung cấp mã lỗi cho quản trị viên |
| 503 | Dịch vụ tạm thời chưa sẵn sàng, nút kiểm tra lại bằng GET về trang chủ |

Layout không dùng `@vite`, Flux, Livewire hoặc đọc phiên/người dùng/database để dựng trang. CSS trong HTML và font hệ thống giúp thông báo vẫn đọc được khi bundle frontend không sẵn sàng. Dùng lại component logo SVG sẵn có; ảnh không ảnh hưởng thao tác điều hướng nếu không tải được. Theme lấy lựa chọn `flux.appearance` khi có, nếu không dùng chế độ hệ thống; script theme không phải điều kiện để đọc trang hay bấm nút.

Các nút chỉ dẫn tới `/` bằng GET. Không tự động tải lại hoặc gửi lại POST. Không in nội dung exception, stack trace, đường dẫn server hay dữ liệu request. Thêm `noindex`; giữ nguyên HTTP status, header lỗi và JSON envelope hiện hành cho API/Accept JSON.

## Kiểm tra đã chạy

- `npm run build`: PASS, Node26.13.1; cảnh báo `fontaine` tùy chọn có sẵn, exit0.
- `vendor/bin/pint --test resources/views/errors`: PASS.
- WebDriver: **28 trường hợp**4 trang×7 viewport, từ320×640 tới2560×1440. Không tràn ngang; CTA luôn trong viewport đầu và cao50px; desktop/laptop hiển thị trọn viewport. Mỗi trang có đúng1 h1, ảnh tải được, bản điện thoại ẩn ảnh.
- Bốn trang đã kiểm tra lựa chọn dark lưu trong trình duyệt, điều hướng bằng Tab, nút GET an toàn. Tương phản nút sáng **7.36:1**. Nút về trang chủ chuyển khách chưa đăng nhập đến trang đăng nhập theo route hiện hành.
- HTML trả đúng403/404/500/503; API trả đúng `FORBIDDEN`, `NOT_FOUND`, `INTERNAL_SERVER_ERROR`, `SERVICE_UNAVAILABLE`, giữ `request_id`/message/details và không chuyển thành HTML. `Accept: application/json` trên đường dẫn web vẫn nhận JSON. Chuỗi exception thử không xuất hiện trong phản hồi.
- POST gặp500 nhận trang lỗi500 với liên kết GET về trang chủ, không có lệnh tự gửi lại.
- Chạy `artisan down --render=errors::503 --retry=120` **chỉ trong storage môi trường thử riêng**: prerender thành công, HTTP503 và `Retry-After:120` đạt; sau đó `artisan up` trên môi trường thử. Hash/trạng thái file bảo trì của workspace trước/sau giữ nguyên.

[Kết quả HTTP/API/bảo trì](assets/error-pages-20261204/http-checks.json), [28 kết quả bố cục](assets/error-pages-20261204/browser-checks.json).

Ảnh desktop: [404](assets/error-pages-20261204/404-desktop.png), [403](assets/error-pages-20261204/403-desktop.png), [500](assets/error-pages-20261204/500-desktop.png), [503](assets/error-pages-20261204/503-desktop.png). Ảnh điện thoại: [404](assets/error-pages-20261204/404-mobile.png), [403](assets/error-pages-20261204/403-mobile.png), [500](assets/error-pages-20261204/500-mobile.png), [503](assets/error-pages-20261204/503-mobile.png). Thư mục bằng chứng còn có laptop, điện thoại nhỏ và dark cho từng trang; đã xem trực tiếp ảnh desktop/mobile.

## Phạm vi xác minh

Runtime thử dùng `APP_DEBUG=false`, SQLite `:memory:`, session/cache file và storage tách riêng. Router thử tạo tình huống403/500/503 ngoài source ứng dụng;404 là đường dẫn thực sự không tồn tại. Không thêm route gây lỗi/preview vào ứng dụng. Chế độ debug phát triển vẫn giữ cách hiển thị exception của Laravel; view500 được kiểm trong chế độ không debug.

Không truy cập hoặc thay đổi database MySQL ứng dụng, không chạy migration/seed hoặc bật bảo trì trên CRM đang dùng. **Không cần backup SQL**. Checklist B03.05 cập nhật bằng chứng, tổng210/278 không đổi. Đây là xác minh local, chưa triển khai production.
