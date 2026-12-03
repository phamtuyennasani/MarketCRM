# UI10 — Kỳ kinh doanh và ca làm việc

Ngày04/12/2026, tiếp tục từ `30d5a1c`.

Đồng bộ4 Blade cho4 route periods/shifts index/show: header, bảng, vùng nhập giới hạn800px, section, thông báo và nút cho phép xuống dòng. Trang vẫn dùng toàn bộ chiều rộng. Kỳ toàn chợ, ca tại sạp và chế độ kho/kho và tiền được giữ riêng; mở ca và kích hoạt/đóng kỳ vẫn phải xem lại/xác nhận như trước. Giữ phần quỹ, số dư theo sổ, giờ thực tế, trạng thái kiểm kê và liên kết kiểm đếm quỹ. Giao diện cash-count/close-report tiếp tục thuộc UI13.

Thêm liên kết đọc biên bản chốt ca cho ca CLOSED có snapshot và người có quyền `shifts.view` cùng `stock.view` tại sạp. Kiểm sự tồn tại bằng subquery trên SELECT ca đang có, không tạo truy vấn báo cáo riêng hoặc polling. Không đưa ID snapshot vào public resource. Giữ kiểm quyền ở route đích; ca lịch sử thiếu snapshot không hiển thị liên kết. Đây là bổ sung điều hướng đọc, không thay action đóng ca, policy hoặc ledger.

## Kiểm tra

- Feature/Livewire cuối cùng22 test/174 assertions đạt: tạo/kích hoạt/nghỉ kỳ, ca chưa đủ tồn đầu, chặn chuyển sổ, mở quỹ công khai, pending/stale/lookup và kiểm lại quyền. Thêm test hồi quy cho liên kết biên bản: có/thiếu snapshot, thiếu quyền đọc báo cáo và ngoài sạp. [Kết quả mọi lượt và từng ca cuối](assets/crm-ui-shifts-tests-20261204.json).
- Browser cuối cùng5 test/225 assertions đạt. B04 thực hiện tạo/kích hoạt kỳ, tồn đầu0/7.125kg và đọc lại. B19 thực hiện prepare→freeze→nợ đầu0/125000→activate→nguồn250000→mở ca quỹ công khai; kiểm nguồn chỉ dùng một lần và reconcile. Mất phản hồi mở quỹ0 giữ nguyên key/payload và tra cứu chỉ đọc. Visual/native bổ sung xác nhận liên kết biên bản và kiểm ACL, kể cả ca lịch sử không có snapshot.
- Tổng27 ca cuối/399 assertions, không error/failure/skipped. Lượt browser đầu có1 error do build Vite chạy đồng thời lúc trang đọc manifest; log sandbox ghi rõ manifest tạm thời chưa có lúc21:37:05 UTC. Đã hoàn tất build, chạy lại đúng ca bị ảnh hưởng và đạt; kết quả JSON giữ cả lượt lỗi và lượt đạt, không đổi assertion hoặc nghiệp vụ để vượt kiểm tra. Test feature mới ban đầu sai scope khóa ngoại và chưa cấp quyền stock.view cho actor đủ quyền; đã sửa fixture đúng quan hệ và quyền, giữ nguyên các assertion hành vi rồi chạy lại.
- [31 ảnh ma trận](assets/crm-ui-shifts-20261204/screens.json) sáng1440×900/tối390×844, thêm320×640,768×1024,1280×720,1024×768,2560×1440. Có kỳ nháp/active/closing, ca kho/ca tiền/closed/counting, tạo kỳ, xác nhận kích hoạt, mở ca và biên bản qua liên kết native. Tên sạp Việt dài; mọi ảnh đạt `scrollWidth <= clientWidth`. Thêm8 ảnh native B04/B19 mới lưu với tiền tố `flow-`.
- Fixture visual dùng bộ SettlementCorrectionsBrowserTestCase: chốt kho và mở/thu tiền qua action thật, metadata kích hoạt B19 là fixture kiểm thử. Chứng minh chuyển sổ công khai nằm ở ca B19 riêng ở trên; không suy từ fixture.
- Build, Pint, PHPStan phần PHP/test thay đổi, hook155 view và diff-check đạt. UI10 đạt local; UI11–UI16 và CI/production còn chờ.

Database nguồn không thay đổi; phiên, fixture và storage nằm trong sandbox, không backup SQL.
