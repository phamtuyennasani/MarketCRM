# Giao diện MarketCRM

> **Phạm vi quản lý đang được rà soát:** đợt viết lại frontend ngày 04/12/2026 theo [RW00–RW11](../PLAN_VIET_LAI_GIAO_DIEN_CRM.md), hướng sáng, tinh gọn, xanh trầm, đã có checkpoint foundation/tồn gộp **13/46**. UI đang dở chưa được nghiệm thu và không tự tiếp tục khi ưu tiên hiện tại là rà soát plan. Nội dung bên dưới chủ yếu mô tả mốc UI16; không phải chứng nhận UI mới. Áp dụng [ma trận văn phòng/Flutter](crm-office-workflow.md) và [design brief](crm-ui-rebuild/design-brief.md), không khôi phục web tác nghiệp từ mô tả/ảnh lịch sử.

## Phạm vi mới nhất: sạp độc lập

Theo [quyết định hiện hành](crm-independent-sites.md), mỗi sạp nhập, tồn và bán riêng. Sản phẩm/NCC có thể chung danh mục nhưng phiếu nhập/lô/tồn và FIFO chỉ thuộc sạp sở hữu; một nhân viên có một sạp hiện hành. Admin vẫn xem tổng nhiều sạp, lọc/so sánh sản phẩm/đơn/dòng tiền/công nợ và được nhập kho trực tiếp, điều chỉnh tồn có lịch sử/lý do/ghi chú. Tổng tồn không cho phép lấy hàng sạp khác để bán. Hai lô 100 + 100 tại cùng sạp hiển thị **Tồn 200 kg**; hàng sạp khác không gộp vào dòng đó.

Điều chuyển hàng giữa sạp, trả nguồn, bù và TRANSIT đã bỏ khỏi phạm vi trên CRM/Admin, API, Flutter và tác vụ nền. Thiết kế hiện hành dùng nhóm **Kho**, không có luồng tạo/xuất/nhận chuyển, cột/KPI chờ chuyển, quyền Admin CLOSE phần trả dư hay APPLY bù. Không hướng dẫn dùng Flutter để tiếp tục chức năng này. HOLD/SELLABLE trong cùng sạp, nhập NCC, trả khách tại sạp bán, hao hụt/kiểm kê tại sạp và bàn giao tiền vẫn theo quyền/kênh riêng.

Form **Nhập kho Admin** và **Điều chỉnh tồn Admin** là yêu cầu còn áp dụng cần triển khai/kiểm. Khi form và quyền đã được kiểm chứng, Admin có thể được dẫn từ trang tồn/empty state tới form; nhân viên không dùng form Admin. Phiếu ghi một sạp và không xác nhận lặp cùng lần nhập CRM–Flutter. Không dùng hai phiếu tăng/giảm, nhập giả hoặc đổi sạp của lô/chứng từ để thay điều chuyển.

Theo [trả hàng tại quầy](crm-counter-returns.md), nhân viên có quyền nhận sản phẩm/kg, xác nhận phần hoàn tiền F/giảm nợ C có căn cứ và xử lý ngay trên Flutter tại sạp bán gốc, không chờ Admin duyệt thông thường. CRM chỉ tra cứu/đối soát/audit kết quả và giữ sửa sai quản lý riêng; không có nút/hàng chờ duyệt trả, nhận hàng hoặc chi tiền hộ. Giữ nợ cộng dồn, không tự cấn nợ trước, chia tỷ lệ hoặc phân bổ thu theo đơn; server vẫn kiểm nguồn/lượng/tiền/version/quỹ/idempotency. Thiếu quỹ hoặc chưa rõ đã giao tiền thì hiển thị còn phải chi/chưa rõ, không ghi đã hoàn. Hồ sơ chờ cũ phải đối chiếu trước chuyển tiếp, không tự approve/post/chi; nội dung này chưa xác nhận luồng mới đã triển khai.

Các nội dung này là cập nhật phạm vi, **chưa xác nhận giao diện/guard/API mới đã chạy**, cũng chưa kết luận database có dữ liệu điều chuyển cũ hay không. Nếu có, phải giữ chứng từ/ledger/lô/giá/snapshot/reservation và liên kết để tra cứu/đối chiếu đúng quyền theo phương án riêng; không tự zero, close/cancel, nhận/bù hoặc xóa. URL/snapshot/token/nháp/retry cũ phải bị chặn ghi khi triển khai retirement; mở lịch sử không chạy tiếp workflow. Checkpoint **13/46** và các số đếm trong tài liệu cũ là baseline lịch sử; áp dụng [overlay nghiệm thu](acceptance.md#overlay-phạm-vi-ngừng-điều-chuyển-hàng-giữa-sạp), không khôi phục luồng/test hoặc đổi checkbox để khớp mẫu số cũ.

## Hướng dẫn giao diện và giới hạn lịch sử

CRM là công cụ Admin quản lý tại văn phòng theo [phạm vi Admin mới](crm-admin-scope.md) và [ma trận phân luồng](crm-office-workflow.md): quản lý sạp/danh mục/nhân viên một sạp/khách sỉ, thống kê và công nợ; **được nhập kho trực tiếp, cập nhật giá theo lô và điều chỉnh tồn có lịch sử/ghi chú**. Không có giỏ bán, thu tiền khách, số cân kiểm kê hoặc mở/chốt ca. Đây là yêu cầu cần triển khai/kiểm; không phải xác nhận các form mới đã chạy.

Giao diện dùng tông xanh lá dịu, nền sáng hoặc tối, nội dung toàn chiều rộng và form nhập gọn. Phạm vi màn hình, resource, alias và các template conditional tại mốc UI16 được đối chiếu trong [inventory](evidence/assets/crm-ui-final-inventory-20261204.json). [UI16](evidence/UI16-final-review-20261204.md) ghi nghiệm thu đợt giao diện; [thay đổi CRM xem tổng](evidence/CRM-aggregate-filters-20261204.md) ghi việc bỏ bộ chọn sạp chung sau đó. Các bằng chứng UI00–UI15 là mốc lịch sử của từng nhóm.

## Vào hệ thống và chọn cách hiển thị

Chỉ tài khoản được cấp quyền mới có thể truy cập hệ thống. Dùng `/login` với tên đăng nhập; `/forgot-password` gửi liên kết tới email tài khoản. Form đặt lại và xác nhận mật khẩu dùng cùng bố cục. Người chưa có tài khoản hoặc không truy cập được email liên hệ quản trị viên.

Trong **Tài khoản → Giao diện**, chọn Sáng, Tối hoặc Theo thiết bị. Lựa chọn được lưu trên trình duyệt đang dùng; Theo thiết bị thay đổi theo chế độ sáng/tối của hệ điều hành. **Thông tin tài khoản** quản lý tên/email; **Bảo mật** yêu cầu xác nhận mật khẩu trước khi tiếp tục. Đăng ký công khai, email verification, passkeys và 2FA/recovery đang tắt theo cấu hình hiện hành; đợt giao diện không bật các tính năng này.

## Quản lý toàn hệ thống và lọc theo sạp

CRM mặc định thống kê tổng các sạp thuộc quyền xem. Dùng bộ lọc **Sạp** ngay trên từng trang khi cần xem riêng; lựa chọn này chỉ áp dụng cho trang đang xem. Header và thanh bên không có bộ chọn sạp chung. Khi tạo chứng từ, chọn sạp ngay trong biểu mẫu nếu có nhiều sạp hợp quyền; chứng từ có sẵn luôn giữ sạp gốc. Thông tin kỳ, trạng thái ca và chế độ xem tại **Kỳ ca toàn chợ** hoặc **Ca tại điểm**. Trên máy tính, nội dung bắt đầu ngay đầu vùng làm việc; trên màn hình nhỏ chỉ giữ thanh nút mở menu và hộp thư.

Bộ lọc trong trang dùng cho tra cứu; đổi bộ lọc không đổi sạp của lệnh ghi. Menu và hành động hiển thị theo quyền; server kiểm lại quyền khi đọc hoặc gửi lệnh. Hộp thư dẫn tới chứng từ nguồn hiện tại; đọc thông báo không xác nhận giao dịch.

Với lệnh quản lý tài chính được phép trên CRM, xem căn cứ, nguồn, người giao/nhận và số tiền trước khi xác nhận; phê duyệt sửa sai quản lý không là bước duyệt trả hàng thông thường. Nhận trả, xác nhận F/C và thực chi hoàn tại sạp qua Flutter; đã nhận hàng hoặc xác nhận tài chính chưa đồng nghĩa đã giao tiền. Khi mất phản hồi, dùng tra kết quả cùng mã yêu cầu và giữ nội dung đã xác nhận cho tới khi biết kết quả. Số tiền hiển thị có phân nhóm hàng nghìn; dữ liệu gửi/nhận vẫn dùng chuỗi số theo hợp đồng API. **Chưa xác định**, **Chưa nhập**, **Chưa tính**, **Chưa xác nhận** khác **0 đ** đã biết.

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
