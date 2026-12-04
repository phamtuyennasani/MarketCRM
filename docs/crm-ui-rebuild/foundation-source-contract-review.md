# Review nguồn bootstrap nền giao diện

Phạm vi review: sự liên tục của hook bootstrap trong `backend/resources/js/app.js` so với baseline văn phòng `494efc9`, không phải kiểm thử runtime của nền giao diện mới.

File hiện được review có SHA-256 `13e4ccf641d624396ea24b1df2267591a395f50e14f45940685d58e54c51153b`. Diff duy nhất thêm `import './presentation-boundary';`. Hai import `moneyInput` và `navigation-feedback` giữ nguyên. Callback `alpine:init` và `window.Alpine.data('crmMoneyInput', moneyInput)` giữ nguyên. Vì vậy việc đăng ký formatter và navigation handler theo source contract baseline được giữ. Checker buộc checksum review khớp chính xác; thay đổi tiếp phải review lại.

Module boundary mới được đọc ở source checksum `7d63566c1ea6b68648fff9aed0a27fb4a49162a2af9ed3a2226a4f4bd90834c3`: listener không xử lý URL khác origin; cùng presentation thì trả về; qua ranh giới thì ngăn Livewire navigation và thực hiện full visit. Handler feedback cũ dùng microtask và kiểm `event.defaultPrevented`, nên theo thứ tự mã nguồn không khởi động feedback cho sự kiện đã bị boundary ngăn. Khi toàn bộ module tắt, `Presentation::officePaths()` trả về mảng rỗng theo source.

Các nhận định này chỉ chứng minh cấu trúc mã và hook còn nguyên. Cần chạy riêng ca legacy → office → back/history, office → legacy, URL cùng route, trạng thái đang điều hướng và cả cờ tắt/bật; kiểm không trộn bundle và focus/skip link vẫn đúng. 117 ảnh baseline được chụp trước thay đổi nền này không được dùng làm bằng chứng các ca mới đã chạy.
