# Chờ chốt giá phiếu nhập — ST-003

Nguồn đọc lại bằng Stitch MCP ngày08/12/2026: project12100456644064816762, frame node_11790908618843363945. Tên metadata vẫn là “Lô chờ giá & Tất cả lô”, nhưng nội dung HTML mới là **Chờ chốt giá phiếu nhập**, gom dòng sản phẩm theo phiếu để chốt giá hàng loạt. Bản này thay đặc tả ST-003 ngày07/12 trong vòng UI-only; không thay màn Inertia hoặc backend cũ.

Nguồn nguyên bản: [HTML MCP](stitch-source/ST-003-pricing-20261208.html); checksum tại [manifest](stitch-source/ST-003-pricing-20261208.manifest.json). MCP trả screenshot rỗng. Ảnh nguồn cần render từ HTML này và ghi rõ xuất xứ, không gọi đó là screenshot API Stitch.

- [x] Hai tab Còn thiếu giá/Đã chốt gần đây, đếm từ state phiên.
- [x] Bộ lọc sạp/NCC/loại giá thiếu dùng select tìm kiếm, menu portal và arrow mé phải.
- [x] Bảng8cột theo frame: chọn dòng, Phiếu nhập & Sạp, Sản phẩm & NCC, SL nhận, Giá vốn, Giá bán, Trạng thái cước, Ghi chú. Giá thiếu viền đỏ; số căn phải, Inter, khối chính full width.
- [x] Lưu & Chốt giá hàng loạt chỉ áp dụng dòng đang chọn và đang hiển thị. Có xem lại/xác nhận, toast/focus lỗi, chặn giá trống/sai; giá0 hợp lệ, giữ4số lẻ. Chốt hai cờ giá theo dòng sau khi đủ hai giá.
- [x] Chỉ lấy sản phẩm thực nhận>0, không cho nháp/chờ nhận vào danh sách. Kiểm toàn bộ batch trước cập nhật; snapshot/replay/stale không làm chốt một phần hoặc ghi lặp.
- [x] Lịch sử chốt giá trong phiên; ghi chú chốt giá thuộc event, không sửa ghi chú/sản phẩm/NCC/lượng của phiếu đã nhận. Danh sách/chi tiết phản ánh giá và cờ chốt mới.
- [x] Router `/lot-costs`, sidebar Chờ chốt giá, chi tiết phiếu có link `/lot-costs?code=…`; link mã phiếu quay lại đúng chi tiết. Giữ URL cũ để không làm hỏng các liên kết đã nối.
- [x] Build/typecheck và40test liên quan đạt. Test gồm giá chính xác/0, khóa cấu trúc, chỉ dòng chọn, all-or-nothing, stale/replay, router/render, form/nhận/chi tiết và reload URL.
- [ ] Browser tương tác, đối chiếu ảnh nguồn/CRM và nghiệm thu toàn frame còn chờ; không tick nghiệm thu chỉ từ build/test.

Lượt QA sau commit e9eada0: công cụ tìm được Chrome window2949830 nhưng getApp báo cửa sổ minimized; launch_app Chrome rồi thử lại vẫn cùng lỗi. Browser connector báo Local browser access is unavailable for this chat. Chưa mở được màn mới hoặc chụp ảnh trong lượt này; không dùng screenshot cũ để chứng nhận. Cần Chrome được khôi phục hoặc kết nối browser khả dụng để kiểm trực tiếp tiếp tục.

Fixture hiện có24dòng thực nhận; không giả số4/12 của frame. Bảng giới hạn chiều cao540px và cuộn, giữ header để danh sách nhiều dòng không kéo dài trang vô hạn. Lịch sử rỗng trước lần chốt đầu tiên, không bịa người/thời điểm chốt. Dòng có đủ hai giá nhưng chưa chốt vẫn nằm hàng đợi với nhãn Chờ chốt giá; filter mặc định giữ các dòng này để có thể chốt tiếp.

Các frame ST-009/010/011/049/050 đã tải lại từ MCP và SHA256 trùng bản source nhóm đã lưu. ST-002 và chi tiết tiếp tục giữ khoảng cách cột và5trạng thái KH chốt. Toàn bộ luồng là mock trong bộ nhớ, refresh khôi phục fixture; chưa ghi API/kho/FIFO/giá vốn thật. Database không đổi, không backup SQL.
