# Giao diện MarketCRM

> **Plan đích đang được xác định lại:** [Laravel backend · Vue.js CRM · Flutter mobile](architecture-laravel-vue-flutter.md). [Plan UI](../PLAN_VIET_LAI_GIAO_DIEN_CRM.md) phải thiết kế lại theo Vue; source Livewire/Blade/Flux, RW13/46, UI16 và demo sáng/tinh gọn/xanh trầm chỉ là baseline/tham chiếu, chưa là Vue đã triển khai hoặc thiết kế đã nghiệm thu lại. Đợt hiện tại chỉ sửa tài liệu, không tự tiếp tục source UI đang dở. Đọc [ma trận kênh](crm-office-workflow.md) và [design brief](crm-ui-rebuild/design-brief.md).

## Phạm vi mới nhất: sạp độc lập

Theo [quyết định hiện hành](crm-independent-sites.md), mỗi sạp nhập, tồn và bán riêng. Sản phẩm/NCC có thể chung danh mục nhưng phiếu nhập/lô/tồn và FIFO chỉ thuộc sạp sở hữu; một nhân viên có một sạp hiện hành. Admin vẫn xem tổng nhiều sạp, lọc/so sánh sản phẩm/đơn/dòng tiền/công nợ và được nhập kho trực tiếp, điều chỉnh tồn có lịch sử/lý do/ghi chú. Tổng tồn không cho phép lấy hàng sạp khác để bán. Hai lô 100 + 100 tại cùng sạp hiển thị **Tồn 200 kg**; hàng sạp khác không gộp vào dòng đó.

Điều chuyển hàng giữa sạp, trả nguồn, bù và TRANSIT đã bỏ khỏi phạm vi trên CRM/Admin, API, Flutter và tác vụ nền. Thiết kế hiện hành dùng nhóm **Kho**, không có luồng tạo/xuất/nhận chuyển, cột/KPI chờ chuyển, quyền Admin CLOSE phần trả dư hay APPLY bù. Không hướng dẫn dùng Flutter để tiếp tục chức năng này. HOLD/SELLABLE trong cùng sạp, nhập NCC, trả khách tại sạp bán, hao hụt/kiểm kê tại sạp và bàn giao tiền vẫn theo quyền/kênh riêng.

Form **Nhập kho Admin** và **Điều chỉnh tồn Admin** là yêu cầu còn áp dụng cần triển khai/kiểm. Khi form và quyền đã được kiểm chứng, Admin có thể được dẫn từ trang tồn/empty state tới form; nhân viên không dùng form Admin. Phiếu ghi một sạp và không xác nhận lặp cùng lần nhập CRM–Flutter. Không dùng hai phiếu tăng/giảm, nhập giả hoặc đổi sạp của lô/chứng từ để thay điều chuyển.

**Trả hàng/hoàn tiền — CHO_KH_CHOT:** [toàn bộ nghiệp vụ đang đợi KH xác nhận](crm-counter-returns.md), gồm người/kênh thực hiện, bước duyệt, trả một phần, tiền hoàn/giảm nợ, thời điểm ghi kho–nợ–tiền và trạng thái. Các phương án Admin duyệt hoặc nhân viên xử lý ngay trước đó chỉ là dự thảo/lịch sử, không là mặc định. Không code luồng mới hoặc tự duyệt/chi hồ sơ cũ; bảo toàn dữ liệu hiện hữu.

Các nội dung này là cập nhật phạm vi, **chưa xác nhận giao diện/guard/API mới đã chạy**, cũng chưa kết luận database có dữ liệu điều chuyển cũ hay không. Nếu có, phải giữ chứng từ/ledger/lô/giá/snapshot/reservation và liên kết để tra cứu/đối chiếu đúng quyền theo phương án riêng; không tự zero, close/cancel, nhận/bù hoặc xóa. URL/snapshot/token/nháp/retry cũ phải bị chặn ghi khi triển khai retirement; mở lịch sử không chạy tiếp workflow. Checkpoint **13/46** và các số đếm trong tài liệu cũ là baseline lịch sử; áp dụng [overlay nghiệm thu](acceptance.md#overlay-phạm-vi-ngừng-điều-chuyển-hàng-giữa-sạp), không khôi phục luồng/test hoặc đổi checkbox để khớp mẫu số cũ.

## Hướng dẫn giao diện và giới hạn lịch sử

CRM là công cụ Admin quản lý tại văn phòng theo [phạm vi Admin mới](crm-admin-scope.md) và [ma trận phân luồng](crm-office-workflow.md): quản lý sạp/danh mục/nhân viên một sạp/khách sỉ, thống kê và công nợ; **được nhập kho trực tiếp, cập nhật giá theo lô và điều chỉnh tồn có lịch sử/ghi chú**. Không có giỏ bán, thu tiền khách, số cân kiểm kê hoặc mở/chốt ca. Đây là yêu cầu cần triển khai/kiểm; không phải xác nhận các form mới đã chạy.

Các đoạn hướng dẫn dưới đây mô tả UI legacy theo revision đã ghi, không là bản đặc tả Vue. Hướng màu/theme, layout và form Vue cần review trong VUE-03. Inventory và bằng chứng UI cũ: [UI16 inventory](evidence/assets/crm-ui-final-inventory-20261204.json), [UI16 review](evidence/UI16-final-review-20261204.md), [bỏ bộ chọn sạp chung](evidence/CRM-aggregate-filters-20261204.md). Giữ các mốc này để đối chiếu chuyển tiếp, không tính thành nghiệm thu Vue.

## Vào hệ thống và chọn cách hiển thị

Chỉ tài khoản được cấp quyền mới có thể truy cập hệ thống. Dùng `/login` với tên đăng nhập; `/forgot-password` gửi liên kết tới email tài khoản. Form đặt lại và xác nhận mật khẩu dùng cùng bố cục. Người chưa có tài khoản hoặc không truy cập được email liên hệ quản trị viên.

Trong **Tài khoản → Giao diện**, chọn Sáng, Tối hoặc Theo thiết bị. Lựa chọn được lưu trên trình duyệt đang dùng; Theo thiết bị thay đổi theo chế độ sáng/tối của hệ điều hành. **Thông tin tài khoản** quản lý tên/email; **Bảo mật** yêu cầu xác nhận mật khẩu trước khi tiếp tục. Đăng ký công khai, email verification, passkeys và 2FA/recovery đang tắt theo cấu hình hiện hành; đợt giao diện không bật các tính năng này.

## Quản lý toàn hệ thống và lọc theo sạp

CRM mặc định thống kê tổng các sạp thuộc quyền xem. Dùng bộ lọc **Sạp** ngay trên từng trang khi cần xem riêng; lựa chọn này chỉ áp dụng cho trang đang xem. Header và thanh bên không có bộ chọn sạp chung. Khi tạo chứng từ, chọn sạp ngay trong biểu mẫu nếu có nhiều sạp hợp quyền; chứng từ có sẵn luôn giữ sạp gốc. Thông tin kỳ, trạng thái ca và chế độ xem tại **Kỳ ca toàn chợ** hoặc **Ca tại điểm**. Trên máy tính, nội dung bắt đầu ngay đầu vùng làm việc; trên màn hình nhỏ chỉ giữ thanh nút mở menu và hộp thư.

Bộ lọc trong trang dùng cho tra cứu; đổi bộ lọc không đổi sạp của lệnh ghi. Menu và hành động hiển thị theo quyền; server kiểm lại quyền khi đọc hoặc gửi lệnh. Hộp thư dẫn tới chứng từ nguồn hiện tại; đọc thông báo không xác nhận giao dịch.

Với lệnh quản lý tài chính độc lập được phép, hiển thị căn cứ, nguồn, quyền và kết quả từ Laravel. Trả/hoàn toàn luồng chờ KH chốt, chưa chốt form/nút/queue/actor/F/C hoặc trạng thái phải chi. Khi mất phản hồi lệnh còn áp dụng, giữ mã và nội dung yêu cầu để tra lại, không tự phát lệnh mới. Dùng chuỗi số chính xác trong contract, phân biệt chưa biết/chưa nhập/chưa xác nhận với 0 đã biết.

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
