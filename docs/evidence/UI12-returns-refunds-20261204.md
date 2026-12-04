# UI12 — Tài chính trả/đảo và hoàn tiền

Ngày04/12/2026, tiếp tục từ `b038d05`.

Đồng bộ12 Blade cho10 mẫu route xử lý tài chính RETURN/VOID, nghĩa vụ hoàn, lập lần chi và xác nhận/hủy. Header/filter/bảng/section/thông báo dùng hệ CRM, vùng nhập gọn và xếp dọc trên mobile; số tiền ở bảng căn phải. Khối xác nhận đặt sau căn cứ/preview; mã, người nhận và căn cứ dài được ngắt dòng, hai nguồn nhận trả/đảo có nhãn riêng. Giữ phân biệt giá trị hàng, giảm nợ, đã duyệt hoàn, đã thực chi, đang dành và còn phải hoàn; lưu lần chi vẫn diễn ra trước xác nhận thực giao.

Không đổi PHP, action/policy, query, dữ liệu, wire/Alpine/Dusk, payload/key hoặc version. Chuyển view giữ multiset biểu thức Blade và hook ban đầu, chỉ dời include xác nhận. Không thêm polling, endpoint hoặc thư viện. Build cuối có breakpoint đồng bộ cho khối căn cứ trong form; assets được build trong thư mục tạm rồi xuất manifest sau cùng bằng thay thế atomic, giữ các assets cũ đang được tham chiếu.

## Kiểm tra

- Feature/Livewire37 test/455 assertions đạt: mọi trang đọc/lệnh không tự ghi khi mở, preview và xác nhận số lượng chính xác, nguồn RETURN/VOID, duyệt giảm nợ/hoàn, số tiền đã dành/thực giao/phần còn lại, mất phản hồi/tra cứu, quyền hiện tại và lịch sử, nợ đầu của đơn cũ và nguồn thanh toán đúng. [Kết quả từng ca](assets/crm-ui-refunds-tests-20261204.json).
- Native2 test hiện hành đạt: duyệt hoàn125000/giảm nợ75000; lưu lần chi100000 khi thực chi vẫn0; xác nhận thực giao60000, còn phải hoàn65000 và số đang dành về0; quỹ từ550000 còn490000. Mất phản hồi lưu lần chi giữ key/payload, tra cứu chỉ đọc; xác minh chưa giao rồi hủy không tạo thực chi hoặc đổi quỹ.
- Native/visual bổ sung1 test đạt: tạo hai nguồn kho cũ qua bán→nhận trả0.500kg và bán→đảo chưa giao, sau đó đăng ký hồ sơ RETURN/VOID bằng form thật trong ca tiền. Chốt kho/mở quỹ/thu tiền dùng action thật; metadata kích hoạt B19 là fixture kiểm thử, không thay chứng minh chuyển sổ công khai. Hai nguồn cũ có màn đối chiếu legacy riêng; khoản trả mới tiếp tục qua duyệt, lưu lần chi và xác nhận giao một phần bằng input/click thật; reconcile đạt.
- Browser cuối cùng3 test/281 assertions; cộng feature là40 test/736 assertions, không error/failure/skipped. Lượt visual đầu dừng ở click xem trước không phát sinh Livewire request; đã dùng một native pointer action sau khi kích hoạt trang, cuộn và kiểm nút nhận được click, rồi chạy lại riêng ca visual. Không đổi source nghiệp vụ hoặc assertion; JSON giữ cả hai lượt.
- [61 ảnh ma trận](assets/crm-ui-refunds-20261204/screens.json): đủ10 route và các decision confirm/cancel, RETURN/VOID trước chuyển sổ và khoản trả có thanh toán, danh sách rỗng/có dữ liệu, chờ duyệt/đã duyệt/hoàn một phần, lần chi đã lưu và người nhận dài. Sáng1440×900/tối390×844, thêm320×640,768×1024,1280×720,1024×768,2560×1440; preview và nút cuối được chụp tại vị trí cuộn tương ứng. Mọi ảnh đạt `scrollWidth <= clientWidth`. Thêm6 ảnh native mới với tiền tố `flow-`, tổng67 ảnh.
- Build, Pint, hook155 view và diff-check đạt. UI12 đạt local; UI13–UI16 và CI/production còn chờ.

Database nguồn không thay đổi; fixture/phiên/storage dùng sandbox riêng, không backup SQL.
