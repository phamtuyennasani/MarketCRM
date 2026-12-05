# UI-AUTH08 — bộ icon chọn giao diện, 05/12/2026

Working diff từ `56aa31535fecb67c242a40ec079d2358a316b46f`. Người dùng yêu cầu đổi các chế độ giao diện thành bộ icon.

## Thay đổi

- `ThemeSelect.vue`: bỏ dropdown và caret, dùng ba nút native cho sáng (mặt trời), tối (mặt trăng) và theo thiết bị (màn hình) từ bộ Phosphor hiện có. Mỗi nút có `type="button"`, tooltip, tên accessible và `aria-pressed`; icon trang trí dùng `aria-hidden`. Nhóm có nhãn Giao diện.
- Lựa chọn hiện hành có icon fill, nền và viền riêng. Nút 40×40px, dùng focus ring chung, hiệu ứng nhấn nhẹ và hỗ trợ giảm chuyển động hiện có. Forced colors giữ viền trạng thái chọn bằng màu hệ thống.
- Giữ khóa `marketcrm.theme`, kiểm giá trị lưu, theo `prefers-color-scheme` và dọn media listener khi unmount. Không thêm dependency.
- Header mobile cho phép xuống hàng; nhóm icon không co nhỏ. Xóa rule dropdown cũ và rule ẩn SVG đầu tiên ở màn hình hẹp.

## Kiểm chứng

- `npm run check` trong `backend/`: Vue TypeScript và Vite production build đạt. CSS 16,33kB (gzip 4,11kB), entry JS 209,79kB (gzip 71,00kB).
- `git diff --check` đạt; không còn selector dropdown cũ hoặc `PhCaretDown` trong `backend/resources`.
- Review độc lập diff: accessible name, tooltip, trạng thái chọn, bàn phím, lưu lựa chọn, media listener, header mobile và forced colors phù hợp; không phát hiện lỗi.
- Chrome native tại `http://127.0.0.1:8765/login`: click tối đổi trạng thái chọn và màu trang; hard reload giữ tối. Click nút tối, Tab rồi Space chọn theo thiết bị; accessible tree xác nhận chỉ nút thiết bị được nhấn. Click sáng trả giao diện sáng.
- Chrome DevTools: iPhone SE 375×667 sau hard reload hiển thị đủ ba icon cùng hàng với thương hiệu. Responsive width 320px hiển thị nhóm icon xuống hàng, vẫn đủ nút, không bị cắt ngang. Kết thúc đã tắt giả lập và đóng DevTools, giữ sáng như ban đầu.
- Chưa mô phỏng thay đổi theme OS, forced colors, hoặc chạy lại browser toàn bộ forgot/reset trong mốc này; component/layout dùng chung được typecheck/build và rà source. Không tính kiểm backend ở các mốc trước thành kết quả mới.

Chỉ sửa Vue/CSS/tài liệu. Preview dùng file session/array cache; không gửi login/reset hay gọi lệnh ghi dữ liệu. Database ứng dụng nguồn không thay đổi; không backup hoặc dọn SQL. Giữ baseline B210/278, RW13/46, Flutter0/68, ALIGN8/8.
