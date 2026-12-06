# Giao diện MarketCRM

## Vue hiện hành — 06/12/2026

Xác thực theo `UI-AUTH`; trang chính, shell và tra cứu tồn tại `/crm/inventory` theo [UI-STOCK](evidence/UI-STOCK-vue-20261206.md). Shell dùng Be Vietnam Pro, CSS xanh trầm sáng/tối, menu responsive và navigation theo quyền Laravel. Tồn gộp theo sản phẩm/sạp, tổng trước phân trang; lọc sạp có tìm kiếm server và trạng thái hàng tại trang, giữ URL khi tải lại. Không có sạp tác nghiệp trên header. Nhập/điều chỉnh kho, chi tiết lô và các module khác còn chờ; hướng dẫn baseline dưới đây không là bằng chứng Vue đã có.

> **Plan đích đang được xác định lại:** [Laravel backend · Vue.js CRM · Flutter mobile](architecture-laravel-vue-flutter.md). [Plan UI](../PLAN_VIET_LAI_GIAO_DIEN_CRM.md) phải thiết kế lại theo Vue; source Livewire/Blade/Flux, RW13/46, UI16 và demo sáng/tinh gọn/xanh trầm chỉ là baseline/tham chiếu, chưa là Vue đã triển khai hoặc thiết kế đã nghiệm thu lại. Đợt hiện tại chỉ sửa tài liệu, không tự tiếp tục source UI đang dở. Đọc [ma trận kênh](crm-office-workflow.md) và [design brief](crm-ui-rebuild/design-brief.md).

## Phạm vi mới nhất: sạp độc lập

Theo [quyết định hiện hành](crm-independent-sites.md), mỗi sạp nhập, tồn và bán riêng. Sản phẩm/NCC có thể chung danh mục nhưng phiếu nhập/lô/tồn và FIFO chỉ thuộc sạp sở hữu; một nhân viên có một sạp hiện hành. Admin vẫn xem tổng nhiều sạp, lọc/so sánh sản phẩm/đơn/dòng tiền/công nợ và được nhập kho trực tiếp, điều chỉnh tồn có lịch sử/lý do/ghi chú. Tổng tồn không cho phép lấy hàng sạp khác để bán. Hai lô 100 + 100 tại cùng sạp hiển thị **Tồn 200 kg**; hàng sạp khác không gộp vào dòng đó.

Điều chuyển hàng giữa sạp, trả nguồn, bù và TRANSIT đã bỏ khỏi phạm vi trên CRM/Admin, API, Flutter và tác vụ nền. Thiết kế hiện hành dùng nhóm **Kho**, không có luồng tạo/xuất/nhận chuyển, cột/KPI chờ chuyển, quyền Admin CLOSE phần trả dư hay APPLY bù. Không hướng dẫn dùng Flutter để tiếp tục chức năng này. HOLD/SELLABLE trong cùng sạp, nhập NCC, trả khách tại sạp bán, hao hụt/kiểm kê tại sạp và bàn giao tiền vẫn theo quyền/kênh riêng.

Form **Nhập kho Admin** và **Điều chỉnh tồn Admin** là yêu cầu còn áp dụng cần triển khai/kiểm. Khi form và quyền đã được kiểm chứng, Admin có thể được dẫn từ trang tồn/empty state tới form; nhân viên không dùng form Admin. Phiếu ghi một sạp và không xác nhận lặp cùng lần nhập CRM–Flutter. Không dùng hai phiếu tăng/giảm, nhập giả hoặc đổi sạp của lô/chứng từ để thay điều chuyển.

**Trả hàng/hoàn tiền đã được KH chốt:** [ưu tiên cấn nợ, phần dư hoàn tiền mặt](crm-counter-returns.md). Laravel tính giá trị thực trả R từ đúng dòng/kg và giao dịch gốc, lấy D là nợ hiện tại hợp lệ của đúng khách tại sạp bán gốc, rồi tự tính **C = min(R, D), F = R − C, nợ sau = D − C**. D là nợ cộng dồn tại sạp, không phải nợ riêng của đơn; nợ sạp khác không được cấn, không chia tỷ lệ tiền đã thu hoặc cho nhập tay C/F. D thiếu/chưa xác minh không được coi là 0.

Nhân viên có quyền xử lý qua Flutter tại sạp bán gốc, không chờ Admin duyệt thường lệ. CRM quản lý danh sách/chi tiết, sổ khách và báo cáo lịch sử; không nhận trả hoặc chi tiền mặt hộ sạp. Quy tắc đã chốt nhưng contract/trạng thái/ngoại lệ chi tiết và UI/API mới còn phải đặc tả, triển khai, kiểm chứng; không tự duyệt/chi hoặc áp công thức ngược vào hồ sơ cũ.

Các nội dung này là cập nhật phạm vi, **chưa xác nhận giao diện/guard/API mới đã chạy**, cũng chưa kết luận database có dữ liệu điều chuyển cũ hay không. Nếu có, phải giữ chứng từ/ledger/lô/giá/snapshot/reservation và liên kết để tra cứu/đối chiếu đúng quyền theo phương án riêng; không tự zero, close/cancel, nhận/bù hoặc xóa. URL/snapshot/token/nháp/retry cũ phải bị chặn ghi khi triển khai retirement; mở lịch sử không chạy tiếp workflow. Checkpoint **13/46** và các số đếm trong tài liệu cũ là baseline lịch sử; áp dụng [overlay nghiệm thu](acceptance.md#overlay-phạm-vi-ngừng-điều-chuyển-hàng-giữa-sạp), không khôi phục luồng/test hoặc đổi checkbox để khớp mẫu số cũ.

## Lịch sử trả/hoàn cần có trên CRM Vue

Đây là yêu cầu UI cần thiết kế theo contract Laravel, chưa phải hướng dẫn màn mới đã chạy. Danh sách/chi tiết trả/hoàn lọc theo sạp, khách, thời gian hoặc kỳ và trạng thái; từ hồ sơ khách, đơn, phiếu trả, sổ nợ và phiếu chi phải truy vết được cùng nguồn trong quyền.

| Nội dung | Thông tin cần đọc được |
|---|---|
| Nguồn trả | Mã phiếu trả/đơn/dòng gốc, khách/sạp bán, sản phẩm/kg thực trả và lũy kế, R, lý do/tình trạng hàng |
| Cấn nợ | D trước, C, D sau và liên kết bút **cấn nợ do trả hàng**, tách khỏi **thu nợ bằng tiền** |
| Tiền mặt | F phải hoàn, từng lần thực chi, tổng đã chi, còn phải hoàn; phiếu chi, quỹ/ca, người giao/người nhận và thời điểm |
| Audit | Actor/kênh/ngày giờ, ghi chú/căn cứ, lịch sử sửa/đảo và liên kết chứng từ; snapshot lúc ghi không bị thay bởi dư nợ hiện tại |
| Báo cáo | Giá trị hàng trả, cấn nợ, tiền hoàn thực chi, còn phải hoàn riêng; không ghi C thành tiền thu, giảm nợ lần hai bằng F hoặc trừ doanh thu hai lần |

Ví dụ trả riêng Su su trị giá 200.000đ: đang nợ 300.000đ tại sạp gốc thì cấn 200.000đ, không hoàn tiền, còn nợ 100.000đ; đang nợ 150.000đ thì cấn 150.000đ, phải hoàn tiền mặt 50.000đ. Không có nợ hợp lệ và đã xác minh D = 0 thì phải hoàn 200.000đ, kể cả khách lẻ. Đơn từng thanh toán đủ nhưng khách còn nợ mua khác tại cùng sạp vẫn dùng D hiện tại để cấn trước.

**Phải hoàn khác đã hoàn:** ghi phiếu trả chưa có nghĩa đã giao tiền. Chỉ khi xác nhận thực giao mới ghi thực chi; thiếu quỹ, chưa giao hoặc mất phản hồi phải giữ phần còn phải hoàn/trạng thái phù hợp theo contract, không báo đã chi. F = 0 không sinh phiếu chi, C = 0 không sinh bút giảm nợ 0. Nhãn/enum trạng thái, ngoại lệ kho/quỹ/ca và liên kết API phải thiết kế trước code; quy tắc tài chính đã chốt không phải toàn bộ state machine đã hoàn thành.

Hồ sơ legacy giữ căn cứ/chính sách tại thời điểm ghi; không tự áp lại phép chia, duyệt/chi, nhận kho lần hai hoặc sửa/xóa đè. Test Admin/manual F/C cũ chỉ là bằng chứng lịch sử; cần test mới và bằng chứng Vue/API/Flutter riêng cho quy tắc cấn nợ trước.

## Hướng dẫn giao diện và giới hạn lịch sử

CRM là công cụ Admin quản lý tại văn phòng theo [phạm vi Admin mới](crm-admin-scope.md) và [ma trận phân luồng](crm-office-workflow.md): quản lý sạp/danh mục/nhân viên một sạp/khách sỉ, thống kê và công nợ; **được nhập kho trực tiếp, cập nhật giá theo lô và điều chỉnh tồn có lịch sử/ghi chú**. Không có giỏ bán, thu tiền khách, số cân kiểm kê hoặc mở/chốt ca. Đây là yêu cầu cần triển khai/kiểm; không phải xác nhận các form mới đã chạy.

Các đoạn hướng dẫn dưới đây mô tả UI legacy theo revision đã ghi, không là bản đặc tả Vue. Hướng màu/theme, layout và form Vue cần review trong VUE-03. Inventory và bằng chứng UI cũ: [UI16 inventory](evidence/assets/crm-ui-final-inventory-20261204.json), [UI16 review](evidence/UI16-final-review-20261204.md), [bỏ bộ chọn sạp chung](evidence/CRM-aggregate-filters-20261204.md). Giữ các mốc này để đối chiếu chuyển tiếp, không tính thành nghiệm thu Vue.

## Vào hệ thống và chọn cách hiển thị

Chỉ tài khoản được cấp quyền mới có thể truy cập hệ thống. Dùng `/login` với tên đăng nhập; `/forgot-password` gửi liên kết tới email tài khoản. Form đặt lại và xác nhận mật khẩu dùng cùng bố cục. Người chưa có tài khoản hoặc không truy cập được email liên hệ quản trị viên.

Trong **Tài khoản → Giao diện**, chọn Sáng, Tối hoặc Theo thiết bị. Lựa chọn được lưu trên trình duyệt đang dùng; Theo thiết bị thay đổi theo chế độ sáng/tối của hệ điều hành. **Thông tin tài khoản** quản lý tên/email; **Bảo mật** yêu cầu xác nhận mật khẩu trước khi tiếp tục. Đăng ký công khai, email verification, passkeys và 2FA/recovery đang tắt theo cấu hình hiện hành; đợt giao diện không bật các tính năng này.

## Quản lý toàn hệ thống và lọc theo sạp

CRM mặc định thống kê tổng các sạp thuộc quyền xem. Dùng bộ lọc **Sạp** ngay trên từng trang khi cần xem riêng; lựa chọn này chỉ áp dụng cho trang đang xem. Header và thanh bên không có bộ chọn sạp chung. Khi tạo chứng từ, chọn sạp ngay trong biểu mẫu nếu có nhiều sạp hợp quyền; chứng từ có sẵn luôn giữ sạp gốc. Thông tin kỳ, trạng thái ca và chế độ xem tại **Kỳ ca toàn chợ** hoặc **Ca tại điểm**. Trên máy tính, nội dung bắt đầu ngay đầu vùng làm việc; trên màn hình nhỏ chỉ giữ thanh nút mở menu và hộp thư.

Bộ lọc trong trang dùng cho tra cứu; đổi bộ lọc không đổi sạp của lệnh ghi. Menu và hành động hiển thị theo quyền; server kiểm lại quyền khi đọc hoặc gửi lệnh. Hộp thư dẫn tới chứng từ nguồn hiện tại; đọc thông báo không xác nhận giao dịch.

Với lệnh quản lý tài chính độc lập được phép, hiển thị căn cứ, nguồn, quyền và kết quả từ Laravel. Trả/hoàn trên CRM hiển thị lịch sử R/D trước/C/F/D sau, thực chi và còn phải hoàn theo quy tắc cấn nợ trước; không có nhập tay C/F, hàng chờ duyệt thường lệ hoặc chi tiền hộ sạp. Khi mất phản hồi lệnh còn áp dụng, giữ mã và nội dung yêu cầu để tra lại, không tự phát lệnh mới. Dùng chuỗi số chính xác trong contract, phân biệt chưa biết/chưa nhập/chưa xác nhận với 0 đã biết.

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
