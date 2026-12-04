# Ranh giới CRM văn phòng và Flutter tại điểm bán

Quyết định của người dùng ngày 04/12/2026: CRM phục vụ quản lý ở văn phòng. Nhân viên bán hàng và vận hành sạp thực hiện công việc qua ứng dụng Flutter. Tài liệu này thay thế các mô tả cũ yêu cầu nhập giao dịch tại sạp bằng Livewire trong plan và đặc tả giao diện.

## Phân luồng

| Nghiệp vụ | CRM văn phòng | Flutter qua API |
|---|---|---|
| Tổng quan, tồn, đơn, phiếu thu, lịch sử, báo cáo, ảnh chứng từ | Tra cứu tổng các sạp được cấp quyền; lọc riêng tại trang | Tra cứu theo quyền và ngữ cảnh tác nghiệp |
| Sản phẩm, nhà cung cấp, khách hàng, điểm, tài khoản, quyền và phân công | Quản lý | Tra cứu; tạo khách nhanh theo quyền khi bán |
| Kỳ ca toàn chợ, tồn đầu, nợ đầu, chuyển sổ, giá nhập theo lô | Quản lý, khởi tạo và phê duyệt | Đọc dữ liệu được cấp quyền |
| Kế hoạch nhập | Lập, sửa, gửi và hủy kế hoạch | Xem kế hoạch và xác nhận hàng thực nhận |
| Bán, thu nợ riêng, nhận trả, đảo đơn và chỉnh giá đơn tại sạp | Xem chứng từ và lịch sử | Nhập, xác nhận, preview, ghi giao dịch |
| Nhận hàng nhà cung cấp, tạm giữ/giải tỏa, hao hụt | Xem chứng từ và lịch sử | Ghi nhận thực tế và đính kèm bằng chứng |
| Điều chuyển | Xem hồ sơ và đối chiếu thiếu/thừa | Tạo/sửa/hủy nháp, xuất, nhận, kiểm tra hàng và hao hụt trên đường |
| Trả điều chuyển | Xem; đóng phần còn lại để giải phóng lượng dành theo hồ sơ | Tạo trả, nhận trả và xác nhận lượng còn lại thực tế |
| Bù điều chuyển sau đối soát | Lập/hủy hồ sơ, chấp thuận áp chuỗi sau khi đủ bằng chứng | Xác minh thực tế ở nguồn và đích |
| Kiểm kê kho | Xem số cân/bằng chứng đã lưu; duyệt, trả sửa hoặc hủy kiểm kê | Bắt đầu, nhập số cân, tải ảnh, gửi duyệt và chốt ca |
| Kiểm đếm quỹ | Xem; duyệt hoặc trả sửa | Bắt đầu, nhập số tiền, gửi duyệt và chốt ca |
| Bàn giao tiền | Xem; giải quyết chênh lệch và trách nhiệm | Lập/gửi, giao tiền, xác nhận thực nhận hoặc báo chênh lệch |
| Nộp tiền quản lý | Xem; người nhận xác nhận; người có quyền xác minh chưa giao và hủy phiếu | Người giữ quỹ lập phiếu nộp |
| Phiếu thu sai, tài chính trả/đảo đơn | Lập hồ sơ điều chỉnh, phân bổ, duyệt hoặc từ chối | Xem kết quả xử lý theo quyền |
| Hoàn tiền | Duyệt nghĩa vụ hoàn, theo dõi số đã/chưa trả | Lập ý định chi, xác nhận chi hoặc hủy ý định chi |
| Nguồn tiền/quỹ theo ca | Lịch sử và đối soát | Xác nhận tiền thực nhận tại sạp |

Mỗi quyền nghiệp vụ vẫn được kiểm tra theo người dùng, sạp và chứng từ. Quyền bán hàng của vai trò không mở lại chức năng bán trên CRM. Không thay đổi domain action hoặc quyền API chỉ để ẩn nút web.

## Hành vi trên web

- Không có bộ chọn sạp chung trên header/sidebar. Các trang đọc mặc định tổng trong quyền, bộ lọc trang không tạo ngữ cảnh tác nghiệp chung.
- Chỉ các biểu mẫu quản lý còn hoạt động mới chọn sạp cục bộ hoặc khóa sạp theo chứng từ gốc.
- Menu và chi tiết chứng từ chỉ dẫn đến trang tra cứu hoặc lệnh quản lý được phép. CRM không có giỏ hàng, nút bán, thu tiền, nhận hàng thực tế, nhập số cân hay mở/chốt ca.
- Các URL tác nghiệp cũ trả HTTP 403 kèm hướng dẫn dùng Flutter. Trait `RequiresFieldApp` chặn lúc mount và mỗi lần hydrate Livewire. Trang vừa đọc vừa duyệt kiểm tra từng quyết định và từng lệnh công khai; snapshot cũ không được ghi giao dịch tại sạp.
- API `/api/v1/*`, action, idempotency, ledger, phân quyền sạp và cơ chế thu hồi thiết bị tiếp tục phục vụ Flutter. Session web không thay thế token thiết bị của API.

## Kiểm chứng và tiến độ

Các kết quả WEB01–WEB12 và UI16 trước 04/12 là bằng chứng lịch sử của phạm vi cũ. Kiểm thử web tác nghiệp được chuyển thành kiểm thử đọc/duyệt và từ chối lệnh ngoài kênh. Các kiểm thử action/API vẫn kiểm chứng FIFO, tiền, idempotency, phiên bản và các nghiệp vụ tại sạp. Không dùng việc chặn web làm bằng chứng rằng giao diện Flutter đã hoàn tất.

Checklist kỹ thuật B01–B19 vẫn mô tả backend/API cùng CRM quản lý. Flutter B20–B25 vẫn 0/68; chưa có ứng dụng Flutter để nghiệm thu trên thiết bị. [Bằng chứng sửa phân luồng](evidence/CRM-office-channel-20261204.md) ghi kết quả thực chạy của đợt này.
