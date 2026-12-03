# UI09 — Điều chuyển và xử lý chênh lệch

Ngày04/12/2026, tiếp tục từ `9330e22`.

Đồng bộ10 Blade phục vụ21 mẫu route điều chuyển, nhận/kiểm chuyến, hao hụt vận chuyển, thiếu/thừa, trả về nguồn và bù trừ. Dùng header/filter/bảng/section/trạng thái/thông báo của CRM, vùng nhập và xem lại chung; tablet/mobile xếp dọc. Link mã chứng từ ngoài bảng cho phép ngắt dòng; bảng có vùng cuộn riêng. Giữ thứ tự hai đầu, tình trạng hàng, số kg, TRANSIT tự do/dành trả, lượng quan sát chưa xác minh và liên kết chứng từ nguồn.

Không đổi Livewire class, action/policy, biểu thức dữ liệu, wire/Alpine/Dusk, payload/key, version, mã lần cân hoặc preview. Các bước xuất, nhận, xác minh, duyệt căn cứ hai đầu, ghi chuỗi và đóng phần chờ vẫn là thao tác riêng. Không thêm query, polling hoặc endpoint.

## Kiểm tra

- Feature/Livewire28 test/313 assertions đạt: nháp/sửa/hủy, xuất/nhận/kiểm/hao hụt, pending/stale/replay, quyền từng đầu và người chỉ đọc, phần chờ trả, đối soát/ghi chuỗi/hủy hồ sơ. [Kết quả theo test](assets/crm-ui-transfers-tests-20261204.json).
- Native8 test nghiệp vụ đạt: khai báo cân và lượng được nhận tách riêng; mất phản hồi giữ mã lần cân/key; kiểm xong chuyến không tạo dịch chuyển; nguồn nhận0.4 rồi0.6kg; xác minh/đóng phần chờ giữ lượng tại TRANSIT; hai người xác nhận bù kiểm kê→xuất bổ sung→nhận bổ sung; COUNTING hoặc thu hồi quyền giữ chờ, không ghi nửa chuỗi hoặc tự ghi khi điều kiện vừa khôi phục.
- Visual/native bổ sung1 test đạt; tổng browser9 test/448 assertions, cộng feature là37 test/761 assertions, không error/failure/skipped. Fixture đối soát lấy từ các action của bộ native hiện hành; ca mới, nguồn/đích bổ sung, lô, chuyến, phần nhận/trả và căn cứ đều qua action thật. Xác nhận hai đầu, xem lại/ghi chuỗi và kiểm xong chuyến dùng native input/click. Biên bản chốt ca gốc không thay đổi; chuỗi bù1kg tạo đúng3 stock event, tồn nguồn0/đích21kg.
- [67 ảnh ma trận](assets/crm-ui-transfers-20261204/screens.json) cho đủ21 route: sáng1440×900/tối390×844; thêm320×640,768×1024,1280×720,1024×768,2560×1440 theo mẫu. Có nháp/đã xuất/nhận một phần, tạm giữ, thiếu, hồ sơ chờ/đã ghi, cả3 posting và8 ảnh preview native sáng/tối. Tên sạp/sản phẩm Việt dài; trả1kg, nguồn nhận0.4kg, còn chờ0.6kg. Mọi số đo đạt `scrollWidth <= clientWidth`. Mười bảy ảnh luồng native của lượt này lưu cùng thư mục với tiền tố `flow-`.
- Build, Pint, diff-check, kiểm hook155 view đạt; phép chuyển view giữ nguyên multiset mọi biểu thức Blade và hook ban đầu. UI09 đạt local; UI10–UI16 và CI/production còn chờ.

Database nguồn không bị tác động; fixture, phiên và storage dùng sandbox riêng, không backup SQL.
