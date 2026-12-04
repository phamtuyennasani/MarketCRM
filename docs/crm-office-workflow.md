# Ranh giới CRM văn phòng và Flutter tại điểm bán

Quyết định của người dùng ngày 04/12/2026: CRM phục vụ quản lý ở văn phòng. Nhân viên bán hàng và vận hành sạp thực hiện công việc qua ứng dụng Flutter. Tài liệu này thay thế các mô tả cũ yêu cầu nhập giao dịch tại sạp bằng Livewire trong plan và đặc tả giao diện.

## Phạm vi sản phẩm

CRM là nơi chủ, quản lý, kế toán và người duyệt theo dõi toàn hệ thống, lập kế hoạch, quản lý dữ liệu, đối chiếu chứng từ và ra quyết định có kiểm soát. Flutter là nơi nhân viên ghi nhận hàng, tiền và thao tác thực tế tại sạp. Backend/API dùng chung bảo đảm FIFO, quyền, phiên bản, idempotency, transaction và ledger cho cả hai kênh.

**CRM không phải POS.** Việc có quyền bán hàng hoặc quyền admin không cho phép bán, thu khách, cân hàng hay chốt ca bằng session web. Ngược lại, “quản lý” không có nghĩa mọi màn đều chỉ đọc: quyết định duyệt, tồn/nợ đầu, sửa tài chính và áp hồ sơ bù có thể ghi sổ khi đúng quyền, trạng thái và căn cứ. Chỉ cho phép các lệnh quản lý nêu rõ trong ma trận; không mở một form có nhãn chung “xác nhận” nếu chưa phân loại hành động.

“CRM trước, app sau” là thứ tự xây **web quản lý + backend/API**, sau đó Flutter. Trước khi có app, kiểm nghiệp vụ tại sạp bằng action/API trong môi trường thử. Không xây form web bán hàng tạm thời, không xem thử API là nghiệm thu nhân viên sử dụng ứng dụng.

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
| Nộp tiền quản lý | Xem; người nhận quản lý xác nhận; người có quyền xác minh chưa giao và hủy phiếu theo ACL hiện hành | Người giữ quỹ lập phiếu nộp |
| Phiếu thu sai, tài chính trả/đảo đơn | Lập hồ sơ điều chỉnh, phân bổ, duyệt hoặc từ chối | Xem kết quả xử lý theo quyền |
| Hoàn tiền | Duyệt nghĩa vụ hoàn, theo dõi số đã/chưa trả | Lập ý định chi, xác nhận chi hoặc hủy ý định chi |
| Nguồn tiền/quỹ theo ca | Lịch sử và đối soát | Xác nhận tiền thực nhận tại sạp |

Mỗi quyền nghiệp vụ vẫn được kiểm tra theo người dùng, sạp và chứng từ. Quyền bán hàng của vai trò không mở lại chức năng bán trên CRM. Không thay đổi domain action hoặc quyền API chỉ để ẩn nút web.

Xác nhận phiếu nộp tiền cho người nhận quản lý là ngoại lệ quản lý được nêu rõ ở trên, không phải chức năng thu tiền khách hoặc xác nhận bàn giao tiền giữa nhân viên tại sạp. Giữ điều kiện người nhận, bằng chứng, trạng thái và ACL của từng lệnh; không dùng ngoại lệ này để mở lại thu/chi tại sạp.

## Hành vi trên web

- Không có bộ chọn sạp chung trên header/sidebar. Các trang đọc mặc định tổng trong quyền, bộ lọc trang không tạo ngữ cảnh tác nghiệp chung.
- Danh sách tồn dùng một dòng sản phẩm tại một sạp: lô A 100 kg và lô B 100 kg hiển thị **Tồn 200 kg**. Gộp trước phân trang, giữ decimal, quyền và mốc đọc; xem lô/FIFO ở chi tiết. Phân biệt SELLABLE/HOLD và không cộng TRANSIT vào tồn tại sạp.
- Chỉ các biểu mẫu quản lý còn hoạt động mới chọn sạp cục bộ hoặc khóa sạp theo chứng từ gốc.
- Menu và chi tiết chứng từ chỉ dẫn đến trang tra cứu hoặc lệnh quản lý được phép. CRM không có giỏ hàng, nút bán, thu tiền, nhận hàng thực tế, nhập số cân hay mở/chốt ca.
- Các URL tác nghiệp cũ trả HTTP 403 kèm hướng dẫn dùng Flutter. Trait `RequiresFieldApp` chặn lúc mount và mỗi lần hydrate Livewire. Trang vừa đọc vừa duyệt kiểm tra từng quyết định và từng lệnh công khai; snapshot cũ không được ghi giao dịch tại sạp.
- API `/api/v1/*`, action, idempotency, ledger, phân quyền sạp và cơ chế thu hồi thiết bị tiếp tục phục vụ Flutter. Session web không thay thế token thiết bị của API.

## Luồng phối hợp

| Luồng | CRM văn phòng | Flutter tại sạp | Dữ liệu đối chiếu |
|---|---|---|---|
| Nhập hàng | Lập/gửi kế hoạch; xem kết quả và chênh lệch | Xem kế hoạch, cân/nhận thực tế, ảnh | Kế hoạch → phiếu nhận → lô/ledger |
| Bán và thu | Xem đơn, phiếu thu, nợ và báo cáo; lập/duyệt sửa tài chính đúng quyền | Preview FIFO, bán, thu khi mua/thu nợ, nhận trả/đảo theo quyền | Đơn, cấu phần thu, snapshot lúc mua và sổ nợ |
| Kiểm kê kho/quỹ | Xem bằng chứng; duyệt hoặc trả sửa, hủy kiểm kê kho theo quyền | Bắt đầu, nhập thực tế, gửi duyệt và chốt sau khi đủ điều kiện | Phiên kiểm kê/đếm, phiên bản, quyết định và bản chốt |
| Bù điều chuyển | Lập/hủy hồ sơ; áp chuỗi sau khi đủ xác nhận | Nguồn/đích xác minh thực tế; xác nhận lại nếu căn cứ đổi | Hai đầu, fingerprint, phiên bản và chuỗi chứng từ |
| Trả/hoàn | Duyệt giảm nợ/nghĩa vụ hoàn; theo dõi đã/chưa trả | Nhận hàng thực tế; lập ý định chi và xác nhận đã trả | Hồ sơ trả, quyết định F/C, nghĩa vụ và phiếu chi |

Mỗi action trong kế hoạch triển khai phải ghi rõ **người dùng, kênh, sạp/chứng từ nguồn, quyền, trạng thái đầu vào, lệnh được phép, ảnh hưởng dữ liệu và bằng chứng nghiệm thu**. Cùng một hồ sơ có thể có trang đọc và quyết định quản lý trên web, nhưng lệnh xác minh thực tế vẫn chỉ thuộc Flutter/API.

## Tiêu chí nghiệm thu phạm vi hiện hành

1. CRM mở mặc định dữ liệu tổng trong quyền; lọc sạp chỉ ảnh hưởng truy vấn trang, không chọn sạp ghi ngầm và không tạo header kỳ/ca/mode bán hàng.
2. Menu, nút, URL và mọi public Livewire action đều đúng ma trận. Gọi URL cũ, retry, upload hoặc snapshot cũ của lệnh tại sạp phải bị từ chối ngay trên server, kể cả tài khoản admin; không phát sinh chứng từ, ledger hay outbox nghiệp vụ.
3. Các biểu mẫu quản lý vẫn thực hiện được đúng quyền: kiểm nguồn, phiên bản, xác nhận, key và audit; đọc lại được kết quả. Không loại bỏ toàn bộ form vì nhầm CRM với hệ thống chỉ đọc.
4. Action/API tại sạp giữ quyền theo thiết bị/người dùng/sạp và các kiểm chứng FIFO, tiền, decimal, idempotency, concurrency, ca và ledger. Guard web không được chặn API hợp lệ hoặc mở thêm quyền API.
5. Từng mã nghiệm thu có bằng chứng phù hợp: **web tra cứu**, **web quyết định quản lý**, **action/API tại sạp**, **Flutter/thiết bị**. Bằng chứng thuộc nhóm này không tự thay cho nhóm khác; kết quả cũ ghi rõ thời điểm/phạm vi.
6. Chỉ bàn giao vận hành tại sạp sau khi luồng Flutter và thiết bị đạt cổng ứng dụng. Không dùng web tác nghiệp hoặc kết quả chặn web để đóng phần Flutter.

## Kiểm chứng và tiến độ

Các kết quả WEB01–WEB12 và UI16 trước 04/12 là bằng chứng lịch sử của phạm vi cũ. Kiểm thử web tác nghiệp được chuyển thành kiểm thử đọc/duyệt và từ chối lệnh ngoài kênh. Các kiểm thử action/API vẫn kiểm chứng FIFO, tiền, idempotency, phiên bản và các nghiệp vụ tại sạp. Không dùng việc chặn web làm bằng chứng rằng giao diện Flutter đã hoàn tất.

Checklist kỹ thuật B01–B19 vẫn mô tả backend/API cùng CRM quản lý. Flutter B20–B25 vẫn 0/68; chưa có ứng dụng Flutter để nghiệm thu trên thiết bị. [Bằng chứng sửa phân luồng](evidence/CRM-office-channel-20261204.md) ghi kết quả thực chạy của đợt này.

Đợt rà soát plan ngày 04/12/2026 thống nhất lại các điều khoản triển khai và nghiệm thu; không tự chứng nhận mọi màn/guard mới đã đạt. Trạng thái B **210/278**, RW **13/46**, Flutter **0/68** giữ nguyên; xem [bằng chứng rà soát](evidence/CRM-management-scope-plan-review-20261204.md). Khi tài liệu cũ mâu thuẫn, áp dụng ma trận này và cập nhật điều khoản liên quan trước khi code.
