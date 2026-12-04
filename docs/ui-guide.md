# Giao diện MarketCRM

> **Phạm vi quản lý đang được rà soát:** đợt viết lại frontend ngày 04/12/2026 theo [RW00–RW11](../PLAN_VIET_LAI_GIAO_DIEN_CRM.md), hướng sáng, tinh gọn, xanh trầm, đã có checkpoint foundation/tồn gộp **13/46**. UI đang dở chưa được nghiệm thu và không tự tiếp tục khi ưu tiên hiện tại là rà soát plan. Nội dung bên dưới chủ yếu mô tả mốc UI16; không phải chứng nhận UI mới. Áp dụng [ma trận văn phòng/Flutter](crm-office-workflow.md) và [design brief](crm-ui-rebuild/design-brief.md), không khôi phục web tác nghiệp từ mô tả/ảnh lịch sử.

CRM là công cụ Admin quản lý tại văn phòng theo [phạm vi Admin mới](crm-admin-scope.md) và [ma trận phân luồng](crm-office-workflow.md): quản lý sạp/danh mục/nhân viên một sạp/khách sỉ, thống kê và công nợ; **được nhập kho trực tiếp, cập nhật giá theo lô và điều chỉnh tồn có lịch sử/ghi chú**. Không có giỏ bán, thu tiền khách, số cân kiểm kê hoặc mở/chốt ca. Đây là yêu cầu cần triển khai/kiểm; không phải xác nhận các form mới đã chạy.

Giao diện dùng tông xanh lá dịu, nền sáng hoặc tối, nội dung toàn chiều rộng và form nhập gọn. Phạm vi màn hình, resource, alias và các template conditional tại mốc UI16 được đối chiếu trong [inventory](evidence/assets/crm-ui-final-inventory-20261204.json). [UI16](evidence/UI16-final-review-20261204.md) ghi nghiệm thu đợt giao diện; [thay đổi CRM xem tổng](evidence/CRM-aggregate-filters-20261204.md) ghi việc bỏ bộ chọn sạp chung sau đó. Các bằng chứng UI00–UI15 là mốc lịch sử của từng nhóm.

## Vào hệ thống và chọn cách hiển thị

Chỉ tài khoản được cấp quyền mới có thể truy cập hệ thống. Dùng `/login` với tên đăng nhập; `/forgot-password` gửi liên kết tới email tài khoản. Form đặt lại và xác nhận mật khẩu dùng cùng bố cục. Người chưa có tài khoản hoặc không truy cập được email liên hệ quản trị viên.

Trong **Tài khoản → Giao diện**, chọn Sáng, Tối hoặc Theo thiết bị. Lựa chọn được lưu trên trình duyệt đang dùng; Theo thiết bị thay đổi theo chế độ sáng/tối của hệ điều hành. **Thông tin tài khoản** quản lý tên/email; **Bảo mật** yêu cầu xác nhận mật khẩu trước khi tiếp tục. Đăng ký công khai, email verification, passkeys và 2FA/recovery đang tắt theo cấu hình hiện hành; đợt giao diện không bật các tính năng này.

## Quản lý toàn hệ thống và lọc theo sạp

CRM mặc định thống kê tổng các sạp thuộc quyền xem. Dùng bộ lọc **Sạp** ngay trên từng trang khi cần xem riêng; lựa chọn này chỉ áp dụng cho trang đang xem. Header và thanh bên không có bộ chọn sạp chung. Khi tạo chứng từ, chọn sạp ngay trong biểu mẫu nếu có nhiều sạp hợp quyền; chứng từ có sẵn luôn giữ sạp gốc. Thông tin kỳ, trạng thái ca và chế độ xem tại **Kỳ ca toàn chợ** hoặc **Ca tại điểm**. Trên máy tính, nội dung bắt đầu ngay đầu vùng làm việc; trên màn hình nhỏ chỉ giữ thanh nút mở menu và hộp thư.

Bộ lọc trong trang dùng cho tra cứu; đổi bộ lọc không đổi sạp của lệnh ghi. Menu và hành động hiển thị theo quyền; server kiểm lại quyền khi đọc hoặc gửi lệnh. Hộp thư dẫn tới chứng từ nguồn hiện tại; đọc thông báo không xác nhận giao dịch.

Với lệnh tài chính, xem căn cứ, nguồn, người giao/nhận và số tiền trước khi xác nhận. Mỗi bước duyệt, lập lần chi, thực nhận và ghi trách nhiệm có ý nghĩa riêng. Khi mất phản hồi, dùng tra kết quả cùng mã yêu cầu và giữ nội dung đã xác nhận cho tới khi biết kết quả. Số tiền hiển thị có phân nhóm hàng nghìn; dữ liệu gửi/nhận vẫn dùng chuỗi số theo hợp đồng API. **Chưa xác định**, **Chưa nhập**, **Chưa tính**, **Chưa xác nhận** khác **0 đ** đã biết.

Trên màn hình nhỏ, bảng rộng cuộn trong vùng bảng; trang có thể cuộn dọc để tới phần xem trước và nút cuối. Dùng Tab để di chuyển, liên kết **Đến nội dung chính** để bỏ qua menu, Enter/Space cho các điều khiển phù hợp. Bộ lọc, trạng thái và lỗi có nhãn bằng chữ; màu bổ sung thông tin.

## Các trang lỗi

| Mã | Cách xử lý trên giao diện |
|---|---|
|403|Kiểm tra tài khoản/quyền hoặc trở về trang chủ.|
|404|Kiểm tra đường dẫn hoặc trở về trang chủ.|
|500|Thử lại và liên hệ quản trị viên nếu lỗi còn lặp lại.|
|503|Làm theo thông báo tạm gián đoạn và dùng Kiểm tra lại.|

Các fallback403/404/500/503 có CSS riêng trong HTML, giữ mã HTTP và hiển thị khi assets Vite/Livewire chưa sẵn sàng. Không hiển thị exception nội bộ.

## Kiểm tra, build và hoàn tác

Đọc [vận hành](operations.md), [database](database.md) và [browser sandbox](../scripts/browser-isolated.md) để cấu hình tài khoản/schema thử riêng. Chạy guard test database trước migration hoặc test. Không dùng database ứng dụng để tạo dữ liệu chụp ảnh hoặc chạy nghiệm thu giao dịch.

Build bằng dependency đã khóa trong `backend/`; chạy PHPStan, Pint, unit/backend/concurrency và browser phù hợp với thay đổi. Công cụ kiểm source ở `scripts/ui/check-bindings.py`, `check-contrast.py`, `final-inventory.py` bổ sung cho kiểm runtime. Kiểm màu token hoặc marker source riêng không thay cho thao tác trình duyệt, quyền hoặc đối soát sổ.

Khi phát hành source giao diện, build assets và làm mới cache view theo quy trình vận hành. Hoàn tác bằng revert commit giao diện liên quan rồi build lại, giữ lịch sử Git. Database/sổ giao dịch không cần khôi phục SQL để hoàn tác CSS. Chỉ backup SQL khi database ứng dụng thực sự thay đổi theo [Agent.md](../Agent.md).
