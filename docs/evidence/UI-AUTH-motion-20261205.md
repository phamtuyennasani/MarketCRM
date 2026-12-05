# UI-AUTH05 — checkbox và chuyển động, 05/12/2026

Working diff từ `58aac4a62199edb1c15f01bcf5f13331bc886ed3`. Theo yêu cầu làm đẹp checkbox và hiệu ứng khi vào CRM; áp dụng trước cho các trang auth hiện có, không tự triển khai các module quản lý chưa được giao.

## Kết quả

- `FormCheckbox.vue` giữ input checkbox native và `v-model` boolean; label44px, ô20px bo6px, dấu tick Phosphor, hover/pressed/checked/focus/disabled. Sáng và tối có màu viền/fill riêng; forced colors khôi phục input native, không dựa riêng vào màu để nhận biết checked.
- CSS vào trang dùng opacity/transform, ảnh zoom ổn định một lần, nội dung hiện theo nhịp. Nút có hover/pressed và mũi tên dịch nhẹ; không thêm thư viện animation hoặc vòng lặp trang trí liên tục.
- Bốn trang auth dùng persistent Inertia layout; ảnh/header giữ nguyên khi chuyển giữa các trang. Vue Transition out-in cho form/page và request/confirmation của quên mật khẩu; wrapper key theo `page.component`, không theo URL, flash hoặc validation. Focus tiêu đề sau chuyển trang, không cướp focus khi mở lần đầu hoặc validation cùng trang; chọn email khác đưa focus về input sau transition.
- Reduced motion tắt animation/transition hoàn toàn, vẫn hiện form và chữ trạng thái xử lý; forced colors giữ checkbox/focus theo hệ thống.

## Kiểm chứng thực chạy

- Node26.0.0: `npm run check` trong backend đạt: Vue TypeScript và production Vite build. CSS13,90kB(gzip3,61kB), entry JS205,67kB(gzip69,43kB); không đổi dependency/lockfile. `git diff --check` đạt.
- Chrome thực qua giao diện máy trên bản build local8765: unchecked/checked bằng chuột và Space, Tab sang nút đăng nhập; checkbox bo góc/tick rõ ở sáng/tối. Login→forgot→login giữ shell/ảnh; focus sau điều hướng desktop nằm ở heading mới. Console panel hiện0 messages/no errors tại thời điểm kiểm.
- Xem layout iPad1024×768 và iPhone SE375×667: checkbox/nút không tràn ngang; màn nhỏ có cuộn dọc để đọc phần hỗ trợ cuối trang. Rendering mô phỏng `prefers-reduced-motion: reduce` vẫn hiển thị/chuyển form; `forced-colors: active` hiển thị checkbox native và chọn được. Đã trả cả hai mô phỏng về No emulation, đóng DevTools.
- Review độc lập source: native semantics/model/label, forced-colors fallback, reduced motion, persistent layout/key và không trùng heading khi chuyển request/confirmation. Bổ sung xử lý focus sau review.

Không nhập mật khẩu hoặc gửi yêu cầu reset/login vào database nguồn. Không chạy lại backend auth regression trong mốc chỉ sửa Vue/CSS; 34/619 ở [mốc auth trước](UI-AUTH-inertia-vue-20261205.md) là kết quả lịch sử riêng. Confirmation/gửi mail thật không được thao tác lại qua browser trong mốc này; đây không phải bộ browser automation hoặc bằng chứng CI remote. Không lưu ảnh/video trong repository.

Không đổi Laravel route/controller, API, dependency, schema hoặc dữ liệu nguồn. Preview dùng file session/array cache; database nguồn không thay đổi, không tạo hoặc dọn SQL. UI-AUTH05 hoàn thành, giữ baseline B/RW/Flutter/ALIGN.

## Hoàn thiện liên kết hover

Working diff tiếp từ `56ca1b8dbe422558f8f3b26f2ffd0178667cea10`: bỏ `text-decoration: underline` và offset ở text-link, thêm `a:hover { text-decoration: none; }`; hover text-link đổi màu theo theme. Rà độc lập toàn bộ `backend/resources` xác nhận đây là cơ chế gạch chân duy nhất, không có border-bottom hoặc utility underline khác. `npm run check` và `git diff --check` đạt; không mở browser hoặc chạy backend regression cho chỉnh sửa CSS nhỏ này. Database không thay đổi, không backup/dọn SQL.
