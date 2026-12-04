# UI13 — Quỹ, bàn giao và chuyển sổ

Ngày04/12/2026, tiếp tục từ `d6ecff3`.

Đồng bộ19 Blade cho21 mẫu route: nguồn tiền, phiên quỹ, kiểm quỹ và liên kết từ ca, báo cáo đóng ca, bàn giao/phần bàn giao, nộp tiền và chuyển sổ. Header/filter/bảng/section dùng hệ CRM, form gọn800px, nút và mã dài ngắt dòng. Khối xác nhận nằm sau phần đối chiếu; trạng thái chưa nhập/chưa tính/chưa xác nhận khác số0 đã biết. Khi cấp thêm quỹ, preview hiện mã và số tiền nguồn từ DTO đã có, không thêm query. Nếu nguồn không còn trong trang hiện tại, hiện thông báo đối chiếu thay vì suy ra số0.

Không đổi PHP/action/policy/payload/enum, điều kiện quyết định, polling hoặc quyền. Các nhãn enum/số tiền thô còn có trong màn quỹ được ghi nhận để chuẩn hóa hiển thị ở UI16. Không thay đổi cơ chế truy vết số tiền, ghi trách nhiệm hoặc chia lại phần giữ hộ.

## Kiểm tra thực chạy

- [Kết quả và toàn bộ lượt thử](assets/crm-ui-cash-tests-20261204.json):36 feature/525 assertions;9 browser/655 assertions; tổng45 ca cuối/1180 assertions, không error/failure/skipped.
-7 ca browser công khai của CashClose, CutoverAndCashOpening và PaymentsFoundation giữ nguyên input/click và assertion: kiểm đếm chênh lệch không sửa số dư sổ, người giữ cũ thực nhận, nộp thiếu và mất phản hồi, nguồn tiền dùng một lần/phân trang, chuyển sổ0 và125.000đ rồi mở quỹ250.000đ.
- Ca ma trận quỹ dùng real action/Livewire command để dựng các bước save/submit/return/approve/close, create/save/send, receive/dispute/resolve/release và confirm/cancel; trình duyệt đăng nhập hai người để xem từng route, riêng cấp nguồn25.000đ nhập/chọn/xác nhận native. Số dư300.000→325.000→265.000đ; đếm255.000đ lệch-10.000đ, sổ vẫn265.000đ. Phần giao155.000 nhận100.000/ghi trách nhiệm10.000/còn45.000đ; phần giữ100.000 nhận20.000/còn80.000đ. Reconcile kho/quỹ/công nợ/điều chỉnh đạt. Fixture gốc có metadata chuyển sổ riêng cho kiểm thử; không dùng nó thay bằng chứng B19 native công khai.
- Ca ma trận chuyển sổ giữ toàn bộ luồng native công khai prepare/freeze/tồn nợ0 và125.000/activate/mở quỹ; chỉ thêm chụp ảnh, không bỏ assertion. Lượt ma trận đầu dừng ở kỳ vọng sai root sau redirect cash-count khi đã có biên bản; sửa selector riêng trong harness và chạy lại thành công. JSON lưu cả lượt lỗi và lượt đạt.
- [83 ảnh quỹ](assets/crm-ui-cash-core-20261204/screens.json) và [25 ảnh chuyển sổ](assets/crm-ui-cash-cutover-20261204/screens.json), đủ sáng1440×900/tối390×844 và cạnh320×640,768×1024,1280×720,1024×768,2560×1440. Tất cả đạt `scrollWidth <= clientWidth`. Thêm15 ảnh native mới `flow-`, tổng123 ảnh. Đã xem preview cấp tiền và bàn giao mobile; số tiền nguồn25.000đ có mặt trước nút ghi sổ.
- Build staging/đổi manifest sau cùng, Pint19 view, hook155 view và diff-check đạt. UI13 đạt local; UI14–UI16, CI/production còn chờ.

Database nguồn không thay đổi; fixture/phiên/storage dùng sandbox riêng, không backup SQL.
