# UI06 — Kho và kiểm kê

Ngày04/12/2026, tiếp tục từ `b23622a`.

Đồng bộ15 mẫu route kho/tồn đầu/lô/tạm giữ/hao hụt/kiểm kê qua10 Blade bổ sung và mẫu tồn kho đã hoàn thành ở UI03. Header, filter, bảng, section, trạng thái, thông báo và nhóm xác nhận dùng hệ CRM sage sáng/tối. Bảng giữ vùng cuộn riêng; nhãn nút dài xuống dòng và nhóm hành động tự ngắt hàng. Biểu mẫu nhiều lô vẫn dùng toàn vùng làm việc.

Giữ nguyên biểu thức dữ liệu, formatter, timezone, wire/Alpine/Dusk, request key/payload, quyền giá, endpoint ảnh và các bước ghi sổ. Không đổi Livewire class, action, controller hoặc policy; không thêm query/polling. Chuyển tình trạng giữ tổng kg, hao hụt giảm đúng tình trạng, số cân trống khác0; chốt ca vẫn là thao tác riêng sau duyệt. Phần đóng quỹ FINANCIAL tiếp tục được nghiệm thu trong UI13.

## Kiểm tra

- Feature/Livewire46 test/479 assertions đạt: tồn đầu0 và khác0, sửa nháp/stale, tồn tại mốc, kho toàn chợ, quyền xem nhiều sạp/lô, không lộ giá, kiểm kê/lịch sử và hàng quan sát chưa xác minh, upload/đọc ảnh riêng tư.
- Browser nghiệp vụ5 test/222 assertions đạt: xác nhận tồn đầu, đổi sạp hủy giữ nháp, đối chiếu kho/sổ; tạm giữ3kg, kiểm kê/hủy/lập lại/duyệt/chốt từ27 xuống26kg; mất phản hồi sau commit và thử lại cùng key không ghi trùng; đăng nhập/đăng xuất desktop/tablet. Session database đúng cấu hình CRM.
- Visual1 test/91 assertions đạt; [41 ảnh và số đo](assets/crm-ui-inventory-20261204/screens.json) cho15 route, thêm tồn đầu nháp/đã chốt, xác nhận bắt đầu kiểm kê và form kiểm kê. Sáng1440×900/tối390×844, bổ sung1280×720,768×1024,320×640,2560×1440 theo mẫu. Tên Việt dài, giá chờ, lượng lẻ1.125kg, dòng SELLABLE/HOLD và trạng thái COUNTING có dữ liệu thật từ action trên sandbox. Phép đo body ở320px được đính chính bên dưới. Sáu ảnh luồng native được lưu cùng thư mục với tiền tố `flow-`.
- Tổng52 test/792 assertions; [kết quả theo test](assets/crm-ui-inventory-tests-20261204.json). Build, Pint, diff-check và kiểm hook155 view đạt.

Lượt chụp chuẩn bị dùng sai selector `market-stock` thay vì `stock-market`; năm test nghiệp vụ trong cùng lượt vẫn đạt. Sửa công cụ chụp và chạy riêng lại visual thành công; chỉ dùng bộ41 ảnh cuối. Dữ liệu không được giả lập trong DOM.

UI06 đạt gate local; UI07–UI16 còn chờ. MySQL, storage/session thử biệt lập; database ứng dụng nguồn không thay đổi, không backup SQL.

## Đính chính phép đo ở UI08

Form sửa tồn đầu320px ban đầu tràn7px; phép so với `innerWidth` có cả rãnh thanh cuộn đã bỏ sót. UI08 sửa wrapper ô ngày giờ của Flux bằng `min-width:0`, không sửa giá trị hoặc validation; [ảnh/số đo kiểm lại](assets/crm-ui-edge-20261204/screens.json) đạt sáng/tối với `scrollWidth <= clientWidth`. Bộ41 ảnh UI06 giữ làm lịch sử của commit gốc; phần đã sửa nằm trong bằng chứng UI08.
