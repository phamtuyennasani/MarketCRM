# Kỳ vận hành — ST-004 / ST-045 / ST-087

Đọc mới bằng Stitch MCP ngày08/12/2026. Project12100456644064816762; nguồn nguyên bản tại stitch-source/ST-004-periods-20261208.html, ST-045-periods-20261208.html và ST-087-periods-20261208.html; checksum tại manifest cùng thư mục. MCP trả screenshot rỗng.

ST-004 và ST-087 có cùng nội dung main: danh sách năm trạng thái, form nháp ở5/12 và sạp ở7/12. Dùng chung BusinessPeriods.vue, giữ hai route theo catalog. ST-045 là bố cục2×2card xác nhận kích hoạt/hủy/bỏ qua/chặn đóng kỳ, dùng BusinessPeriodActions.vue. Không tự dựng bảng duyệt kiểm kê trong frame chỉ có quản lý kỳ.

- [x] Danh sách đủ Nháp/Đang hoạt động/Đang đóng/Đã đóng/Đã hủy; chọn kỳ chuyển context router, tiến độ sạp tính từ participant snapshot.
- [x] Form nháp có hai ngày thư viện Datepicker, nhãn chỉ đọc và mã tùy chọn. Kết thúc bằng bắt đầu+1ngày, kiểm ngày lịch/tháng/năm/nhuận, không trùng ngày kỳ chưa hủy, không trùng mã. Không có tên kỳ nhập tự do.
- [x] Nhãn chính lấy ngày ca bắt đầu theo KH, ví dụ Ca ngày04/12/2026. Hai ngày thực tế vẫn trong trường và thông tin chỉ đọc; không dùng lại nhãn hai ngày làm tên ca.
- [x] Sạp theo cấu hình được chụp vào từng kỳ, loại SKIPPED/NOT_OPERATING khỏi mẫu số. Fixture đầy đủ6sạp, active3/4 thay số mẫu3/5 đang không khớp bốn hàng nguồn. Không đổi sạp chưa hoạt động hoặc ca đang mở thành đã chốt để khớp mẫu.
- [x] Kích hoạt nháp chuyển kỳ trước từ Active sang Closing, không mở ca. Hủy chỉ nháp, giữ lịch sử; không xóa kỳ đã phát sinh. Bỏ qua chỉ sạp chưa mở, cần lý do≤1.000ký tự. Không bỏ qua ca đang mở/kiểm kê/chờ duyệt quỹ/đã chốt. Đóng chỉ khi mọi participant phải vận hành hoàn tất; không chốt ca thay nhân viên.
- [x] Guard phiên bản, trạng thái và gửi lặp trong helper mock, validate trước trả state mới, không sửa fixture nguồn.
- [x] Sidebar/Dashboard đã có link ST-004 nay mở component thật. ST-045/ST-087 giữ sidebar ST-004 active. Mã kỳ/sạp qua query; unknown không tự mở kỳ khác. Link Xem ca mở panel chỉ đọc, không href# hoặc fake writer.
- [x] Inter/desktop full width, CSS theo token hiện tại, form5/12–roster7/12, bốn card thao tác; focus/disabled/error/entry motion/reduced motion, select sạp tìm kiếm/portal. DateField dùng label theo ngữ cảnh thay aria/placeholder Ngày giao cố định.
- [x] Typecheck/build và52test liên quan đạt (12ca kiểm period/list/context/guard,40ca purchase/router liên quan); entry474,15kB, lazy load các màn mới. Audit component/router đối chiếu live MCP đạt.
- [x] Browser thực kiểm mock tạo/kích hoạt/hủy/skip/close, ngày sai/đúng, select tìm kiếm/bàn phím và desktop1280/rộng; có3cặp ảnh nguồn/CRM. [Bằng chứng/mốc ảnh](../evidence/business-periods-ui-20261208.md).
- [ ] Nghiệm thu100% toàn frame/mọi trạng thái và keyboard/focus/reduced-motion trực tiếp còn chờ; không chép tick revision Inertia cũ vào vòng mới.

Route chính /business-periods; thao tác /business-periods/actions?period=KY-0412; xem kỳ/ca /business-periods/review?period=KY-0312&site=3. Query chọn đúng kỳ; khi vào trang thao tác không query, mỗi card hiển thị rõ kỳ fixture tương ứng theo bố cục nguồn. Sau một hành động trong phiên, danh sách/participant/trạng thái nút cùng cập nhật. Mất state khi refresh về fixture; không giả lưu server hoặc backend result.

Không gọi Office API/DB, không nối quyền/writer thật, không mở/chốt ca, nhập số cân kiểm kê hoặc xác nhận quỹ. Đây là mock hành vi giao diện. Dashboard còn nhãn hàng đợi Duyệt kiểm kê theo source cũ, trong khi MCP ST-004 hiện không có nội dung duyệt; không dùng việc có route kỳ để chứng nhận luồng duyệt đó đã hoàn thành. Database nguồn không đổi, không backup SQL.

Kiểm kê lại MCP:244screen,91CRM Sáng/89Tối. Login ST-022 không còn trong live catalog; frame mới Thêm sản phẩm mới (Modal) được gắn ST-092 /products/create để làm cùng nhóm sản phẩm. [Danh sách hiện tại](../../DANH_SACH_CRM_HIEN_TAI.md) có11route source/80chờ triển khai, chưa nghiệm thu toàn frame nào của vòng mới.

Sau browser QA: card kỳ Đã đóng/Đã hủy/Nháp có nhãn rõ theo trạng thái, không báo Còn sạp chưa chốt sau hoàn tất; card kích hoạt/hủy chỉ mô tả hành động khi đúng Nháp. DateField formatdd/MM/yyyy và breadcrumb bỏ nhãn QA. Build/typecheck mới đạt,17router/render rồi6period-render đạt sau sửa.
