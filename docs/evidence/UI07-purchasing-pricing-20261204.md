# UI07 — Nhập hàng và giá nhập

Ngày04/12/2026, tiếp tục từ `30c1983`.

Đồng bộ8 Blade phục vụ11 mẫu route: phiếu dự kiến index/create/edit/show/receive, thực nhận index/show, danh sách giá nhập và lịch sử giá, gồm hai alias chi phí hiện hành. Tiêu đề, bộ lọc, bảng, section, nhóm xác nhận và thông báo dùng hệ CRM sáng/tối. Các cột kg/tiền căn phải; bảng cuộn trong vùng riêng, form nhiều sản phẩm dùng toàn vùng làm việc.

Giữ dữ liệu dự kiến/đã nhận/còn chờ, ca nhận, số phiên bản, giá4 chữ số lẻ, ngày hẹn, giá0/chưa có giá, lý do thừa/thiếu, ảnh và endpoint riêng tư. Bước xem lại số cân hoặc giá vẫn tách khỏi xác nhận ghi sổ. Không thay Livewire class/action/policy, key/payload, query hoặc polling; hai alias tiếp tục dùng cùng component.

## Kiểm tra

- Feature/Livewire57 test/454 assertions đạt: tạo/sửa/gửi/hủy/đóng thiếu phiếu, decimal và ngày từng dòng, stale/pending/replay, thu hồi quyền giữa form, nhận nhiều đợt, ảnh qua cookie và scope hiện hành; bổ sung giá0, lô hết hàng chờ giá, giá tại mốc và không viết lại lịch sử đã chụp.
- Browser nghiệp vụ3 test/187 assertions đạt: tạo nháp/validation/gửi, thực nhận96 rồi4kg tạo hai lô; nhân viên đọc phiếu không thấy nhà cung cấp/giá; lô hết hàng được bổ sung giá rồi đối chiếu báo cáo, CSV và quyền sau thu hồi. Session database trên MySQL thử riêng.
- Visual1 test/66 assertions đạt; [32 ảnh và số đo](assets/crm-ui-purchasing-20261204/screens.json) cho11 route và hai trạng thái show nháp/nhận một phần, gồm cả hai alias. Sáng1440×900/tối390×844; thêm320×640,768×1024,1280×720,1024×768 cho form nhiều dòng và giá nhập. Nhà cung cấp/sản phẩm tên Việt dài, lượng5.125kg, giá0 đã biết và lô chưa có giá là dữ liệu từ action thật; không tràn ngang body. Năm ảnh native nhận hàng/lưu giá/lịch sử được lưu cùng thư mục với tiền tố `flow-`.
- Tổng61 test/707 assertions, không error/failure/skipped; [kết quả theo test](assets/crm-ui-purchasing-tests-20261204.json). Build, Pint, diff-check và kiểm hook155 view đạt. UI07 đạt gate local; UI08–UI16 còn chờ, chưa tuyên bố CI/production đã nghiệm thu.

Database ứng dụng nguồn không thay đổi; toàn bộ fixture, phiên và storage kiểm thử nằm trong sandbox, không phát sinh backup SQL.
