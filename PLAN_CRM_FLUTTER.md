# Kế hoạch lập trình CRM và Flutter cho 4 điểm bán trong chợ đầu mối

Kế hoạch triển khai **CRM quản lý tại văn phòng**, backend/API dùng chung và ứng dụng Flutter cho 4 điểm bán trong cùng một chợ đầu mối. Admin quản lý sạp, sản phẩm, nhà cung cấp, nhân viên, khách sỉ; xem thống kê và công nợ; **nhập kho trực tiếp, cập nhật giá theo lô và điều chỉnh tồn có lịch sử/ghi chú**. Mỗi nhân viên thuộc một sạp, tác nghiệp bán FIFO, thu tiền, nhận hàng, điều chuyển, kiểm kê và chốt ca qua Flutter. Giá nhập có thể bổ sung sau khoảng 2 ngày.

**Phạm vi Admin mới nhất 04/12/2026:** người dùng xác nhận Admin được nhập kho trực tiếp trên CRM và điều chỉnh tồn bằng chứng từ có lịch sử, lý do, ghi chú; nhân viên chỉ có một sạp hiện hành. [Phạm vi chi tiết](docs/crm-admin-scope.md) và [ma trận hiện hành](docs/crm-office-workflow.md) thay các quy tắc cũ cấm blanket việc nhận hàng trên web. Bán/thu tiền khách và mở/chốt ca vẫn thuộc Flutter. Các thay đổi này chưa được nghiệm thu runtime; giữ 149 mã lịch sử và baseline checklist.

**Phiên bản 1.9 ngày 02/12/2026.** CRM được viết bằng PHP 8.4, Laravel 13, Livewire 4, Blade/Tailwind; CRM và API Flutter dùng chung MySQL 9.6.0 với InnoDB. Flutter phục vụ điện thoại Android, iPhone và iPad, có hộp thư thông báo và push theo quyền của người dùng nội bộ. Kế hoạch mô tả nghiệp vụ và tiêu chí cho phần mềm sẽ xây dựng. Các mặc định triển khai và ước lượng được ghi riêng với các quyết định vận hành đã thống nhất. Mục 25 đối chiếu 18 rủi ro tester nêu trên phiên bản 1.3 với các mục đã cập nhật và bằng chứng nghiệm thu cần thu thập.

**Thứ tự triển khai bắt buộc:** hoàn thiện CRM, backend và API cho toàn bộ kho, bán, tiền, công nợ và báo cáo trước. Sau khi CRM đạt nghiệm thu mới tạo và lập trình app Flutter. “Phần 1” và “Phần 2” dưới đây chỉ hai phạm vi nghiệp vụ kho/tiền, không phải lịch xen kẽ CRM và app.

“Hoàn thiện CRM trước” nghĩa là hoàn thiện **web quản lý và backend/API**, có kiểm thử nghiệp vụ tại sạp qua API/action. Không yêu cầu xây màn POS trên web để thử nghiệp vụ. Khả năng bán hàng thực tế của nhân viên chỉ được nghiệm thu khi có client Flutter và kiểm thử thiết bị tương ứng.

Phần 1 quản lý kho và bán hàng. Hàng được cân bằng kg tịnh đã trừ bì. Ca chiều tối đến sáng hôm sau mang nhãn ngày bắt đầu → ngày kết thúc. Trả hàng nhà cung cấp nằm ngoài MVP. Phần 2 tại mục 24 bổ sung thu và hoàn bằng tiền mặt, công nợ cộng dồn theo khách và điểm, kiểm đếm và bàn giao quỹ. Khi khách trả hàng, admin xác minh phần đã thanh toán để hoàn và phần còn nợ để giảm nợ. Khoản thu nợ cộng dồn được ghi ở tài khoản khách tại điểm.

## 1 Phạm vi MVP

### 1.1 Ranh giới sản phẩm bắt buộc

| Kênh | Người dùng và công việc | Phạm vi ghi dữ liệu |
|---|---|---|
| CRM văn phòng | Admin quản lý hệ thống; xem tổng, tra cứu, quản trị, nhập kho và đối soát | Sạp/danh mục/nhân viên/khách sỉ, kế hoạch và phiếu nhập kho trực tiếp, giá vốn/giá bán dự kiến theo lô, điều chỉnh tồn có chứng từ, tồn/nợ đầu và các quyết định quản lý trong ma trận |
| Flutter tại sạp | Nhân viên bán hàng, người nhận/giao hàng, người giữ quỹ và người kiểm kê | Tạo/chốt đơn, giá bán thực tế, thu nợ, nhận/trả hàng, xuất/nhận điều chuyển, ghi hao hụt/số cân, mở/chốt ca và giao/chi tiền thực tế |
| Backend/API | Dùng chung cho hai kênh | Policy, FIFO, preview, idempotency, phiên bản, transaction, ledger và số dư; kiểm tra quyền và kênh gọi trước khi thực hiện |

CRM ghi kho qua phiếu nhập trực tiếp hoặc phiếu điều chỉnh tồn Admin; các quyết định quản lý khác theo ma trận. Mỗi lệnh có căn cứ, quyền, xác nhận và audit; không sửa đè số dư hoặc chứng từ đã ghi. Các quyền này không mở bán/thu tiền khách trên CRM.

### 1.2 Nghiệp vụ toàn hệ thống

Các nghiệp vụ dưới đây thuộc hệ thống CRM + backend/API + Flutter; kênh thực hiện theo mục 1.1, không mặc định tất cả đều có form trên CRM.

- CRM quản lý sản phẩm, nhà cung cấp, khách sỉ, 4 điểm bán, nhân viên và quyền truy cập.

  Bốn sạp là phạm vi dữ liệu ban đầu, không hard-code giới hạn tạo sạp. Sạp mới phải được đưa vào phân công, bộ lọc, thống kê và kỳ theo trạng thái khởi tạo/sẵn sàng; ngừng sạp giữ lịch sử chứng từ.

- Flutter chạy trên điện thoại Android, iPhone và iPad. Các luồng trong quyền đều có trên ba nhóm thiết bị. Giao diện thay đổi theo vùng hiển thị và có thông báo trong ứng dụng cùng push.

- Lập trước phiếu nhập theo nhà cung cấp, điểm nhận, ngày nhập, sản phẩm, số kg và giá bán đề xuất. Giá nhập được để trống.

- Nhà cung cấp giao đến điểm bán; Admin có thể tạo/xác nhận phiếu nhập trực tiếp trên CRM, hoặc nhân viên nhận qua Flutter đúng quyền. Cùng một lần nhận chỉ ghi kho một lần, không bắt buộc nhân viên xác nhận lại phiếu Admin đã ghi.

- Mỗi sản phẩm trong mỗi lần nhận hàng từ nhà cung cấp tạo một lô mới.

- Bổ sung giá nhập cho từng lô sau khoảng 2 ngày, kể cả lô đã bán hết hoặc đã điều chuyển.

- Bán cho khách sỉ đã lưu và khách lẻ; nhập số kg và giá bán thực tế. Tự xuất lô cũ trước trong điểm bán đang làm.

- Một lượt bán phải lấy hai lô thì tạo hai dòng chi tiết trong cùng một đơn.

- Nhân viên chỉ tác nghiệp tại một sạp hiện hành; quyền tra cứu tồn toàn chợ nếu được cấp không mở thao tác ở sạp khác. Admin quản lý nhiều sạp và lọc ngay tại trang.

- Điều chuyển hàng giữ nguyên mã lô. Điểm gửi xác nhận xuất, điểm nhận xác nhận thực nhận.

- Ghi nhận hao hụt, kiểm kê theo lô, đối soát chênh lệch và chốt ca.

- CRM thống kê số lượng bán, tồn kho, số đơn, nhập thực tế, hao hụt và điều chuyển.

- Chỉ chốt các giao dịch làm thay đổi tồn khi có mạng. Mất mạng được lưu đơn nháp trên thiết bị.

Phần 1 tập trung vận hành kho và bán hàng; thu tiền và công nợ khách hàng được triển khai ở phần 2 tại mục 24. Ngoài phạm vi hiện tại của cả hai phần: công nợ nhà cung cấp, quản lý chi phí và kế toán tổng hợp; kho trung tâm; trả hàng nhà cung cấp; hóa đơn điện tử; tích hợp cân, máy in hoặc xác nhận ngân hàng tự động; chương trình khuyến mại; chốt giao dịch khi mất mạng. Doanh thu đơn hàng phải tách khỏi tiền thực thu. Việc xuất bản ứng dụng lên các cửa hàng ứng dụng là hạng mục phát hành cần tài khoản và chứng thư tương ứng.

| Luồng dùng chung | Phần 1 · Kho và bán hàng | Phần 2 · Bổ sung tiền và nợ (mục 24) |
|---|---|---|
| Chốt bán | Ghi đơn, phân bổ FIFO, xuất kho và doanh thu | Cùng lệnh chốt ghi thêm khoản thu, quỹ và nợ trong một giao dịch |
| Trả hoặc đảo đơn | Kiểm soát lượng, giá trị trả và tình trạng hàng tại điểm bán gốc | Cùng chứng từ mở hồ sơ duyệt giảm nợ hoặc lập nghĩa vụ hoàn, sau đó ghi chi thực tế |
| Mở, kiểm kê và đóng ca | Chỉ cần dữ liệu kho, quyền và ca | Cùng mốc khóa cho kho, tiền và nợ. Đóng ca cần kiểm đếm quỹ hợp lệ. Bàn giao tiếp tục trên chứng từ riêng |

Backend xác định chế độ `STOCK_ONLY` hoặc `STOCK_AND_CASH` khi mở ca và lưu trên ca. Điểm chuyển sang phần 2 từ một ca mới sau khi hoàn tất ca kho trước đó. API và CRM căn cứ chế độ đã lưu cho toàn bộ vòng đời ca. Triển khai hiện hành dùng một schema đầy đủ; hai mode ca không phải hai cấu hình database. Schema chỉ phần 1/core chỉ còn dùng trong fixture nâng cấp và bằng chứng lịch sử, không là lựa chọn dựng ứng dụng mới. Mục 19 quy định điều kiện chạy thử kho, mục 24.10 quy định điều kiện chạy thử tiền và nợ.

## 2 Khái niệm và nguyên tắc dữ liệu

| Khái niệm | Ý nghĩa |
|---|---|
| Sản phẩm | Mặt hàng chung trong hệ thống, ví dụ Su su loại 1 |
| Phiếu nhập dự kiến | Nhu cầu đặt hàng, chưa làm tăng tồn |
| Phiếu thực nhận | Một lần hàng từ nhà cung cấp được kiểm nhận |
| Lô hàng | Một sản phẩm trong một lần thực nhận từ nhà cung cấp |
| Tồn điểm bán | Số dư của một mã lô tại một điểm bán và trạng thái hàng |
| Hàng đang chuyển | Hàng đã xuất khỏi điểm gửi nhưng chưa được nhận hoặc xử lý hết |
| Kỳ ca toàn chợ | Cặp ngày dùng chung cho các sạp tham gia, ví dụ 02/12/2026 → 03/12/2026 |
| Ca làm tại điểm | Khoảng vận hành của một điểm thuộc kỳ ca chung, có người chịu trách nhiệm và giờ mở đóng thực tế |
| Sổ biến động kho | Các bút ghi số lượng tăng giảm, gắn với chứng từ nguồn |
| Chốt giá nhập | Xác nhận giá vốn của lô, độc lập với chốt ca và số lượng |

Một sản phẩm có thể có nhiều nhà cung cấp và nhiều lô. Một lô có thể hiện diện tại nhiều điểm bán sau điều chuyển; không đặt duy nhất điểm bán trong bản ghi lô để đại diện cho vị trí hiện tại.

Tồn được tính theo điểm bán, lô và trạng thái như hàng bán được hoặc hàng tạm giữ. Không xóa chứng từ đã ghi sổ hoặc sửa số dư trực tiếp. Mọi sửa sai phải có chứng từ điều chỉnh hoặc đảo giao dịch, người thực hiện và lý do.

Số kg được nhập trực tiếp là trọng lượng hàng tịnh đã trừ bao bì; MVP không nhập cân tổng hoặc tự tính trừ bì. Lưu số lượng với 3 chữ số thập phân, giá và tiền bằng kiểu thập phân chính xác. Tiền bán tính theo nhóm sản phẩm cùng giá mà khách xác nhận, làm tròn HALF_UP đến đồng rồi phân bổ xuống các dòng lô; không làm tròn độc lập từng lô làm đổi tổng tiền. Thời điểm máy chủ lưu UTC và hiển thị UTC+7.

Kỳ ca toàn chợ có ngày bắt đầu và ngày kết thúc kế tiếp, hiển thị đầy đủ như 02/12/2026 → 03/12/2026. Các sạp tham gia liên kết cùng một kỳ ca để tổng hợp; mỗi điểm lưu giờ mở và đóng thực tế riêng. Không quy đổi kỳ ca này thành chỉ ngày bắt đầu hoặc chỉ ngày kết thúc trên báo cáo.

## 3 Vai trò và phân quyền

| Chức năng | Chủ hoặc quản lý hệ thống | Trưởng điểm được cấp quyền | Nhân viên |
|---|---|---|---|
| Danh mục và phân công nhân viên | Toàn hệ thống | Xem trong quyền | Tra cứu cần thiết |
| Lập phiếu nhập dự kiến | Có | Nếu được cấp quyền | Xem phiếu của điểm |
| Xác nhận nhận hàng | Trực tiếp trên CRM theo sạp được quản lý | Flutter tại sạp phụ trách | Flutter tại sạp được phân công |
| Điều chỉnh tồn quản lý độc lập | CRM, có phiếu/lịch sử/lý do/ghi chú | Không mặc nhiên có quyền Admin | Không |
| Bán hàng và ghi hao hụt | Theo điểm được phân công | Tại điểm phụ trách | Tại điểm đang làm |
| Tra cứu tồn cả 4 điểm | Có | Có | Chỉ xem |
| Tạo phiếu và xuất điều chuyển | Theo quyền tại điểm gửi | Tại điểm gửi | Nếu được cấp quyền |
| Xác nhận điều chuyển đến | Theo quyền tại điểm nhận | Tại điểm nhận | Tại điểm nhận |
| Tạm giữ hoặc giải tỏa hàng | Có, ghi lý do | Nếu được cấp quyền | Tạm giữ theo quyền; giải tỏa phải có quyền riêng |
| Tạo kỳ ca và nhập tồn đầu | Có | Chỉ khi được cấp riêng | Xem kỳ được phân công |
| Lập kiểm kê | Có | Tại điểm phụ trách | Tại điểm đang làm |
| Xác nhận chênh lệch và chốt ca | Có | Nếu được cấp quyền | Gửi đề nghị chốt |
| Nhập và sửa giá nhập | Có | Chỉ khi được cấp riêng | Không mặc định |
| Xem giá vốn và lãi gộp | Có | Chỉ khi được cấp riêng | Không mặc định |
| Hủy sau ghi sổ và điều chỉnh kho | Có | Chỉ khi được cấp riêng | Không mặc định |

Quyền được kiểm tra trên máy chủ cho từng hành động, sạp và kênh, không chỉ ẩn nút. Bảng trên mô tả nghiệp vụ toàn hệ thống, không phải menu CRM. Nhân viên và trưởng sạp có đúng một phân công sạp hiện hành; Flutter lấy sạp từ phân công trên server, không chọn sạp khác để bán/thu. Admin xem/quản lý các sạp trong quyền và lọc tại trang; biểu mẫu quản lý chọn hoặc khóa sạp riêng. Đổi sạp nhân viên lưu lịch sử, thu hồi quyền cũ, không sửa sạp trên chứng từ đã phát sinh. Mỗi thao tác lưu danh tính người thực hiện.

Tra cứu toàn chợ chỉ công khai nội bộ tên sản phẩm, lượng tồn theo điểm và thời điểm cập nhật. Không tự mở quyền xem giá nhập, lợi nhuận, danh sách khách, đơn của điểm khác hoặc thông tin nhà cung cấp.

## 4 Danh mục và cấu hình ban đầu

| Danh mục | Trường chính |
|---|---|
| Sản phẩm | Mã duy nhất, tên, nhóm, hình, đơn vị kg tịnh, trạng thái hoạt động |
| Nhà cung cấp | Mã, tên, điện thoại, địa chỉ, người liên hệ, ghi chú |
| Khách sỉ | Mã, tên, điện thoại, địa chỉ, ghi chú, lịch sử đơn |
| Điểm bán | Mã, tên, vị trí trong chợ, trạng thái, nhân viên được phân công |
| Người dùng | Tên, tài khoản, vai trò, trạng thái; nhân viên/trưởng sạp có một sạp hiện hành và lịch sử phân công, Admin có phạm vi quản lý toàn hệ thống |
| Lý do hao hụt và điều chỉnh | Hư hỏng, dập, mất nước, sai số cân, mất hàng, lý do khác |

Tách sản phẩm theo phẩm cấp nếu giá trị và cách bán khác nhau, ví dụ Su su loại 1 và Su su loại 2. Giá nhập thuộc lô; giá bán đề xuất được lưu từ phiếu nhập sang lô và có thể điều chỉnh theo điểm bán. Giá bán đã chốt của một đơn là bản chụp tại thời điểm giao dịch.

Khách lẻ có thể không tạo hồ sơ riêng. Khách sỉ phải chọn hồ sơ có sẵn hoặc tạo nhanh theo quyền. Cảnh báo khả năng trùng số điện thoại để kiểm tra trước khi tạo, không tự gộp khách. Danh mục đã phát sinh giao dịch chỉ được ngừng sử dụng, không xóa làm mất lịch sử.

### Nhập tồn đầu kỳ

Trước giao dịch vận hành đầu tiên của mỗi điểm, lập chứng từ OPENING cho điểm đó, chi tiết theo sản phẩm, lô và trạng thái SELLABLE hoặc HOLD. Có thể tạo mã lô nội bộ cho hàng đang có. Nếu xác định được cùng một lô gốc đang ở nhiều điểm thì dùng chung mã lô với nhiều dòng số dư. Nếu thiếu căn cứ thì giữ các lô đầu kỳ riêng.

Ghi ngày nhận gốc và nhà cung cấp khi biết; thông tin không biết được để trống và đánh dấu chưa xác định. fifo_at dùng ngày nhận gốc nếu có; nếu không, quản lý xác nhận một mốc ước tính không muộn hơn thời điểm nhập số dư đầu kỳ, mặc định chính mốc đầu kỳ. Lưu fifo_date_estimated và lý do; không trình bày mốc ước tính như ngày nhận thật. Mã lô và thứ tự FIFO không đổi khi điều chuyển.

Giá đầu kỳ có thể để trống, tiếp tục hiển thị Chờ giá và giá trị tồn hoặc giá vốn chưa đầy đủ. Cho phép đặt ngày hẹn có giá riêng. Chốt đầu kỳ ghi sự kiện tăng kho đúng một lần và phải có đối chiếu số cân; gửi lại không nhân đôi số dư. Sau khi bắt đầu bán hoặc chuyển, sửa sai đầu kỳ bằng chứng từ điều chỉnh liên kết, không nhập lại toàn bộ tồn hoặc sửa trực tiếp số dư.

Mỗi điểm đi qua `NOT_READY → OPENING_IN_PROGRESS → READY_TO_OPERATE`. MVP gom các lô và trạng thái hàng của một điểm vào một chứng từ OPENING đã chốt. Điểm có tồn bằng 0 được xác nhận bằng chứng từ tổng 0 và không sinh dòng kho 0 kg. Lệnh chốt đầu kỳ khóa `site_id`, ghi chứng từ, phát sinh, số dư và trạng thái sẵn sàng trong cùng giao dịch. Lệnh mở ca đầu tiên dùng cùng khóa và chỉ thành công khi điểm đã sẵn sàng. Điểm đã vận hành vẫn giao dịch trong lúc điểm khác chuẩn bị tồn đầu.

## 5 Lập phiếu nhập và xác nhận thực nhận

Đề xuất một phiếu nhập dự kiến thuộc một nhà cung cấp và một điểm nhận, gồm nhiều sản phẩm. Nếu cùng nhà cung cấp giao nhiều điểm, lập các phiếu theo điểm; CRM hỗ trợ sao chép và xem tổng nhu cầu.

Mỗi dòng gồm sản phẩm, số kg dự kiến, ngày nhận dự kiến, giá nhập có thể để trống, giá bán đề xuất theo kg và ghi chú. Giá nhập trống là chưa biết, khác với giá bằng 0. Cho phép sao chép phiếu hôm trước.

Trạng thái phiếu dự kiến: Nháp, Đã gửi, Nhận một phần, Nhận đủ, Đóng thiếu hoặc Hủy. Lập và gửi phiếu không tăng tồn; phiếu đã phát sinh thực nhận không được hủy mất dấu giao dịch.

Admin được tạo và xác nhận phiếu nhập kho trực tiếp trên CRM theo [phạm vi Admin](docs/crm-admin-scope.md), gồm số lượng và giá theo từng sản phẩm/lô. Nháp/kế hoạch không tăng tồn; xác nhận nhập kho mới tạo phiếu, lô và ledger nguyên tử. Quyền nhập kho Admin không mở form này cho nhân viên. Cần thiết kế mốc ghi sổ quản lý phù hợp schema/ca/kỳ, không yêu cầu mở/chốt ca POS giả hoặc sửa kỳ đã khóa. Nhận cùng lần từ CRM và Flutter phải chống trùng theo chứng từ nguồn/định danh lần nhận ngoài request key.

Quy trình nhận của nhân viên qua Flutter:

1. Nhân viên mở phiếu được giao đến điểm bán, xem dự kiến, đã nhận lũy kế và còn chờ.

2. Chọn Nhận đủ hoặc nhập số cân thực tế cho từng sản phẩm; có thể ghi chú, đính kèm ảnh.

3. Máy chủ kiểm tra quyền, ca đang mở và khả năng phiếu đã được xác nhận trước đó.

4. Ghi phiếu thực nhận, tạo lô và tăng tồn bằng số lượng thực tế đã xác nhận trong cùng giao dịch.

5. Cập nhật tiến độ phiếu dự kiến và cảnh báo chênh lệch.

Ví dụ dự kiến 100 kg, nhận 96 kg: tồn tăng 96 kg; 4 kg còn lại được tiếp tục chờ giao hoặc quản lý đóng thiếu. Không ghi 4 kg đó thành hao hụt của điểm bán. Nếu giao bổ sung lần sau, tạo một phiếu thực nhận và một lô mới.

Đối với hàng từ nhà cung cấp, người có quyền kiểm nhận có thể ghi số thực nhận thừa kèm lý do; quản lý nhận cảnh báo để đối soát. Không sửa ngược số dự kiến ban đầu để che chênh lệch. Lô được hình thành tại thời điểm xác nhận thực nhận, không theo ngày dự kiến.

## 6 Quản lý lô và giá nhập bổ sung sau 2 ngày

Mỗi lô lưu mã duy nhất, sản phẩm, loại nguồn, thông tin nguồn nhập, thời điểm nhận gốc nếu xác định được, thời điểm dùng cho FIFO, lượng nhập gốc, giá nhập, trạng thái giá và ngày dự kiến có giá. Lô SUPPLIER_RECEIPT liên kết dòng phiếu thực nhận; lô OPENING liên kết chứng từ tồn đầu kỳ, không bắt buộc có phiếu mua hay nhà cung cấp đã xác định. Ví dụ mã hiển thị SS-031226-001; khóa dữ liệu nội bộ độc lập với mã hiển thị.

Với lô nhập nhà cung cấp, backend đổi `origin_received_at` từ UTC sang `Asia/Ho_Chi_Minh` (UTC+7), lấy **ngày lịch thực nhận** rồi cộng số ngày cấu hình, mặc định 2. Lưu ngày lịch nguồn, múi giờ, số ngày đã áp dụng và `cost_due_date` ngay lúc nhận. Hạn bao gồm trọn ngày hẹn. Ví dụ nhận lúc 01:00 ngày 03/12 trong kỳ 02/12 → 03/12 thì hẹn ngày 05/12 và bắt đầu cảnh báo từ 00:00 ngày 06/12 nếu còn thiếu giá. Ngày hẹn đã lưu đi theo lô khi điều chuyển. Cấu hình mới chỉ áp dụng cho các lần nhận tiếp theo. Lô quá hạn vẫn được nhận, bán, chuyển và chốt ca. Lô OPENING có thể có ngày hẹn riêng theo mục 4.

Trạng thái giá gồm Chờ giá và Đã chốt giá; Quá ngày dự kiến là cờ cảnh báo tính từ ngày hẹn, không phải một giá nhập tự động. MVP chưa bắt buộc nhập giá tạm tính.

Màn hình Lô chờ giá nhập trên CRM hiển thị mã lô, sản phẩm, nhà cung cấp, ngày nhận, ngày dự kiến có giá, lượng nhập, lượng đã bán, hao hụt, tồn ở các điểm và hàng đang chuyển. Lô hết hàng vẫn nằm trong danh sách nếu thiếu giá. Cho phép lọc theo nhà cung cấp và ngày nhận, nhập nhiều dòng rồi kiểm tra trước khi xác nhận.

Khi bổ sung hoặc sửa giá:

- Lưu phiên bản giá cũ, giá mới, người thực hiện, thời gian và lý do sửa.

- Áp dụng giá của cùng lô cho lượng đã bán, tồn, hao hụt và hàng đang chuyển ở mọi điểm.

- Không đổi giá bán, số lượng, ngày giao dịch, doanh thu hoặc biên bản chốt ca.

- Không tự tạo biến động số lượng kho. Việc cập nhật giá vốn đi qua lịch sử định giá riêng.

- Nếu tính lại báo cáo chạy nền, hiển thị Đang cập nhật giá vốn cho đến khi tất cả dữ liệu sử dụng đúng phiên bản giá.

Ví dụ một lô nhận 100 kg, đã bán 80 kg, còn 20 kg và không hao hụt. Khi chốt giá 10.000đ/kg, giá vốn phần bán là 800.000đ và giá trị tồn là 200.000đ.

Doanh thu có thể báo cáo ngay. Lãi gộp bán hàng bằng doanh thu bán ròng trừ giá vốn hàng bán, chỉ đầy đủ khi tất cả lô liên quan có giá. Chi phí hao hụt được thể hiện riêng; không gọi lãi gộp là lợi nhuận ròng. Báo cáo thiếu giá phải ghi số lô hoặc lượng bán chưa có giá, không coi giá thiếu bằng 0. Báo cáo giá vốn lịch sử mặc định dùng giá chốt mới nhất và hiển thị thời điểm định giá; số lượng và doanh thu của ca đã khóa không thay đổi.

**Biên bản chốt kho** ghi số lượng, doanh thu, mốc sổ và tình trạng đủ hoặc thiếu giá của các lô có số dư hoặc phát sinh trong ca. Mỗi lô liên quan lưu mã phiên bản giá nhìn thấy tại lúc chốt, để trống nếu đang chờ giá. Biên bản của cả hai phần không trình bày số tiền giá vốn hoặc lãi gộp. **Báo cáo giá vốn sau đối soát** nhận `cost_as_of`, mặc định là thời điểm đọc trên máy chủ. Với mỗi lô, chọn phiên bản đã ghi sổ muộn nhất có `recorded_at <= cost_as_of`, phân thứ tự bằng `version` nếu trùng thời điểm. Trả về mốc định giá, phiên bản từng lô khi mở chi tiết và lượng còn thiếu giá. Kỳ bán hoặc mốc tồn `as_of` và mốc định giá là hai bộ lọc độc lập.

## 7 Bán hàng và phân bổ FIFO

Nhân viên chọn điểm và ca đang làm, chọn khách sỉ hoặc Khách lẻ, chọn sản phẩm, nhập số kg và giá bán, xem các lô dự kiến rồi chốt đơn. Chốt đơn phần 1 xác nhận xuất hàng bán. Trong ca đã bật phần 2, khách lẻ thanh toán đủ, khách sỉ có thể trả đủ, trả một phần hoặc chưa trả. Đơn, xuất kho, khoản thu và phần thiếu ghi nợ tại điểm được ghi trong cùng giao dịch. Trạng thái thu tại lần mua được trình bày theo mục 24.3.

FIFO sắp theo fifo_at tăng dần, nếu bằng nhau dùng khóa lô để thứ tự ổn định. Với nhập nhà cung cấp, fifo_at chính là thời điểm nhận gốc; với tồn đầu kỳ, áp dụng quy tắc dữ liệu đầu kỳ ở phần 4 và đánh dấu nếu thời điểm là ước tính. Chỉ phân bổ SELLABLE tại điểm bán của đơn. Hàng đang chuyển, HOLD, hàng chờ xác minh và hàng đã hủy không được bán. Điều chuyển và khách trả hàng không làm mới fifo_at của lô.

Nhân viên nhìn thấy lô cần lấy để thực tế xuất đúng hàng. Một lô cũ hỏng hoặc chưa bán được phải được tạm giữ hoặc ghi hao hụt theo quyền; không cho tự bỏ qua FIFO mà không để lại lý do.

Ví dụ lô A còn 8 kg, lô B còn 30 kg, bán 12 kg giá 15.000đ/kg:

| Dòng đơn | Mã lô | Số kg | Đơn giá | Thành tiền |
|---|---|---:|---:|---:|
| Su su | A | 8 | 15.000đ | 120.000đ |
| Su su | B | 4 | 15.000đ | 60.000đ |
| Tổng | Một đơn | 12 | | 180.000đ |

Sau bán, A còn 0 kg, B còn 26 kg. Hai dòng lô vẫn là một đơn. Mặc định giá nhân viên xác nhận cho một lượt chọn sản phẩm áp dụng cho các lô phân bổ của lượt đó; không tự đổi giá khi sang lô mới. Bán hai giá khác nhau phải tách lượt nhập và xác nhận rõ từng dòng.

Nhóm bán được lưu bằng sale_groups: sản phẩm, tổng kg, đơn giá và thành tiền khách xác nhận. Tính thành tiền nhóm bằng HALF_UP(tổng kg × đơn giá, 0). Với các dòng lô cùng nhóm, lấy phần nguyên của tiền chưa làm tròn từng dòng, rồi phân bổ số đồng còn thiếu theo phần lẻ lớn nhất; nếu bằng nhau thì theo thứ tự FIFO và khóa dòng ổn định. Tổng tiền các dòng lô phải đúng bằng tiền nhóm; tổng đơn bằng tổng các nhóm. Giữ cùng tổng kg và đơn giá thì thay số lô phân bổ không đổi tiền khách phải trả.

Ví dụ 3,030 kg × 12.500đ/kg = 37.875đ. Khi tách 1,015 kg và 2,015 kg, tiền chưa làm tròn là 12.687,5đ và 25.187,5đ; phân bổ thành 12.688đ và 25.187đ, tổng vẫn 37.875đ. Lưu phần điều chỉnh làm tròn để giải thích chi tiết và xử lý trả hàng.

Đơn nháp không giữ hoặc trừ tồn. Khi xác nhận, máy chủ kiểm tra lại tồn và FIFO; nếu tồn hoặc phân bổ đã thay đổi thì trả kết quả để nhân viên xem lại trước khi chốt. Nếu lượng bán đủ nhưng phải đổi lô, giao diện cũng cần cập nhật danh sách lô thực lấy.

Giao dịch chốt tạo đơn, dòng theo lô và biến động kho nguyên tử. Không cho âm kho. Gửi lại cùng yêu cầu do mạng chập chờn phải trả về cùng kết quả, không tạo đơn mới.

Đơn đã ghi sổ không sửa trực tiếp. Chỉ cho đảo toàn bộ đơn nhập sai trong ca còn mở nếu đơn chưa có phiếu trả hoặc điều chỉnh số lượng đã ghi sổ, chưa bị đảo trước đó, và người có quyền xác minh toàn bộ hàng chưa giao. Hàng đã giao rồi nhận lại dùng phiếu trả theo dòng gốc và tình trạng thực tế. Đảo đơn ghi một chứng từ tham chiếu đơn gốc và hoàn đúng lượng gốc một lần.

Đơn đã có trả hàng một phần không được đảo toàn bộ. Phần còn lại được xử lý bằng phiếu trả hoặc điều chỉnh riêng, giới hạn theo từng dòng lô: lượng bán gốc − tổng lượng đã hoàn kho do trả hoặc đảo hợp lệ. Hủy và trả hàng phải khóa cùng đơn và các dòng gốc để không cùng hoàn một lượng; mã yêu cầu khác nhau vẫn phải tuân thủ giới hạn và trạng thái này.

Sau khi ca đã khóa, trả hàng hoặc sửa sai được ghi ở ca hiện tại, tham chiếu đơn và ca gốc. Mỗi dòng trả lưu lượng thực nhận, lô gốc, trạng thái hàng và giá trị giảm doanh thu. Hàng còn bán được vào SELLABLE; hàng hỏng cần kiểm tra vào HOLD; hàng bị hủy ngay phải có sự kiện nhận trả và hao hụt liên kết, không trừ hai lần. Trả hàng không đồng nghĩa đã hoàn tiền. Thu tiền và công nợ được bổ sung ở phần 2; xử lý hàng trả hoặc hủy theo mục 24.12: admin xác nhận phần đã thanh toán để hoàn tiền và phần còn nợ để giảm nợ. Nhận hàng, phê duyệt tài chính và chi tiền có trạng thái riêng. Không tự ghi hoàn tiền, tự giảm nợ hoặc tạo tiền trả trước chỉ từ thao tác nhận lại hàng; đổi hàng thương mại phức tạp chưa thuộc phạm vi.

Giá trị trả dựa trên thành tiền đã phân bổ của dòng bán gốc. Các lần trả một phần theo tỷ lệ số lượng dùng quy tắc làm tròn xác định; lần trả hết nhận phần tiền còn lại, bảo đảm tổng giảm doanh thu không vượt và bằng đúng tiền dòng gốc khi trả hết. Điều chỉnh chỉ giá bán phải có loại chứng từ riêng, không sinh hoàn kho.

## 8 Điều chuyển giữa 4 điểm bán

Phiếu điều chuyển có điểm gửi, điểm nhận khác nhau, người lập, thời gian, ghi chú và các dòng gồm sản phẩm, mã lô, số kg. Hệ thống có thể gợi ý chọn lô theo FIFO; người gửi xác nhận đúng lô thực chuyển.

Trạng thái và tác động:

| Trạng thái | Sự kiện | Tác động |
|---|---|---|
| Nháp | Lập phiếu | Chưa giữ hay trừ tồn |
| Đang chuyển | Điểm gửi xác nhận xuất | Giảm tồn gửi và tăng hàng đang chuyển |
| Nhận một phần | Điểm nhận xác nhận một đợt | Giảm đang chuyển và tăng tồn nhận bằng lượng được nhận |
| Chờ xử lý chênh lệch | Điểm nhận báo đã kiểm xong nhưng thiếu hoặc thừa | Theo dõi lượng chưa đối soát, chưa tự hoàn tất |
| Hoàn tất | Mọi lượng gửi và mọi khai báo chênh lệch đã được xử lý có chứng từ | Lượng đang chuyển bằng 0, không còn chênh lệch mở hoặc hàng chờ xác minh |
| Hủy | Hủy phiếu chưa xuất | Không tác động tồn |

Nhân viên điểm nhận phải xác nhận trên tài khoản có quyền tại chính điểm nhận. Điểm gửi không tự ghi nhận rằng điểm khác đã nhận hàng. Phiếu đã xuất không được hủy đơn giản để khôi phục tồn.

Mỗi lần nhận có chứng từ riêng; nhận nhiều lần thì cộng dồn và không được vượt lượng đang chuyển còn lại đã được xác minh. Trạng thái Nhận một phần dùng khi còn chờ đợt giao; Chờ xử lý chênh lệch dùng khi đã kiểm xong đợt hàng nhưng có sai lệch cần xử lý.

Ví dụ gửi 20 kg lô SS-001, thực nhận 19 kg: tồn nguồn giảm 20, tồn đích tăng 19, còn 1 kg đang chuyển chờ đối soát. Tổng hàng vẫn được bảo toàn cho đến khi có chứng từ xác nhận 1 kg đã giao thêm, trả nguồn hoặc hao hụt trong vận chuyển.

Nhận thiếu phải xác định nguyên nhân: hàng còn đang giao thì nhận bổ sung; hàng quay lại nguồn thì nguồn xác nhận nhận lại; mất hoặc hỏng thật trong vận chuyển thì ghi hao hụt vận chuyển. Nếu sai số xuất hoặc cân đã làm lệch sổ, dùng biên bản đối soát sai số liên kết chứng từ xuất, nhận và kiểm kê liên quan, không gán mọi lượng thiếu thành hao hụt. Biên bản ghi người xác minh, lý do và các chứng từ sửa sai.

**Trả hàng đang chuyển về nguồn.** Dùng chứng từ con `RETURN_TO_SOURCE` trên dòng điều chuyển và chênh lệch gốc. Luồng này áp dụng cho lượng còn ở TRANSIT. Hàng đã nhận vào sổ điểm đích muốn chuyển ngược lại cần một phiếu điều chuyển mới.

| Bước | Quyền, số lượng và bút ghi |
|---|---|
| Lập phiếu trả | Người có quyền đối soát ở điểm đích ghi lô, lượng gửi trả, người giao, ca và kỳ tại đích. Khóa dòng chuyển và chênh lệch, kiểm tra lượng TRANSIT còn tự do rồi dành lượng đó cho phiếu ở trạng thái `PENDING_RECEIPT`. Sổ kho vẫn ghi tại TRANSIT. Các lệnh nhận thường, trả khác và hao hụt chỉ dùng phần còn tự do |
| Nguồn xác nhận thực nhận | Người có quyền nhận tại điểm nguồn, trong ca mở của nguồn, xác nhận số kg thực nhận và tình trạng SELLABLE hoặc HOLD. Mỗi lần nhận khóa phiếu và dòng chuyển, ghi chứng từ nhận, giảm TRANSIT và tăng đúng lô tại nguồn trong một giao dịch. Cùng lúc giảm lượng dành và lượng chênh còn mở tương ứng. Nhận một phần chuyển sang `PARTIALLY_RECEIVED`, nhận đủ sang `RECEIVED` |
| Hủy hoặc xử lý phần còn lại | Người có quyền đối soát tại đích xác minh với nguồn lượng thực tế chưa nhận, ghi lý do và dẫn căn cứ. Khóa cùng dòng với lệnh nhận trước khi giải phóng. Nếu chưa nhận kg nào có thể hủy phiếu (`CANCELLED`). Nếu đã nhận một phần, chỉ đóng phần còn chờ bằng chứng từ liên kết (`CLOSED_WITH_REMAINDER`). Phần được giải phóng tiếp tục đối soát tại TRANSIT. Các lần đã nhận vẫn có chứng từ và tính vào tồn nguồn |

Ví dụ xuất 20 kg, đích nhận 19 kg và lập phiếu trả 1 kg. Trước khi nguồn nhận, sổ có 19 kg tại đích và 1 kg tại TRANSIT. Khi nguồn xác nhận đủ, có 19 kg tại đích, 1 kg tại nguồn và 0 kg tại TRANSIT. Cả ghi nhận lẫn tra cứu sau mất phản hồi phải dùng lại mã chứng từ của cùng lần thao tác.

Nhận thừa: lưu số cân thực tế và phần chênh lệch theo phiếu, dòng lô, điểm nhận và vị trí giữ hàng. Chỉ ghi nhận lượng nhận không vượt lượng đang chuyển đã xác minh. Phần vượt là lượng quan sát chờ xác minh, được hiển thị riêng và chưa bán được; không tự cộng đồng thời vào số dư HOLD hoặc tổng hàng đã ghi sổ khi chưa xác định nguồn, để tránh đếm trùng. Nếu kiểm kê trong lúc chờ, biên bản phải chỉ rõ phần này và không tạo thêm điều chỉnh tăng độc lập cho cùng lượng.

Nếu điểm gửi thực sự gửi thêm và còn đủ tồn ghi sổ, quản lý xác nhận xuất bổ sung cùng lô rồi điểm nhận xác nhận nhận phần bổ sung. Nếu nguồn đã chốt ca và đã ghi chênh lệch kiểm kê cho chính lượng gửi thiếu chứng từ, phải xử lý bằng biên bản đối soát liên kết: bù hoặc phân loại lại phần điều chỉnh sai có căn cứ, xuất bổ sung và nhận bổ sung. Không chỉ yêu cầu xuất thêm từ một số dư nguồn đã về 0.

Ví dụ nguồn có 21 kg, thực gửi 21 nhưng ghi xuất 20; nguồn sau đó kiểm kê và điều chỉnh thiếu 1, đích ghi nhận 20 và khai thừa 1. Sau xác minh, biên bản liên kết ghi bù điều chỉnh sai +1 tại nguồn, xuất bổ sung −1 tại nguồn và +1 đang chuyển, rồi nhận −1 đang chuyển và +1 tại đích. Kết quả nguồn 0, đích 21, đang chuyển 0; điều chỉnh sai cũ được tham chiếu và phân loại lại rõ ràng. Toàn bộ các bước phụ thuộc ghi nguyên tử trong các ca hiện tại của điểm liên quan, có người đúng quyền xác nhận. Nếu một điểm đang kiểm kê hoặc chưa có ca mở, giữ trạng thái chờ xử lý; không sửa số dư xuyên ca đã khóa.

Mỗi phần chênh lệch có lượng đã xử lý và còn lại; chứng từ bù không vượt phần chưa được bù của chứng từ gốc. Chỉ hoàn tất phiếu khi hết hàng đang chuyển, hết lượng quan sát chờ xác minh và mọi chênh lệch đã đóng. Gửi lại đối soát không tạo thêm bút ghi.

CRM và Flutter cùng đọc một hồ sơ đối soát. CRM lập/hủy hồ sơ bù và chấp thuận áp chuỗi khi đủ bằng chứng; nhân viên hai đầu xác nhận thực tế qua Flutter. Màn hình hiển thị số đã xuất, số đã ghi nhận, số cân quan sát, lượng đang trả, phần còn xử lý và người cần xác nhận tiếp. Với trường hợp 21/20 kg ở trên, backend lập các bút ghi bù, xuất và nhận bổ sung đã liên kết, kiểm tra lại phiên bản và ca trước khi ghi cùng giao dịch. Nếu một đầu chưa sẵn sàng thì giữ hồ sơ chờ và chỉ rõ điểm cần xử lý. Khi điểm đó có ca mở, tiếp tục hồ sơ với các xác nhận còn hợp lệ. Bên có dữ liệu làm căn cứ đã thay đổi phải xác nhận lại qua Flutter. Người có quyền có thể mở từ hồ sơ sang từng bút ghi.

Mã lô, nhà cung cấp, ngày nhập gốc và giá nhập được giữ nguyên. Sau điều chuyển một lô có nhiều số dư điểm bán. Giá bán đề xuất tại điểm nhận có thể được cấu hình theo quyền, không làm đổi giá vốn hoặc đơn đã bán.

Điều chuyển qua nửa đêm hoặc qua các kỳ ca là hợp lệ. Xuất thuộc ca tại điểm gửi; nhận thuộc ca tại điểm nhận; cả hai lưu business_period_id qua ca tương ứng. Xuất lúc 23:00 ngày 02/12 và nhận lúc 01:00 ngày 03/12 có thể cùng kỳ 02/12 → 03/12; nếu thực nhận ở kỳ tiếp theo thì giữ đúng hai kỳ khác nhau. Không yêu cầu hai điểm dùng cùng mã ca địa phương. Hàng đang chuyển không nằm trong tồn bán được hoặc số dư đã nhận tại đích.

## 9 Sổ kho và kiểm soát số lượng

Mọi biến động số lượng phải có loại sự kiện, điểm/vị trí kho, mã lô, số lượng tăng giảm, chứng từ nguồn, người thực hiện và thời gian; nghiệp vụ ca giữ ca/kỳ liên quan, OPENING có nguồn khởi tạo riêng. Bổ sung nguồn/chứng từ quản lý cho Admin nhập kho và điều chỉnh tồn độc lập, cần thiết kế kỳ/mốc ghi sổ phù hợp schema trước khi triển khai, không gán ca giả. Các loại chính gồm nhập nhà cung cấp, bán gốc, đảo bán, khách trả, điều chuyển/trả chuyển, hao hụt, điều chỉnh kiểm kê, điều chỉnh tồn Admin, bù sửa sai liên kết, chuyển SELLABLE ↔ HOLD và tồn đầu.

Theo từng điểm bán và lô, phân biệt: tồn đã ghi sổ tại điểm; tồn bán được SELLABLE; tồn tạm giữ HOLD; và lượng thực đếm. Tồn đã ghi sổ tại điểm = SELLABLE + HOLD. Hàng quan sát chờ xác minh nguồn được liệt kê riêng, chưa thuộc số dư đã ghi sổ.

Tồn đã ghi sổ cuối tại điểm = Tồn đã ghi sổ đầu + Nhận nhà cung cấp + Nhận điều chuyển tại đích + Nhận lại hàng điều chuyển trả về nguồn + Hàng khách trả đã kiểm nhận + Hoàn do đảo giao dịch hợp lệ − Xuất bán gốc − Xuất điều chuyển − Hao hụt thực tế tại điểm ± Điều chỉnh kiểm kê, điều chỉnh tồn Admin và sửa sai hợp lệ.

Admin điều chỉnh tồn trực tiếp từ danh sách gộp qua phiếu quản lý riêng, không buộc bắt đầu kiểm kê/chốt ca. Phiếu có số trước/sau/chênh lệch, lô/trạng thái, người/thời gian, lý do và ghi chú bắt buộc; tăng/giảm đi qua ledger cùng transaction với balance. Giữ lịch sử, không sửa đè; stale/retry/âm tồn phải xử lý đúng. Tăng tồn cần căn cứ nguồn hợp lệ; cập nhật báo cáo/đối chiếu/liên kết chứng từ cho loại mới theo [phạm vi Admin](docs/crm-admin-scope.md).

Hàng khách trả đủ điều kiện bán làm tăng SELLABLE; hàng trả hỏng đã nhận để kiểm tra làm tăng HOLD. Ví dụ không còn hàng, nhận lại 2 kg hỏng để tạm giữ: tồn đã ghi sổ tại điểm là 2 kg, SELLABLE là 0, HOLD là 2. Nếu sau đó hủy 2 kg, hao hụt phải giảm HOLD đúng một lần.

Báo cáo đối soát kho dùng phát sinh gốc và sự kiện đảo riêng từ sổ kho. Không vừa loại xuất bán đã đảo khỏi lượng xuất gốc, vừa cộng hoàn do đảo lần nữa. Dashboard bán hàng có thể loại đơn đảo khỏi số bán và số đơn, nhưng không dùng cách lọc đó thay thế phép đối chiếu sổ kho.

Chuyển trạng thái SELLABLE ↔ HOLD là một chứng từ chuyển trạng thái hàng, gồm điểm, lô, trạng thái nguồn và đích, số kg, lý do và người xác nhận. Ghi giảm trạng thái nguồn và tăng trạng thái đích trong cùng giao dịch: tổng tồn tại điểm không đổi. Kiểm tra lượng đủ ở trạng thái nguồn, quyền tạm giữ hoặc giải tỏa, ca đang mở và mã yêu cầu chống trùng. Không sửa cột condition trực tiếp hoặc tự giải tỏa hàng chờ xác minh nguồn.

Chuyển trạng thái, trả hàng và hao hụt đều xuất hiện trong lịch sử lô. Chỉ SELLABLE được dùng cho FIFO bán hoặc xuất điều chuyển thông thường; HOLD phải được kiểm tra và giải tỏa trước, hoặc ghi hao hụt từ chính HOLD. Việc hủy hàng đã nhận trả không được hoàn rồi trừ lại nhiều lần khi gửi lặp.

Đang chuyển còn lại = Đã xuất chuyển − Đã nhận tại đích − Đã trả về nguồn và được xác nhận − Hao hụt vận chuyển đã ghi nhận.

Tổng hàng đã ghi sổ toàn hệ thống = SELLABLE và HOLD tại tất cả sạp trong hệ thống + Hàng đang chuyển đã ghi sổ. Tách riêng tồn bán được, tạm giữ, đang chuyển và lượng quan sát chờ xác minh; không đưa lượng chờ xác minh vào tổng ghi sổ lần hai. Chỉ gọi số cân kiểm kê là tồn thực đếm, vì có thể khác tồn ghi sổ.

Sổ kho là nguồn truy vết; bảng số dư phục vụ đọc nhanh phải được cập nhật trong cùng giao dịch với sổ kho. Có chức năng đối chiếu số dư với tổng phát sinh. Không cung cấp API sửa số dư tùy ý.

Vận hành thực tế cần nhãn hoặc khu vực tách lô. Kiểm kê chỉ theo tổng sản phẩm sẽ không đủ xác định phần thiếu thuộc lô nào. Nếu hàng bị trộn không còn nhận diện, lập biên bản và phân bổ chênh lệch có người duyệt; không âm thầm giả định FIFO vật lý luôn đúng.

## 10 Hao hụt kiểm kê và chốt ca

Mỗi điểm bán chỉ có một ca đang mở hoặc đang kiểm kê tại một thời điểm; nhiều nhân viên có thể giao dịch trong ca. Ca chiều tối đến sáng hôm sau thuộc một kỳ ca toàn chợ, ví dụ 02/12/2026 → 03/12/2026. business_periods lưu ngày bắt đầu, ngày kết thúc kế tiếp và mã kỳ; shifts của từng điểm tham chiếu cùng business_period_id, lưu người chịu trách nhiệm và giờ mở đóng thực tế.

Quản lý tạo hoặc chọn kỳ ca hiện hành chung; nhân viên chọn điểm và mở ca thuộc kỳ đó, không tự gõ một ngày kinh doanh riêng. Mọi nhận, bán, xuất nhận điều chuyển, trả hàng và điều chỉnh lấy kỳ ca từ ca đang mở trên máy chủ. Không lấy ngày lịch của thời điểm giao dịch để gán kỳ, không tự đổi kỳ lúc 00:00 hoặc khi đóng ca muộn. Kỳ của ca không được đổi sau khi có phát sinh; báo cáo hiển thị cặp ngày và giờ thực tế để nhận biết ca kéo dài.

**Mặc định MVP cho lịch ca** là tối đa một ca cho mỗi cặp điểm và kỳ chung. Kỳ đi từ `DRAFT` sang `ACTIVE` khi quản lý kích hoạt. Kích hoạt kỳ kế tiếp chuyển kỳ cũ sang `CLOSING` trong cùng giao dịch. Chỉ kỳ `ACTIVE` cho mở ca mới, kể cả mở muộn. Ca đã mở ở kỳ `CLOSING` tiếp tục sử dụng đúng kỳ cho đến khi tự chốt tại điểm. Kỳ có thể chuyển sang `CLOSED` khi mọi điểm tham gia đã đóng ca hoặc được xác nhận nghỉ. Cho phép hủy kỳ nháp chưa sử dụng. Hai nhãn 02/12 → 03/12 và 03/12 → 04/12 liền kề hợp lệ dù giờ vận hành thực tế của hai điểm có thể giao nhau.

Theo từng điểm, ca đi từ `OPEN` sang `COUNTING` rồi `CLOSED`. Chỉ phiên kiểm kê nháp có thể hủy để quay về `OPEN` và lần đếm sau lấy mốc mới. Ca đã đóng không mở lại. Điểm trong kỳ chưa có ca hiển thị **Chưa mở**. Quản lý xác nhận **Nghỉ kỳ** kèm lý do khi điểm thực sự nghỉ và chưa mở ca. Điểm chưa đưa vào vận hành hiển thị **Chưa vận hành**. Danh sách tham gia lưu theo kỳ để báo cáo quá khứ giữ đúng phạm vi. Có thể đưa điểm vừa sẵn sàng vào kỳ đang hiện hành trước khi mở ca đầu tiên. Các cập nhật mở ca, xác nhận nghỉ và chốt kỳ cùng kiểm tra trạng thái dưới khóa.

Lọc một ca nghĩa là chọn cặp ngày, ví dụ ca 02/12 → 03/12, gồm cả giao dịch tối 02/12 và sáng 03/12 ở các sạp tham gia kỳ. Lọc nhiều ca chọn các cặp ngày liên tiếp. Tồn tại một thời điểm vẫn là truy vấn riêng theo as_of, không suy ra từ việc cộng các lần chốt ca khác giờ.

Hao hụt ghi theo điểm bán và lô, gồm số kg, lý do, ghi chú và ảnh khi cần. Ghi nhận khi phát hiện hoặc trong kiểm kê cuối ca. Hệ thống phải hiển thị hao hụt đã ghi trong ca để nhân viên không nhập lại.

Quy trình chốt:

1. Người có quyền bắt đầu kiểm kê; điểm bán chuyển sang trạng thái Đang kiểm kê.

2. Máy chủ chặn giao dịch số lượng mới tại điểm đó, gồm bán, nhận hàng, xuất hoặc nhận điều chuyển. Yêu cầu đang chạy phải hoàn tất hoặc bị từ chối trước khi lấy mốc kiểm kê.

3. Lưu ảnh chụp số dư và mốc sổ kho cho tất cả lô và trạng thái hàng tại điểm.

4. Nhân viên nhập tồn thực đếm theo lô, ghi hao hụt chưa ghi và lý do lệch.

5. Hệ thống tính tồn kỳ vọng sau hao hụt và chênh lệch còn lại.

6. Trưởng điểm hoặc quản lý có quyền xác nhận, ghi điều chỉnh đúng một lần và khóa biên bản.

7. Đóng ca; tồn đã đối soát làm cơ sở mở ca mới.

| Chỉ tiêu minh họa | Số kg |
|---|---:|
| Tồn đầu | 20 |
| Nhận nhà cung cấp | 100 |
| Đã bán | 90 |
| Hao hụt đã ghi | 3 |
| Tồn kỳ vọng | 27 |
| Tồn thực đếm | 26 |
| Chênh lệch cần duyệt | Thiếu 1 |

Ba kg hao hụt có lý do và một kg thiếu qua kiểm kê là hai mục riêng. Nếu thực đếm thừa, ghi điều chỉnh tăng sau xác minh. Không cho ghi số bán thủ công thay thế đơn hàng.

Trong `COUNTING`, các giao dịch kho thông thường bị chặn. Phiên kiểm kê được phép lưu số cân và các khoản hao hụt mới phát hiện dưới dạng nháp. Riêng lệnh đóng ca có quyền mới được ghi hao hụt và chênh lệch đã duyệt của chính phiên kiểm kê, lưu biên bản và chuyển ca sang `CLOSED` trong một giao dịch. Hủy kiểm kê trước khi chốt sẽ bỏ mốc đếm và các bút ghi dự kiến. Mở ca sau tại điểm cần ca trước đã đóng.

Trong ca `STOCK_ONLY`, đóng ca chỉ cần kiểm kê kho hợp lệ của điểm và đã xử lý xong các lệnh kho liên quan trước mốc khóa. Trong ca `STOCK_AND_CASH`, cùng mốc đó chặn cả lệnh mới về tiền và nợ. Lệnh đóng còn cần kiểm đếm quỹ hợp lệ theo mục 24.11. Khoản đã duyệt hoàn còn chờ chi được theo dõi sang ca sau. Bàn giao có trạng thái riêng trên ca đã đóng, ca sau chỉ dùng phần tiền thực nhận hoặc nguồn cấp quỹ đã xác nhận.

Không cần đợi giá nhập để chốt ca. Hàng đã xuất chuyển vẫn nằm ở vị trí đang chuyển; hàng chờ nhận chưa được cộng vào điểm nhận. Phiếu chuyển chưa hoàn tất không tự bị hủy khi đóng ca. Chênh lệch vận chuyển vẫn được theo dõi ở cấp hệ thống.

Biên bản đã khóa không sửa đè. Sai sót phát hiện sau đó được ghi ở ca hiện tại bằng chứng từ điều chỉnh tham chiếu ca cũ. Gửi lại thao tác chốt không được tạo điều chỉnh kho lần hai.

## 11 Dashboard thống kê và báo cáo

CRM mặc định lọc theo kỳ ca hoặc khoảng kỳ ca, hiển thị cặp ngày như 02/12/2026 → 03/12/2026, kèm điểm bán, sản phẩm, nhân viên và khách hàng khi phù hợp. Tất cả điểm trong cùng kỳ dùng chung business_period_id. Bộ lọc nhân viên và khách chỉ áp dụng báo cáo bán hàng, không làm thay đổi ý nghĩa tồn tại điểm. Truy vấn tồn lịch sử có bộ lọc mốc thời gian as_of riêng, hiển thị rõ ngày giờ và múi giờ.

| Chỉ số | Định nghĩa |
|---|---|
| Số lượng bán | Tổng kg trên dòng bán đã ghi sổ, loại đơn nháp và đơn đảo hợp lệ |
| Lượng trả | Tổng kg khách trả đã kiểm nhận trong kỳ ca, tách SELLABLE và HOLD; không bao gồm đảo đơn |
| Bán ròng | Lượng bán trừ lượng trả ghi nhận trong kỳ |
| Số đơn | Đếm đơn bán hợp lệ duy nhất, không đếm theo dòng hoặc lô |
| Doanh thu bán | Tổng thành tiền các dòng bán hợp lệ |
| Doanh thu ròng | Doanh thu bán trừ giá trị trả hoặc điều chỉnh hợp lệ trong kỳ |
| Nhập nhà cung cấp | Lượng thực nhận, không lấy số dự kiến |
| Nhận và xuất điều chuyển | Hai chỉ số riêng, không tính vào mua hoặc bán |
| Hao hụt | Tách tại điểm, trong vận chuyển và chênh lệch kiểm kê |
| Tồn tại điểm | SELLABLE + HOLD đã ghi sổ theo sản phẩm và lô tại mốc báo cáo |
| Hàng đang chuyển | Lượng đã xuất nhưng chưa được nhận hoặc xử lý hết |
| Hàng chờ xác minh | Lượng quan sát chưa xác định nguồn, hiển thị riêng ngoài tổng tồn đã ghi sổ |
| Lô chờ giá | Lô thiếu giá, bao gồm đã hết hàng và quá ngày dự kiến |

Một đơn có nhiều sản phẩm hoặc nhiều lô vẫn đếm một lần trong tổng số đơn. Khi lọc một sản phẩm, đếm số đơn có sản phẩm đó. Không cộng số đơn từng sản phẩm để suy ra tổng vì một đơn có thể chứa nhiều sản phẩm.

Đơn nháp không tham gia doanh thu hoặc số bán. Đảo đơn chỉ trong ca chưa khóa và thỏa điều kiện chưa có trả hoặc điều chỉnh số lượng. Trả hàng hoặc sửa sai sau khóa được ghi ở ca hiện tại, tham chiếu ca gốc. Giao dịch tối 02/12 và sáng 03/12 thuộc cùng kỳ 02/12 → 03/12 nếu ca được mở cho kỳ đó. Hàng trả ở kỳ sau xuất hiện trong lượng trả của kỳ sau, liên kết đơn gốc. Phiếu điều chuyển không phải đơn bán.

Bảng nhập xuất tồn theo sản phẩm có tồn đầu, nhập nhà cung cấp, nhận điều chuyển tại đích, nhận lại hàng trả về nguồn, xuất bán gốc, khách trả đã kiểm nhận, hoàn do đảo bán, xuất điều chuyển, hao hụt, điều chỉnh và tồn cuối. Tách SELLABLE và HOLD, mở xuống từng lô và chứng từ. Lượng xuất bán gốc và lượng hoàn do đảo lấy từ hai loại phát sinh của sổ kho.

Tồn hiện tại lấy số dư mới nhất và hiển thị thời điểm cập nhật. Tồn lịch sử dùng sổ kho tới mốc as_of, không dùng số dư hôm nay cho quá khứ. Bảng nhập xuất tồn theo thời gian có cùng mốc đầu và cuối cho mọi phát sinh; bảng đối soát ca dùng giờ mở và chốt của chính ca đó. Các KPI bán, số đơn và doanh thu lọc theo business_period_id, không cắt đôi ca lúc nửa đêm. Ca hoặc điểm chưa chốt được ghi rõ Chưa chốt. Báo cáo nhiều kỳ hiển thị các nhãn cặp ngày được chọn.

Các báo cáo chi tiết: bán theo kỳ ca và điểm; bán theo sản phẩm và nhân viên; lịch sử mua khách sỉ; tồn theo lô và tuổi lô; nhận thiếu hoặc thừa; điều chuyển chờ nhận và lệch; hao hụt; biên bản ca; giá nhập chờ bổ sung. Có xuất dữ liệu CSV với cùng bộ lọc và kiểm soát quyền.

Báo cáo toàn chợ cho người có quyền liệt kê các sạp thuộc phạm vi quản lý với trạng thái Chưa vận hành, Chưa mở, Nghỉ kỳ, Đang mở, Đang kiểm kê hoặc Đã chốt. Tỷ lệ chốt lấy số điểm Đã chốt chia số điểm phải mở trong kỳ. Điểm nghỉ đã xác nhận và điểm chưa vận hành hiển thị riêng, ngoài mẫu số. Nếu mẫu số bằng 0, hiển thị “Kỳ không có điểm vận hành”. Nếu còn điểm Chưa mở, Đang mở hoặc Đang kiểm kê, hiển thị “Còn điểm chưa chốt”. Bàn giao chờ nhận của phần 2 có cột riêng. Chi tiết và CSV dùng cùng kỳ, trạng thái và quyền như màn hình.

Các thống kê số lượng và số đơn hoạt động đầy đủ dù chưa có giá nhập. Lãi gộp chỉ hiển thị trong quyền xem giá vốn và phải kèm mức độ đầy đủ của giá nhập.

Khi triển khai phần 2, dashboard bổ sung tiền thu khi bán, tiền thu hồi công nợ, tổng tiền thực thu, tiền hoàn đã chi, khoản chờ hoàn, giảm nợ hàng trả, nợ phát sinh mới và nợ cuối kỳ; quỹ có bảng tiền đầu, thực đếm, chênh lệch và bàn giao. Biên bản đã chốt và chế độ xem phiếu thu sau đối soát được phân biệt rõ; sửa số liệu không đồng nghĩa có dòng tiền mới. Thu công nợ không làm tăng doanh thu hoặc số đơn. Công thức, phạm vi theo điểm và bộ lọc kỳ ca được định nghĩa tại mục 24.6.

Với tồn lịch sử toàn hệ thống, phải dùng cùng một mốc thời gian cho tất cả sạp trong scope và vị trí đang chuyển; không cộng các biên bản ca chốt ở những giờ khác nhau rồi gọi đó là tồn tại một thời điểm. API phân biệt thống kê theo kỳ ca với truy vấn tồn tại mốc thời gian. Bảng đối soát ca dùng đúng khoảng mở và chốt của ca; bảng nhập xuất tồn theo thời gian dùng cùng mốc đầu cuối cho mọi phát sinh.

## 12 Màn hình CRM

Danh sách nghiệp vụ Admin chính thức tại [phạm vi Admin](docs/crm-admin-scope.md). Ngoài quản lý sạp, sản phẩm/NCC và nhân viên một sạp, phải có thống kê sản phẩm/đơn hàng/dòng tiền, phiếu nhập kho trực tiếp, giá từng sản phẩm/lô, điều chỉnh tồn có lịch sử và khách sỉ/công nợ. Các tiêu chí này là yêu cầu mới cần triển khai/kiểm riêng.

| Màn hình | Chức năng chính |
|---|---|
| Dashboard | Số bán, tồn, số đơn, biểu đồ theo kỳ ca, cảnh báo và mở chi tiết |
| Sản phẩm | Danh sách, tìm kiếm, tạo sửa và ngừng sử dụng |
| Nhà cung cấp | Hồ sơ, lịch sử nhập, phiếu còn thiếu và lô chờ giá |
| Khách sỉ | Hồ sơ, lịch sử đơn, tổng lượng mua và doanh thu đơn |
| Điểm bán và nhân viên | Phân công, vai trò, ca hiện tại |
| Phiếu nhập dự kiến | Tạo, sao chép, gửi, xem tiến độ nhận |
| Phiếu nhập kho | Admin tạo/xác nhận nhập kho trực tiếp; xem lịch sử nhận, lô tạo ra, chênh lệch và ảnh trong quyền |
| Lô và tồn kho | Tồn gộp sản phẩm/sạp; chi tiết lô/SELLABLE/HOLD/TRANSIT; Admin lập phiếu tăng/giảm tồn, lưu số trước/sau, chênh lệch, người/thời gian và lý do/ghi chú, không sửa đè balance |
| Tồn đầu kỳ | Tạo lô đầu kỳ, nguồn chưa xác định, FIFO ước tính, số cân và ghi sổ |
| Lô chờ giá | Nhập giá sau 2 ngày, nhập nhiều dòng, lịch sử sửa giá |
| Đơn bán | Tra cứu đơn đã ghi, phân bổ lô, người bán, ca và lịch sử trả/đảo/chỉnh giá; không tạo hoặc chốt bán |
| Điều chuyển | Theo dõi xuất/nhận và chênh lệch; đối soát liên kết kiểm kê, lập/áp/hủy hồ sơ bù và đóng phần trả còn lại theo bằng chứng |
| Hao hụt và điều chỉnh | Xem chứng từ, lý do, nguồn và lịch sử; duyệt quản lý ở hồ sơ được phép |
| Kỳ ca và kiểm kê | Quản lý kỳ toàn chợ, xem ca từng sạp, đối chiếu bằng chứng và duyệt/trả/hủy kiểm kê; mở/chốt ca qua Flutter |
| Tiền và công nợ | Tra cứu phiếu thu/sổ nợ/quỹ/bàn giao; nợ đầu, sửa thu, duyệt tài chính và nghĩa vụ hoàn theo quyền; không checkout, thu nợ hay chi hoàn |
| Báo cáo và nhật ký | Bộ lọc, xuất dữ liệu, truy vết thao tác |

CRM phải phân biệt rõ lượng dự kiến và thực nhận; tồn tại điểm và đang chuyển; giá trống và giá 0; ca mở và ca đã chốt. Không để một chỉ số tổng che các nhóm có trạng thái khác nhau.

Dashboard, báo cáo và danh sách CRM mặc định hiển thị toàn bộ sạp thuộc quyền xem của tài khoản. Bộ lọc **Sạp** chỉ áp dụng cho màn hình đang mở. Không có “Sạp thao tác”, kỳ/ca đang bán hoặc chế độ bán hàng trên header/sidebar. Biểu mẫu quản lý chọn sạp cục bộ hoặc lấy sạp từ chứng từ nguồn; bộ lọc không quyết định sạp ghi.

Danh sách tồn chính có một dòng cho `(site_id, product_id)`, cộng đủ các lô trước phân trang: 100 kg lô A + 100 kg lô B hiển thị **Tồn 200 kg** tại sạp đó. Chi tiết mới xem lô/FIFO/lịch sử; TRANSIT trình bày riêng.

### 12.1 Cách triển khai CRM Laravel để giao lập trình

[Plan kỹ thuật 1.6](PLAN_KY_THUAT_CRM_FLUTTER.md) chứa 25 bước/278 checkbox. [Đặc tả CRM Laravel](docs/CRM_LARAVEL_IMPLEMENTATION.md) là phần triển khai bắt buộc: cấu hình backend, action/Policy/API, màn CRM quản lý và kiểm thử theo từng kênh. Mục 4.9–4.13 triển khai đầy đủ phần tra cứu, đối soát và phê duyệt tiền/công nợ trên CRM; các lệnh thu, giao/nhận và chi thực tế tại sạp chỉ có API cho Flutter. Riêng xác nhận/hủy nộp tiền cho người nhận quản lý vẫn thuộc CRM theo ma trận và ACL, không mở chức năng thu tiền khách trên web.

Mỗi chức năng đi theo thứ tự schema/ràng buộc → model/DTO/Policy → action/query → API → presentation đúng kênh → test → bằng chứng. Livewire gọi query hoặc action quản lý được phép, gồm nhập kho và điều chỉnh tồn Admin có kiểm quyền/lịch sử; API Flutter dùng chung nghiệp vụ. Trang chỉ đọc được nghiệm thu bằng dữ liệu/quyền/truy vết, form quản lý phải ghi được quyết định hợp lệ. Không dựng form bán/thu khách trên web. Không ghi trực tiếp kho/nợ/quỹ trong component.

Kiểm thử gồm PHPUnit cho tính toán/API/transaction, Livewire test cho query/quyết định quản lý/quyền và chặn lệnh cũ, Dusk cho luồng CRM đọc/duyệt, MySQL thật cho concurrency và thử nâng cấp/khôi phục. Bộ WEB01–WEB12 giữ mã và kiểm đúng kênh, liên kết với 149 mã nghiệp vụ. G-KHO/G-CRM yêu cầu CRM quản lý hoạt động, tác nghiệp API đúng sổ và web từ chối lệnh chỉ dành cho Flutter; G-CRM đạt rồi mới khởi tạo Flutter. Nghiệm thu app/thiết bị là cổng riêng.

## 13 Flutter trên điện thoại, iPad và thông báo

### 13.1 Thiết bị và giao diện

Điện thoại Android, iPhone và iPad thuộc phạm vi bắt buộc của đợt app, được triển khai sau nghiệm thu toàn bộ CRM/API. Dùng chung API, quy tắc nghiệp vụ và trạng thái nháp. Trên iPad, bố cục tận dụng chiều rộng để thao tác tại sạp, giữ đủ tính năng trong quyền như trên điện thoại.

| Vùng hiển thị | Bố cục dự kiến |
|---|---|
| Hẹp, dưới 600 logical pixel | Một cột, điều hướng dưới hoặc menu phù hợp, đi từ danh sách vào chi tiết |
| Vừa, từ 600 đến dưới 840 | Thanh điều hướng bên, form có chiều rộng giới hạn, mở chi tiết theo diện tích còn lại |
| Rộng, từ 840 trở lên | Danh sách và chi tiết song song. Màn bán có vùng chọn hàng bên cạnh đơn đang nhập; màn nhận, chuyển và kiểm kê dùng bố cục hai vùng khi phù hợp |

Các mốc trên là mặc định thiết kế cần kiểm chứng bằng nội dung thật. Bố cục lấy kích thước cửa sổ hiện tại, hỗ trợ dọc, ngang và cửa sổ đa nhiệm iPad. Khi xoay hoặc thu nhỏ, giữ sản phẩm, khách, điểm, ca, nháp và mã yêu cầu đang gửi. Bàn phím, vùng an toàn và cỡ chữ lớn không che số kg, tổng tiền hoặc nút xác nhận. Các thao tác quan trọng có vùng chạm ít nhất 48 logical pixel và nhãn đọc được bằng trình hỗ trợ tiếp cận. [Flutter adaptive layout](https://docs.flutter.dev/ui/adaptive-responsive/general)

### 13.2 Màn hình và dữ liệu khi mất mạng

Luồng chính của nhân viên: đăng nhập, nhận ngữ cảnh một sạp đang được phân công từ server, vào ca đang mở rồi nhận hàng, bán, điều chuyển hoặc kiểm kê theo quyền. Giao diện hiển thị cố định sạp/ca; không chọn sạp khác để tác nghiệp. Thay đổi phân công phải kiểm quyền lại và giữ lịch sử/nháp đúng chủ sở hữu.

| Màn hình | Nội dung |
|---|---|
| Trang công việc | Điểm hiện tại, nhãn kỳ ca 02/12 → 03/12, kết nối, phiếu chờ nhận |
| Nhận nhà cung cấp | Dự kiến, đã nhận, thực nhận, ghi chú và ảnh |
| Bán hàng | Tìm sản phẩm, số kg, giá đề xuất, giá bán, khách và lô FIFO |
| Đơn nháp | Lưu trên thiết bị, tiếp tục nhập, kiểm tra lại khi có mạng |
| Đơn đã chốt | Xem chi tiết và trạng thái sửa sai hoặc trả hàng |
| Tồn điểm của tôi | SELLABLE và HOLD theo lô, chuyển trạng thái theo quyền, thời điểm cập nhật |
| Tra cứu toàn chợ | Tổng tồn và số dư của từng điểm, chỉ đọc |
| Chuyển đi | Chọn điểm nhận, lô, lượng gửi, xác nhận xuất |
| Hàng chuyển đến | Thực nhận theo lô, nhận nhiều đợt, báo lệch |
| Hao hụt | Lô, lượng, lý do, ảnh |
| Kiểm kê và chốt ca | Tồn kỳ vọng, thực đếm, lệch và gửi chốt |
| Thông báo | Hộp thư theo tài khoản, lọc điểm/nhóm, số chưa đọc, mở chứng từ và thiết lập nhận push |

Màn hình bán mặc định chỉ dùng hàng tại điểm hiện tại. Tra cứu toàn chợ có thể thấy điểm khác còn hàng nhưng không được tự bán bằng tồn đó. Muốn mang hàng về bán phải hoàn tất xuất nhận điều chuyển.

Đề xuất mặc định một giá bán cho lượng sản phẩm đang nhập; cho phép bàn phím số kg tịnh đã trừ bì, hỗ trợ kg lẻ, hỗ trợ dấu phẩy hoặc dấu chấm theo quy ước hiển thị và kiểm tra giá trị rõ ràng. Trước chốt hiển thị tổng kg, tổng tiền và lô thực xuất.

Mất mạng: cho xem dữ liệu đã lưu kèm thời điểm, nhập và lưu nháp đơn; không ghi nhận thành công nhận hàng, bán, điều chuyển, hao hụt hoặc chốt ca. Khi kết nối lại, lấy dữ liệu mới và yêu cầu người dùng chốt; không tự biến mọi nháp thành đơn.

Nếu đã gửi lệnh nhưng bị mất phản hồi, ứng dụng tra cứu kết quả bằng mã yêu cầu cũ trước khi gửi lại. Nút bị vô hiệu trong lúc xử lý chỉ hỗ trợ trải nghiệm; chống trùng thực sự nằm ở backend. Nháp trên thiết bị gắn với người dùng và điểm bán, không lẫn khi đổi tài khoản.

SQLite chỉ giữ các trường được phép đọc, nháp và mã yêu cầu cần khôi phục. Mã hóa dữ liệu nhạy cảm và nháp, giữ khóa mã hóa cùng token trong kho bảo mật của thiết bị, loại dữ liệu và khóa khỏi bản sao lưu không được bảo vệ. Phân vùng dữ liệu theo tài khoản và điểm. Backend cấp hạn đọc offline sau lần xác thực online, ứng dụng khóa quyền đọc khi hết hạn. Cache quá hạn phải tải mới. Khi đăng xuất hoặc đổi tài khoản, xóa cache đã đọc và khóa nháp cùng các mã đang chờ tra cứu cho đúng chủ sở hữu.

Thiết bị đang mất mạng chỉ có thể áp dụng hạn đọc đã cấp. Khi có mạng trở lại, kiểm tra phiên, thiết bị và quyền tại điểm trước khi mở lại dữ liệu hoặc gửi nháp. Thu hồi tài khoản, thiết bị hoặc quyền tại điểm làm mất quyền truy cập dữ liệu tương ứng. Chủ tài khoản còn quyền có thể đăng nhập lại và tra mã yêu cầu cũ trước khi tiếp tục. Mục 21 ghi các thời hạn cần cấu hình trước pilot.

### 13.3 Thông báo nghiệp vụ

Giai đoạn CRM làm hộp thư, outbox và hợp đồng thiết bị ở backend. Giai đoạn app mới tích hợp SDK native, FCM/APNs thật, xin quyền và điều hướng từ push. Các yêu cầu dưới đây mô tả kết quả cuối của hai giai đoạn.

Thông báo dành cho nhân viên và quản lý nội bộ theo quyền tại điểm. Có hộp thư lưu trên máy chủ, dùng chung cho Flutter và CRM, cùng push đến các thiết bị đã đăng nhập và cho phép nhận. Đọc trên một thiết bị được đồng bộ sang các thiết bị còn lại khi tải mới. Người dùng có thể tắt push từng nhóm và mở trang cài đặt của hệ điều hành. Hộp thư vẫn truy cập được khi không cấp quyền push.

| Nhóm | Sự kiện phát | Người nhận |
|---|---|---|
| Nhập hàng | Phiếu dự kiến được gửi; lần thực nhận có chênh lệch; phiếu hoàn tất | Người có quyền nhận tại điểm; người lập và quản lý liên quan nhận kết quả |
| Điều chuyển | Xuất thành công, nhận từng đợt, phát sinh lệch, lập phiếu trả nguồn hoặc có kết quả đối soát | Người có quyền nhận ở đầu đích/nguồn tương ứng và quản lý hai điểm theo việc cần xử lý |
| Giá nhập | Lô quá ngày hẹn mà chưa có giá | Người có quyền nhập/xem giá ở phạm vi liên quan; tổng hợp tối đa một nhắc mỗi người trong ngày UTC+7 |
| Kiểm kê và ca | Gửi kiểm kê chờ duyệt, kết quả duyệt hoặc chốt ca thành công | Người duyệt đúng điểm, người gửi và quản lý được xem kết quả |
| Tiền và công nợ, phần 2 | Yêu cầu sửa phiếu/duyệt tài chính, kết quả duyệt, nghĩa vụ hoàn có thể chi | Người có quyền duyệt hoặc chi tại điểm, người tạo hồ sơ; kiểm tra trạng thái nguồn trước khi gửi |
| Bàn giao quỹ, phần 2 | Chờ xác nhận nhận tiền, xác nhận thiếu hoặc có kết quả xử lý | Đúng người nhận, người giao và người có quyền giải quyết chênh lệch |

Thông báo chỉ được phát từ sự kiện đã commit. Mã sự kiện và người nhận chống tạo trùng trong hộp thư khi job chạy lại. Lỗi hoặc chậm push không làm đảo giao dịch kho/tiền. Hệ thống lưu việc cần phát trong cùng transaction với chứng từ và có worker/scheduler phục hồi việc còn chờ. Một nhắc việc đã hết hiệu lực được bỏ gửi; mở thông báo cũ luôn tải trạng thái hiện tại của chứng từ.

Màn khóa chỉ hiển thị thông điệp chung như “Bạn có thông báo mới”. Nội dung chi tiết được tải qua API sau xác thực, kiểm tra quyền tại điểm và quyền giá/tiền. Chạm push mở màn hình xem, bảo toàn nháp đang nhập và yêu cầu chọn đúng ngữ cảnh điểm trước thao tác. Nhận hoặc đọc thông báo không tự xác nhận nhận hàng, duyệt, chi tiền hay chốt ca.

Push có thể bị trễ, lặp hoặc không đến do mạng, quyền hệ điều hành và trạng thái ứng dụng. Ứng dụng tải lại hộp thư khi mở, quay lại foreground và có mạng. Khi đổi tài khoản hoặc thu hồi thiết bị, backend hủy liên kết nhận cũ, ứng dụng dọn thông báo cục bộ và kiểm tra chủ sở hữu trước khi mở thông báo đang chờ. Payload push không chứa thông tin khách, số tiền, số dư hay giá vốn. Hộp thư cache áp dụng cùng mã hóa, cách ly tài khoản và hạn đọc offline ở mục 13.2. [FCM nhận thông báo](https://firebase.google.com/docs/cloud-messaging/flutter/receive-messages)

## 14 Kiến trúc và tổ chức mã nguồn

Kiến trúc đã chọn là backend Laravel theo module, CRM web và API cho Flutter dùng chung lớp nghiệp vụ.

| Thành phần | Quyết định triển khai |
|---|---|
| CRM | PHP 8.4, Laravel 13, Livewire 4, Blade/Tailwind; component class chỉ gọi query và action quản lý được phép |
| API | Laravel REST API tại /api/v1; dùng chung action/query/Policy với CRM |
| Ứng dụng nhân viên | Flutter cho điện thoại Android, iPhone và iPad; giao diện theo kích thước cửa sổ |
| Cơ sở dữ liệu | MySQL 9.6.0, InnoDB, utf8mb4 |
| Xác thực | Phiên đăng nhập web; token thiết bị cho Flutter qua Sanctum |
| Lưu nháp và dữ liệu đọc gần nhất | SQLite trên thiết bị |
| Tệp ảnh | Kho tệp riêng, kiểm soát quyền truy cập |
| Việc nền | Nhắc lô chờ giá, cập nhật báo cáo giá vốn, xuất báo cáo |
| Thông báo | Hộp thư trong MySQL và outbox bền vững; push qua Firebase Cloud Messaging, dùng APNs cho iPhone/iPad |
| Cập nhật màn hình | Tải lại khi thao tác và làm mới định kỳ; có thời điểm dữ liệu |

Backend chia module Identity, Catalog, Purchasing, Inventory, Sales, Transfers, Shifts, Reporting, Notifications và Audit; phần 2 bổ sung Payments, Cash và Receivables. Notifications quản lý sự kiện, hộp thư, thiết bị nhận và việc phát push. Payments quản lý phiếu thu, sửa sai và nghĩa vụ hoàn; Cash quản lý sự kiện tiền mặt, phiên quỹ, kiểm đếm và bàn giao; Receivables là nơi duy nhất ghi sổ công nợ và cập nhật số dư khách tại điểm. Các module phối hợp bằng cùng giao dịch cơ sở dữ liệu khi chốt bán hàng, thu nợ hoặc duyệt trả hàng. Lớp Inventory là nơi duy nhất được ghi sổ kho và số dư. CRM và API dùng chung lớp nghiệp vụ, nhưng web chỉ được gọi query và action quản lý trong ma trận; chỉ API Flutter thực hiện bán/FIFO và các lệnh tại sạp. Không viết hai phiên bản thuật toán FIFO.

Tổ chức một kho mã nguồn với backend, mobile và docs. Backend chứa cả CRM và API, đã được khởi tạo ở B01 theo đặc tả Laravel. Mobile chứa Flutter và chỉ tạo ở B20 sau G-CRM. Docs chứa đặc tả nghiệp vụ, thiết kế màn hình, sơ đồ dữ liệu, OpenAPI, quy tắc báo cáo và hướng dẫn triển khai. Các hạng mục đã code và kiểm thử được đánh dấu trong [checklist kỹ thuật](PLAN_KY_THUAT_CRM_FLUTTER.md); kết quả hiện tại và việc còn lại lấy ở [tiến độ triển khai](docs/implementation-progress.md), không suy nghiệm thu toàn hệ thống từ source đã có.

Flutter tổ chức theo tính năng; mỗi tính năng tách màn hình, trạng thái và repository gọi API hoặc đọc nháp cục bộ. Giữ token trong kho bảo mật của thiết bị. Thiết lập Android và ứng dụng iOS hỗ trợ cả iPhone/iPad ở bước nền tảng của đợt app, sau cổng nghiệm thu CRM, gồm ký ứng dụng, quyền thông báo, APNs và thiết bị thật cho cả ba nhóm. Phiên bản OS tối thiểu được khóa sau khi kiểm tra SDK, plugin và thiết bị thực dùng. [Thiết lập FCM Flutter](https://firebase.google.com/docs/cloud-messaging/flutter/get-started)

## 15 Mô hình dữ liệu đề xuất

Các bảng đều có khóa nội bộ ổn định, thời điểm tạo và cập nhật. Chứng từ có mã hiển thị duy nhất, trạng thái và người thực hiện. Các trường dưới đây là các trường nghiệp vụ chính của phần 1 để phát triển ERD và migration. Bảng phiếu thu, tài khoản khách theo điểm và sổ công nợ của phần 2 được bổ sung tại mục 24.8.

**Phần cần thiết kế theo yêu cầu Admin mới:** mô hình cũ gắn phiếu nhận với kế hoạch/ca và điều chỉnh với kiểm kê; chưa đủ cho Admin nhập kho/điều chỉnh độc lập. Cần chốt contract nguồn, định danh lần nhận, kỳ/mốc ghi sổ quản lý, phân công một sạp và lịch sử trước khi viết migration/action. Các ràng buộc source/shift cũ dưới đây là baseline cần mở rộng có kiểm soát, không là yêu cầu dùng ca POS hoặc biên bản kiểm kê cho mọi lệnh Admin; không bỏ FK/proof, cho null tùy ý, tạo phiếu NCC hay ca giả để lách.

| Bảng hoặc nhóm bảng | Trường và quan hệ chính |
|---|---|
| sites | code, name, location_note, active, opening_status, ready_at |
| users, roles, permissions, user_sites | Người dùng/quyền; cần ràng buộc một sạp hiện hành cho nhân viên/trưởng sạp và lịch sử chuyển, Admin giữ quyền quản lý nhiều sạp |
| push_installations | Bản cài ứng dụng, tài khoản/phiên thiết bị đang liên kết, nền tảng, địa chỉ nhận push, phiên bản liên kết, quyền nhận, lần hoạt động và thời điểm thu hồi |
| notification_events | Outbox gồm event_key duy nhất, loại, nguồn/phiên bản nguồn, phạm vi điểm, người nhận dự kiến, thời gian phát sinh và trạng thái xử lý |
| notification_inbox, notification_cursors | Một dòng mỗi sự kiện/người nhận, tham chiếu nguồn, nhóm, thời gian tạo/đọc, trạng thái đã hết việc cần xử lý và sequence theo người nhận. Cấp sequence cùng transaction ghi hộp thư để giới hạn thao tác đọc tất cả |
| notification_deliveries, notification_preferences | Theo dõi từng lần phát theo thiết bị và phiên bản liên kết, retry/lỗi; lựa chọn push theo nhóm của từng người dùng |
| products | code, name, unit, category, image, active |
| suppliers | code, name, phone, address, contact |
| customers | code, name, phone, address, type |
| purchase_plans | supplier_id, site_id, expected_date, status, created_by |
| purchase_plan_lines | plan_id, product_id, planned_qty, proposed_sale_price, optional_expected_cost |
| goods_receipts | Baseline có plan_id, site_id, received_at, shift_id, received_by, status; cần contract phiếu Admin trực tiếp và mốc quản lý, định danh lần nhận dùng chung hai kênh, không giả có sẵn đường nhận không kế hoạch/ca |
| goods_receipt_lines | receipt_id, plan_line_id, product_id, accepted_qty, discrepancy_note; giá vốn/giá dự kiến từng dòng gắn đúng lô và lịch sử phiên bản, không giá chung cả phiếu |
| lots | lot_code, product_id, origin_type SUPPLIER_RECEIPT hoặc OPENING, supplier_id và origin_receipt_line_id có thể trống cho OPENING, opening_source_ref, origin_received_at có thể trống, fifo_at, fifo_date_estimated, original_qty, received_local_date, cost_due_timezone, cost_due_days_applied, cost_due_date, cost_status, current_cost_version_id |
| lot_cost_versions | lot_id, unit_cost, version, recorded_by, recorded_at do máy chủ ghi, reason. Phiên bản tăng dần dưới khóa lô, duy nhất (lot_id, version) |
| lot_sale_price_suggestions | lot_id, site_id, suggested_price, effective_at, changed_by |
| stock_locations | Loại SITE hoặc TRANSIT; site_id hoặc transfer_id tương ứng |
| stock_balances | location_id, lot_id, condition, qty, version |
| stock_events | type, source_document_type, source_document_id, actor_id, posted_at, idempotency_key |
| stock_movements | event_id, line_no, location_id, lot_id, condition, qty_delta và context nguồn/kỳ; baseline chỉ OPENING không có ca. Cần thiết kế context quản lý cho nhập/điều chỉnh Admin, giữ nguồn typed proof/cutoff/đối chiếu, không mặc định dùng ca POS hoặc nới nullable toàn bộ |
| sales | site_id, shift_id, business_period_id, sale_kind RETAIL hoặc WHOLESALE tại lúc bán, customer_id có thể trống cho RETAIL, seller_id, status, posted_at, total_amount |
| sale_groups | sale_id, product_id, total_qty, unit_price, confirmed_amount, rounding_rule |
| sale_items | sale_id, sale_group_id, product_id, lot_id, qty, unit_price, exact_amount, line_amount, rounding_allocation |
| sale_corrections, sale_returns, sale_return_lines | Đơn và dòng gốc, loại sửa sai, lượng, allocated_return_amount, trạng thái SELLABLE hoặc HOLD, lý do, ca hiện tại, kết quả ghi sổ; lượng và tiền đã xử lý được kiểm tra theo dòng gốc |
| transfers | source_site_id, destination_site_id, status, created_by, dispatched_at |
| transfer_lines | transfer_id, lot_id, planned_qty, dispatched_qty |
| transfer_receipts, transfer_receipt_lines | Phiếu nhận từng đợt, dòng chuyển gốc, lượng nhận được ghi sổ, số cân khai báo, người nhận, ca nhận |
| transfer_discrepancies | transfer_line_id, receipt_line_id, declared_qty, unresolved_qty, observed_location, reason, status; lượng quan sát chưa xác minh tách ngoài số dư |
| transfer_resolutions, transfer_resolution_links | Chênh lệch gốc, lượng, loại xử lý, người xác nhận, liên kết xuất nhận bổ sung và điều chỉnh kiểm kê hoặc chứng từ bù; lưu lượng còn được bù |
| transfer_resolutions loại RETURN_TO_SOURCE | Mã phiếu trả ổn định, dòng chuyển và chênh lệch gốc, lô, điểm hai đầu, lượng gửi trả, người lập và người giao, ca và kỳ lúc lập, trạng thái, lượng đã nhận và lượng còn dành cho phiếu |
| transfer_return_receipts | resolution_id, receipt_ref ổn định cho một lần cân nhận, số kg thực nhận, tình trạng hàng, người nhận tại nguồn, ca và kỳ nhận, thời gian và stock_event_id. Chứng từ đóng phần dư tham chiếu phiếu trả và ghi lý do |
| waste_documents, waste_lines | Điểm hoặc vị trí đang chuyển, lô, lượng, lý do, ca, ảnh, người ghi |
| business_periods | start_date, end_date kế tiếp, label cặp ngày, timezone, status. Một lịch dùng chung cho các sạp tham gia |
| business_period_sites | business_period_id, site_id, tình trạng tham gia hoặc nghỉ, lý do và người xác nhận. Trạng thái mở, kiểm kê và đóng lấy từ ca liên kết |
| shifts | site_id, business_period_id, operating_mode, opened_at, closed_at, responsible_user_id, status |
| stock_counts, stock_count_lines | Ca, mốc số dư, lô, trạng thái hàng, lượng kỳ vọng, thực đếm, chênh lệch |
| shift_close_snapshots, shift_close_cost_lots | Một biên bản đã chốt cho mỗi ca, mốc sổ kho, doanh thu và phát sinh ở mốc đó. Mỗi lô liên quan có cost_version_id tại lúc chốt, có thể trống khi chưa có giá |
| inventory_adjustments, inventory_adjustment_lines | Baseline gắn biên bản kiểm kê nguồn, sạp/lô/trạng thái/delta/lý do/người duyệt/correction link. Cần thiết kế nguồn/chứng từ Admin độc lập có before/delta/after, actor/thời gian/lý do/ghi chú, không xóa proof kiểm kê để tái sử dụng |
| stock_condition_changes, stock_condition_change_lines | Điểm, ca, lô, trạng thái nguồn và đích, lượng, lý do, người xác nhận |
| opening_balances, opening_balance_lines | Điểm, mốc đầu kỳ, lô, nguồn đã biết hoặc chưa xác định, trạng thái, số kg tịnh, giá có thể trống, trạng thái chứng từ, người xác nhận |
| request_results | operation, request_key, payload_hash, actor_id, scope_reference, status, result_reference; duy nhất mã theo thao tác, giữ cùng thời gian lưu chứng từ |
| audit_logs, attachments | Chủ thể, hành động, giá trị trước sau, tham chiếu chứng từ và tệp |

Các cột số lượng sử dụng DECIMAL với 3 chữ số thập phân. Giá vốn đơn vị lưu 4 chữ số thập phân và có quy tắc làm tròn riêng khi trình bày. Thành tiền bán lưu chính xác đến đồng VND. Thành tiền nhóm và phân bổ xuống dòng lô dùng phép tính thập phân chính xác hoặc số nguyên theo đơn vị nhỏ nhất. Lưu giá trị trước làm tròn và phần chênh lệch phân bổ để tổng tiền và các lần trả đối chiếu được. Các thời điểm ghi sổ dùng DATETIME(6) theo UTC, API trả múi giờ rõ ràng. Ngày kỳ và ngày hẹn giá dùng DATE.

Ràng buộc cần có:

- Duy nhất mã sản phẩm, mã điểm, mã lô và mã chứng từ trong hệ thống.

- Kiểm tra loại bán đã lưu trên đơn. WHOLESALE bắt buộc có customer_id tham chiếu hồ sơ khách sỉ, RETAIL cho phép để trống. Áp dụng từ phần 1. Các điều kiện thanh toán theo loại khách chỉ áp dụng trong ca phần 2 theo mục 24.8.

- Lô SUPPLIER_RECEIPT có duy nhất một dòng phiếu thực nhận gốc; lô OPENING có tham chiếu nguồn đầu kỳ và không bắt buộc có dòng nhập nhà cung cấp. Kiểm tra loại nguồn và tham chiếu tương ứng, chống tạo lại lô khi gửi lại.

- Duy nhất số dư theo location_id, lot_id và condition.

- Số dư không âm; số lượng chứng từ phải dương trước khi đổi sang chiều tăng hoặc giảm trong sổ. Đơn giá không âm; giá nhập chưa biết phải là null, không chuyển thành 0.

- Điểm gửi khác điểm nhận; sản phẩm của dòng phải khớp sản phẩm của lô.

- Khóa cùng dòng chuyển, chênh lệch và số dư TRANSIT cho nhận, trả và hao hụt. Lượng tự do của dòng gốc bằng lượng đang chuyển còn lại của dòng trừ tổng lượng còn dành cho các phiếu trả của nó. Tổng các dòng cùng lô phải khớp số dư vị trí TRANSIT. Một lần nhận trả dùng phần dành trên chính phiếu đó. Duy nhất mã phiếu trả trên dòng gốc, duy nhất cặp (resolution_id, receipt_ref) và một sự kiện kho cho mỗi lần nhận. Khóa nghiệp vụ này áp dụng cả khi hai yêu cầu có mã idempotency khác nhau.

- Tổng lượng hoàn do trả và đảo không vượt lượng bán gốc theo từng dòng lô. Đơn đã có trả hoặc điều chỉnh số lượng đã ghi sổ không được đảo toàn bộ. Tổng tiền trả không vượt tiền đã phân bổ của dòng gốc; trả hết thì hoàn đúng phần tiền còn lại.

- Cố định mỗi kỳ dài một ngày nhãn bằng CHECK `end_date = DATE_ADD(start_date, INTERVAL 1 DAY)` và duy nhất start_date giữa các kỳ chưa hủy. Hai nhãn kề nhau dùng được chung ngày ranh giới. Chỉ một kỳ mang trạng thái ACTIVE. Duy nhất (business_period_id, site_id) trên danh sách tham gia và trên ca. MySQL thực hiện giới hạn theo trạng thái bằng cột sinh STORED kết hợp UNIQUE. Kỳ ACTIVE có khóa sinh bằng 1, các kỳ khác bằng NULL. Ca OPEN hoặc COUNTING có khóa sinh bằng site_id, ca đóng bằng NULL. Ngày bắt đầu của kỳ chưa hủy cũng có khóa sinh riêng. Ca đóng là trạng thái cuối. Kỳ của giao dịch luôn khớp ca của nó.

- Duy nhất một kết quả cho một mã yêu cầu và loại thao tác.

- Tổng line_amount của các dòng lô thuộc một sale_group bằng confirmed_amount của nhóm; tổng nhóm bằng total_amount của đơn. Đổi cách chia lô không đổi tổng tiền nhóm.

- Chuyển SELLABLE ↔ HOLD có tổng qty_delta bằng 0 theo điểm và lô. Lượng quan sát chờ xác minh chưa được cộng vào stock_balances; khi ghi nhận chính thức phải giảm lượng chờ tương ứng.

- Chứng từ bù điều chỉnh liên kết dòng gốc, không bù vượt phần chưa bù. Hoàn tất điều chuyển yêu cầu đồng thời hết số dư TRANSIT và hết chênh lệch mở.

- Duy nhất một OPENING đã ghi sổ trên site_id bằng cột sinh lấy site_id khi POSTED và NULL ở trạng thái khác, có UNIQUE. Duy nhất một dòng mỗi (opening_id, lot_id, condition). Chốt dưới khóa khởi tạo của chính điểm theo mục 4, kể cả khi hai chứng từ dùng hai mã yêu cầu khác nhau. Sửa sai sau khi điểm sẵn sàng đi qua điều chỉnh trong ca hiện tại.

- Không xóa tham chiếu danh mục hay chứng từ đã ghi sổ; dùng trạng thái ngừng hoạt động và chứng từ đảo.

Vị trí TRANSIT gắn với từng phiếu chuyển để truy vết hàng đang đi. Giao dịch xuất ghi một dòng giảm tại điểm gửi và một dòng tăng tại vị trí TRANSIT; nhận ghi giảm TRANSIT và tăng tại điểm nhận. Nhập nhà cung cấp và bán đi là luồng hàng ra vào hệ thống, không phải điều chuyển nội bộ. Khi bù sai số điều chuyển sau chốt ca, sự kiện đối soát chứa các tham chiếu điều chỉnh gốc và phát sinh mới; không sửa hoặc xóa lịch sử TRANSIT và ca cũ.

## 16 Hợp đồng API và xử lý lỗi

Đường dẫn dưới đây là hợp đồng dự kiến dưới tiền tố /api/v1. Thông tin quyền, trạng thái, số lượng và giá phải được kiểm tra lại trên máy chủ; không tin giá trị tồn hoặc quyền gửi từ ứng dụng. Khi triển khai phần 2, mở rộng cùng API chốt bán và bổ sung API thu tiền, công nợ tại mục 24.8; không triển khai hai luồng chốt bán độc lập.

| Nhóm | Endpoint chính |
|---|---|
| Đăng nhập | POST /auth/login, POST /auth/logout, GET /me |
| Điểm và quyền | GET /sites, GET /me/permissions |
| Thiết bị nhận push | PUT /me/push-installations/{installationId}, DELETE /me/push-installations/{installationId}; chỉ quản lý bản cài thuộc phiên thiết bị đang xác thực |
| Hộp thư | GET /notifications, GET /notifications/{id}, GET /notifications/unread-count, PUT /notifications/{id}/read, PUT /notifications/read-all với mốc giới hạn do máy chủ cấp |
| Thiết lập thông báo | GET và PUT /me/notification-preferences |
| Kỳ ca chung | GET và POST /business-periods, POST /business-periods/{id}/activate, /close hoặc /cancel. POST /business-periods/{id}/sites/{siteId}/skip ghi lý do nghỉ kỳ. Kiểm tra quyền quản lý và trạng thái mục 10 |
| Danh mục | GET /products, GET /customers; tạo sửa theo quyền |
| Phiếu nhập | GET và POST /purchase-plans; GET /purchase-plans/{id}; POST /purchase-plans/{id}/send |
| Thực nhận | POST /purchase-plans/{id}/receipts; GET /goods-receipts/{id} |
| Lô và giá nhập | GET /lots; GET /lots/pending-cost; POST /lots/{id}/cost-versions |
| Tồn | GET /inventory/balances; GET /inventory/availability; GET /inventory/movements |
| Tạm giữ và giải tỏa | POST /inventory/condition-changes; GET /inventory/condition-changes |
| Tồn đầu kỳ | POST /opening-balances; GET /opening-balances/{id}; POST /opening-balances/{id}/post |
| Xem trước bán | POST /sales/preview trả sale_groups, phân bổ FIFO, tiền nhóm, tiền dòng lô và phiên bản xem trước |
| Chốt đơn | POST /sales; GET /sales; GET /sales/{id} |
| Sửa sai và trả hàng | POST /sales/{id}/void; POST /sales/{id}/returns |
| Điều chuyển | POST /transfers; GET /transfers; GET /transfers/{id}; POST /transfers/{id}/dispatch |
| Nhận điều chuyển | POST /transfers/{id}/receipts |
| Xử lý lệch chuyển | GET /transfers/{id}/discrepancies và /resolutions đọc hồ sơ. Bù sai số dùng POST /transfers/{id}/compensations; mỗi bên xác minh thực tế qua API Flutter tại /compensations/{compensationId}/confirm, chỉ lưu bằng chứng/phiên bản, không tự ghi chuỗi bù. CRM thực hiện quyết định quản lý áp hồ sơ sau đủ xác nhận; preview/resolve kiểm lại quyền, căn cứ, ca và phiên bản trước khi ghi nguyên tử hoặc giữ WAITING theo [contract bù điều chuyển](docs/transfer-compensations.md). API giữ nguyên hợp đồng và quyền; web không được xác nhận thay hai đầu |
| Trả điều chuyển | Cùng POST /transfers/{id}/resolutions với type=RETURN_TO_SOURCE, mã phiếu trả, dòng gốc và số kg gửi trả. POST /transfers/{id}/resolutions/{resolutionId}/receipts nhận tại nguồn theo receipt_ref và kg thực nhận. POST /transfers/{id}/resolutions/{resolutionId}/close-remainder hủy hoặc đóng phần chưa nhận theo mục 8. Phản hồi trả mã hồ sơ, trạng thái, lượng đã nhận, còn dành và tham chiếu sự kiện kho nếu có |
| Hao hụt | POST /waste-documents; GET /waste-documents |
| Ca | POST /shifts/open với business_period_id được chọn chung; GET /shifts/current |
| Kiểm kê | POST /shifts/{id}/counts, PATCH /stock-counts/{id}, POST /stock-counts/{id}/submit, POST /stock-counts/{id}/cancel và POST /shifts/{id}/close. Máy chủ áp dụng điều kiện của operating_mode. Hủy phiên trước chốt trả điểm về OPEN và bỏ mốc nháp của cả kho và quỹ nếu có |
| Báo cáo | GET /reports/dashboard, /reports/sales, /reports/transfers theo kỳ. GET /reports/stock theo ca hoặc mốc tồn as_of. Báo cáo có định giá nhận thêm cost_as_of. GET /shifts/{id}/close-report đọc bản chốt đã lưu, giới hạn trường theo quyền giá vốn |
| Kết quả yêu cầu | GET /requests/{requestKey} nhận tham số operation. Ứng dụng lưu cả loại thao tác và mã để tra đúng khóa duy nhất. Nếu thiếu operation, chỉ trả chứng từ khi có duy nhất một kết quả trong phạm vi được xem. Nếu có nhiều kết quả, trả 409 và yêu cầu chỉ rõ thao tác |

Lệnh ghi kho phải mang mã yêu cầu duy nhất, điểm bán hoặc chứng từ đích, phiên bản khi cần và dữ liệu nghiệp vụ. Máy chủ tự gắn người thực hiện, ca và business_period_id từ ca, không nhận ngày kỳ ca tùy ý trên từng đơn. Ngoại lệ OPENING chạy dưới khóa khởi tạo điểm trước vận hành, chưa gắn ca; mọi sửa sai về sau theo ca hiện tại.

Sau xác thực và kiểm tra quyền xem kết quả, dùng lại cùng mã và cùng nội dung thì trả kết quả cũ trước khi kiểm tra ca hoặc tồn hiện tại; cùng mã nhưng nội dung khác thì báo xung đột. Nếu chưa biết lệnh thành công hay chưa do mất mạng, ứng dụng truy vấn kết quả; không lập mã mới ngay.

Các mã trạng thái và lỗi nghiệp vụ cần thống nhất: INSUFFICIENT_STOCK, STOCK_CHANGED, SHIFT_NOT_OPEN, SHIFT_COUNTING, SHIFT_CLOSED, TRANSFER_ALREADY_RECEIVED, TRANSFER_QTY_EXCEEDED, PERMISSION_DENIED, REQUEST_KEY_CONFLICT, REQUEST_IN_PROGRESS, SALE_ALREADY_REVERSED, SALE_HAS_RETURNS và RETURN_QTY_EXCEEDED. Phần 2 bổ sung SETTLEMENT_PREVIEW_STALE, ACCOUNT_NOT_INITIALIZED, OPENING_ALREADY_POSTED, RETURN_RESOLUTION_CONFLICT, REFUND_AMOUNT_EXCEEDED, INSUFFICIENT_CASH và HANDOVER_ALREADY_CONSUMED. Giao diện dịch thành tiếng Việt, nêu rõ bước cần làm như tải lại tồn hoặc chọn ca.

Lỗi kiểm tra dữ liệu dùng HTTP 422; xung đột trạng thái dùng 409; chưa đăng nhập 401; thiếu quyền 403. Yêu cầu đang xử lý có thể trả HTTP 202 với REQUEST_IN_PROGRESS và mã để tra cứu. Danh sách có phân trang, tìm kiếm và sắp xếp ổn định. Báo cáo trả bộ lọc đã dùng, mốc thời gian dữ liệu và trạng thái đầy đủ của giá vốn. API báo cáo bán nhận business_period_id hoặc khoảng kỳ từ from_period đến to_period, trả cả start_date, end_date và nhãn cặp ngày. API tồn tại thời điểm dùng as_of có múi giờ; không diễn giải một ngày lịch đơn lẻ như toàn bộ ca qua đêm.

## 17 Giao dịch đồng thời và tính nhất quán

Thứ tự xử lý lệnh ghi phải ưu tiên kết quả đã ghi nhận: xác thực danh tính và quyền truy cập kết quả, kiểm tra định dạng cùng nội dung yêu cầu, rồi tra cứu mã yêu cầu. Nếu cùng mã và cùng nội dung đã thành công, trả đúng kết quả và chứng từ cũ ngay, kể cả ca đã đóng hoặc tồn đã thay đổi. Nếu cùng mã nhưng khác nội dung, báo REQUEST_KEY_CONFLICT. Không kiểm tra lại điều kiện ca hoặc tồn để từ chối một giao dịch đã thành công.

Chỉ đối với mã yêu cầu mới: chiếm mã bằng ràng buộc duy nhất, khóa ca hoặc điểm và tài nguyên tồn theo thứ tự thống nhất, kiểm tra trạng thái ca khi đang giữ khóa, đọc lại FIFO, kiểm tra lượng, ghi chứng từ và sổ kho, cập nhật số dư, lưu kết quả thành công rồi commit trong cùng giao dịch. Hai yêu cầu cùng mã đang chạy phải chờ hoặc trả REQUEST_IN_PROGRESS có thể tra cứu; không cho cùng thực thi. Nếu chưa ghi gì và giao dịch rollback, cho phép thử lại an toàn cùng mã; không lưu trạng thái thành công trước commit.

Ví dụ đơn đã ghi thành công nhưng điện thoại chưa nhận phản hồi, sau đó ca đóng: GET kết quả yêu cầu hoặc gửi lại cùng mã phải trả đơn cũ. Không trả SHIFT_CLOSED cho yêu cầu thành công đó và không tạo đơn ở ca mới. Lịch sử mã yêu cầu và liên kết chứng từ không hết hạn trong thời gian chứng từ còn được lưu.

Dùng khóa nhất quán theo điểm hoặc vị trí và sản phẩm, sau đó khóa các số dư liên quan. Tất cả nghiệp vụ thay đổi cùng loại tồn phải tuân theo cùng thứ tự khóa, gồm nhập, bán, điều chuyển, hao hụt và kiểm kê. Khi nhiều sản phẩm hoặc điểm cùng tham gia, sắp xếp khóa theo thứ tự cố định để giảm deadlock. Mọi lệnh số lượng và thao tác bắt đầu kiểm kê phải cùng khóa trạng thái ca hoặc điểm; kiểm tra ca trước khi lấy khóa tồn rồi bỏ khóa ca là không đủ. Hủy hoặc trả đơn còn khóa đơn và các dòng gốc; tất cả đường đi dùng cùng thứ tự khóa để giới hạn lượng đã hoàn được giữ đúng.

Các bảng nghiệp vụ dùng InnoDB. Lệnh ghi chạy trong transaction READ COMMITTED, giữ khóa hàng bằng SELECT ... FOR UPDATE đến commit. Lỗi deadlock hoặc hết thời gian chờ khóa phải làm rollback toàn bộ lệnh trước khi retry cùng mã. Báo cáo gồm nhiều truy vấn dùng transaction đọc REPEATABLE READ để các số liệu cùng lấy từ một snapshot. Các trạng thái tạo khóa UNIQUE mới được chuyển theo thứ tự giải phóng khóa cũ rồi nhận khóa mới trong cùng transaction.

Không bỏ qua một lô đang bị khóa rồi bán lô mới hơn nếu điều đó phá quy tắc FIFO. Khi gặp deadlock hoặc xung đột tạm thời, retry có giới hạn với cùng mã yêu cầu; không nhân đôi chứng từ.

Xuất điều chuyển phải kiểm tra và trừ nguồn cùng lúc tăng đang chuyển. Nhận thường tại đích sử dụng lượng TRANSIT tự do. Khi nguồn nhận trả, ghi cặp giảm TRANSIT và tăng nguồn theo chứng từ nhận thực tế dưới cùng khóa với các thao tác ở mục 8. Mọi đường ghi đều kiểm tra lô, dòng chuyển, chênh lệch và phần còn lại sau khi lấy khóa. Lượng đã dành hoặc vượt còn lại trả 409. Dữ liệu sai cấu trúc hoặc số kg không dương trả 422. Bán và chuyển cùng một lô tại nguồn dùng cùng cơ chế khóa.

Kiểm kê khóa quyền ghi số lượng tại điểm ở phía máy chủ, không chỉ khóa màn hình. Xác nhận đóng ca, điều chỉnh số dư và lưu biên bản khóa phải nguyên tử. Hệ thống không được hiển thị Chốt thành công nếu mới lưu một phần.

Sự kiện thông báo được ghi vào outbox cùng transaction nghiệp vụ. Worker tạo hộp thư và phát push sau commit, có chống trùng và phục hồi khi tiến trình chết. Gọi nhà cung cấp push ở ngoài transaction giữ khóa kho/tiền. Job báo cáo chạy sau commit và kiểm tra phiên bản giá để không ghi kết quả giá vốn cũ đè lên bản mới.

## 18 Yêu cầu vận hành và chất lượng

- Sử dụng HTTPS; kiểm tra quyền theo hành động và điểm ở mọi API. Thu hồi phiên hoặc token khi khóa tài khoản hoặc thiết bị.

- Không đưa giá nhập và lợi nhuận vào phản hồi API của nhân viên không có quyền, kể cả khi giao diện không hiển thị.

- Ghi nhật ký tạo và sửa giá, xác nhận nhập, bán, chuyển, hao hụt, điều chỉnh và chốt ca. Không ghi mật khẩu hoặc token vào log.

- Ảnh có giới hạn dung lượng, định dạng và quyền xem theo chứng từ. Ảnh là dữ liệu bổ sung, không thay thế số cân và xác nhận.

- Dữ liệu tồn hiển thị thời điểm cập nhật. Trước mỗi lệnh xuất luôn đọc lại tại máy chủ; làm mới giao diện không thay thế kiểm tra tồn.

- Mục tiêu trải nghiệm đề xuất: thao tác bán và xác nhận thông thường phản hồi trong khoảng 2 giây khi mạng ổn định, không tính thời gian tải ảnh. Đo trên thiết bị và dữ liệu chạy thử trước khi coi là chỉ tiêu đạt.

- Tách môi trường phát triển, kiểm thử và vận hành. Dữ liệu kiểm thử không ghi vào điểm bán thật.

- Sao lưu cơ sở dữ liệu và tệp theo lịch, theo dõi lỗi sao lưu và thực hành khôi phục trước chạy thật. Lựa chọn chu kỳ và khả năng phục hồi theo hạ tầng, không chỉ kiểm tra rằng có tệp sao lưu.

- Có giám sát lỗi API, giao dịch thất bại, job giá vốn chưa xong và chênh lệch số dư với sổ kho.

- Mọi cấu hình về kỳ ca và nhãn cặp ngày, đơn vị kg tịnh, làm tròn, quyền duyệt và ngày chờ giá có lịch sử thay đổi khi ảnh hưởng báo cáo.

## 19 Lộ trình triển khai CRM trước, app sau

Triển khai tuần tự hai đợt. Đợt 1 hoàn thiện CRM quản lý và backend/API cho toàn bộ kho, bán, tiền và công nợ. Các nghiệp vụ tại sạp được kiểm bằng action/API, không xây web bán hàng để thay ứng dụng chưa có. Đợt 2 bắt đầu sau G-CRM: tạo Flutter, giao diện điện thoại/iPad, offline và push; nghiệm thu tác nghiệp trên thiết bị trước khi vận hành tại sạp.

| Đợt và mốc | Bước kỹ thuật | Đầu ra và điều kiện chuyển tiếp |
|---|---|---|
| CRM nền tảng | B01–B03 | Laravel/Livewire, MySQL, CI backend, danh mục, quyền, API và hộp thư/outbox trên CRM |
| CRM quản lý kho và API tác nghiệp | B04–B11 và phần bổ sung Admin | Web tồn đầu, nhập kho trực tiếp, giá theo lô, điều chỉnh tồn có chứng từ, tra cứu/đối soát/duyệt; API nhận, bán FIFO, trả/đảo, điều chuyển, kiểm kê/chốt theo quyền |
| G-KHO | B12 | Web đọc/quản lý và chặn lệnh tại sạp; action/API kho hai điểm, đối chiếu sổ và khôi phục. Đạt rồi mới làm tiền |
| CRM quản lý tiền và công nợ | B13–B18 | Web nợ đầu, sửa phiếu, duyệt hoàn, đối soát quỹ/bàn giao và báo cáo; API thu/chi/đếm/chốt theo STOCK_AND_CASH |
| G-CRM | B19 | CRM quản lý và API trên schema đầy đủ, quyền, concurrency, restore, kiểm nâng cấp từ dữ liệu core lịch sử và hợp đồng API đã đạt; sau đó mới bắt đầu Flutter |
| App nền tảng và nghiệp vụ | B20–B22 | Flutter Android/iPhone/iPad, CI mobile, đăng nhập/quyền, các màn kho và tiền dùng API đã nghiệm thu |
| App offline và thông báo | B23–B24 | Nháp/cache mã hóa, phục hồi, layout iPad, hộp thư và push native FCM/APNs |
| G-APP | B25 | Bản ký trên ba nhóm thiết bị, tích hợp CRM–app, đầy đủ 149 kịch bản và pilot có đối chiếu |

Bản trình diễn CRM theo yêu cầu mới đi qua quản lý nhân viên một sạp, nhập kho trực tiếp nhiều sản phẩm, cập nhật giá theo lô, tồn gộp/điều chỉnh có ghi chú, thống kê và sổ nợ khách sỉ. Kiểm web được phép cho Admin và từ chối nhân viên; kiểm chống nhập trùng CRM–Flutter, ledger và lịch sử. Action/API kiểm bán FIFO, trả/đảo, điều chuyển/đối soát và chốt; chỉ sau khi có Flutter mới nghiệm thu UI tại sạp. Không dựng web bán/thu trong thời gian chờ app.

G-KHO có 73 phần kiểm tra CRM/API: 67 AC (ngoại trừ AC17 và AC69 chỉ dành cho offline app) cùng NT01–NT03, NT06–NT08 ở mức backend/CRM. G-CRM bổ sung 64 CN, NT09–NT10, tổng 139 phần CRM/API. Mỗi mã được theo dõi riêng cho CRM/API và Flutter. Kết quả API hoặc gateway fake không thay thế nghiệm thu thiết bị/push.

Cổng G-CRM kiểm tra chức năng và kỹ thuật ở môi trường thử đã đối chiếu. Việc triển khai production hoặc giao dịch bằng tiền thật là đợt vận hành theo runbook, không phải điều kiện để bắt đầu viết app. Thiếu thiết bị, APNs hoặc signing không chặn G-CRM; các đầu vào đó phải sẵn sàng khi nghiệm thu app.

Ước lượng 10–14 tuần trong phiên bản cũ không dùng làm tổng thời lượng cho lịch tuần tự này. Ước lượng CRM sau B01/B07, phần tiền trước B13, và app sau G-CRM bằng khối lượng còn lại cùng kết quả thực hiện. Giữ nguyên phạm vi Android/iPhone/iPad và thông báo.

| Mốc vận hành | Bằng chứng cần có |
|---|---|
| Pilot CRM văn phòng với dữ liệu hai điểm | Người quản lý tự tra cứu, lập kế hoạch, đối soát và duyệt đúng quyền; số liệu đọc khớp chứng từ/ledger. Kiểm quyền kênh, đồng thời, mất phản hồi và restore; nghiệp vụ tại sạp có bằng chứng action/API riêng |
| Mở rộng phạm vi quản lý bốn điểm | Tồn đầu, tài khoản, quyền và báo cáo tổng sẵn sàng; bộ lọc từng điểm không đổi ngữ cảnh ghi. Mốc này không cấp phép cho nhân viên bán hoặc giao/nhận qua CRM |
| Pilot tác nghiệp Flutter cùng CRM | G-APP đạt trên Android, iPhone, iPad; nhân viên hai đầu tự xử lý nhận/bán/thu/điều chuyển/đếm/chốt qua Flutter, đủ offline, push, bản ký và hai client cùng thao tác. Đối chiếu với CRM và sổ gốc trước vận hành thật |

Trước vận hành thực tế, kiểm kê tồn ban đầu theo điểm/lô, nhập bằng chứng từ OPENING, phân công tài khoản, tạo kỳ ca chung, xác nhận kg tịnh, hướng dẫn nhận diện lô và xử lý lỗi kết nối. Nợ đầu/quỹ được đưa vào bằng chứng từ theo phần 2. Không sửa trực tiếp bảng số dư.

## 20 Kịch bản nghiệm thu

Các mục dưới đây là kiểm thử cần thực hiện khi xây dựng phần mềm, chưa phải kết quả đã chạy.

| Mã | Tình huống | Kết quả bắt buộc |
|---|---|---|
| AC01 | Lập phiếu dự kiến 100 kg | Tồn không đổi |
| AC02 | Dự kiến 100 kg, nhận 96 kg | Tồn tăng 96, thiếu 4 được theo dõi riêng |
| AC03 | Cùng phiếu nhận hai đợt | Hai chứng từ thực nhận, hai lô cho hai lần nhận sản phẩm |
| AC04 | Gửi lại xác nhận nhận hàng sau mất mạng | Một chứng từ và một lần tăng tồn |
| AC05 | Nhận thừa từ nhà cung cấp | Lưu thực nhận, giữ dự kiến gốc và cảnh báo chênh lệch |
| AC06 | Lô chưa có giá trong ngày đầu | Vẫn bán, chuyển và chốt ca được |
| AC07 | Quá ngày dự kiến có giá | Xuất hiện cảnh báo, không tự điền 0 hoặc khóa bán |
| AC08 | Lô hết hàng nhưng chưa có giá | Vẫn nằm trong danh sách chờ giá |
| AC09 | Bổ sung giá lô đã bán và chuyển qua nhiều điểm | Giá vốn cập nhật cùng phiên bản, số lượng và doanh thu không đổi |
| AC10 | Chốt giá v1 rồi sửa thành v2, chạy job v2 trước, sau đó chạy lặp job v1 | Có lịch sử và lý do. Báo cáo hiện hành vẫn dùng v2, truy vấn tại mốc v1 vẫn trả v1 |
| AC11 | Lô cũ 8 kg, lô mới 30 kg, bán 12 kg | Hai dòng 8 và 4, một đơn, tồn còn 0 và 26 |
| AC12 | Hai nhân viên cùng bán lượng cuối | Tổng lượng thành công không vượt tồn |
| AC13 | Bán và điều chuyển cùng lúc từ một lô | Chỉ lượng còn khả dụng được ghi sổ, không âm kho |
| AC14 | Xem trước FIFO rồi tồn thay đổi | Yêu cầu kiểm tra lại, không chốt theo phân bổ cũ |
| AC15 | Gửi lại cùng lệnh chốt đơn | Trả cùng đơn, không trừ kho lần hai |
| AC16 | Dùng cùng mã yêu cầu nhưng đổi nội dung | Báo xung đột, không ghi thêm |
| AC17 | Mất mạng trước khi chốt | Lưu nháp, chưa có doanh thu hoặc xuất kho |
| AC18 | Mất phản hồi sau khi máy chủ đã chốt | Tra cứu và nhận lại đơn cũ |
| AC19 | Điểm 1 còn 10 kg, toàn chợ 60 kg, bán 15 tại điểm 1 | Không cho lấy tồn điểm khác để chốt |
| AC20 | Xuất chuyển 20 kg | Nguồn giảm 20, đang chuyển tăng 20, đích chưa tăng |
| AC21 | Nhận chuyển đủ 20 kg | Đích tăng 20, đang chuyển hết, giữ mã lô |
| AC22 | Gửi 20, nhận 19 và báo kiểm xong | Đích tăng 19, còn 1 chờ xử lý, chưa hoàn tất |
| AC23 | Nhận chuyển nhiều đợt 12 rồi 8 | Tổng nhận 20, không đếm trùng và không vượt gửi |
| AC24 | Khai nhận 21 khi chỉ xuất 20 | Lưu lệch, không cho bán phần vượt trước xác minh |
| AC25 | Trả 1 kg chuyển thiếu về nguồn | Chỉ tăng nguồn khi nguồn xác nhận thực nhận lại |
| AC26 | Xác nhận hao hụt vận chuyển 1 kg | Giảm đang chuyển đúng 1, ghi hao hụt vận chuyển riêng |
| AC27 | Chuyển lô cũ sang điểm mới | FIFO dùng ngày nhập gốc, không dùng ngày điều chuyển |
| AC28 | Chuyển qua ngày và qua ca | Xuất và nhận gắn đúng ca, hàng đang đi không bị mất |
| AC29 | Nhân viên truy cập ngoài điểm được phân công | API từ chối hành động; chỉ được tra cứu tồn toàn chợ theo quyền |
| AC30 | Nhân viên không có quyền xem giá nhập | API không trả dữ liệu giá nhập hoặc lãi gộp |
| AC31 | Đã ghi hao hụt rồi kiểm kê cuối ca | Không trừ hao hụt hai lần |
| AC32 | Bắt đầu kiểm kê đồng thời có yêu cầu bán hoặc nhận | Có mốc rõ ràng; không phát sinh sau mốc trong điểm bị khóa |
| AC33 | Gửi chốt ca lặp lại | Một biên bản và một lần điều chỉnh tồn |
| AC34 | Chốt ca khi lô chưa có giá | Chốt được, biên bản chỉ rõ các lô còn thiếu giá tại lúc chốt |
| AC35 | Một đơn có hai lô và hai sản phẩm | Tổng số đơn vẫn là 1; đếm theo bộ lọc không nhân dòng |
| AC36 | Xem tồn lịch sử sau khi đã bán thêm hôm nay | Tồn quá khứ không bị thay bằng tồn hiện tại |
| AC37 | Báo cáo toàn hệ thống khi hàng đang chuyển | Không mất hoặc đếm hai lần lượng đang đi |
| AC38 | Bán số kg lẻ và nhiều dòng | Tổng tiền theo quy tắc làm tròn, tổng kg khớp sổ |
| AC39 | Ca tối 02/12 đến sáng 03/12 | Toàn bộ số bán và số đơn thuộc kỳ 02/12 → 03/12, không tách lúc 00:00 |
| AC40 | Trả hàng sau ca đã khóa | Chứng từ tại ca hiện tại, không sửa đè biên bản cũ |
| AC41 | Nhập tồn đầu và đối chiếu toàn bộ | Số dư từng lô khớp tổng phát sinh có chứng từ |
| AC42 | Sao lưu và khôi phục môi trường thử | Đọc được dữ liệu, tệp và lịch sử chứng từ sau phục hồi |
| AC43 | Nhận lại 2 kg hàng hỏng khi tồn đang 0 | Tồn ghi sổ 2, SELLABLE 0, HOLD 2; hủy sau đó giảm HOLD một lần |
| AC44 | Chuyển 3 kg SELLABLE sang HOLD rồi giải tỏa | Tổng tồn không đổi, FIFO chỉ dùng SELLABLE, có quyền và lịch sử |
| AC45 | Bán 10 kg, đã trả 2 kg rồi yêu cầu hủy toàn bộ | Từ chối đảo toàn bộ; chỉ xử lý 8 kg còn lại bằng chứng từ phù hợp |
| AC46 | Hủy và trả cùng đơn bằng hai yêu cầu đồng thời | Khóa đơn và dòng gốc; tổng hoàn kho không vượt lượng gốc |
| AC47 | Thực gửi 21, ghi 20, nguồn đã chốt và điều chỉnh thiếu 1 | Đối soát bù đúng chứng từ, xuất nhận bổ sung một lần; cuối cùng nguồn 0, đích 21, đang chuyển 0 |
| AC48 | Bù kiểm kê và xuất nhận bổ sung nguyên tử cho sai số 21/20 kg khi một đầu đang kiểm kê hoặc chưa có ca | Hồ sơ chỉ rõ điểm đang chờ. Sổ chưa ghi bước bù nào. Khi hai đầu đủ điều kiện, kiểm tra lại và ghi cả chuỗi đúng một lần |
| AC49 | Đang chuyển đã hết nhưng còn 1 kg nhận thừa chưa xác minh | Không cho hoàn tất phiếu; hiển thị lượng chờ riêng, không cộng vào số dư hai lần |
| AC50 | Đơn thành công, mất phản hồi, ca đóng rồi gửi lại cùng mã | Trả đúng đơn cũ trước kiểm tra ca hoặc tồn, không tạo đơn mới |
| AC51 | Hai lần chốt cùng mã yêu cầu đang chạy đồng thời | Một lần ghi sổ; lần còn lại chờ hoặc nhận trạng thái đang xử lý và kết quả cũ |
| AC52 | Bán 3,030 kg giá 12.500đ, một lô hoặc tách 1,015 và 2,015 kg | Cùng tổng 37.875đ; tổng tiền các dòng lô bằng tiền nhóm |
| AC53 | Trả nhiều lần các dòng đã phân bổ tiền làm tròn | Không vượt tiền gốc; trả hết nhận đủ phần còn lại, doanh thu ròng của nhóm về 0 |
| AC54 | Nhập tồn đầu không biết nhà cung cấp hoặc ngày nhập | Tạo lô OPENING có nguồn chưa xác định, fifo_at ước tính được đánh dấu; không đòi phiếu mua |
| AC55 | Gửi lại lệnh ghi sổ tồn đầu kỳ | Một lần tăng tồn; sau vận hành không cho nhập lại OPENING |
| AC56 | Bổ sung giá cho lô đầu kỳ đã bán hoặc chuyển | Cập nhật giá vốn cùng lô, không đổi số lượng, giá bán hoặc mốc ca |
| AC57 | Bốn điểm mở đóng khác giờ trong kỳ 02/12 → 03/12 | Cùng business_period_id để tổng hợp bán, giữ giờ thực tế từng điểm |
| AC58 | Qua 00:00 hoặc đóng muộn rồi cố đổi kỳ của ca có giao dịch | Không tự đổi hoặc cho sửa kỳ; báo cáo giữ nhãn đã xác nhận |
| AC59 | Nhập 12,350 kg đã trừ bì cho nhận bán hoặc chuyển | Lưu đúng 12,350 kg tịnh, không trừ bì thêm |
| AC60 | Bán 10 kg rồi đảo hợp lệ toàn bộ trong ca | Sổ có xuất 10 và hoàn 10; tồn về ban đầu, dashboard loại đơn đảo, không cộng hoàn lần hai |
| AC61 | Chỉ cài migration phần 1, bắt đầu kiểm kê khi sổ 27 kg, đếm 26 kg. Thử bán, hủy lần đếm nháp rồi đếm lại, duyệt và gửi chốt hai lần | Bán bị chặn trong COUNTING. Hủy nháp không ghi kho. Có đúng một điều chỉnh −1 kg và một biên bản CLOSED cho lần chốt, số dư 26 kg. Mở được ca kho kế tiếp bằng dữ liệu phần 1 |
| AC62 | Bán 2 kg lô chờ giá rồi đóng ca. Sau đó ghi giá v1 là 10.000đ/kg, v2 là 12.000đ/kg | Biên bản lưu tình trạng thiếu giá lúc chốt. Cùng kỳ bán và ba mốc cost_as_of lần lượt cho biết thiếu giá, giá vốn 20.000đ và 24.000đ. Chi tiết chỉ đúng lô, phiên bản và quyền người xem |
| AC63 | Xuất 20 kg, đích nhận 19 kg, lập phiếu trả 1 kg. Mất phản hồi và gửi lại cả bước lập lẫn bước nguồn xác nhận | Lúc lập, 1 kg còn ở TRANSIT và đã dành cho phiếu. Sau xác nhận, đích 19 kg, nguồn nhận lại 1 kg, TRANSIT 0. Một phiếu trả, một lần nhận và một cặp bút ghi. Bảng nhập xuất tồn tại nguồn và tổng toàn hệ thống đều khớp |
| AC64 | Hai mã yêu cầu tranh cùng 1 kg tự do để trả, nhận thường hoặc ghi hao hụt. Với phiếu trả đã dành đủ 1 kg, nguồn cân hai đợt 0,4 và 0,6 kg | Chỉ một nghiệp vụ chiếm được kg cuối. Mỗi đợt cân hợp lệ được ghi theo mã lần nhận riêng. Gửi lại cùng lần cân chỉ trả chứng từ cũ. Nếu đóng phần dư sau đợt 0,4 kg, 0,6 kg vẫn ở TRANSIT để đối soát với chứng từ liên kết |
| AC65 | Tạo trùng kỳ 02/12 → 03/12, thử kỳ 02/12 → 04/12 rồi tạo kỳ kề 03/12 → 04/12. Hai người mở ca cùng điểm, rồi thử mở lại trong kỳ đã có ca đóng | Từ chối nhãn trùng và kỳ sai độ dài. Chấp nhận kỳ kề. Chỉ một lần mở ca thành công. Cặp điểm và kỳ chỉ có một ca, kể cả sau khi đóng |
| AC66 | A đóng muộn ở kỳ trước, B đã chốt và mở kỳ sau. Trong kỳ trước, C nghỉ được xác nhận, D chưa vận hành | A tiếp tục ghi đúng kỳ cũ, B ghi kỳ mới. Kỳ cũ hiện 1/2 điểm đã chốt, kèm C nghỉ và D chưa vận hành. Khi A đóng thì kết quả là 2/2 và có thể chốt kỳ. Kết quả toàn chợ tra ngược được tới từng ca |
| AC67 | A đang bán, B chốt tồn đầu bằng hai yêu cầu khác mã trong lúc mở ca đầu tại B. Thử thêm một điểm có tồn đầu bằng 0 | A vẫn bán được. B có một chứng từ OPENING được ghi sổ, chỉ mở được ca sau READY_TO_OPERATE. Điểm tồn 0 có xác nhận riêng và không sinh dòng kho. Cả hai điểm dùng kỳ chung khi mở ca |
| AC68 | Nhận lô lúc 01:00 UTC+7 ngày 03/12, sau đó đổi cấu hình từ 2 sang 3 ngày. Đọc ở cuối 05/12, đầu 06/12 và tra lô OPENING có ngày hẹn riêng | Lô cũ hẹn 05/12 và chỉ quá hạn từ 06/12. Lô nhập mới áp dụng cấu hình mới. Lô OPENING dùng ngày hẹn đã xác nhận |
| AC69 | A lưu nháp và mã yêu cầu chưa rõ kết quả, đăng xuất. B dùng cùng thiết bị. Kiểm tra SQLite với hồ sơ mẫu, hạn đọc lúc mất mạng và quyền tại điểm sau khi kết nối lại | Số điện thoại của khách và nháp được mã hóa, khóa nằm ngoài SQLite. B không thể đọc hoặc gửi nháp của A. Hết hạn offline hoặc bị thu hồi quyền khi nối mạng đều khóa truy cập. Nếu A còn quyền và đăng nhập lại, A tra được thao tác cùng mã cũ và chỉ nhận một chứng từ |

Kiểm thử đơn vị tập trung vào phân bổ FIFO, công thức tồn, tính tiền và trạng thái. Kiểm thử tích hợp tập trung vào giao dịch kho, quyền, idempotency và khóa đồng thời. Kiểm thử CRM chạy tra cứu/quản lý/duyệt và từ chối lệnh tại sạp; action/API kiểm toàn bộ nghiệp vụ nền. Kiểm thử đầu cuối tác nghiệp chạy qua Flutter với người dùng của ít nhất hai điểm. Người vận hành nghiệm thu bằng số cân và chứng từ thật trong đợt chạy thử có kiểm soát sau khi ứng dụng sẵn sàng.

Cho phép truyền đồng hồ kiểm thử vào dịch vụ tính hạn, định giá và job. Dùng dữ liệu có giờ UTC cố định, đổi mốc đọc để chạy AC07, AC10, AC62 và AC68 trong một lượt. Worker kiểm thử phải chạy được từng job theo phiên bản chỉ định, cả theo thứ tự ngược và gửi lặp. Ghi lại thời điểm, phiên bản, số liệu mong đợi và số liệu đọc từ API để tester có thể tái hiện.

### 20.1 Thiết bị và giao diện bổ sung

| Mã | Tình huống | Kết quả bắt buộc |
|---|---|---|
| MB01 | Nhận → bán → chuyển → kiểm kê trên điện thoại Android, iPhone và iPad thật | Đủ thao tác trong quyền, API và số liệu thống nhất, không có màn hình chỉ dùng được trên một hệ điều hành |
| MB02 | iPad dọc/ngang, cửa sổ đa nhiệm và chiều rộng qua các mốc 599/600, 839/840 logical pixel | Bố cục chuyển đúng một/hai vùng, không tràn hoặc mất nút, nhãn điểm/ca luôn rõ |
| MB03 | Đang nhập đơn hoặc chờ phản hồi thì xoay/đổi kích thước/mở thông báo rồi quay lại | Nháp, lựa chọn, mã yêu cầu và trạng thái gửi được giữ; không tự chốt lại hoặc chuyển điểm của nháp |
| MB04 | Bàn phím số/phím ngoài, dấu phẩy/dấu chấm, cỡ chữ 200%, trình đọc màn hình | Số kg và tiền hợp lệ, focus hợp lý, nút xác nhận truy cập được và vùng chạm đạt thiết kế |
| MB05 | Chụp/chọn ảnh chứng từ trên ba nhóm thiết bị, từ chối quyền ảnh/camera rồi cho phép lại | Lỗi có hướng dẫn, form và nháp còn nguyên, tệp được gắn đúng tài khoản/điểm và chứng từ |
| MB06 | Cài bản release có ký trên Android, iPhone và iPad thật; nâng cấp app với nháp và mã yêu cầu đang chờ | App khởi động, đăng nhập, secure storage, API và cấu hình push đúng môi trường; dữ liệu được nâng cấp/khôi phục theo chính sách đã nghiệm thu |

### 20.2 Thông báo bổ sung

| Mã | Tình huống | Kết quả bắt buộc |
|---|---|---|
| NT01 | Nghiệp vụ thành công, rollback và gửi lại cùng mã | Chỉ sự kiện đã commit tạo hộp thư; mỗi sự kiện/người nhận có một dòng, không tạo thêm chứng từ khi phát thông báo |
| NT02 | Worker chết trước enqueue, sau tạo hộp thư hoặc sau khi nhà cung cấp nhận push; chạy lại job | Outbox phục hồi được, hộp thư không nhân đôi, số kho/tiền giữ nguyên. Push có thể lặp nhưng không gây lặp thao tác hoặc tăng sai số chưa đọc |
| NT03 | Người khác điểm, nhân viên không được xem giá/tiền, người vừa mất quyền mở danh sách hoặc chạm push cũ | API và số chưa đọc chỉ tính nội dung còn được xem; màn khóa/payload không lộ khách, giá hay số tiền |
| NT04 | Nhận/chạm thông báo khi app foreground, background hoặc khởi động từ trạng thái đã đóng trên Android/iPhone/iPad | Banner khi đang mở, thông báo hệ thống khi được phép, điều hướng đúng sau đăng nhập và kiểm tra quyền; không hiển thị hai banner cho một lần nhận foreground |
| NT05 | Từ chối/tắt quyền push, mất mạng, force-stop hoặc nhận thông báo quá hạn | Luồng nghiệp vụ vẫn dùng được; mở app có mạng tải đủ hộp thư, hiển thị trạng thái nguồn mới nhất, không coi push là xác nhận nghiệp vụ |
| NT06 | A đăng xuất/đổi sang B trên cùng máy, thu hồi thiết bị, cài lại hoặc thay địa chỉ push; thử cả đăng xuất offline | Liên kết cũ bị vô hiệu khi máy chủ nhận được, job kiểm tra phiên bản liên kết; B không mở được nội dung A. Push đã bay có thể hiện thông điệp chung, không chứa dữ liệu A |
| NT07 | Một tài khoản có điện thoại và iPad, đọc một mục/đọc tất cả khi đồng thời có thông báo mới | Đồng bộ read_at và số chưa đọc qua API; đọc tất cả chỉ áp dụng đến mốc máy chủ đã cấp, mục mới hơn vẫn chưa đọc |
| NT08 | Scheduler nhắc giá chạy lặp trong ngày, lô vừa được nhập giá trước gửi và ca kéo qua nửa đêm | Tối đa một nhắc tổng hợp/người/ngày UTC+7, chỉ còn lô quá hạn chưa có giá; giữ nguyên quy tắc hạn giá và quyền giá vốn |
| NT09 | Phần 2 có yêu cầu sửa/duyệt trả, quyết định được duyệt hoặc từ chối, nghĩa vụ hoàn đã chi trước lúc chạm push | Đúng người có quyền nhận việc, mở trạng thái hiện hành; push không duyệt/chi hộ, không phát nhóm tiền khi chạy schema chỉ core |
| NT10 | Bàn giao quỹ gửi hai lần, người nhận báo thiếu, quản lý xử lý rồi mở thông báo cũ | Một mục cho mỗi sự kiện/người nhận, đúng các bên của bàn giao, không tự xác nhận nhận tiền hoặc tiêu thụ nguồn quỹ |

Bộ nghiệm thu giữ 69 AC, 64 CN, 6 MB và 10 NT, tổng 149 mã. Đợt CRM đánh giá 139 phần CRM/API áp dụng; AC17, AC69, MB01–MB06 và NT04–NT05 thuộc đợt app. Các mã thông báo có phần backend và native được theo dõi riêng. G-APP tại B25 đóng đủ 149 mã sau khi cả các phần áp dụng đã đạt. Bằng chứng CRM ghi trình duyệt/API/schema; bằng chứng app thêm model, OS/build và môi trường push.

## 21 Các mặc định cần cấu hình trước chạy thật

| Nội dung | Mặc định đề xuất |
|---|---|
| Quy mô | 4 điểm bán cùng chợ, hàng giao trực tiếp |
| Đơn vị | Kg tịnh đã trừ bì, 3 chữ số thập phân; không tính trừ bì trong MVP |
| Thời gian chờ giá | Ngày lịch thực nhận tại UTC+7 cộng 2 ngày. Cấu hình mới áp dụng cho lô nhập sau khi thay đổi |
| Ca | Tối đa một ca mỗi điểm trong một kỳ và một ca OPEN hoặc COUNTING tại mỗi điểm. Nhiều nhân viên cùng tham gia |
| Kỳ ca | Chiều tối đến sáng hôm sau, nhãn 02/12 → 03/12; business_period_id chung cho các sạp tham gia, giờ mở đóng thực tế riêng |
| FIFO | Theo fifo_at: ngày nhận gốc với lô NCC hoặc mốc đầu kỳ được xác nhận; giữ nguyên khi điều chuyển |
| Giữ tồn cho nháp | Không giữ; kiểm tra lại khi ghi sổ |
| Giá bán | Đề xuất theo lô và điểm; người có quyền xác nhận giá bán thực tế |
| Giá nhập | Chỉ quản lý hoặc người được cấp riêng được xem và sửa |
| Chênh lệch kiểm kê | Trưởng điểm hoặc quản lý có quyền xác nhận |
| Nhận thừa điều chuyển | Không ghi tăng tồn bán được phần vượt trước xác minh |
| Tồn toàn chợ trên Flutter | Chỉ đọc, không tự dùng để xuất bán tại điểm khác |
| Mất mạng | Đọc dữ liệu lưu và lưu nháp đơn, chốt phải có mạng |
| Thời hạn đọc offline | Cấu hình hạn xác thực offline và thời gian giữ cache theo dữ liệu được phép đọc. Kiểm tra khóa khi hết hạn và quy trình lấy lại nháp, mã yêu cầu theo AC69 trước pilot |
| Thiết bị Flutter | Android, iPhone và iPad là bắt buộc trong đợt app. Chốt model/OS tại B20 sau G-CRM |
| Kênh thông báo | Hộp thư dùng chung CRM/Flutter và FCM/APNs cho thiết bị được cấp quyền; push theo nhóm, nội dung màn khóa chung |
| Nhắc giá | Theo ngày UTC+7, tối đa một nhắc tổng hợp/người/ngày; kiểm tra lại lô trước gửi |
| Tồn ban đầu | Chứng từ OPENING; nguồn và ngày gốc có thể chưa xác định, FIFO ước tính phải được đánh dấu |
| Trả nhà cung cấp | Chưa thuộc MVP |
| Công nợ khách hàng | Phần 2: một số dư cộng dồn theo khách và điểm; CRM tổng hợp các sạp trong quyền |
| Tiền đưa khi mua | Ưu tiên đơn hiện tại, phần dư trả nợ tại điểm, dư nữa trả lại khách |
| Báo cáo tiền | Tách doanh thu, thu khi bán, thu nợ, hoàn thực chi và giảm nợ hàng trả theo kỳ ca |
| Phương thức thu và hoàn | Tiền mặt trong giai đoạn này |
| Hàng khách trả | Hoàn phần đã trả, giảm phần còn nợ theo xác nhận admin; hàng tốt nhập lại, hàng hỏng hao hụt |
| Quỹ theo ca | Tiền đầu, tiền thực đếm, chênh lệch và bàn giao; người nhận xác nhận thực nhận |
| Bảo quản hàng theo lô | Có nhãn hoặc vị trí tách lô tại sạp |

Cần khảo sát lúc triển khai về số nhân viên và thiết bị đồng thời, giờ mở đóng thực tế từng điểm, độ chính xác cân, cách giữ hàng tách lô, người có quyền chốt ca, thiết bị chạy thử và dữ liệu tồn đầu kỳ. Quy tắc kg tịnh, kỳ ca mang cặp ngày và chưa làm trả nhà cung cấp đã được chốt; không coi các mục đó là câu hỏi còn mở.

## 22 Bộ đầu ra bàn giao cho lập trình và vận hành

1. Đặc tả nghiệp vụ với trạng thái chứng từ, công thức tồn và định nghĩa từng báo cáo.

2. Wireframe và thiết kế CRM văn phòng cho tổng quan, tra cứu, kế hoạch, giá nhập, đối soát, phê duyệt và thông báo. Thiết kế Flutter điện thoại/iPad cho nhận, bán, chuyển, thu nợ, nhận trả, chi hoàn, thực đếm, chốt ca và bàn giao; có dọc/ngang và cửa sổ hẹp. Không dùng lại bố cục POS cho CRM.

3. ERD, migration, ràng buộc dữ liệu và dữ liệu mẫu đủ 4 điểm.

4. Hợp đồng OpenAPI gồm quyền, request, response, mã lỗi và quy tắc gửi lại.

5. Mã nguồn backend, CRM, Flutter cùng cấu hình môi trường và hướng dẫn chạy.

6. Bộ kiểm thử tự động cho nghiệp vụ trọng yếu và biên bản nghiệm thu 149 kịch bản, gồm thiết bị thật Android/iPhone/iPad, quyền push và điều hướng từ thông báo.

7. Hướng dẫn triển khai, sao lưu, khôi phục, cập nhật và xử lý lỗi vận hành.

8. Hướng dẫn ngắn cho quản lý và nhân viên, gồm cách cân nhận, phân lô, nhận thiếu và mất mạng.

CRM kho hoàn tất ở G-KHO; CRM toàn bộ kho/tiền/công nợ hoàn tất ở G-CRM. Sau đó app được nghiệm thu riêng ở G-APP với đủ phạm vi Android/iPhone/iPad, offline và thông báo. Kết quả cuối yêu cầu đủ 149 mã theo các phần áp dụng, sổ từng điểm/lô/quỹ/nợ khớp và có bằng chứng phiên bản, môi trường, người đối chiếu. Điều kiện vận hành thực tế áp dụng theo mục 19 và 24.10.

## 23 Tài liệu kỹ thuật tham khảo

Các liên kết phục vụ triển khai công nghệ; quy tắc nghiệp vụ trong kế hoạch xuất phát từ yêu cầu vận hành đã trao đổi.

- [Laravel Starter Kits](https://laravel.com/starter-kits): lựa chọn nền tảng CRM với Livewire.

- [Laravel Sanctum](https://laravel.com/framework/docs/sanctum): xác thực ứng dụng di động và API.

- [Flutter offline first](https://docs.flutter.dev/app-architecture/design-patterns/offline-first): tách đọc dữ liệu lưu cục bộ và ghi dữ liệu trực tuyến.

- Khóa hàng InnoDB khi nhiều giao dịch cùng thay đổi tồn. [MySQL Locking Reads](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html)

- Cột sinh và UNIQUE dùng cho giới hạn ca, kỳ và chứng từ theo trạng thái. [MySQL Generated Columns](https://dev.mysql.com/doc/refman/8.4/en/create-table-generated-columns.html)

Chốt phiên bản ổn định và tương thích của các thư viện khi khởi tạo dự án; khóa phiên bản trong các tệp quản lý phụ thuộc và kiểm thử trên môi trường triển khai.

## 24 Phần 2 Thanh toán và công nợ khách hàng

Phần này bổ sung các yêu cầu thu tiền, công nợ và báo cáo đã thống nhất. Phần 1 vẫn quản lý đơn, lô, tồn và ca; phần 2 ghi nhận tiền thực nhận và số dư nợ. Doanh thu, dòng tiền thu và công nợ là ba nhóm số liệu riêng.

### 24.1 Phạm vi và quy tắc đã chốt

- Khách lẻ thanh toán đủ cho từng lần mua; không phát sinh công nợ từ một đơn khách lẻ.
- Khách sỉ có thể trả đủ, trả một phần hoặc chưa trả. Không bắt buộc gán khách vào một lịch trả cố định.
- Tiền đưa khi mua ưu tiên thanh toán đơn vừa mua tại điểm hiện tại. Phần tiền còn dư mới trả nợ đã ghi nhận tại điểm đó.
- Phần thiếu của đơn mới cộng vào số dư nợ của khách tại điểm bán.
- Sau khi trả hết đơn mới và toàn bộ nợ tại điểm, tiền còn dư phải trả lại khách. Không tự lưu thành tiền trả trước hoặc số nợ âm.
- Công nợ được cộng dồn thành một số dư cho mỗi cặp khách hàng và điểm bán. Không yêu cầu người dùng chọn nợ đơn 1, đơn 2; không tự phân bổ khoản trả nợ cũ ngược về từng đơn.
- Một hồ sơ và mã khách dùng chung toàn hệ thống. CRM tổng hợp lượng mua, giá trị mua, số đơn và nợ của khách trên các sạp trong quyền.
- Theo dõi và thu nợ riêng từng điểm. Tiền thu tại điểm 2 không tự trả nợ phát sinh tại điểm 1.
- Báo cáo hoạt động theo kỳ ca chung, ví dụ 02/12/2026 → 03/12/2026, và có thể lọc từng điểm hoặc toàn hệ thống.
- Giá nhập bổ sung sau 2 ngày không thay đổi giá bán, khoản đã thu hoặc nợ khách hàng.
- Chỉ thu và chi hoàn bằng tiền mặt; ghi tiền đầu ca, thực đếm, chênh lệch và xác nhận bàn giao.
- Hàng trả: hoàn phần đã trả, giảm phần còn nợ của chính đơn theo xác nhận của admin; không tự cấn tiền hoàn vào nợ khác. Không lưu phân bổ ẩn các lần trả nợ về từng đơn.
- Hàng trả còn bán được nhập lại đúng lô; hàng hỏng ghi hao hụt. Phê duyệt tiền và thực chi là hai bước khác nhau.

### 24.2 Hồ sơ khách chung và số dư theo điểm

Dùng customers làm danh mục chung, không tạo bốn hồ sơ rời chỉ vì cùng khách mua ở bốn điểm. Nhân viên tìm khách theo mã, tên hoặc số điện thoại; cảnh báo khả năng trùng để người có quyền xác minh. Không tự gộp khách hoặc số dư chỉ dựa vào số điện thoại trùng.

Mỗi khách có tối đa một tài khoản công nợ tại mỗi điểm: unique(customer_id, site_id). Số dư toàn hệ thống là tổng số dư của các điểm, không phải tài khoản thứ năm để nhập hoặc điều chỉnh độc lập.

Ví dụ minh họa một khách:

| Điểm | Tổng giá trị đã mua | Nợ hiện tại |
|---|---:|---:|
| Điểm 1 | 20.000.000đ | 1.000.000đ |
| Điểm 2 | 15.000.000đ | 2.000.000đ |
| Điểm 3 | 10.000.000đ | 0đ |
| Điểm 4 | 5.000.000đ | 500.000đ |
| Toàn hệ thống | 50.000.000đ | 3.500.000đ |

Khách nợ 1.000.000đ ở điểm 1 nhưng không nợ điểm 2, đến điểm 2 mua 400.000đ và đưa 700.000đ: điểm 2 thu 400.000đ cho đơn, trả lại 300.000đ, nợ điểm 1 vẫn là 1.000.000đ. Thu hộ hoặc chuyển khoản nợ giữa các điểm chưa thuộc quy tắc đã chốt.

Nhân viên chỉ xem và ghi công nợ tại điểm được phân quyền. Quản lý có quyền tổng hợp được xem tất cả điểm, lịch sử mua và tổng nợ của cùng khách. API không trả số dư điểm khác chỉ vì giao diện đang ẩn trường đó.

### 24.3 Bán hàng và thu tiền tại lần mua

Màn hình thanh toán gồm khách hàng, điểm bán, kỳ ca, nợ trước giao dịch tại điểm, tổng đơn mới, tiền khách đưa, tiền trả đơn mới, tiền trả nợ, tiền thừa phải trả và nợ sau giao dịch.

Gọi D là số dư nợ tại điểm ngay trước giao dịch, S là giá trị đơn đã xác nhận sau phân bổ làm tròn, P là tiền thực nhận khách đưa. Với khách sỉ:

- Trả đơn mới = min(P, S).
- Nợ phát sinh mới = S − Trả đơn mới.
- Tiền còn sau trả đơn = max(P − S, 0).
- Trả nợ đã ghi nhận = min(Tiền còn sau trả đơn, D).
- Tiền trả lại khách = max(P − S − D, 0).
- Tiền thực giữ lại = P − Tiền trả lại khách = Trả đơn mới + Trả nợ đã ghi nhận.
- Nợ sau = D + Nợ phát sinh mới − Trả nợ đã ghi nhận.

Ví dụ D = 1.000.000đ, S = 400.000đ:

| Khách đưa | Trả đơn mới | Trả nợ | Nợ phát sinh | Nợ sau | Trả lại khách |
|---|---:|---:|---:|---:|---:|
| 0đ | 0đ | 0đ | 400.000đ | 1.400.000đ | 0đ |
| 250.000đ | 250.000đ | 0đ | 150.000đ | 1.150.000đ | 0đ |
| 400.000đ | 400.000đ | 0đ | 0đ | 1.000.000đ | 0đ |
| 700.000đ | 400.000đ | 300.000đ | 0đ | 700.000đ | 0đ |
| 1.500.000đ | 400.000đ | 1.000.000đ | 0đ | 0đ | 100.000đ |

Với khách lẻ, điều kiện chốt là P >= S; thu cho đơn đúng S và trả lại P − S. Không tự chuyển phần thiếu thành công nợ của Khách lẻ. Khách sỉ mua thiếu tiền phải chọn hồ sơ có mã khách trước khi chốt. Khách lẻ có thể không có hồ sơ riêng nếu không cần lưu lịch sử theo tên.

Nhân viên nhập tiền mặt thực nhận, không chỉ đánh dấu Đã thanh toán bằng tay. Nút Thu đủ đơn này có thể điền P = S; nếu khách còn nợ cũ thì nợ đó vẫn giữ nguyên. Bản xem trước trả số dư và account_version, phiên bản đơn và phân bổ lô, hai cấu phần tiền thu, tiền phải trả lại và nợ sau.

Khi xác nhận, máy chủ khóa tài khoản và đọc lại các dữ liệu liên quan. Nếu số dư, giá trị đơn hoặc tồn làm thay đổi cấu phần thu, tiền thừa hoặc kết quả đã xác nhận, trả SETTLEMENT_PREVIEW_STALE cùng bản tính mới; không ghi đơn, kho, tiền hoặc nợ một phần. Nhân viên phải xem và xác nhận lại trước khi chốt. Áp dụng cùng quy tắc cho bán kèm thu nợ và thu nợ độc lập; không chỉ bảo vệ thu độc lập.

Ví dụ D = 1.000.000đ, S = 400.000đ, P = 1.500.000đ: bản xem trước trả lại 100.000đ. Nếu người khác vừa thu 300.000đ nợ, D còn 700.000đ và tiền thừa phải thành 400.000đ. Yêu cầu cũ phải bị từ chối để xác nhận lại, không âm thầm ghi đã trả khách 400.000đ khi nhân viên đang nhìn bản cũ.

Mã yêu cầu đã thành công luôn trả kết quả cũ trước kiểm tra phiên bản. Với yêu cầu chưa ghi sổ bị báo bản xem trước cũ, ứng dụng tạo mã xác nhận mới sau khi người dùng xác nhận bản mới; giữ liên kết lần thử để truy vết. Không đổi nội dung rồi dùng lại một mã đã được lưu cho nội dung khác.

Khách sỉ không trả tiền thì vẫn chốt bán và ghi tăng nợ được, nhưng không tạo một phiếu thu tiền 0đ. Khách đưa tiền mua và trả nợ trong cùng lượt thì có một phiếu thu với hai cấu phần: trả đơn mới và thu nợ; không tạo hai khoản thu trùng tổng tiền.

Đơn lưu số tiền đã thu tại lúc mua và số tiền đã ghi công nợ. Ví dụ đơn 400.000đ thu ngay 250.000đ hiển thị Đã thu lúc mua 250.000đ, Ghi công nợ 150.000đ. Hai con số là lịch sử tại lần mua, không phải số nợ hiện tại còn lại của riêng đơn. Các lần trả nợ về sau cập nhật tài khoản khách tại điểm; không gắn nhãn đơn cũ vẫn còn nợ 150.000đ sau khi khách đã trả số dư cộng dồn.

API, CRM và Flutter dùng chung trường đọc `payment_status_at_checkout`, nhãn **Thu tại lúc mua**, lấy từ bản chụp `sale_settlement_snapshots`. Nếu phần ghi nợ bằng 0 thì trả `PAID` (kể cả đơn tổng 0). Nếu toàn bộ giá trị dương ghi nợ thì trả `UNPAID`. Các trường hợp vừa thu vừa ghi nợ trả `PARTIALLY_PAID`. Với đơn cũ thiếu thông tin, trả `UNKNOWN_PRE_CUTOVER`. Giá trị gốc dùng để xem lịch sử. Màn hình sau đối soát hiển thị riêng số tiền có hiệu lực và phiên bản sửa được duyệt. Trạng thái xử lý sửa phiếu thuộc chứng từ sửa. Số dư hiện tại lấy từ tài khoản khách tại điểm.

### 24.4 Thu nợ không kèm mua hàng và sổ công nợ

Flutter có thao tác Thu nợ riêng: người dùng chọn khách và điểm được phép, xem số dư hiện tại, nhập tiền nhận, xem tiền trả lại nếu đưa dư rồi xác nhận qua API. CRM chỉ xem phiếu thu, cấu phần, tài khoản và lịch sử; sửa sai qua hồ sơ điều chỉnh quản lý đúng quyền. Không tạo đơn bán để ghi khoản thu này; tồn kho, số đơn và doanh thu không đổi.

Nếu D là số dư và P là tiền khách đưa khi không mua hàng: thu nợ = min(P, D), trả lại = max(P − D, 0), nợ sau = D − thu nợ. Khi khách không còn nợ, thông báo không có khoản cần thu; không ghi tiền khách đưa thành doanh thu hoặc trả trước.

Sổ công nợ ghi các phát sinh tăng giảm theo khách và điểm. Ghi tăng chỉ phần thiếu của đơn tại lần mua; ghi giảm phần thực thu dùng để trả nợ. Không vừa cộng toàn bộ tiền đơn vào sổ nợ rồi cộng thêm phần thiếu lần nữa. Tiền đã thu trực tiếp cho đơn mới không tạo nợ.

| Phát sinh minh họa | Tăng nợ | Giảm nợ | Số dư |
|---|---:|---:|---:|
| Nợ đầu | | | 1.000.000đ |
| Mua 400.000đ, thu lúc mua 250.000đ | 150.000đ | 0đ | 1.150.000đ |
| Khách đến trả nợ, không mua thêm | 0đ | 500.000đ | 650.000đ |

Mỗi phát sinh lưu khách, điểm, loại nghiệp vụ, chứng từ nguồn, số tiền, người ghi, ca và kỳ ca, thời điểm ghi sổ, lý do khi điều chỉnh. Có thể hiển thị số dư trước và sau theo thứ tự ghi sổ ổn định. Mỗi khoản vẫn truy vết đến đơn hoặc phiếu thu gốc, nhưng khoản thu nợ không có danh sách phân bổ vào các đơn nợ cũ.

Nợ cuối kỳ = Nợ đầu kỳ + Nợ mới từ mua hàng − Thu hồi công nợ − Giảm nợ hàng trả đã ghi sổ ± Điều chỉnh công nợ hợp lệ. Phân biệt nợ đầu kỳ báo cáo tính từ lịch sử với chứng từ nhập nợ đầu khi đưa hệ thống vào sử dụng.

Thu nợ bao gồm trả cho số dư đã phát sinh trước giao dịch thu, kể cả nợ phát sinh sớm hơn trong cùng kỳ ca. Không bắt buộc khoản nợ phải từ một ngày trước mới được tính là thu hồi công nợ.

### 24.5 Phiếu thu tiền mặt và sửa số liệu

Giai đoạn này chỉ hỗ trợ tiền mặt. Phiếu thu có mã duy nhất, loại CHECKOUT hoặc DEBT_COLLECTION, khách nếu có, điểm thu, người thu, ca và kỳ ca gốc, thời điểm thực nhận, số tiền khách đưa, tiền thừa đã trả, tiền thực giữ lại và hai cấu phần thu đơn mới hoặc thu nợ. Thu lúc mua liên kết đúng đơn hiện tại; thu nợ độc lập không tự chọn đơn mới nhất của khách.

Chỉ phiếu đã xác nhận thực nhận và ghi sổ mới tính là thu tiền hoặc giảm nợ. Nháp, lời hẹn và khoản chưa nhận không được tính. Không có phiếu chuyển khoản đang chờ ngân hàng trong giai đoạn này.

Phải phân biệt ba sự kiện: nhận hoặc chi tiền mặt thật; sửa sai thông tin đã ghi nhận; và phê duyệt khoản còn phải hoàn khách. Sửa số thu không tự chứng minh có chi tiền; duyệt hoàn không đồng nghĩa đã hoàn; đổi khách nhận ghi nhận không tạo thêm tiền mặt.

Chứng từ sửa phiếu giữ nguyên bản gốc và có phiên bản mới, chênh lệch có dấu theo từng cấu phần, lý do, admin duyệt, kỳ ca gốc được sửa và kỳ ca hiện tại ghi nhận sửa. Sự kiện gốc không bị xóa hoặc đổi số; phiên bản có hiệu lực được dùng cho báo cáo sau đối soát. Chỉ sửa phần chưa được sửa hoặc đảo tương ứng, với ràng buộc chống xử lý hai lần.

Ví dụ ca trước ghi thu 1.000.000đ nhưng thực tế nhận 800.000đ. Ca hiện tại ghi điều chỉnh −200.000đ liên kết phiếu cũ. Biên bản đã chốt của ca trước vẫn giữ số liệu và phiên bản ban đầu; chế độ xem sau đối soát của kỳ gốc hiển thị 800.000đ cùng liên kết sửa. Ca hiện tại có dòng sửa số liệu −200.000đ, không được ghi rằng đã chi 200.000đ tiền mặt.

Các sửa sai chỉ đổi khách hoặc cách phân loại mà không đổi tiền đã nhận phải có tổng chênh tiền mặt bằng 0. Nếu sửa cho thấy có tiền đã nhận cần trả lại nhưng chưa trả, lập khoản tiền thừa chờ hoàn riêng; không giả lập đã trả tiền thừa tại thời điểm cũ, không đưa vào tiền khách trả trước. Màn hình phiếu và báo cáo phải chỉ rõ khoản còn phải hoàn này.

Mọi chốt bán, thu nợ, sửa số tiền, cấn nợ và chi hoàn tiền phải có mạng, đúng điểm và ca đang mở. Thu nợ của đơn cũ thuộc kỳ ca đang thực thu. Mã yêu cầu đã thành công trả kết quả cũ ngay cả khi ca đã đóng, không ghi thêm tiền hoặc nợ.

Quy trình khóa ca và bàn giao tiền được mô tả tại mục 24.11. Không cần khách trả hết nợ mới đóng ca. Giá nhập bổ sung muộn không ảnh hưởng phiếu thu, số dư nợ hoặc số tiền bàn giao.

| Chứng từ | Chuyển trạng thái và điều kiện ghi sổ |
|---|---|
| Phiếu thu | `DRAFT → CANCELLED` khi hủy nháp chưa nhận tiền. `DRAFT → POSTED` (hoặc tạo thẳng POSTED) khi xác nhận thực nhận, cùng lúc ghi cấu phần, quỹ và phát sinh nợ nếu có. Với chốt bán, đơn và kho cùng nằm trong giao dịch đó. Phiếu đã ghi sổ chỉ sửa thông qua chứng từ liên kết |
| Sửa phiếu | `PENDING_APPROVAL → POSTED` khi admin duyệt đúng phiên bản, đủ căn cứ và còn phần được sửa. Từ chối chuyển sang `REJECTED`. Trong lúc chờ duyệt, báo cáo đọc phiên bản đã duyệt gần nhất. Hai yêu cầu cùng sửa một phiên bản chỉ được ghi một lần |
| Quyết định tài chính hàng trả | `PENDING_REVIEW` khi đã nhận trả hoặc đảo đơn. Duyệt đúng quyền và hạn mức thì ghi giảm nợ C và lập nghĩa vụ hoàn F trong cùng giao dịch. F bằng 0 thì hồ sơ sang thẳng `SETTLED`. F dương thì sang `APPROVED_PENDING_PAYOUT`. Thiếu căn cứ thì hồ sơ tiếp tục chờ |
| Nghĩa vụ hoàn và phiếu chi | Từ `APPROVED_PENDING_PAYOUT`, chi đủ một lần đi thẳng tới `SETTLED`, chi thiếu đi tới `PARTIALLY_PAID`. Từ đó mỗi lần chi hợp lệ giảm số còn lại, hết mới sang `SETTLED`. Hồ sơ trả hiển thị tiến độ từ nghĩa vụ liên kết. Sửa khi đã chi một phần phải đối soát các phiếu chi trước đó và chỉ xử lý phần còn lại bằng chứng từ có căn cứ |
| Phiên quỹ | `OPEN → COUNTING → CLOSED` cùng ca kho. Hủy lần kiểm đếm nháp trước chốt đưa cả kho và quỹ về OPEN. Quỹ đã đóng chỉ đọc biên bản. Việc nhận bàn giao sau đó dùng chứng từ ở dòng dưới |
| Bàn giao | Người giao lập rồi gửi (`DRAFT → SENT`). Người nhận xác nhận đủ (`ACCEPTED`), nhận một phần (`PARTIALLY_ACCEPTED`) hoặc báo tranh chấp (`DISPUTED`). Phần thiếu tiếp tục gắn với người đang chịu trách nhiệm đến khi có xác nhận hoặc biên bản xử lý liên kết theo mục 24.11 |

### 24.6 Báo cáo theo ca và đối soát sau sửa sai

Bộ lọc là kỳ ca hoặc khoảng kỳ ca, điểm hoặc toàn hệ thống, khách và người bán hoặc người thu khi phù hợp. Người bán và người thực thu có thể khác nhau. Giữ nhãn ca như 02/12/2026 → 03/12/2026.

Báo cáo có hai chế độ rõ ràng. Biên bản đã chốt dùng ảnh chụp và mốc dữ liệu tại lúc chốt, không bị viết lại. Chế độ sau đối soát dùng các phiên bản sửa được duyệt đến thời điểm xem, hiển thị as_of và liên kết điều chỉnh. Đây là bản tính lại có lịch sử, không sửa biên bản cũ.

Các chỉ số có nguồn đọc riêng. Doanh thu ròng lấy từ đơn, chứng từ trả và điều chỉnh bán. Khoản thu đã phân loại lấy từ cấu phần của phiên bản phiếu có hiệu lực. Số dư nợ lấy từ `receivable_entries`. Quỹ dự kiến lấy từ tiền đầu đã nhận và các nguồn `cash_events` trong phiên theo mục 24.8. Số thực đếm lấy từ `cash_counts`. Tiền đã bàn giao và người giữ lấy từ `cash_handovers`. Mỗi báo cáo mở được chứng từ nguồn và phiên bản đang sử dụng.

| Chỉ số | Quy tắc tính |
|---|---|
| Doanh thu bán | Giá trị đơn hợp lệ của kỳ; giá trị trả và điều chỉnh bán được tách để ra doanh thu ròng |
| Thu khi bán sau đối soát | Cấu phần CURRENT_SALE có hiệu lực của các phiếu có kỳ thực thu gốc trong phạm vi lọc |
| Thu hồi nợ sau đối soát | Cấu phần DEBT_COLLECTION có hiệu lực của các phiếu có kỳ thực thu gốc trong phạm vi lọc; gồm thu kèm mua và thu độc lập |
| Tiền thu đã phân loại | Thu khi bán + Thu hồi nợ; không cộng lại tổng phiếu thêm một lần |
| Tiền nhận phải hoàn theo kết quả sửa sai | Phần tiền nhận được phân loại là phải hoàn do sửa sai; giữ nguyên giá trị nhận lịch sử kể cả sau khi đã chi hoàn |
| Tiền còn chờ hoàn | Số đã duyệt hoàn trừ số thực chi hoặc điều chỉnh hợp lệ; là số dư nghĩa vụ phải trả, không phải một khoản thu mới |
| Tổng tiền mặt nhận ròng tiền thừa | Tiền khách thực đưa trừ tiền thừa thực đã trả, theo phiên bản đối soát; bằng tiền thu đã phân loại cộng tiền nhận phải hoàn theo kết quả sửa sai, không dùng số dư còn chờ hoàn |
| Hoàn tiền đã chi | Khoản tiền mặt thực trả theo phiếu hoàn, tính vào ca thực chi; không lấy số mới được admin duyệt hoặc số cấn nợ |
| Tiền mặt thu ròng sau hoàn | Tổng tiền mặt nhận ròng tiền thừa trong kỳ − Hoàn tiền đã chi trong kỳ; không phải doanh thu và cũng chưa phải số tồn quỹ |
| Sửa số liệu ghi nhận trong ca | Tổng chênh lệch có dấu của các chứng từ sửa được ghi trong ca, tách theo kỳ gốc và loại cấu phần; không coi đây là dòng tiền mặt mới |
| Nợ mới phát sinh | Phần thiếu của các đơn được ghi nợ trong kỳ |
| Cấn nợ từ hàng trả | Chỉ phần giảm nợ được admin duyệt và đã ghi sổ, tách khỏi thu hồi nợ bằng tiền |
| Nợ đầu và cuối | Số dư theo sổ phát sinh tại mốc đầu cuối; sửa sai ghi ở kỳ xử lý, không tính lại lùi số dư kỳ cũ |

Không có sửa sai hoặc hoàn tiền thì quy tắc gọn vẫn là Tổng tiền thực thu = Thu khi bán + Thu hồi nợ. Ví dụ bán 10 triệu, thu khi bán 7 triệu, thu nợ 2 triệu: doanh thu 10 triệu, thu nợ 2 triệu và tổng thực thu 9 triệu. Không cộng 2 triệu thu nợ vào doanh thu.

Khi có sửa, chênh lệch −200.000đ ghi ở ca B cho phiếu gốc ca A làm số thu sau đối soát của ca A giảm 200.000đ. Ca B hiển thị điều chỉnh này ở bảng sửa số liệu, không cộng vào thu mới hoặc coi là chi tiền. Không vừa cộng phiên bản có hiệu lực vừa cộng thêm các chênh lệch của cùng phiếu lần nữa.

Khoản tiền chờ hoàn do sửa sai được giữ đúng nguồn phiếu. Khi thực chi, phiếu hoàn chỉ đi vào chi hoàn của ca chi; không đồng thời sửa lùi tiền thừa đã trả của phiếu cũ. Khoản hoàn do hàng trả là sự kiện sau bán, không biến khoản thu thật ban đầu thành thu không tồn tại.

Nợ cuối = Nợ đầu + SALE_CREDIT − DEBT_COLLECTION − RETURN_DEBT_CANCEL ± các phát sinh điều chỉnh có dấu, tất cả lấy theo ca ghi sổ của receivable_entries. Không lấy chỉ số Thu hồi nợ sau đối soát của kỳ gốc thay cho DEBT_COLLECTION trong công thức này. Cấn nợ không làm tăng tiền thu; tiền hoàn không được giảm nợ lần nữa. Giá trị hàng trả đang chờ admin xử lý chưa được trừ khỏi nợ.

Bấm KPI mở được chứng từ tạo nên số liệu. Hồ sơ khách tách Nợ ghi sổ, Hàng trả chờ xử lý tài chính và Tiền còn chờ hoàn; không bù trừ ngầm các số này thành một số nợ ròng. Tổng toàn hệ thống chỉ cộng một lần các điểm, không cộng thêm dòng tổng khách.

Công nợ được tính theo thứ tự ghi sổ của receivable_entries. Khoản giảm nợ, phục hồi nợ hoặc sửa số dư ghi vào ca xử lý hiện tại, không gán lùi vào ca gốc. Số dư lịch sử as_of là tổng phát sinh đã được ghi sổ tới mốc đó; kỳ cũ có liên kết cho biết có sửa sai sau này nhưng không bị âm thầm thay số dư. Chế độ xem tiền thu của phiếu gốc sau đối soát khác với báo cáo công nợ theo sổ phát sinh; không trộn hai cách tính trong công thức nợ đầu, phát sinh và nợ cuối.

Với báo cáo công nợ theo kỳ ca, lấy đầu kỳ, phát sinh và cuối kỳ trên cùng sổ ghi nhận và mốc dữ liệu để công thức đối chiếu đúng. Với tổng nợ tại một thời điểm toàn hệ thống, dùng chung một mốc thời gian cho tất cả sạp trong phạm vi. Người dùng không cộng các số dư chốt ở những giờ khác nhau rồi gọi đó là số dư tại cùng thời điểm.

### 24.7 Công nợ từng khách và các màn hình bổ sung

Hồ sơ khách trên CRM có các chỉ số tổng số đơn, tổng kg đã mua, giá trị mua gộp, giá trị trả hoặc điều chỉnh bán riêng, giá trị mua ròng, tiền đã thu và số dư nợ. Nhãn phải nói rõ chỉ số mua hoặc thu đang theo kỳ nào, còn nợ là hiện tại hay tại mốc lịch sử. Không suy nợ bằng tổng mua trừ tiền thu khi thiếu dữ liệu trước ngày đưa hệ thống vào sử dụng.

Bảng theo điểm hiển thị cùng khách tại từng điểm: giá trị mua, lượng mua, nợ đầu kỳ, nợ phát sinh, thu hồi nợ, giảm nợ hàng trả, điều chỉnh và nợ cuối kỳ. Tiền còn chờ hoàn và hàng trả chờ admin xử lý hiển thị riêng, không lấy để bù ngầm vào nợ. Dòng toàn hệ thống tổng hợp các điểm; mở mỗi điểm xem sổ phát sinh và chứng từ nguồn. Không có chức năng nhập sửa trực tiếp tổng nợ toàn hệ thống.

Danh sách Khách còn nợ lọc theo điểm hoặc toàn hệ thống, tìm theo mã, tên, điện thoại; sắp xếp theo số dư nợ. Khách có nợ tại nhiều điểm được hiển thị một lần trong danh sách toàn hệ thống, kèm chi tiết từng điểm, không nhân số khách theo số tài khoản điểm.

| Giao diện | Chức năng bổ sung |
|---|---|
| CRM Dashboard | Doanh thu, thu lúc bán, thu nợ, thực thu, hoàn thực chi, nợ phát sinh, giảm nợ hàng trả và nợ cuối |
| CRM Hồ sơ khách | Tổng lượng mua, giá trị mua, số đơn, nợ toàn hệ thống và chi tiết từng điểm |
| CRM Khách còn nợ | Tìm kiếm, lọc, sắp xếp, mở sổ công nợ |
| CRM Phiếu thu | Tra cứu phiếu thu kèm mua hoặc thu độc lập, cấu phần, người thu, điểm và kỳ ca; không nhập khoản thu |
| CRM Sổ công nợ | Tăng giảm, số dư trước sau, nguồn chứng từ, điều chỉnh và lịch sử |
| CRM Nợ đầu kỳ | Nhập và đối chiếu số dư sổ cũ theo khách và điểm |
| Flutter Bán và thu tiền | Nợ tại điểm, tiền đơn, tiền khách đưa, phân bổ, tiền thừa và nợ sau |
| Flutter Thu nợ | Chọn khách, xem số dư tại điểm, nhập tiền và xác nhận |
| Flutter Hồ sơ khách tại điểm | Lịch sử mua và nợ trong quyền; không tự mở số dư điểm khác |
| CRM Xử lý hàng trả | Xác minh phần đã thanh toán, duyệt giảm nợ và nghĩa vụ hoàn tiền; theo dõi còn chờ |
| Flutter Chi hoàn | Khoản đã duyệt tại điểm, số còn phải trả, xác nhận chi thực tế và chứng từ |
| CRM Kiểm đếm/ca/bàn giao | Xem tiền đầu, thu chi, dự kiến, thực đếm và chênh lệch; duyệt/trả sửa kiểm đếm, giải quyết trách nhiệm bàn giao |
| Flutter Chốt ca | Nhập thực đếm, gửi duyệt, chốt ca và giao/nhận tiền thực tế; CRM đọc kết quả |

Nhân viên không chỉnh số dư bằng cách ghi đè con số. Người có quyền điều chỉnh phải nhập chứng từ tăng giảm, lý do và nguồn đối chiếu; lịch sử giữ được cả giá trị cũ và ảnh hưởng của điều chỉnh.

### 24.8 Dữ liệu API và giao dịch nhất quán

Dùng cùng backend, dữ liệu khách và điểm của phần 1. Bảng số dư là dữ liệu đọc nhanh và phải đối chiếu được với sổ phát sinh; không có API đặt số dư tùy ý mà thiếu chứng từ. Không tạo bảng phân bổ các khoản thu nợ cộng dồn vào đơn cũ.

| Bảng hoặc dữ liệu | Trường và quy tắc chính |
|---|---|
| customer_site_accounts | customer_id, site_id, balance, version, initialization_status NOT_INITIALIZED hoặc READY, initialized_at, cutover_batch_id; duy nhất một cặp khách và điểm |
| receivable_entries | account_id, type, signed_amount, source_type, source_id, actor_id, shift_id, business_period_id, posted_at, sequence, reversal_of_id; phát sinh đã ghi sổ bất biến |
| payment_receipts | code, kind CHECKOUT hoặc DEBT_COLLECTION, method CASH, customer_id có thể trống cho khách lẻ, site_id, shift_id, business_period_id, sale_id nếu có, amount_tendered, change_amount, retained_amount, received_at, posted_by, posted_at, status, version |
| receipt_components | receipt_id, kind CURRENT_SALE hoặc DEBT_COLLECTION, amount; không gán thu nợ vào các đơn cũ |
| sale_settlement_snapshots | Bắt buộc có đúng một bản chụp cho mỗi đơn đã ghi trong ca STOCK_AND_CASH, kể cả mua nợ toàn bộ. Duy nhất sale_id. receipt_id nếu có thu, customer_site_account_id bắt buộc với khách sỉ kể cả thu đủ, paid_at_checkout và debt_added_at_checkout. Bản chụp bất biến cung cấp payment_status_at_checkout theo mục 24.3 |
| settlement_corrections | source_id, source_version, previous_correction_id, origin_period_id, posting_period_id, chênh có dấu theo cấu phần và tiền thực giữ lại, khách trước và sau, lý do, evidence_ref, status, approver_id, posted_at. Mỗi phiên bản nguồn chỉ có một bản sửa đã duyệt kế tiếp |
| correction_refund_sources | correction_id, receipt_id, amount; phần tiền thực nhận được chuyển phân loại thành phải hoàn, giữ số lịch sử sau chi, khác số dư nghĩa vụ còn chờ |
| opening_receivables | account_id, cutover_batch_id, cutoff_at, opening_amount kể cả 0, source_note, status, posted_by; chỉ một lần khởi tạo tài khoản |
| receivable_adjustments | account_id, signed_amount, reason, source_reference, approver_id, shift_id, posting_period_id; không dùng thay phiếu thu hoặc phiếu hoàn |
| return_financial_resolutions | return_or_void_id, sale_id, customer_id nếu có, site_id, return_value, confirmed_paid_amount, confirmed_unpaid_amount, refund_amount, debt_cancel_amount, account_version, source_versions, evidence_note, approver_id, approved_at, posting_period_id, status; lưu xác nhận thủ công, không suy ra trạng thái nợ từng đơn |
| refund_obligations | source_type RETURN hoặc CORRECTION, source_id, sale_id nếu có, khách hoặc người nhận, site_id, approved_amount, paid_amount, remaining_amount, version, status; duy nhất theo quyết định nguồn, không phải số dư trả trước của khách |
| refund_payout_intents | payout_intent_id, obligation_id, cash_session_id, cashier_id, amount, status PENDING_CONFIRMATION, POSTED hoặc CANCELLED. Mã ổn định cho một lần giao tiền thực tế, có thể tra lại khi mất phản hồi |
| refund_payouts | obligation_id, payout_intent_id duy nhất, amount, method CASH, recipient_reference, cashier_id, cash_session_id, shift_id, business_period_id, paid_at, status; mỗi lần chi có nguồn |
| cash_sessions | site_id, shift_id duy nhất, responsible_user_id, opening_amount, opening_source_id, state OPEN hoặc COUNTING hoặc CLOSED, version; bàn giao có trạng thái riêng |
| cash_events | cash_session_id, sequence, event_type, signed_amount, source_type, source_id, event_at, actor_id. Một sự kiện cho mỗi khoản thu giữ lại, chi hoàn, cấp hoặc nộp quỹ thực giao. Duy nhất (source_type, source_id, event_type) và (cash_session_id, sequence) |
| cash_counts | cash_session_id, cutoff_sequence, phiên bản sửa đã dùng của từng nguồn được điều chỉnh, expected_amount, counted_amount, difference, denominations nếu có, reason, approver_id, counted_at. Một bản đếm đã chốt cho mỗi phiên |
| cash_handovers | source_session_id, destination_type, recipient_id, amount_sent, amount_accepted, disputed_amount, custody_holder_id, status, accepted_at, opening_consumed_by, tham chiếu dòng gốc khi giải quyết phần tranh chấp. Mỗi phần thực nhận có một nguồn dùng tối đa một lần |

`cash_events` là sổ sự kiện tiền mặt bất biến. Phiếu thu kèm hai cấu phần vẫn chỉ sinh một sự kiện cho tiền giữ lại. Mỗi phiếu chi thực tế sinh một sự kiện chi. Ghi phiếu và sự kiện cùng giao dịch. Quỹ đang mở lấy số gốc của từng sự kiện cộng đúng một lần chênh lệch **tiền thực giữ lại** đã duyệt trên chính nguồn đó. Sửa phân loại có chênh lệch tiền giữ lại bằng 0. Mốc chốt lưu thứ tự sổ và các phiên bản điều chỉnh mà lần đếm đã sử dụng. Sửa sau khi đóng chỉ giải thích chênh ở phiên cũ. Đối với bàn giao cuối ca, số thực đếm là nguồn chia tiền cho các bên nhận.

Các loại receivable_entries tối thiểu: OPENING, SALE_CREDIT, DEBT_COLLECTION, RETURN_DEBT_CANCEL, ADJUSTMENT và REVERSAL. SALE_CREDIT tăng phần thiếu của đơn, DEBT_COLLECTION giảm khoản thực thu cho nợ đã có, RETURN_DEBT_CANCEL giảm phần chưa trả do trả hàng được admin duyệt. CURRENT_SALE không giảm nợ lần nữa vì sổ không ghi tăng toàn bộ đơn. Sửa nhầm khách dùng cặp phát sinh có nguồn chung, không sửa account_id của phát sinh cũ.

Tiền ghi sổ dùng DECIMAL với phần thập phân bằng 0 để lưu chính xác đồng VND. Khoản thu, phân bổ, nghĩa vụ hoàn và chi thực tế không âm. Chênh lệch sửa sai, biến động sổ và sai lệch đếm có dấu. Số dư nợ không âm, tiền chi trong giới hạn nghĩa vụ còn lại và số quỹ khả dụng.

Ràng buộc tại lần thu gốc: amount_tendered = change_amount + retained_amount; retained_amount = CURRENT_SALE + DEBT_COLLECTION. Với phiếu sau sửa phân loại có tiền phải hoàn: retained_amount_effective = CURRENT_SALE_effective + DEBT_COLLECTION_effective + correction_refund_source_amount. Số đã chi hoàn không bị trừ thêm vào nguồn lịch sử này mà được theo dõi qua payout. Giá trị đơn tại lúc mua = paid_at_checkout + debt_added_at_checkout; giữ nguyên bản chụp và lưu sửa sai riêng.

Ràng buộc theo loại phiếu được kiểm tra ở máy chủ cho mọi đường ghi. Cơ sở dữ liệu dùng khóa ngoại, khóa duy nhất, điều kiện trên dòng và kiểm tra liên bảng trong giao dịch ghi sổ. Mỗi phiếu có tối đa một dòng cho mỗi loại cấu phần. Số tiền giữ lại của phiếu đã ghi phải dương.

| Loại nghiệp vụ | Điều kiện để ghi sổ |
|---|---|
| CHECKOUT | Bắt buộc gắn đúng đơn tại cùng điểm, cùng ca và cùng khách nếu có. Duy nhất một phiếu thu gốc cho đơn. RETAIL được phép thiếu hồ sơ khách, phải trả đủ và chỉ có cấu phần thu cho đơn. WHOLESALE bắt buộc có khách và tài khoản READY tại điểm, kể cả khi thu đủ. Hai cấu phần và tiền thừa theo công thức mục 24.3. Đơn mua nợ toàn bộ vẫn có bản chụp và SALE_CREDIT mà không phát hành phiếu thu 0đ |
| DEBT_COLLECTION độc lập | Bắt buộc có khách, site_id và tài khoản READY đúng cặp. sale_id phải trống, CURRENT_SALE bằng 0 và toàn bộ tiền giữ lại dùng trả nợ tại điểm. Nếu số dư bằng 0 thì không lập phiếu |
| Duyệt trả hoặc đảo | Admin nhập F và C không âm. Backend tính hai số ghi sổ và DB ràng buộc `refund_amount = confirmed_paid_amount = F`, `debt_cancel_amount = confirmed_unpaid_amount = C`, `F + C = return_value` khi duyệt. Khi còn PENDING_REVIEW có thể để trống phần chưa xác minh. Kiểm tra lũy kế theo đơn, dòng trả, các quyết định đã ghi, số dư tài khoản tại điểm và phiên bản theo mục 24.12. Khóa nguồn, ghi giảm nợ nếu C dương và lập nghĩa vụ nếu F dương đúng một lần. Tổng chi không vượt số đã duyệt |

Payload sai loại, liên kết mâu thuẫn hoặc hai cặp tiền không khớp trả 422. Ca, phiên bản, trạng thái tài khoản hoặc hạn mức đã thay đổi trả 409. Kiểm tra quyền trước khi trả chi tiết chứng từ. Yêu cầu mới bị từ chối giữ nguyên tất cả sổ liên quan.

| API dự kiến dưới /api/v1 | Chức năng |
|---|---|
| POST /sales/preview | Nợ tại điểm, account_version, phiên bản dữ liệu kho, hai cấu phần thu, tiền thừa và nợ sau dự kiến |
| POST /sales | Mở rộng chốt bán để ghi đơn, kho, phiếu thu nếu có, quỹ và nợ trong cùng giao dịch |
| GET /sales và GET /sales/{id} | Trả sale_kind, trạng thái đơn, payment_status_at_checkout, hai số tiền gốc nếu có, trạng thái và phiên bản sửa riêng. Cho lọc theo Thu tại lúc mua |
| GET /customers/{id}/receivables | Số dư tại các điểm được phép; tổng toàn hệ thống theo quyền, kèm trạng thái đã khởi tạo |
| GET /customers/{id}/receivable-ledger | Phát sinh, nguồn và số dư theo site_id, kỳ ca hoặc mốc thời gian |
| GET /reports/customer-debts | Danh sách khách còn nợ, theo điểm hoặc tổng; không bù ngầm tiền chờ hoàn |
| POST /debt-collections/preview | Bản tính và phiên bản tài khoản để xác nhận thu nợ độc lập |
| POST /debt-collections | Ghi phiếu thu, quỹ và giảm số dư tại điểm, không tạo đơn bán |
| GET /payment-receipts | Phiếu gốc, phiên bản sau sửa, cấu phần, điểm, người thu, kỳ ca |
| POST /payment-receipts/{id}/corrections | Sửa sai có quyền admin, lý do, phiên bản và chứng từ liên kết |
| POST /payment-receipts/{id}/customer-corrections | Sửa chọn nhầm khách cho phiếu thu nợ độc lập cùng điểm, khóa hai tài khoản, không nhận tiền lần hai |
| POST /settlement-corrections/{id}/approve hoặc /reject | Admin quyết định trên hồ sơ chờ. Duyệt chỉ có hiệu lực một lần trên phiên bản đang được sửa. Lệnh sửa do admin lập và duyệt ngay có thể gọi cùng xử lý trong một giao dịch |
| POST /opening-receivables | Xác nhận nợ sổ cũ kể cả 0, ràng buộc khởi tạo duy nhất |
| POST /receivable-adjustments | Điều chỉnh tăng giảm có phê duyệt và căn cứ |
| POST /sales/{id}/returns hoặc /void | Mở rộng nghiệp vụ phần 1 để tạo hồ sơ tài chính chờ duyệt cùng chứng từ kho, không tự chi tiền |
| POST /return-resolutions/{id}/preview | Admin nhập xác nhận phần đã trả và còn nợ, xem kiểm tra giới hạn, số dư và phiên bản |
| POST /return-resolutions/{id}/approve | Giảm nợ và lập nghĩa vụ hoàn nguyên tử theo bản được admin xác nhận |
| GET /return-resolutions | Hồ sơ chờ và lịch sử quyết định theo điểm, kỳ, người duyệt. Mở xem F, C, căn cứ, phiên bản đã duyệt, khoản còn chờ chi và các chứng từ sửa hoặc chi liên quan theo quyền |
| POST /refund-obligations/{id}/payout-intents | Đăng ký số tiền và mã lần chi trước khi giao tiền. POST /payout-intents/{id}/cancel giải phóng phần đã dành khi xác nhận chưa giao |
| POST /refund-obligations/{id}/payouts | Chi thực tế, giữ mã lần chi ổn định qua gửi lại, kiểm tra số còn phải hoàn và quỹ |
| POST /shifts/open | Mở rộng mở ca với xác nhận tiền đầu và nguồn, không mở thêm ca hoặc quỹ song song |
| POST /cash-sessions/{id}/fund-movements | Cấp hoặc nộp quỹ thực tế, người giao nhận, nguồn và đích |
| POST /shifts/{id}/counts và /shifts/{id}/close | Dùng chung thao tác khóa và chốt ca kho; bổ sung kiểm đếm tiền, lý do lệch và duyệt |
| POST /cash-handovers và /cash-handovers/{id}/accept | Lập và nhận bàn giao thực tế, không sửa giao dịch ca đã chốt |
| POST /cash-handovers/{id}/resolutions | Ghi xử lý phần bàn giao tranh chấp, người chịu trách nhiệm, bằng chứng và mã nguồn tiền mới nếu có xác nhận thực nhận thêm |
| GET /reports/collections | Thu đơn, thu nợ, phiên bản đối soát, hoàn đã chi và điều chỉnh theo kỳ |
| GET /reports/cash-shifts | Quỹ đầu cuối, thực đếm, chênh lệch và tình trạng bàn giao |
| GET /reports/customer-overview | Tổng mua, kg, số đơn, nợ và khoản chờ xử lý của khách, chi tiết từng điểm |

Các API mở, kiểm kê và khóa ca mở rộng đúng endpoint phần 1. Trong ca STOCK_AND_CASH, PATCH /cash-counts/{id} và POST /cash-counts/{id}/submit ghi số thực đếm và gửi duyệt. POST /shifts/{id}/close chỉ thành công khi cả kiểm kê kho và kiểm đếm quỹ của ca này hợp lệ.

Mọi thao tác ghi kiểm tra quyền và mã yêu cầu đã thành công trước điều kiện phiên bản hoặc ca. Gửi lại sau mất phản hồi hoặc sau đóng ca trả chứng từ đã tạo cho người có quyền, không ghi thêm. Với yêu cầu mới, khóa theo thứ tự thống nhất: ca và phiên quỹ, tài khoản theo khóa ổn định, chứng từ nguồn theo khóa ổn định, rồi tồn theo vị trí và lô. Luồng phần 1 cũng phải theo cùng quy ước khi bật phần 2.

Bán, thu nợ, duyệt giảm nợ và sửa phiếu cùng khóa tài khoản khách tại điểm; so sánh account_version và kết quả xem trước. Trả SETTLEMENT_PREVIEW_STALE trước mọi ghi sổ khi có thay đổi cần xác nhận lại. Tài khoản chưa READY trả ACCOUNT_NOT_INITIALIZED. Lỗi giới hạn trả, hoàn vượt số còn lại hoặc ca đang khóa không được tạo kết quả một phần.

Thu tiền ghi đồng thời phiếu, cấu phần, quỹ và phát sinh nợ liên quan. Duyệt trả ghi đồng thời quyết định, phần giảm nợ và nghĩa vụ hoàn theo F/C. Trước khi giao tiền hoàn, máy chủ ghi nhận mã lần chi và dành số tiền dưới khóa của quỹ và nghĩa vụ. Các lệnh chi hoàn hoặc nộp quỹ khác chỉ dùng số tiền còn khả dụng. Bước này chưa ghi thực chi. Sau khi giao tiền, xác nhận cùng mã để ghi phiếu chi, sự kiện quỹ và số đã trả nguyên tử. Nếu mất phản hồi, tra lại cùng mã trước khi thao tác với tiền mặt. Chỉ hủy phần dành khi xác minh tiền chưa giao. Lần chi chưa rõ kết quả phải đối chiếu ngay trong ca đang mở trước khi lấy mốc kiểm đếm.

Chống trùng bằng cả idempotency và ràng buộc nguồn nghiệp vụ: một tài khoản mỗi cặp khách/điểm; một khởi tạo cho tài khoản; một ghi sổ cho nguồn/sự kiện; một quyết định có hiệu lực cho hồ sơ trả; một ghi nhận cho payout_intent; một lần tiếp nhận và sử dụng nguồn mở quỹ. Mã yêu cầu khác nhau không được vượt giới hạn hoặc khởi tạo cùng số dư hai lần.

### 24.9 Chuyển dữ liệu cũ phân quyền và sửa sai

Khi bật phần 2, chọn đợt chuyển đổi và mốc khóa sổ cũ. Tài khoản khách tại điểm có trạng thái NOT_INITIALIZED hoặc READY; NOT_INITIALIZED khác READY có số dư bằng 0. Đối với khách đã có giao dịch trước mốc chuyển đổi, admin xác nhận số nợ đầu, kể cả xác nhận rõ 0đ, trước khi bật giao dịch phần 2 cho tài khoản đó. Khách mới thực sự phát sinh sau mốc được tạo READY với số dư đầu 0 và dấu vết tạo mới.

Có thể nhập một số nợ tổng theo khách và điểm, không chia lại theo hóa đơn cũ. Nhập nợ đầu không làm tăng doanh thu, số kg, số đơn hoặc tiền thực thu. Trong thời gian đối chiếu, các giao dịch làm thay đổi số dư phải tạm khóa hoặc được ghi riêng để đưa vào một lần trước khi kích hoạt READY; không bỏ sót khoản thu giữa mốc lấy sổ và thời điểm kích hoạt.

Nếu tài khoản chưa READY, API trả ACCOUNT_NOT_INITIALIZED, không tính D = 0, không tự trả lại tiền đáng lẽ để thu nợ và không ghi thêm nợ mới trên một số dư chưa xác nhận.

Các đơn có trước mốc sử dụng phần 2 có thể chưa có dữ liệu thanh toán. Không suy toàn bộ giá trị những đơn đó thành nợ và không vừa nhập nợ sổ cũ vừa cộng lại nợ của cùng giai đoạn. Đánh dấu thông tin thanh toán trước mốc là chưa được nhập nếu thiếu; giữ số dư đầu đã xác minh làm cơ sở tính tiếp.

Mỗi tài khoản chỉ có một số dư đầu đã xác nhận trong đợt chuyển đổi: ràng buộc duy nhất theo account_id và cutover_batch_id; tài khoản đã khởi tạo không được mở đợt khác để cộng lại số dư. Mã yêu cầu chống gửi lặp là lớp bảo vệ bổ sung, không thay thế ràng buộc nghiệp vụ này.

Gửi hai yêu cầu khác mã cho cùng số dư đầu chỉ cho một yêu cầu thành công, kể cả chưa có bán hoặc thu nào sau đó. Ghi số dư đầu và chuyển sang READY trong cùng giao dịch. Sau xác nhận, sửa bằng chứng từ điều chỉnh tham chiếu hoặc phiên bản thay thế đã đảo đúng bản trước theo quyền admin; không cộng thêm một số dư đầu mới. Lưu mốc, nguồn đối chiếu và người xác nhận.

| Vai trò | Quyền mặc định của phần 2 |
|---|---|
| Quản lý hệ thống | Xem toàn bộ khách, tổng mua và nợ các sạp trong quyền; cấp quyền, nhập nợ đầu, duyệt sửa sai và quyết định tài chính hàng trả |
| Trưởng điểm được cấp quyền | Xem, thu và đối soát tại điểm; duyệt kiểm đếm, theo dõi bàn giao; sửa sai tài chính cần quyền admin riêng |
| Nhân viên bán hàng | Ghi thu khi bán và ghi nợ khách sỉ tại điểm được phân công; không sửa số dư |
| Nhân viên được quyền thu nợ | Thu độc lập tại điểm được phân công, xem số dư cần thu và lịch sử trong quyền |
| Nhân viên được quyền chi hoàn | Chi trong phạm vi khoản admin đã duyệt tại điểm; không tự tăng số phải hoàn hoặc tự xác nhận phần đã trả |
| Người nhận bàn giao | Xác nhận tiền thực nhận trên tài khoản của mình, không xác nhận thay người giao |
| Người không có quyền xem toàn hệ thống | Không nhận số dư điểm khác hoặc tổng toàn hệ thống từ API, xuất dữ liệu hoặc thống kê |

Đổi tên hoặc số điện thoại khách không được làm mất liên kết công nợ. Không sửa trực tiếp customer_id hoặc site_id trên chứng từ đã ghi sổ để gộp khách, chuyển nợ hoặc che việc chọn nhầm.

Bổ sung nghiệp vụ admin sửa thu nợ nhầm khách trong cùng điểm bán. Phải chọn phiếu thu gốc, khách đúng, số tiền cần sửa còn chưa được sửa trước đó và ghi lý do. Hệ thống khóa phiếu cùng tài khoản khách cũ và khách đúng theo thứ tự ổn định; ghi phục hồi phần nợ đã trừ nhầm ở khách cũ, rồi xử lý tiền của khách đúng theo số dư hiện tại. Mọi chứng từ điều chỉnh liên kết phiếu gốc và lưu danh tính khách đúng có hiệu lực, không tạo thêm một khoản tiền mặt thực thu.

Ví dụ A và B mỗi người nợ 1.000.000đ; A trả 300.000đ nhưng chọn B. Trước sửa, A còn 1.000.000đ, B còn 700.000đ. Sau sửa, A còn 700.000đ, B còn 1.000.000đ; tiền đã nhận vẫn chỉ 300.000đ. Bản chụp phiếu gốc được giữ; màn hình và báo cáo khách sử dụng đối tượng đã được điều chỉnh có hiệu lực để không tiếp tục gán khoản thu cho B.

Nếu số dư của khách đúng đã nhỏ hơn tiền cần chuyển ghi nhận, chỉ giảm trong giới hạn nợ và lập khoản tiền thừa cần hoàn cho phần còn lại, theo quyền admin. Không tạo số dư âm hoặc tự lưu trả trước. Toàn bộ điều chỉnh hai tài khoản và khoản cần hoàn được ghi nguyên tử; chi tiền hoàn thực tế là bước riêng có xác nhận.

Luồng này áp dụng phiếu thu nợ độc lập. Phiếu CHECKOUT gắn với đơn không được đổi khách riêng lẻ vì sẽ tách người mua khỏi khoản thu và phần ghi nợ của đơn; API phải chặn cách sửa đó. Muốn sửa nhầm khách trên cả lần mua cần nghiệp vụ sửa đồng bộ đơn, thu và nợ được đặc tả riêng trước khi mở quyền; không giả lập bằng một phiếu thu mới. Thu hộ hoặc chuyển nợ hợp lệ giữa các điểm vẫn ngoài phạm vi.

Sửa phiếu thu gắn với đơn phải giữ quan hệ giữa giá trị đơn, phần thu và phần ghi nợ có hiệu lực. Nếu sửa làm thiếu tiền một đơn khách lẻ, không được để lại trạng thái hợp lệ chưa thanh toán đủ; cần giải quyết chứng từ thay thế trước khi hoàn tất. Với khách sỉ, chênh lệch ghi nợ phải có sự kiện rõ ràng. Sửa khoản thu nợ cũ phải tác động đúng tài khoản tại điểm và được báo cáo là điều chỉnh, không tự thay đổi lượng hàng hoặc doanh thu.

Điều chỉnh không được dùng để tạo số dư nợ âm, giữ tiền trả trước hoặc bù trừ nợ giữa các điểm trái với phạm vi đã chốt. Nếu sửa sai dẫn đến khoản cần trả lại khách, phải có xử lý và chứng từ phù hợp theo mục 24.5 và 24.12, không ép số dư về 0 rồi bỏ phần chênh lệch.

Không sử dụng thao tác đảo sổ như bằng chứng đã hoàn tiền thật. Trả hoặc hủy hàng áp dụng mục 24.12; số nợ cần giảm do trả hàng phải được admin xác nhận, số tiền đã chi phải có phiếu chi thật. Nhân viên nhận hàng không được tự duyệt phần đã thanh toán khi không có quyền admin.

### 24.10 Lộ trình và nghiệm thu phần 2

Phần tiền/công nợ được triển khai bằng CRM quản lý và backend/API tại B13–B18 sau G-KHO, rồi nghiệm thu G-CRM tại B19. Thu tiền, chi hoàn, thực đếm, chốt và giao/nhận được kiểm qua action/API trong đợt này; giao diện tác nghiệp Flutter tích hợp tại B22. Ước lượng riêng theo lịch tuần tự mục 19, gồm tiền mặt, trả/hoàn, kiểm đếm và bàn giao.

| Bước | Đầu ra cần đạt |
|---|---|
| 1 Chốt hợp đồng dữ liệu | Mã khách chung, tài khoản theo điểm, mốc nợ đầu, công thức và trạng thái |
| 2 Sổ nợ, phiên quỹ và thu độc lập | Nhập nợ đầu, mở phiên quỹ, ghi sự kiện tiền mặt cùng phiếu thu và phát sinh nợ. Kiểm tra khóa số dư và gửi lại |
| 3 Thu khi bán | Ưu tiên đơn hiện tại, phần thiếu ghi nợ, phần dư trả nợ rồi trả lại khách |
| 4 Hàng trả và sửa sai | Admin xác minh phần đã trả; giảm nợ, nghĩa vụ hoàn, chi hoàn và sửa thu nhầm khách |
| 5 Kiểm đếm và bàn giao quỹ | Hoàn thiện cấp hoặc nộp quỹ, mốc đếm, duyệt chênh lệch, bàn giao một phần và theo dõi người giữ tiền |
| 6 CRM quản lý/API và báo cáo | Hoàn tất web hồ sơ khách, tra cứu bán/thu/hoàn/ca, hồ sơ điều chỉnh/phê duyệt và báo cáo; action/API kiểm giao dịch tại sạp. Flutter tích hợp sau G-CRM theo cùng hợp đồng |
| 7 Kiểm thử và chạy thử | Đối chiếu sổ thật, thử trả thiếu hoặc dư, hoàn một phần, trả sau thu nợ, nhập đầu, giao dịch đồng thời, khóa ca và lỗi mạng |

Các tình huống dưới đây bổ sung cho AC01–AC69 của phần 1. Đây là bộ tiêu chí để triển khai và chạy thử.

| Mã | Tình huống | Kết quả bắt buộc |
|---|---|---|
| CN01 | Khách lẻ mua 400.000đ, đưa 400.000đ | Chốt được, thu đơn 400.000đ, không ghi nợ |
| CN02 | Khách lẻ mua 400.000đ, chỉ đưa 250.000đ | Không chốt thành đơn khách lẻ đã thanh toán đủ, không tự ghi nợ khách ẩn danh |
| CN03 | Khách sỉ nợ 1.000.000đ, mua 400.000đ, chưa trả | Nợ 1.400.000đ, không tạo phiếu thu 0đ |
| CN04 | Cùng khách đưa 250.000đ | Thu đơn 250.000đ, tăng nợ 150.000đ, số dư 1.150.000đ |
| CN05 | Cùng khách đưa 400.000đ | Thu đủ đơn mới, nợ cũ vẫn 1.000.000đ |
| CN06 | Cùng khách đưa 700.000đ | Thu đơn 400.000đ, thu nợ 300.000đ, nợ còn 700.000đ |
| CN07 | Cùng khách đưa 1.500.000đ | Thu đơn 400.000đ, thu nợ 1.000.000đ, trả 100.000đ, nợ 0, không tạo trả trước |
| CN08 | Khách nợ 1.150.000đ, đến trả 500.000đ không mua hàng | Nợ còn 650.000đ; tiền thu nợ tăng 500.000đ, số đơn và doanh thu không tăng |
| CN09 | Thu độc lập 700.000đ khi chỉ còn nợ 650.000đ | Thu nợ 650.000đ, trả lại 50.000đ, không làm nợ âm |
| CN10 | Nợ ở điểm 1, mua và đưa dư tại điểm 2 đang không nợ | Không dùng tiền điểm 2 tự trả nợ điểm 1; tiền vượt đơn ở điểm 2 trả lại khách |
| CN11 | Cùng mã khách có nợ 1.000.000, 2.000.000, 0 và 500.000đ tại 4 điểm | CRM tổng nợ 3.500.000đ, một hồ sơ khách, mở được từng điểm |
| CN12 | Khách trả nợ cộng dồn nhiều lần | Giảm đúng số dư khách tại điểm, không yêu cầu phân bổ vào các đơn nợ cũ |
| CN13 | Phiếu 700.000đ gồm 400.000đ thu đơn và 300.000đ thu nợ | Tổng thực thu 700.000đ, không cộng phiếu và cấu phần hai lần |
| CN14 | Ca bán 10 triệu, thu khi bán 7 triệu, thu nợ 2 triệu | Doanh thu 10 triệu, thu nợ 2 triệu, tổng thực thu 9 triệu, nợ mới 3 triệu |
| CN15 | Thu nợ lúc 01:00 ngày 03/12 trong ca 02/12 → 03/12 | Thu thuộc kỳ ca đó, không sửa doanh thu hoặc tiền thu của kỳ đơn gốc |
| CN16 | Đơn cũ ghi nợ 150.000đ, sau đó khách trả hết số dư cộng dồn | Đơn giữ lịch sử đã ghi nợ; hồ sơ khách báo nợ hiện tại đúng, không hiển thị đơn vẫn còn nợ riêng 150.000đ |
| CN17 | Gửi lại chốt bán hoặc phiếu thu sau mất phản hồi và đóng ca | Cùng chứng từ và kết quả, không tăng tiền thu hoặc giảm nợ lần hai |
| CN18 | Hai người cùng thu từ một tài khoản khách tại cùng điểm | Khóa số dư, không thu vượt để làm âm nợ; trả lại bản tính mới khi có xung đột |
| CN19 | Nhập nợ đầu 1.000.000đ từ sổ cũ | Chỉ tăng số dư đầu, không tạo doanh thu, số đơn, kg hoặc tiền thu |
| CN20 | Nhân viên điểm 1 gọi API nợ điểm 2 hoặc tổng toàn hệ thống không có quyền | Từ chối hoặc chỉ trả phạm vi được phép, không rò số dư |
| CN21 | Bổ sung hoặc sửa giá nhập lô sau 2 ngày | Giá vốn thay đổi; khoản thu, giá bán và công nợ không đổi |
| CN22 | Thu nợ đồng thời với bắt đầu chốt ca | Có mốc nhất quán; không ghi tiền hoặc giảm nợ sau mốc khóa |
| CN23 | Phiếu thu còn nháp hoặc chưa xác nhận thực nhận | Không tính tiền thực thu và không giảm nợ |
| CN24 | Sửa hoặc đảo phiếu thu nhập sai | Có chứng từ liên kết, tiền và nợ khớp, không sửa đè hoặc đảo cùng phần hai lần |
| CN25 | Xem nợ của khách tại mốc trước một khoản thu mới | Báo đúng số dư lịch sử; số dư hiện tại giảm sau khoản thu không ghi đè quá khứ |
| CN26 | Bật phần 2 với nhiều đơn cũ chưa có thông tin thanh toán | Không tự biến tất cả đơn cũ thành nợ hoặc cộng trùng với nợ đầu đã nhập |
| CN27 | Chốt mua đang xem D = 1.000.000đ, đơn 400.000đ, đưa 1.500.000đ; có người vừa thu nợ 300.000đ | Từ chối bản cũ bằng SETTLEMENT_PREVIEW_STALE, chưa ghi kho hoặc tiền; bản mới trả thừa 400.000đ và phải xác nhận lại |
| CN28 | Tài khoản chưa xác nhận nợ đầu và tài khoản đã xác nhận nợ 0đ | NOT_INITIALIZED bị chặn; READY 0đ được tính bình thường, không dùng 0 thay dữ liệu chưa biết |
| CN29 | Hai mã yêu cầu khác nhau cùng nhập nợ đầu 1.000.000đ | Chỉ ghi một lần, kể cả chưa có giao dịch sau đó; không mở đợt mới để cộng lại |
| CN30 | Ca A ghi thu 1.000.000đ, sang ca B xác minh thực nhận 800.000đ | Biên bản A giữ nguyên; thu A sau đối soát 800.000đ; B có sửa −200.000đ, không có chi tiền mặt giả |
| CN31 | Sửa thu nợ 300.000đ từ B sang A, mỗi người ban đầu nợ 1.000.000đ | A còn 700.000đ, B trở lại 1.000.000đ; tiền nhận chỉ 300.000đ; sửa hai số dư nguyên tử |
| CN32 | Khách đúng chỉ còn nợ 100.000đ khi sửa khoản thu nhầm khách 300.000đ | Khách sai được phục hồi nợ; khách đúng giảm 100.000đ; tạo nghĩa vụ hoàn 200.000đ, chưa ghi chi; không âm nợ |
| CN33 | Cố đổi riêng khách của phiếu CHECKOUT | Chặn; không tách khách trên đơn khỏi phiếu thu hoặc tự tạo lần thu mới |
| CN34 | Đơn 400.000đ chưa trả tiền, trả hết; admin xác nhận còn nợ đủ | Giảm nợ 400.000đ; không hoàn tiền; giảm doanh thu một lần và xử lý kho đúng tình trạng |
| CN35 | Đơn 400.000đ đã trả đủ, khách còn nợ 300.000đ từ đơn khác | Hoàn 400.000đ, nợ khác vẫn 300.000đ; không tự cấn nợ |
| CN36 | Đơn 400.000đ trả lúc mua 250.000đ, còn nợ 150.000đ, trả toàn bộ | Nghĩa vụ hoàn 250.000đ và giảm nợ 150.000đ, không hoàn 400.000đ hoặc giảm nợ 400.000đ |
| CN37 | Đơn mua nợ đã có thu nợ cộng dồn về sau | Admin xác nhận phần đã trả với căn cứ; không tự suy từ thu lúc mua hoặc tự phân bổ ngầm vào đơn |
| CN38 | Trả hàng chưa có xác nhận thanh toán hoặc thiếu căn cứ | Kho và giá trị trả chỉ ghi một lần; tài chính PENDING_REVIEW, chưa giảm nợ hoặc chi hoàn |
| CN39 | Duyệt giảm nợ 150.000đ nhưng số dư chỉ còn 100.000đ hoặc vừa đổi phiên bản | Chặn duyệt hoặc yêu cầu xem lại; không tự đổi 50.000đ thành tiền hoàn, không giảm nợ khác |
| CN40 | Trả một phần 100.000đ, xác nhận 60.000đ đã trả và 40.000đ còn nợ | Hoàn 60.000đ, giảm nợ 40.000đ; giữ đúng giới hạn các lần trả còn lại và làm tròn |
| CN41 | Hai yêu cầu khác mã cùng nhận trả hoặc duyệt cùng phần đơn | Khóa nguồn và giới hạn lũy kế; không nhập lại hàng, giảm doanh thu hoặc giải quyết tiền hai lần |
| CN42 | Hàng trả gồm phần tốt và phần hỏng, lô chưa có giá nhập | Phần tốt vào SELLABLE đúng lô; hỏng nhận vào HOLD rồi hao hụt; tiền theo giá bán, hao hụt chờ giá vốn |
| CN43 | Admin duyệt hoàn 250.000đ nhưng chưa giao tiền | Chờ chi 250.000đ; tiền mặt không giảm và báo cáo hoàn đã chi vẫn 0đ |
| CN44 | Chi hoàn 100.000đ rồi 150.000đ. Hai người cùng đăng ký phần 150.000đ cuối. Mất phản hồi sau khi đã giao tiền và ghi sổ | Chỉ một mã lần chi giữ được 150.000đ cuối. Tra cứu hoặc gửi lại cùng lần chi trả phiếu cũ. Tổng chi 250.000đ, quỹ và nghĩa vụ chỉ giảm theo hai lần giao thực tế |
| CN45 | Chi hoàn khi ca đang kiểm kê, đã đóng hoặc quỹ không đủ. Bắt đầu kiểm kê trong lúc có lần chi đang chờ xác nhận giao tiền | Chặn lần chi mới, giữ nghĩa vụ chờ ca mở có đủ tiền. Nếu đã có lần chi đang xác nhận, ca chỉ vào COUNTING sau khi xác minh đã chi hoặc chưa giao và hủy phần dành. Mốc đếm phản ánh đúng kết quả |
| CN46 | Đơn 400.000đ, đưa 700.000đ có thu nợ cũ 300.000đ, sau đó trả hết hàng | Chỉ hoàn 400.000đ; phần thu nợ cũ 300.000đ giữ nguyên, không đảo toàn bộ phiếu |
| CN47 | Đầu ca 500.000đ, thu ròng 9.000.000đ, hoàn 250.000đ, nộp giữa ca 8.000.000đ, đếm 1.240.000đ | Dự kiến 1.250.000đ, thiếu 10.000đ; cần lý do và duyệt; không tạo nợ khách hoặc doanh thu để bù |
| CN48 | Tiền khách đưa đã trừ tiền thừa, rồi có hoàn tiền riêng | Quỹ dùng khoản giữ lại và trừ phiếu hoàn một lần; không trừ tiền thừa hai lần |
| CN49 | Bàn giao cuối ca 1.240.000đ gồm để lại 500.000đ và nộp 740.000đ | Tổng bằng thực đếm; từng người nhận xác nhận; không trừ 1.240.000đ thêm vào công thức trước bàn giao |
| CN50 | Ca đóng nhưng người nhận chưa nhận hoặc nhận thiếu tiền bàn giao | Bàn giao vẫn chờ hoặc tranh chấp; phần chưa nhận không vào quỹ ca sau, không mở lại giao dịch ca cũ |
| CN51 | Gửi lại nhận bàn giao hoặc dùng cùng nguồn tiền đầu cho hai ca | Chỉ một lần tiếp nhận và sử dụng nguồn; không nhân tiền quỹ hoặc tính nguồn hai lần |
| CN52 | Ca cũ đã đếm thiếu do phiếu thu sai, sửa phiếu đó trong ca mới | Giải thích chênh ca cũ bằng liên kết; không trừ quỹ mới hoặc sửa tiền đầu đã thực đếm |
| CN53 | Hoàn hàng duyệt ở ca A, thực chi ở ca B | Nợ giảm ở ca duyệt nếu có; hoàn tiền thuộc ca B; doanh thu giảm ở ca nhận trả, không giảm thêm khi duyệt hoặc chi |
| CN54 | Xem nợ trước một điều chỉnh được ghi sau đó | Số dư lịch sử giữ đúng sổ tới mốc; điều chỉnh vào kỳ xử lý, không trộn với thu phiếu gốc sau đối soát |
| CN55 | Nhân viên nhận hàng tự duyệt phần đã trả, truy cập điểm khác hoặc gửi phương thức chuyển khoản | Máy chủ chặn đúng quyền và phạm vi; giai đoạn này chỉ CASH |
| CN56 | Sửa hoặc hủy nguồn đã có giảm nợ và chi hoàn một phần | Chặn đảo đơn giản; đối soát chứng từ liên quan, không xóa nghĩa vụ hoặc giả lập tiền đã quay lại quỹ |
| CN57 | Gửi phiếu thu nợ thiếu khách hoặc lại gắn đơn. Chốt bán sỉ thiếu khách, thử gắn phiếu CHECKOUT sai đơn cùng điểm hoặc thêm cấu phần thu nợ cho khách lẻ | Trả 422, các sổ không phát sinh. Với khách sỉ hợp lệ nhưng tài khoản chưa READY, trả 409 ACCOUNT_NOT_INITIALIZED. Từ chối cả giao dịch, kể cả đơn và kho |
| CN58 | Hồ sơ trả 100.000đ, chứng cứ xác nhận đã trả 60.000đ và chưa trả 40.000đ. Gửi số hoàn 50.000đ, giảm nợ 50.000đ dù tổng vẫn đúng | Trả 422 và giữ PENDING_REVIEW. Bản đúng chỉ được duyệt khi còn đúng phiên bản và đủ số dư. Ghi giảm nợ 40.000đ, lập nghĩa vụ hoàn 60.000đ và chỉ một quyết định có hiệu lực |
| CN59 | Đơn 400.000đ thu lúc mua 250.000đ rồi khách trả hết nợ cộng dồn. Xem cả đơn trước mốc thiếu chứng từ thanh toán | Đơn mới hiển thị PARTIALLY_PAID tại lúc mua, số dư hiện tại ở tài khoản bằng 0. Đơn cũ hiển thị UNKNOWN_PRE_CUTOVER. Mở hồ sơ sửa đang chờ vẫn tra được số gốc và phiên bản đã duyệt |
| CN60 | Thực thu 300.000đ. Sửa nhầm khách, khách đúng chỉ còn nợ 100.000đ. Sau đó chi hoàn đủ 200.000đ | Trước chi, nguồn thu 300.000đ gồm thu nợ 100.000đ và tiền nhận phải hoàn 200.000đ. Sau chi, nguồn lịch sử vẫn 300.000đ, số còn chờ hoàn 0, phiếu chi và quỹ chỉ ghi ra 200.000đ một lần ở ca chi |
| CN61 | Trong ca đang mở, phiếu ghi thu 1.000.000đ được duyệt sửa thành 800.000đ thực nhận. Gửi lại lệnh sửa, khóa ca và xem cả hai chế độ báo cáo | Sự kiện gốc 1.000.000đ truy vết được. Quỹ dự kiến tính nguồn này 800.000đ đúng một lần khi đếm, chênh sửa số liệu −200.000đ có liên kết. Số phiếu chi bằng 0. Sửa sau đóng đối chiếu theo CN30 và CN52 |
| CN62 | Thử chi trước duyệt. Sau đó duyệt hoàn 250.000đ và chi đủ một lần. Chạy biến thể chỉ giảm nợ và biến thể đã chi một phần rồi yêu cầu hủy nghĩa vụ | Trước duyệt bị chặn. Chi đủ đưa nghĩa vụ thẳng sang SETTLED và tạo một phiếu chi. Quyết định chỉ giảm nợ kết thúc ngay khi ghi nợ, số phiếu chi bằng 0. Biến thể chi một phần giữ nguyên lịch sử chi và phải đối soát theo CN56 |
| CN63 | Bàn giao 500.000đ, người nhận xác nhận 400.000đ. Sau khi dùng phần này mở quỹ, xử lý phần tranh chấp 100.000đ và gửi lại xác nhận | Ca mới chỉ có 400.000đ từ lần đầu. Chỉ khi có chứng từ thực nhận thêm mới dùng được 100.000đ còn lại. Gửi lại từng lần không nhân nguồn. Biên bản cũ bảo toàn số thực đếm và xác định được người giữ từng phần |
| CN64 | Trả đơn phần 1 thiếu dữ liệu thanh toán, muốn giảm nợ từ số đầu đã nhập. Thử duyệt khi thiếu chứng từ liên hệ, rồi bổ sung căn cứ về chính đơn và số nợ đầu tại điểm | Lần đầu chỉ ghi nhận hàng và giá trị trả một lần, tài chính chờ. Khi đủ căn cứ, đúng quyền, hạn mức còn đủ và phiên bản hợp lệ thì mới được duyệt. Báo cáo quyết định lưu bằng chứng, F/C, người duyệt và chứng từ nguồn |

**Trước pilot tiền và nợ**, chạy CN01–CN64 cùng các AC phần 1 bị ảnh hưởng trên môi trường thử. Xác nhận tài khoản tại điểm đã READY hoặc bị chặn có lý do, quyền duyệt và chi hoạt động đúng, sổ nợ khớp đầu kỳ + phát sinh, và thu nợ độc lập không tăng doanh thu. Tại lần thu gốc, hai cấu phần khớp tiền giữ lại. Sau sửa, đối chiếu thêm tiền nhận phải hoàn theo mục 24.8 và CN60. Tổng chi thực tế phải khớp phiếu chi, quỹ và số còn phải hoàn. Lỗi gây lệch sổ, ghi hai lần hoặc chi sai quyền phải được sửa và chạy lại trước khi dùng tiền thật.

**Trước mở rộng phần 2**, đối chiếu sổ thật ở ít nhất hai điểm trong cùng kỳ, có trả hàng sau thu nợ, sửa phiếu, đếm lệch và bàn giao qua ca. Lưu số dư, bản chốt, báo cáo sau đối soát và các chứng từ giải thích chênh lệch. Kiểm tra lại một lần gửi mất phản hồi với ca gốc đã đóng.

### 24.11 Kiểm đếm tiền mặt và bàn giao ca

Mỗi ca tại một điểm có một phiên quỹ tiền mặt dùng chung, một người chịu trách nhiệm và danh sách người được ghi thu hoặc chi. Đây là phương án triển khai cho bốn sạp; chưa tách két riêng cho từng nhân viên. Giao dịch của mỗi người vẫn lưu danh tính. Không coi doanh thu hay tiền thu trong ca là toàn bộ tiền đang có trong quỹ.

**Mở ca:** người nhận đếm và xác nhận tiền đầu ca. Tiền này đến từ phần bàn giao đã được nhận của ca trước hoặc chứng từ cấp quỹ đã được xác nhận. Không lấy số tiền dự kiến bàn giao làm tiền đã nhận. Một khoản nguồn chỉ được dùng một lần; số tiếp nhận làm đầu ca không đồng thời cộng lần nữa vào thu cấp quỹ trong ca. Nếu cùng người giữ tiền qua hai ca vẫn phải xác nhận chuyển trách nhiệm và số thực đếm.

**Trong ca:** phiếu thu ghi tiền thực giữ lại sau khi trả tiền thừa; phiếu chi hoàn ghi số thực trả khách. Cấp thêm quỹ hoặc nộp tiền cho quản lý trong ca phải có chứng từ riêng, số tiền, người giao nhận, nguồn hoặc đích và xác nhận thực giao. Chỉ phục vụ kiểm soát tiền tại sạp, không mở rộng thành phân hệ chi phí hoặc công nợ nhà cung cấp. Không tự dùng nghiệp vụ điều chuyển hàng để di chuyển tiền giữa sạp.

Công thức tại mốc khóa quỹ:

Tiền cuối ca dự kiến = Tiền đầu ca đã nhận + Tiền khách thực giữ lại trong ca + Cấp quỹ thực nhận trong ca − Tiền hoàn thực chi trong ca − Tiền nộp hoặc rút quỹ thực giao trong ca.

Tiền khách thực giữ lại đã trừ tiền thừa ngay lúc nhận, nên không trừ tiền thừa lần hai. Cấn nợ hàng trả, tăng giảm sổ nợ và sửa thông tin phiếu cũ không phải dòng tiền mới. Sửa một phiếu của chính ca còn mở được phản ánh một lần vào số tiền nguồn có hiệu lực; nếu sửa phiếu của ca đã đóng, chỉ ghi đối soát chênh lệch quá khứ, không làm thay đổi quỹ dự kiến của ca hiện tại.

**Khóa và đếm:** dùng mốc khóa cùng quy trình kiểm kê ở mục 10, chặn giao dịch mới làm thay đổi kho, tiền và nợ tại điểm. Chờ giao dịch đang chạy hoàn tất theo khóa, rồi chụp các số dư ở cùng mốc. Người đếm nhập tiền thực đếm; có thể nhập theo mệnh giá. Chênh lệch = Thực đếm − Dự kiến, số âm là thiếu. Có chênh phải ghi lý do và được trưởng điểm có quyền hoặc admin xác nhận trước khi chốt. Không tự tạo phiếu thu, sửa doanh thu hoặc tăng nợ khách để ép số tiền khớp.

Ví dụ đầu ca 500.000đ, giữ lại từ khách 9.000.000đ, cấp thêm 0đ, hoàn thực chi 250.000đ, đã nộp quản lý 8.000.000đ: dự kiến 1.250.000đ. Đếm 1.240.000đ thì thiếu 10.000đ; lưu cả ba số và người xác nhận. Số tiền có thể bàn giao là 1.240.000đ, không phải 1.250.000đ.

Trước chốt phải xử lý các giao dịch thu hoặc chi đang xác nhận, không để một khoản thực giao bị kẹt ở trạng thái không rõ. Khoản hoàn đã duyệt nhưng chưa chi có thể chuyển sang ca sau dưới dạng nghĩa vụ còn chờ; không coi đã chi hoặc tự trừ khỏi số tiền đếm. Nếu cần quay lại giao dịch trước khi chốt, người có quyền hủy lần kiểm đếm, mở lại và đếm lại theo quy trình mục 10.

**Bàn giao:** sau kiểm đếm, lập bảng phân chia số thực đếm thành tiền để lại cho ca sau, tiền nộp quản lý và khoản còn do người chốt giữ nếu có; tổng các phần phải bằng số thực đếm. Mỗi phần có chứng từ, người giao, người nhận, số tiền, thời gian và trạng thái chờ nhận, đã nhận hoặc tranh chấp. Người nhận phải tự xác nhận số thực nhận; không để người giao tự xác nhận thay. Nếu số nhận khác số giao, giữ phần chênh đang tranh chấp và trách nhiệm người giao, admin xử lý bằng chứng từ liên kết. Không tự ghi số nhận thiếu thành hao hụt hàng hoặc nợ khách.

Tách trạng thái đóng ca nghiệp vụ và hoàn tất bàn giao. Ca có thể đã đóng, biên bản không đổi, nhưng bàn giao còn chờ xác nhận. Trong lúc chờ, tiền được theo dõi theo người chịu trách nhiệm và không được tính đồng thời là tiền sẵn dùng của ca sau. Việc nhận bàn giao là hành động riêng được phép sau đóng ca; không mở lại quyền bán, thu hoặc chi trên ca cũ. Chỉ phần tiền đã được nhận mới làm nguồn mở quỹ ca sau; phần chưa nhận không tự chuyển.

Với bàn giao nhận một phần, phần đã xác nhận tạo một nguồn tiền có mã riêng. Mở quỹ và cấp quỹ trong ca cùng khóa mã nguồn này và ghi một liên kết sử dụng duy nhất. Phần tranh chấp lưu số còn lại và người chịu trách nhiệm. Khi người nhận xác nhận thực giao thêm, ghi chứng từ con cho số mới nhận, dưới khóa của dòng gốc. Nếu xử lý bằng biên bản giải trình, ghi quyết định và trách nhiệm đối với phần chênh. Hồ sơ chỉ kết thúc khi toàn bộ số giao đã có căn cứ. Số nhận thêm sau lúc mở ca chỉ được tính vào quỹ đang mở qua chứng từ cấp thực nhận có liên kết nguồn.

Tại lúc bàn giao cuối ca, số tiền chuyển ra là phân chia số dư sau đếm; không quay lại trừ lần nữa trong công thức quỹ trước bàn giao. Nộp tiền đã thực hiện giữa ca thì đã nằm trong dòng tiền ra của công thức, không kê lại vào phần bàn giao cuối ca. Xác nhận lặp cùng chứng từ không chuyển tiền lần hai.

CRM có bảng theo điểm và kỳ ca: tiền đầu, giữ lại từ khách, hoàn thực chi, cấp hoặc nộp quỹ, dự kiến, thực đếm, chênh, để lại, nộp cuối ca, người giao nhận và trạng thái. Tổng toàn hệ thống phân biệt tiền ở các sạp, tiền đang chờ bàn giao và tiền đã nộp quản lý để không đếm một khoản hai lần.

### 24.12 Khách trả hoặc hủy hàng và xử lý tiền

**Quy tắc đã chốt:** với phần hàng trả, hoàn tiền mặt cho phần đã thanh toán và giảm công nợ cho phần thực sự còn chưa thanh toán của chính đơn đó. Không dùng phần tiền phải hoàn để tự trả nợ của đơn khác, dù khách đang có số dư nợ tại cùng điểm. Không thu hoặc hoàn thay cho điểm khác.

Hệ thống không tự phân bổ các lần thu nợ cộng dồn vào từng đơn, kể cả lưu ẩn bên trong. Vì vậy, khi một đơn đã phát sinh trả nợ về sau, không thể tự suy chính xác phần đã trả của đơn bằng số thu lúc mua hoặc số dư tổng hiện tại. Admin phải xác nhận phần đã thanh toán và phần còn nợ khi xử lý hàng trả, kèm ghi chú và căn cứ đối chiếu. Đây là giới hạn chủ động của mô hình nợ cộng dồn đã chọn; hệ thống kiểm soát hạn mức và dấu vết, còn tính đúng của xác nhận phụ thuộc việc admin đối chiếu.

**Bước 1 — Nhận hàng và ghi nhận yêu cầu:** nhân viên chọn đơn gốc, dòng sản phẩm và lô, lượng thực trả, tình trạng, lý do và bằng chứng nếu có. Chỉ nhận tại điểm bán gốc trong phạm vi này. Khóa đơn và các dòng gốc; tổng lượng đã trả hoặc đảo cùng lượng yêu cầu mới không vượt lượng bán, kể cả hai yêu cầu khác mã. Giá trị trả dùng giá bán và phần làm tròn của dòng gốc theo mục 7, không lấy giá bán hiện tại hoặc giá vốn mới.

Nhận hàng ghi kho và giá trị giảm doanh thu tại ca nhận, tạo hồ sơ tài chính PENDING_REVIEW. Hàng còn bán được nhập SELLABLE đúng lô gốc; chưa xác minh thì HOLD; hàng xác định hỏng ghi nhận trả rồi ghi hao hụt liên kết từ HOLD trong cùng giao dịch, không tăng lượng bán được. Không tạo lô mới hoặc đổi ngày FIFO. Không tính nhận trả và hao hụt thành hai lần trừ cùng số hàng.

Giá trị hàng trả được ghi giảm doanh thu một lần khi nhận trả được xác nhận. Khi admin xử lý tiền về sau, không giảm doanh thu hoặc tăng lượng trả lần hai. Phần giảm nợ là xử lý tiền hàng; hao hụt là số kg hỏng và giá vốn tương ứng. Hàng còn tốt không bị ghi hao hụt chỉ vì đơn mua nợ. Giá nhập chưa có không cản hoàn tiền theo giá bán; giá trị hao hụt chờ giá vốn và cập nhật khi có giá. Báo cáo giá vốn ghi hoàn phần giá vốn xuất bán của lượng nhận trả rồi ghi chi phí hao hụt riêng cho phần hỏng, không vừa giữ toàn bộ giá vốn bán của lượng trả vừa cộng hao hụt cho cùng lượng.

**Bước 2 — Admin xác nhận tài chính:** với giá trị cần giải quyết R, nhập F là phần đã trả được hoàn tiền và C là phần chưa trả được giảm nợ; bắt buộc F >= 0, C >= 0 và F + C = R. Màn hình hiển thị lịch sử thu lúc mua, nợ lúc mua, các lần thu nợ cộng dồn tại điểm, các lần trả và xử lý trước đó, số dư hiện tại và cảnh báo không thể tự xác định thanh toán theo đơn. Các phiếu thu được dẫn làm căn cứ không trở thành bảng phân bổ công nợ vào đơn.

Admin xác nhận tổng phần đã thanh toán và chưa thanh toán của giá trị đơn còn được xử lý, cùng phần áp dụng cho lần trả này. Với trả một phần, không tự chia theo tỷ lệ hoặc ưu tiên cấn nợ; admin xác nhận số tiền gắn với phần hàng thực trả. Tổng giá trị đã xử lý qua các lần không vượt giá trị đơn hợp lệ; mỗi lần bị giới hạn theo giá trị hàng trả còn chưa xử lý. Sau khi duyệt, lưu ảnh chụp xác nhận, người duyệt, căn cứ, số dư và phiên bản tại thời điểm quyết định. Không được phủ nhận phần thu lúc mua đã có chứng từ để đổi thành giảm nợ. Với đơn có dữ liệu thanh toán, tổng phần giảm nợ do các lần trả không vượt phần ghi nợ lúc mua có hiệu lực sau sửa sai; các khoản đã giảm trước phải được trừ khỏi giới hạn. Đơn đã thanh toán đủ chỉ được hoàn tiền, kể cả khách có nợ khác. Với đơn cũ thiếu dữ liệu, cần xác nhận nguồn nợ đầu như quy tắc bên dưới.

C không vượt phần chưa thanh toán được admin xác nhận, không vượt giới hạn của lần trả, và không vượt số dư nợ thực tế tại đúng điểm lúc ghi sổ. Nếu tài khoản thay đổi từ lúc xem trước, yêu cầu kiểm tra lại. Nếu thiếu căn cứ hoặc C lớn hơn số dư còn lại, giữ chờ đối soát; không tự giảm C, tự đổi phần thiếu sang hoàn tiền hoặc trừ vào nợ khác cho đủ. Với khoản nợ đã thu sau này, admin xác minh lại F và C trước khi duyệt.

CRM có danh sách quyết định thủ công theo điểm, kỳ và người duyệt, gồm cả hồ sơ đang chờ căn cứ. Chi tiết ghi số lúc mua, các lần thu hoặc số nợ đầu được dẫn làm căn cứ, phiên bản, quyết định trước, F/C đã duyệt và số đã thực chi. Người được quyền có thể đối chiếu các lần trả của cùng đơn. Trường hợp đơn trước mốc chỉ được dùng phần nợ đầu xác minh thuộc về đơn đó và còn trong giới hạn sau các lần đã giảm, đồng thời phải đủ số dư hiện tại.

Duyệt trong một giao dịch: khóa ca, tài khoản, đơn và hồ sơ trả; ghi giảm nợ C bằng RETURN_DEBT_CANCEL, lập nghĩa vụ hoàn F nếu lớn hơn 0, cập nhật trạng thái và lịch sử. Không tạo phiếu thu giả cho C và không đánh dấu F đã chi. Mỗi hồ sơ chỉ có một quyết định đang có hiệu lực; sửa quyết định phải có chứng từ liên kết, không sửa đè, không đảo phần tiền đã chi như thể tiền tự quay lại quỹ.

**Bước 3 — Chi hoàn:** nhân viên có quyền chi tại điểm bán gốc mở khoản đã duyệt, xác nhận người nhận và số tiền thực trả, ghi phiếu chi tiền mặt. Khoản chi liên kết nghĩa vụ hoàn, đơn và phiếu trả; lưu người chi, thời gian, ca chi và mã chống trùng. Chi có thể chia nhiều lần, tổng không vượt số còn phải hoàn; mỗi lần khóa nghĩa vụ và quỹ. Thiếu tiền quỹ hoặc ca đang khóa thì chưa chi, giữ trạng thái chờ và bổ sung quỹ có chứng từ hoặc chi ở ca mở tiếp theo. Không ghi đã hoàn trước khi giao tiền thật.

Sau chi, giảm nghĩa vụ còn phải hoàn, giảm quỹ đúng một lần; không giảm nợ hoặc doanh thu thêm lần nữa. Hồ sơ tài chính có thể APPROVED_PENDING_PAYOUT, PARTIALLY_PAID hoặc SETTLED; trường hợp chỉ giảm nợ thì có thể SETTLED ngay khi ghi sổ. Tình trạng xử lý hàng và xử lý tiền hiển thị riêng để hàng đã nhập lại không bị nhận thêm lần nữa khi tiếp tục hoàn tiền.

| Tình huống | Xử lý |
|---|---|
| Đơn 400.000đ chưa trả tiền, trả toàn bộ; admin xác nhận vẫn nợ đủ | Giảm nợ 400.000đ, không hoàn tiền; hàng tốt nhập lại, hàng hỏng ghi hao hụt |
| Đơn 400.000đ đã thanh toán đủ, khách còn nợ các đơn khác | Hoàn 400.000đ; giữ nguyên nợ các đơn khác |
| Đơn 400.000đ đã trả 250.000đ, còn nợ 150.000đ, trả toàn bộ | Hoàn 250.000đ và giảm nợ 150.000đ |
| Đơn mua nợ 400.000đ, sau đó có thu nợ cộng dồn; admin xác minh đơn đã được trả đủ | Hoàn 400.000đ, không giảm nợ lần nữa |
| Trả một phần giá trị 100.000đ, admin xác nhận 60.000đ đã trả và 40.000đ chưa trả | Lập hoàn 60.000đ, giảm nợ 40.000đ; tổng xử lý 100.000đ |
| Admin dự kiến giảm nợ 150.000đ nhưng tài khoản chỉ còn 100.000đ | Chặn duyệt, yêu cầu đối soát lại; không làm nợ âm hoặc tự đổi 50.000đ sang tiền hoàn |

MVP không nhận trả không truy được đơn nguồn. Với đơn trước mốc bật phần 2 nhưng có trong phần 1, admin phải có căn cứ thanh toán và căn cứ khoản chưa trả đã nằm trong nợ đầu kỳ trước khi giảm nợ; không tự coi đơn thiếu dữ liệu thanh toán là đơn nợ.

Hủy đơn đã ghi sổ cũng phải xử lý phần tiền theo quy tắc này. Nếu chưa giao hàng thì chỉ đảo xuất kho đúng một lần, không vừa đảo vừa nhận trả. Nếu đã giao và nhận lại thì dùng luồng trả hàng. Không mở thao tác hủy chỉ hoàn kho nhưng bỏ qua tiền đã thu hoặc nợ đã ghi. Giới hạn hủy cùng ca, khóa đơn, không hủy toàn bộ sau trả một phần ở mục 7 vẫn giữ nguyên.

Đặc biệt, một phiếu mua có thể vừa trả đơn mới vừa trả nợ cũ. Hủy hoặc trả đơn chỉ xử lý giá trị đơn; phần thu nợ cũ vẫn giữ nguyên nếu tiền đó thực sự đã nhận. Ví dụ đơn 400.000đ, đưa 700.000đ gồm trả nợ cũ 300.000đ: trả toàn bộ hàng chỉ hoàn 400.000đ, không hoàn toàn bộ 700.000đ hoặc phục hồi 300.000đ nợ cũ. Nếu cả lần thu bị nhập sai thì dùng nghiệp vụ sửa phiếu riêng, có đối chiếu, không lợi dụng trả hàng để đảo khoản thu nợ đúng.

### 24.13 Phạm vi còn lại và các quyết định triển khai

Các câu hỏi về phương thức thu, trả hàng thanh toán một phần, thu nợ về sau và bàn giao tiền đã được chốt: tiền mặt; admin xác nhận phần đã thanh toán khi trả; hoàn phần đã trả và giảm phần chưa trả; hàng tốt nhập lại, hàng hỏng ghi hao hụt; ghi tiền đầu ca, thực đếm, chênh lệch và xác nhận bàn giao. Không để các nội dung này ở trạng thái chờ hỏi trong backlog.

Ngoài phạm vi: chuyển khoản hoặc thanh toán hỗn hợp; giữ tiền khách trả trước; thu hộ hoặc chuyển công nợ giữa điểm; hạn mức, lãi và phí nợ; trả hàng nhà cung cấp; trả hàng không có đơn nguồn; tự phân bổ thu nợ về hóa đơn cũ. Nợ từng điểm và tổng toàn hệ thống vẫn phải được tra cứu theo quyền.

Các mặc định kỹ thuật cần cấu hình khi triển khai gồm người chịu trách nhiệm quỹ từng điểm, quyền thu nợ và chi hoàn, người nhận bàn giao, mốc chuyển sổ cũ, số dư đầu và quy tắc khóa ca. Đây là cấu hình triển khai, không thay đổi quy tắc tiền và nợ đã thống nhất. Các kịch bản cần đối chiếu với sổ thực tế trước chạy thật được liệt kê tại mục 24.10.

## 25 Đối chiếu rủi ro và bằng chứng nghiệm thu

Mã R lấy từ báo cáo của tester trên bản 1.3. Mã FIX lấy từ bản đề xuất khắc phục. Cột cuối chỉ đến kịch bản trong kế hoạch này để tester dùng một kết quả cho các tình huống trùng nhau. Trạng thái triển khai và kết quả thực chạy được cập nhật tại [checklist kỹ thuật](PLAN_KY_THUAT_CRM_FLUTTER.md), [bảng nghiệm thu](docs/acceptance.md) và [tiến độ](docs/implementation-progress.md). Chỉ ghi nhận một rủi ro đã được kiểm chứng sau khi đủ xử lý trên phần mềm và kết quả thực chạy, hoặc biên bản chạy thử đối với rủi ro vận hành; thiết kế trong bảng này chưa tự chứng minh đã khắc phục xong.

| Mã | Hạng mục và quyết định áp dụng | Mục | Bằng chứng cần đạt |
|---|---|---|---|
| R-001 | Chốt ca theo chế độ đã lưu khi mở. Chạy kho độc lập và đóng quỹ trước khi bàn giao ở phần 2 | 1, 10, 24.11 | AC61 (FIX01). CN22, CN50 (FIX02) |
| R-002 | Biên bản lưu tình trạng giá lúc chốt. Báo cáo định giá đọc đúng phiên bản theo cost_as_of | 6, 11, 15, 16 | AC34, AC62 (FIX03) |
| R-003 | Trả điều chuyển theo chứng từ con. Lệnh nhận tại nguồn ghi giảm TRANSIT và tăng tồn nguồn nguyên tử | 8, 9, 15–17 | AC25, AC63 (FIX04), AC64 (FIX05) |
| R-004 | Giữ mô hình nợ cộng dồn. Admin phải chứng minh và chịu trách nhiệm về F/C, có hạn mức, phiên bản và báo cáo quyết định | 24.8, 24.9, 24.12 | CN37, CN38, CN39 (FIX11), CN64 và hồ sơ thực tế trong pilot |
| R-005 | Sổ tiền mặt có một sự kiện cho mỗi nguồn thực thu/chi. Sau sửa phải đối chiếu cả tiền nhận phải hoàn | 24.6, 24.8, 24.11 | CN30, CN48, CN52 (FIX12), CN60, CN61 |
| R-006 | Trạng thái thu lúc mua lấy từ bản chụp. Công nợ hiện tại và tình trạng sửa phiếu có nguồn đọc riêng | 24.3, 24.8, 24.9 | CN16, CN26, CN59 |
| R-007 | Loại khách, tài khoản, điểm, đơn và cấu phần phải khớp loại phiếu ở backend và cơ sở dữ liệu | 15, 24.3, 24.8 | CN02, CN28, CN57 (FIX06, FIX07) |
| R-008 | Kỳ chung có nhãn duy nhất, hai kỳ kề nhau hợp lệ. Giới hạn ca theo điểm và theo cặp điểm/kỳ | 10, 15, 16 | AC65 (FIX09, FIX10) |
| R-009 | Khi duyệt, hai khoản ghi sổ phải bằng từng phần đã xác minh, đồng thời khớp tổng giá trị trả | 24.8, 24.12 | CN40, CN41, CN58 (FIX08) |
| R-010 | Một hồ sơ đối soát dẫn từng bên qua xác nhận và liên kết cả chuỗi bù sai số | 8, 16, 19 | AC47, AC48, AC49 và quan sát hai người thao tác trong pilot |
| R-011 | Khóa theo điểm đã có ở bản 1.3. Bổ sung điều kiện sẵn sàng, khóa nghiệp vụ và thử hai điểm vào vận hành lệch ngày | 4, 15, 16 | AC55, AC67 (FIX15) |
| R-012 | Lô nhà cung cấp dùng ngày lịch thực nhận UTC+7 và lưu cấu hình tại lần nhận. OPENING dùng ngày hẹn riêng | 4, 6, 15, 21 | AC07, AC68 |
| R-013 | Mã hóa dữ liệu cục bộ, giới hạn quyền đọc offline, khóa nháp theo tài khoản và điểm, kiểm tra lại quyền khi nối mạng | 13, 18, 21 | AC18, AC30, AC69 (FIX13) |
| R-014 | Ước lượng lại phần 1 sau luồng nhập hai lô, bán FIFO và chốt kho | 19 | Biên bản trình diễn, số liệu thực hiện và ước lượng còn lại trước pilot |
| R-015 | Một hợp đồng bán và chốt ca, có ranh giới dữ liệu và điều kiện chạy thử riêng cho từng phần | 1, 19, 22, 24.10 | AC61 và biên bản nghiệm thu theo từng chế độ |
| R-016 | Xác định chuyển trạng thái cho thu, sửa, duyệt trả, chi đủ hoặc một phần, đếm quỹ và bàn giao tranh chấp | 24.5, 24.8, 24.11, 24.12 | CN23, CN24, CN43–CN45, CN50, CN51, CN56, CN62, CN63 |
| R-017 | Theo dõi từng điểm mở muộn, đóng muộn, nghỉ kỳ hoặc chưa vận hành. Kỳ cũ có thể chốt sau khi mở kỳ kế tiếp | 10, 11, 15 | AC57, AC58, AC66 |
| R-018 | Đồng hồ cố định cho kiểm thử hạn giá. Chủ động chạy lại job và đảo thứ tự các phiên bản | 6, 17, 20 | AC10 (FIX14), AC62, AC68 |
