# Ranh giới CRM văn phòng và Flutter tại điểm bán

Quyết định của người dùng ngày 04/12/2026: CRM phục vụ Admin quản lý ở văn phòng; nhân viên tác nghiệp qua Flutter. Bổ sung mới nhất: **Admin được nhập kho trực tiếp và điều chỉnh tồn có lịch sử/ghi chú; mỗi nhân viên thuộc một sạp**. [Phạm vi Admin](crm-admin-scope.md) nêu đầy đủ chức năng và các điều kiện cần triển khai. Tài liệu này thay các quy tắc cũ cấm toàn bộ nhận hàng trên web; bán hàng vẫn chỉ qua Flutter.

## Phạm vi sản phẩm

CRM là nơi Admin quản lý sạp, sản phẩm, nhà cung cấp, nhân viên, khách sỉ; xem thống kê sản phẩm/đơn hàng/dòng tiền, công nợ; tạo phiếu nhập và nhập kho, cập nhật giá theo lô, điều chỉnh tồn và đối soát/phê duyệt. Flutter là nơi nhân viên bán hàng, thu tiền và thực hiện các tác nghiệp tại sạp trong quyền một sạp được phân công. Backend/API dùng chung bảo đảm FIFO, quyền, phiên bản, idempotency, transaction và ledger cho cả hai kênh.

**CRM không phải POS.** Quyền admin không cho phép bán, thu khách hay chốt ca bằng session web. Các lệnh quản lý được ghi sổ gồm nhập kho trực tiếp, điều chỉnh tồn, tồn/nợ đầu, sửa tài chính, phê duyệt và áp hồ sơ bù khi đúng quyền/trạng thái/căn cứ. Phân biệt nhập kg trên phiếu nhập/điều chỉnh Admin với nhập số cân kiểm kê tại sạp. Chỉ cho phép các lệnh nêu rõ trong ma trận; quyền của nhân viên không tự mở form Admin.

“CRM trước, app sau” là thứ tự xây **web quản lý + backend/API**, sau đó Flutter. Trước khi có app, kiểm nghiệp vụ tại sạp bằng action/API trong môi trường thử. Không xây form web bán hàng tạm thời, không xem thử API là nghiệm thu nhân viên sử dụng ứng dụng.

## Phân luồng

| Nghiệp vụ | CRM văn phòng | Flutter qua API |
|---|---|---|
| Tổng quan, tồn, đơn, phiếu thu, lịch sử, báo cáo, ảnh chứng từ | Tra cứu tổng các sạp được cấp quyền; lọc riêng tại trang | Tra cứu theo quyền và ngữ cảnh tác nghiệp |
| Sản phẩm, nhà cung cấp, khách hàng, điểm, tài khoản, quyền và phân công | Quản lý | Tra cứu; tạo khách nhanh theo quyền khi bán |
| Nhân viên và sạp | Tạo/quản lý; mỗi nhân viên và trưởng sạp có đúng một sạp hiện hành, lưu lịch sử đổi sạp | Tác nghiệp tại sạp đang phân công, không tự đổi sạp để bán/thu |
| Kỳ ca toàn chợ, tồn đầu, nợ đầu, chuyển sổ, giá nhập theo lô | Quản lý, khởi tạo và phê duyệt | Đọc dữ liệu được cấp quyền |
| Kế hoạch và phiếu nhập kho | Lập/quản lý kế hoạch, tạo phiếu và Admin xác nhận nhập kho trực tiếp; lưu lô, số lượng, sạp, nhà cung cấp và lịch sử | Nhận hàng theo quyền; đọc phiếu Admin đã ghi, không nhận trùng cùng lần nhập |
| Giá vốn và giá bán dự kiến | Nhập/cập nhật riêng từng sản phẩm/lô nhập, có phiên bản và lịch sử; không đổi đơn đã bán | Đọc giá gợi ý/giá vốn đúng quyền; giá gợi ý không tự thay giá thực bán |
| Điều chỉnh tồn Admin | Lập/xác nhận phiếu tăng/giảm theo sạp/sản phẩm/lô, số trước/sau/chênh lệch, người/thời gian và lý do/ghi chú bắt buộc | Đọc kết quả trong quyền; không dùng quyền nhân viên để gọi lệnh điều chỉnh Admin |
| Bán, thu nợ riêng, nhận trả, đảo đơn và chỉnh giá đơn tại sạp | Xem chứng từ và lịch sử | Nhập, xác nhận, preview, ghi giao dịch |
| Tạm giữ/giải tỏa, hao hụt tại sạp | Xem chứng từ và lịch sử | Ghi nhận thực tế và đính kèm bằng chứng |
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
- Menu và chi tiết chứng từ dẫn tới trang đọc hoặc lệnh quản lý được phép, gồm nhập kho và điều chỉnh tồn Admin. CRM không có giỏ hàng, nút bán, thu tiền khách, nhập số cân kiểm kê hoặc mở/chốt ca.
- URL/lệnh chỉ thuộc Flutter trả HTTP 403, kiểm mount/hydrate và từng public method/snapshot. Luồng nhập kho Admin phải có guard theo actor/action, không dùng `RequiresFieldApp` chặn toàn bộ; tài khoản nhân viên và quyết định ngoài quyền vẫn bị từ chối. Đây là yêu cầu phải sửa/kiểm khi triển khai, không khẳng định guard hiện tại đã mở đúng ngoại lệ mới.
- API `/api/v1/*`, action, idempotency, ledger, phân quyền sạp và cơ chế thu hồi thiết bị tiếp tục phục vụ Flutter. Session web không thay thế token thiết bị của API.

## Luồng phối hợp

| Luồng | CRM văn phòng | Flutter tại sạp | Dữ liệu đối chiếu |
|---|---|---|---|
| Nhập hàng | Tạo phiếu, Admin xác nhận nhập kho trực tiếp; quản lý giá từng sản phẩm/lô | Nhận theo quyền hoặc đọc kết quả Admin đã nhập; không ghi lại cùng lần nhận | Kế hoạch nếu có → phiếu nhập/lần nhận → lô/ledger và lịch sử |
| Điều chỉnh tồn | Admin nhập tồn đúng/chênh lệch, phân bổ theo lô, lý do/ghi chú; xác nhận phiếu | Đọc tồn và lịch sử mới trong quyền | Số trước → phiếu/delta/ledger → số sau; không tạo doanh thu/tiền |
| Bán và thu | Xem đơn, phiếu thu, nợ và báo cáo; lập/duyệt sửa tài chính đúng quyền | Preview FIFO, bán, thu khi mua/thu nợ, nhận trả/đảo theo quyền | Đơn, cấu phần thu, snapshot lúc mua và sổ nợ |
| Kiểm kê kho/quỹ | Xem bằng chứng; duyệt hoặc trả sửa, hủy kiểm kê kho theo quyền | Bắt đầu, nhập thực tế, gửi duyệt và chốt sau khi đủ điều kiện | Phiên kiểm kê/đếm, phiên bản, quyết định và bản chốt |
| Bù điều chuyển | Lập/hủy hồ sơ; áp chuỗi sau khi đủ xác nhận | Nguồn/đích xác minh thực tế; xác nhận lại nếu căn cứ đổi | Hai đầu, fingerprint, phiên bản và chuỗi chứng từ |
| Trả/hoàn | Duyệt giảm nợ/nghĩa vụ hoàn; theo dõi đã/chưa trả | Nhận hàng thực tế; lập ý định chi và xác nhận đã trả | Hồ sơ trả, quyết định F/C, nghĩa vụ và phiếu chi |

Mỗi action trong kế hoạch triển khai phải ghi rõ **người dùng, kênh, sạp/chứng từ nguồn, quyền, trạng thái đầu vào, lệnh được phép, ảnh hưởng dữ liệu và bằng chứng nghiệm thu**. Phân loại từng lệnh, gồm nhập kho/điều chỉnh tồn Admin; các xác minh giao nhận điều chuyển, kiểm kê và giao/chi tiền tại sạp vẫn thuộc Flutter/API như ma trận.

## Tiêu chí nghiệm thu phạm vi hiện hành

1. CRM mở mặc định dữ liệu tổng trong quyền; lọc sạp chỉ ảnh hưởng truy vấn trang, không chọn sạp ghi ngầm và không tạo header kỳ/ca/mode bán hàng.
2. Menu, nút, URL và mọi public Livewire action đúng ma trận. Admin nhập kho/điều chỉnh tồn được phép ghi đúng một lần; nhân viên, actor thiếu quyền và snapshot ngoài quyền bị chặn không ghi nghiệp vụ. Bán/thu khách/mở-chốt ca vẫn bị chặn trên web kể cả admin.
3. Các biểu mẫu quản lý vẫn thực hiện được đúng quyền: kiểm nguồn, phiên bản, xác nhận, key và audit; đọc lại được kết quả. Không loại bỏ toàn bộ form vì nhầm CRM với hệ thống chỉ đọc.
4. Action/API tại sạp giữ quyền theo thiết bị/người dùng/sạp và các kiểm chứng FIFO, tiền, decimal, idempotency, concurrency, ca và ledger. Guard web không được chặn API hợp lệ hoặc mở thêm quyền API.
5. Từng mã nghiệm thu có bằng chứng phù hợp: **web tra cứu**, **web quyết định quản lý**, **action/API tại sạp**, **Flutter/thiết bị**. Bằng chứng thuộc nhóm này không tự thay cho nhóm khác; kết quả cũ ghi rõ thời điểm/phạm vi.
6. Chỉ bàn giao vận hành tại sạp sau khi luồng Flutter và thiết bị đạt cổng ứng dụng. Không dùng web tác nghiệp hoặc kết quả chặn web để đóng phần Flutter.
7. Kiểm mới các yêu cầu Admin trong [phạm vi chi tiết](crm-admin-scope.md): một nhân viên/một sạp, nhập kho trực tiếp chống trùng CRM–Flutter, giá theo dòng/lô, điều chỉnh tồn có ledger/lịch sử/ghi chú, thống kê và sổ nợ khách khớp chứng từ. Chưa lấy kết quả guard trước thay đổi làm bằng chứng nghiệm thu các ngoại lệ mới.

## Kiểm chứng và tiến độ

Các kết quả WEB01–WEB12 và UI16 trước 04/12 là bằng chứng lịch sử của phạm vi cũ. Kiểm thử web tác nghiệp được chuyển thành kiểm thử đọc/duyệt và từ chối lệnh ngoài kênh. Các kiểm thử action/API vẫn kiểm chứng FIFO, tiền, idempotency, phiên bản và các nghiệp vụ tại sạp. Không dùng việc chặn web làm bằng chứng rằng giao diện Flutter đã hoàn tất.

Checklist kỹ thuật B01–B19 vẫn mô tả backend/API cùng CRM quản lý. Flutter B20–B25 vẫn 0/68; chưa có ứng dụng Flutter để nghiệm thu trên thiết bị. [Bằng chứng sửa phân luồng](evidence/CRM-office-channel-20261204.md) ghi kết quả thực chạy của đợt này.

Đợt rà soát plan ngày 04/12/2026 thống nhất lại các điều khoản triển khai và nghiệm thu; không tự chứng nhận mọi màn/guard mới đã đạt. Trạng thái B **210/278**, RW **13/46**, Flutter **0/68** giữ nguyên; xem [bằng chứng rà soát](evidence/CRM-management-scope-plan-review-20261204.md). Khi tài liệu cũ mâu thuẫn, áp dụng ma trận này và cập nhật điều khoản liên quan trước khi code.

Sau đó người dùng chốt danh sách nghiệp vụ Admin và xác nhận quyền nhập kho trực tiếp. Quy tắc blanket403 cho nhận hàng của đợt trước chỉ còn là lịch sử; yêu cầu mới phải triển khai và nghiệm thu riêng. Baseline checklist không tăng từ sửa plan; xem [bằng chứng cập nhật phạm vi Admin](evidence/CRM-admin-scope-plan-20261204.md).
