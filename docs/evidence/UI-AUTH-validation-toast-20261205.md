# UI-AUTH07 — toast required, 05/12/2026

Working diff từ `f5f3f3dc96200660024aec7a6b45cd9caf412df9`. Người dùng yêu cầu bỏ popup required mặc định và thiết kế toast.

## Kết quả

- Thêm `ValidatedForm.vue`, dùng cho ba form login/forgot/reset. Form có `novalidate`, duyệt `willValidate`/`validity` của input/select/textarea; chưa hợp lệ thì không phát sự kiện submit tới handler Inertia. Không gọi `reportValidity()` hoặc dùng thông báo tiếng Anh của browser.
- Required, email và độ dài được diễn đạt bằng tiếng Việt theo label; phát lỗi vào `form.errors` để giữ viền lỗi, `aria-invalid` và mô tả lỗi tại input. Chờ DOM cập nhật rồi focus ô lỗi đầu tiên. Mỗi lượt submit chỉ hiện một toast, submit lại có sequence mới; nhập lại, đóng hoặc chuyển trang sẽ gỡ toast.
- Toast Teleport tới body để tránh transform của page/layout, đặt phía trên ở desktop/mobile, có biểu tượng, nút đóng và `role=alert`/atomic. Khi đóng bằng bàn phím, trả focus về input lỗi còn trong DOM. Toast không tự hết hạn; không có timer cần dọn. Animation chỉ opacity/transform; hỗ trợ reduced motion/forced colors và theme sáng/tối.
- Mobile input dùng font16px để hạn chế browser tự zoom khi focus. Không thêm UI kit, thư viện toast hoặc dependency. Giữ ràng buộc native hiện có và Laravel là bên kiểm tra cuối cùng; login không bị áp min12 của reset, mật khẩu không bị trim. Mismatch xác nhận/reset-token vẫn do backend kiểm như trước. Nút gửi lại email ở màn confirmation giữ luồng hiện có.

## Kiểm chứng thực chạy

- `npm run check` trong `backend/`: Vue TypeScript và production Vite build đạt, bản cuối CSS15,73kB(gzip4,00kB), entry JS208,83kB(gzip70,62kB). `git diff --check` đạt. Preview `/login` HTTP200.
- Chrome native trên preview local8765, sau hard reload để bỏ asset cũ: login rỗng hiện “Vui lòng nhập tên đăng nhập.” và focus username; nhập username giả, Enter khi password trống hiện “Vui lòng nhập mật khẩu.” và focus password. Enter lặp giữ đúng thông báo; đóng được và điều hướng sang forgot không giữ toast cũ. Không còn popup required tiếng Anh trên bản mới.
- Forgot rỗng hiện “Vui lòng nhập email tài khoản.”; nhập `sai-email`, Enter hiện “Vui lòng nhập địa chỉ email hợp lệ.”, vẫn ở form và focus email. Có quan sát theme tối và device toolbar375×667. Khi focus trong mobile preview đã thấy phóng to/cắt nội dung; bổ sung font16px và xử lý focus nút đóng sau đó, build/review đạt. Chưa kiểm lại hai sửa cuối qua browser vì Chrome đổi sang tab khác; không kết luận đầy đủ về bàn phím mobile hoặc screen reader thật.
- Review độc lập trước/sau polish không phát hiện lỗi: custom submit/event, thứ tự clear/set error, nextTick/focus, valid/invalid branches, Teleport lifecycle, theme/forced colors/reduced motion, dismiss focus và các constraint backend được giữ.

Không gửi form với credential hợp lệ hoặc email thật; không thao tác reset mật khẩu hoặc gửi SMTP. Chưa chạy browser reset form, ca gửi hợp lệ qua mạng hay backend regression trong mốc Vue/CSS này; kết quả backend auth34/619 của mốc trước là lịch sử riêng. Không thêm test tự động chỉ để chụp lại cấu trúc triển khai.

Không đổi Laravel/controller/API/dependency/schema/dữ liệu nguồn. Preview dùng file session/array cache. Database không thay đổi, không backup hoặc dọn SQL. Giữ baseline B/RW/Flutter/ALIGN.

## Sửa thông báo trùng

Working diff tiếp từ `bb96410baa544088e4549c53d72b35a6ee71269f`. Bản trước hiện đồng thời toast và chữ lỗi client tại ô; sửa `ValidatedForm.vue` đánh dấu `data-client-validation` khi input sai và xóa cờ trước submit hợp lệ. CSS chỉ ẩn trực quan `.field-error` trong trạng thái client, giữ nội dung/ID cho `aria-describedby`, viền lỗi và focus. Link trong lỗi client được `display:none` để tránh điểm Tab vô hình ở reset email. Lỗi backend sau submit hợp lệ vẫn theo cách hiển thị cũ, không bị ẩn bởi cờ client.

`npm run check` đạt; sau bổ sung CSS ẩn link, `npm run build` và `git diff --check` đạt. Review độc lập chỉ ra link focus ẩn và đã xử lý. Chrome native, hard reload local8765 rồi submit login rỗng: quan sát đúng một toast “Vui lòng nhập tên đăng nhập.”, không còn chữ lỗi bên dưới username/password; password vẫn có viền lỗi và username nhận focus. Nội dung lỗi vẫn có trong accessibility tree theo chủ đích; chưa chạy screen reader thật, backend regression hoặc gửi form hợp lệ qua mạng trong đợt sửa nhỏ này. Không đổi database, không backup/dọn SQL.

## Tự tắt sau5giây

Working diff tiếp từ `c7581c535cb277485f323a677bcd35a7a1194291`: watch đồng bộ theo notice, đặt timeout5000ms và hủy timer cũ qua onCleanup khi thay notice, nhập lại, đóng, submit hợp lệ hoặc unmount. Toast mới bắt đầu timer mới. Auto-dismiss chỉ trả focus về input nếu activeElement đang ở trong vùng toast của đúng instance; giữ viền/mô tả lỗi sau khi hết hạn.

`npm run check`, `git diff --check` và review độc lập đạt. Chrome native hard reload local8765, submit login rỗng: thấy toast và focus username; sau chờ kiểm lại, toast/title/nút đóng tự gỡ khỏi accessibility tree, focus vẫn ở username. Khoảng giữa hai snapshot thực tế15.772ms (có độ trễ thao tác/tool), không dùng số này làm phép đo chính xác thời điểm tắt; delay trong source là5000ms. Reset timer/cleanup được rà source, không chạy browser đo từng ranh giới thời gian hoặc test backend cho thay đổi nhỏ này. Database không thay đổi; không backup/dọn SQL.
