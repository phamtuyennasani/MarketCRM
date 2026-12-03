# UI08 — Bán hàng và xử lý sau bán

Ngày04/12/2026, tiếp tục từ `049afad`.

Hoàn thiện10 mẫu route bán hàng, nhận trả, đảo đơn và điều chỉnh giá. Giữ mẫu bán hàng UI03, đồng bộ sáu Blade danh sách/chi tiết/form và snapshot doanh thu dùng trong kiểm kê/đóng ca. Header, filter, bảng FIFO, summary, trạng thái và thông báo dùng hệ CRM sage sáng/tối. Mã đơn/tiêu đề đứng trước thông tin thanh toán. Form xử lý có vùng nhập và vùng xem lại; trên màn hình hẹp xếp dọc, tổng nhận trả hiện nhãn/giá trị theo từng cặp để đọc số tiền dài.

Không thay Livewire class, action/policy, request key/payload, preview token, ảnh riêng tư, điều kiện mở ca, xác nhận chưa giao hàng hoặc xác nhận sửa giá. Giữ giá4 số lẻ, kg3 số lẻ, nhóm/FIFO/phân bổ làm tròn, dữ liệu lúc mua, tiền/nợ và link phiếu thu; nhận hàng vẫn phân biệt với quyết định tài chính/chi hoàn.

## Kiểm tra

- Feature/Livewire65 ca cuối theo ID/717 assertions đạt: FIFO/làm tròn, preview hết hạn/stale/pending/replay, phạm vi lịch sử nhiều sạp, nhận trả/đảo/chỉnh giá, quyền ảnh và checkout tiền/nợ/tiền thừa; kiểm kê/đóng ca hồi quy consumer snapshot doanh thu. Lượt đầu64/65 đạt; ca còn lại yêu cầu nhãn sạp ngừng hoạt động. Bộ lọc chung trước đó chỉ ghi “lịch sử”; đã bổ sung “Ngừng hoạt động (lịch sử)” và chạy lại cả `DocumentListScopeTest`:7 test/74 assertions đạt, không sửa assertion hoặc quyền. [JSON theo ID và mọi lượt](assets/crm-ui-sales-tests-20261204.json) ghi rõ nguồn JUnit cuối của từng ca.
- Native/visual11 test/405 assertions đạt, gồm10 test nghiệp vụ: bán12kg phân bổ8+4; hai phiên thay đổi tồn buộc xem lại; mất phản hồi sau commit giữ key; nhận trả sau ca cũ, hàng bán được/tạm giữ/hủy, retry không ghi trùng; chỉnh giá0 có xác nhận; checkout trả một phần/không trả/khách lẻ và thu nợ stale/pending, snapshot lúc mua giữ nguyên. Session database đúng cấu hình CRM.
- [32 ảnh ma trận](assets/crm-ui-sales-20261204/screens.json):10 route và hai biến thể chi tiết đã đảo/điều chỉnh, sáng1440×900/tối390×844; thêm320×640,768×1024,1280×720,1024×768,2560×1440 theo mẫu. Tên Việt dài, đơn gần12tỷ đồng, giá4 chữ số lẻ, lượng5.125kg và xác nhận nhận trả hơn5tỷ đồng được tạo/đọc qua action thật. Nhập số cân/lý do preview bằng native keyboard. Mười ảnh luồng native lưu cùng thư mục với tiền tố `flow-`.
- Rà phép đo ở320px phát hiện `innerWidth` bao gồm rãnh thanh cuộn15px, bỏ sót phần tràn6px ở kho UI03 và7px ở form tồn đầu UI06. Wrapper input trong grid Flux giữ intrinsic width của ô ngày giờ; bổ sung `min-width:0` trên wrapper, giữ input/value/validation. [Tám ảnh/số đo kiểm lại](assets/crm-ui-edge-20261204/screens.json) cho kho, tồn đầu và chi tiết ô ngày giờ sáng/tối đạt `scrollWidth <= clientWidth`. Đã đính chính tài liệu UI03/UI06 và giữ ảnh cũ làm lịch sử. Công cụ chụp tiếp theo dùng `clientWidth`.
- Tổng76 ca cuối/1122 assertions,32 ảnh ma trận +10 ảnh native +8 ảnh mép trang. Build, Pint, diff-check và kiểm hook155 view đạt. UI08 đạt local; UI09–UI16 và CI/production chưa nghiệm thu trong bước này.

Database ứng dụng nguồn không bị tác động; kiểm thử dùng MySQL/storage/session riêng, không backup SQL.
