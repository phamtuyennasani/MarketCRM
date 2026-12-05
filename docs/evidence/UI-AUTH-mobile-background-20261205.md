# UI-AUTH06 — nền ảnh mờ trên mobile, 05/12/2026

Working diff từ `c5ed745d5516ba476fdbe394572a5a9f1edfe22b`. Người dùng yêu cầu dùng ảnh bên trái PC làm nền mờ khi xuống mobile.

## Thay đổi

- `AuthLayout.vue`: lớp ảnh trang trí dùng cùng `/images/auth-market.webp`, `aria-hidden` và alt rỗng; chia sẻ cho login/forgot/reset/welcome qua persistent layout.
- `app.css`: chỉ hiển thị nền khi viewport≤760px. Layer fixed nằm dưới form trong stacking context riêng, không nhận pointer; clip tại layer ảnh, overscan24px và blur tĩnh12px tránh lộ mép. Layout chính vẫn cuộn theo nội dung; desktop giữ bố cục ảnh/form hiện có.
- Opacity ảnh24% ở sáng,17% ở tối; chữ phụ mobile sáng dùng `#3f4e43`, tối giữ `#a6b4a8`. Tính WCAG relative luminance trên màu nền pha sRGB trong trường hợp biên: ảnh đen hoàn toàn ở sáng cho tỷ lệ chữ phụ tối thiểu4,68:1; ảnh trắng hoàn toàn ở tối cho4,63:1. Đây là kiểm số học cho chữ phụ trên nền, không phải audit accessibility toàn ứng dụng.
- Forced colors ẩn ảnh. Không thêm chuyển động filter, dependency hoặc asset mới; hiệu ứng/reduced motion hiện có giữ nguyên.

## Kiểm chứng

- `npm run check` trong `backend/`: Vue TypeScript và Vite production build đạt. Sau khi chuyển nguồn ảnh nền từ CSS URL sang img cùng asset, build không còn cảnh báo resolve URL.
- `git diff --check` đạt. Ảnh public qua preview trả HTTP200.
- Chrome native, login ở375×667 sáng: đã quan sát nền ảnh mờ, form/input/nút rõ và không tràn ngang. Sau đó source đổi layer pseudo background sang img để bỏ warning build và tăng tương phản chữ phụ; bản cuối được typecheck/build và rà source. Chrome liên tục chuyển sang tab khác khi kiểm tiếp, nên chưa kiểm browser lại bản cuối, theme tối, cuộn form dài/reset hoặc bàn phím mobile trong mốc này. Không tính browser auth/SMTP/backend regression ở mốc trước thành kết quả mới.
- Review độc lập diff: stacking, clipping, scroll, aria, breakpoint, forced colors và blur tĩnh phù hợp; không phát hiện lỗi cần sửa.

Chỉ sửa Vue/CSS/tài liệu, không đổi Laravel/controller/API/schema/dữ liệu nguồn. Preview dùng file session/array cache, không gửi login/reset. Database không thay đổi; không backup hoặc dọn SQL. UI-AUTH06 hoàn thành phạm vi giao diện, giữ baseline B/RW/Flutter/ALIGN và ghi rõ phạm vi kiểm browser còn lại.
