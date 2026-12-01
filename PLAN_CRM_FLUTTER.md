# Kế hoạch lập trình CRM và Flutter cho 4 điểm bán trong chợ đầu mối

Kế hoạch triển khai CRM web và ứng dụng Flutter cho 4 điểm bán trong cùng một chợ đầu mối. Mục tiêu là theo dõi chính xác hàng từ lúc lên kế hoạch nhập, nhận theo lô, bán FIFO, điều chuyển giữa sạp đến kiểm kê và chốt ca; giá nhập được bổ sung sau khoảng 2 ngày.

Phạm vi nghiệp vụ đã được thống nhất trong trao đổi. Các lựa chọn về công nghệ, cấu hình ca, kiểu dữ liệu và thời gian dưới đây là phương án triển khai đề xuất cho MVP, chưa phải phần mềm đã được xây dựng. Phiên bản 1.3 ngày 02/12/2026. Phần 1 bao gồm vận hành kho và bán hàng; phần 2 tại mục 24 bổ sung thu tiền, công nợ cộng dồn theo khách và điểm bán, báo cáo theo kỳ ca và tổng hợp toàn hệ thống. Các sửa đổi về hàng tạm giữ, hủy và trả đơn, điều chuyển, gửi lại giao dịch, làm tròn tiền và tồn đầu kỳ tiếp tục áp dụng. Quy tắc vận hành đã chốt: nhập kg tịnh đã trừ bì; ca chiều tối đến sáng hôm sau mang nhãn ngày bắt đầu → ngày kết thúc; trả hàng nhà cung cấp chưa thuộc MVP. Phần 2 chỉ thu và hoàn bằng tiền mặt; có kiểm đếm và bàn giao quỹ. Khi khách trả hàng, admin xác nhận phần đã thanh toán để hoàn tiền và phần chưa thanh toán để giảm nợ, không tự phân bổ khoản thu nợ cộng dồn về từng đơn.

## 1 Phạm vi MVP

- CRM quản lý sản phẩm, nhà cung cấp, khách sỉ, 4 điểm bán, nhân viên và quyền truy cập.

- Lập trước phiếu nhập theo nhà cung cấp, điểm nhận, ngày nhập, sản phẩm, số kg và giá bán đề xuất. Giá nhập được để trống.

- Nhà cung cấp giao trực tiếp đến điểm bán. Nhân viên xác nhận đủ, thiếu hoặc thừa theo số cân thực tế.

- Mỗi sản phẩm trong mỗi lần nhận hàng từ nhà cung cấp tạo một lô mới.

- Bổ sung giá nhập cho từng lô sau khoảng 2 ngày, kể cả lô đã bán hết hoặc đã điều chuyển.

- Bán cho khách sỉ đã lưu và khách lẻ; nhập số kg và giá bán thực tế. Tự xuất lô cũ trước trong điểm bán đang làm.

- Một lượt bán phải lấy hai lô thì tạo hai dòng chi tiết trong cùng một đơn.

- Nhân viên được tra cứu danh mục và tồn ở cả 4 điểm bán; mặc định thao tác tại điểm được phân công.

- Điều chuyển hàng giữ nguyên mã lô. Điểm gửi xác nhận xuất, điểm nhận xác nhận thực nhận.

- Ghi nhận hao hụt, kiểm kê theo lô, đối soát chênh lệch và chốt ca.

- CRM thống kê số lượng bán, tồn kho, số đơn, nhập thực tế, hao hụt và điều chuyển.

- Chỉ chốt các giao dịch làm thay đổi tồn khi có mạng. Mất mạng được lưu đơn nháp trên thiết bị.

Phần 1 tập trung vận hành kho và bán hàng; thu tiền và công nợ khách hàng được triển khai ở phần 2 tại mục 24. Ngoài phạm vi hiện tại của cả hai phần: công nợ nhà cung cấp, quản lý chi phí và kế toán tổng hợp; kho trung tâm; trả hàng nhà cung cấp; hóa đơn điện tử; tích hợp cân, máy in hoặc xác nhận ngân hàng tự động; chương trình khuyến mại; chốt giao dịch khi mất mạng. Doanh thu đơn hàng phải tách khỏi tiền thực thu. Việc xuất bản ứng dụng lên các cửa hàng ứng dụng là hạng mục phát hành cần tài khoản và chứng thư tương ứng.

## 2 Khái niệm và nguyên tắc dữ liệu

| Khái niệm | Ý nghĩa |
|---|---|
| Sản phẩm | Mặt hàng chung trong hệ thống, ví dụ Su su loại 1 |
| Phiếu nhập dự kiến | Nhu cầu đặt hàng, chưa làm tăng tồn |
| Phiếu thực nhận | Một lần hàng từ nhà cung cấp được kiểm nhận |
| Lô hàng | Một sản phẩm trong một lần thực nhận từ nhà cung cấp |
| Tồn điểm bán | Số dư của một mã lô tại một điểm bán và trạng thái hàng |
| Hàng đang chuyển | Hàng đã xuất khỏi điểm gửi nhưng chưa được nhận hoặc xử lý hết |
| Kỳ ca toàn chợ | Cặp ngày dùng chung cho 4 điểm, ví dụ 02/12/2026 → 03/12/2026 |
| Ca làm tại điểm | Khoảng vận hành của một điểm thuộc kỳ ca chung, có người chịu trách nhiệm và giờ mở đóng thực tế |
| Sổ biến động kho | Các bút ghi số lượng tăng giảm, gắn với chứng từ nguồn |
| Chốt giá nhập | Xác nhận giá vốn của lô, độc lập với chốt ca và số lượng |

Một sản phẩm có thể có nhiều nhà cung cấp và nhiều lô. Một lô có thể hiện diện tại nhiều điểm bán sau điều chuyển; không đặt duy nhất điểm bán trong bản ghi lô để đại diện cho vị trí hiện tại.

Tồn được tính theo điểm bán, lô và trạng thái như hàng bán được hoặc hàng tạm giữ. Không xóa chứng từ đã ghi sổ hoặc sửa số dư trực tiếp. Mọi sửa sai phải có chứng từ điều chỉnh hoặc đảo giao dịch, người thực hiện và lý do.

Số kg được nhập trực tiếp là trọng lượng hàng tịnh đã trừ bao bì; MVP không nhập cân tổng hoặc tự tính trừ bì. Lưu số lượng với 3 chữ số thập phân, giá và tiền bằng kiểu thập phân chính xác. Tiền bán tính theo nhóm sản phẩm cùng giá mà khách xác nhận, làm tròn HALF_UP đến đồng rồi phân bổ xuống các dòng lô; không làm tròn độc lập từng lô làm đổi tổng tiền. Thời điểm máy chủ lưu UTC và hiển thị UTC+7.

Kỳ ca toàn chợ có ngày bắt đầu và ngày kết thúc kế tiếp, hiển thị đầy đủ như 02/12/2026 → 03/12/2026. Cả 4 điểm liên kết cùng một kỳ ca để tổng hợp; mỗi điểm lưu giờ mở và đóng thực tế riêng. Không quy đổi kỳ ca này thành chỉ ngày bắt đầu hoặc chỉ ngày kết thúc trên báo cáo.

## 3 Vai trò và phân quyền

| Chức năng | Chủ hoặc quản lý hệ thống | Trưởng điểm được cấp quyền | Nhân viên |
|---|---|---|---|
| Danh mục và phân công nhân viên | Toàn hệ thống | Xem trong quyền | Tra cứu cần thiết |
| Lập phiếu nhập dự kiến | Có | Nếu được cấp quyền | Xem phiếu của điểm |
| Xác nhận nhận hàng | Theo điểm được phân công | Tại điểm phụ trách | Tại điểm đang làm |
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

Quyền được kiểm tra trên máy chủ cho từng hành động và từng điểm bán, không chỉ ẩn nút trên giao diện. Một nhân viên có thể được phân công nhiều điểm nhưng phải chọn rõ điểm làm việc hiện tại. Mỗi thao tác lưu danh tính người thực hiện, tránh dùng chung tài khoản.

Tra cứu toàn chợ chỉ công khai nội bộ tên sản phẩm, lượng tồn theo điểm và thời điểm cập nhật. Không tự mở quyền xem giá nhập, lợi nhuận, danh sách khách, đơn của điểm khác hoặc thông tin nhà cung cấp.

## 4 Danh mục và cấu hình ban đầu

| Danh mục | Trường chính |
|---|---|
| Sản phẩm | Mã duy nhất, tên, nhóm, hình, đơn vị kg tịnh, trạng thái hoạt động |
| Nhà cung cấp | Mã, tên, điện thoại, địa chỉ, người liên hệ, ghi chú |
| Khách sỉ | Mã, tên, điện thoại, địa chỉ, ghi chú, lịch sử đơn |
| Điểm bán | Mã, tên, vị trí trong chợ, trạng thái, nhân viên được phân công |
| Người dùng | Tên, tài khoản, vai trò, điểm bán được phép, trạng thái |
| Lý do hao hụt và điều chỉnh | Hư hỏng, dập, mất nước, sai số cân, mất hàng, lý do khác |

Tách sản phẩm theo phẩm cấp nếu giá trị và cách bán khác nhau, ví dụ Su su loại 1 và Su su loại 2. Giá nhập thuộc lô; giá bán đề xuất được lưu từ phiếu nhập sang lô và có thể điều chỉnh theo điểm bán. Giá bán đã chốt của một đơn là bản chụp tại thời điểm giao dịch.

Khách lẻ có thể không tạo hồ sơ riêng. Khách sỉ phải chọn hồ sơ có sẵn hoặc tạo nhanh theo quyền. Cảnh báo khả năng trùng số điện thoại để kiểm tra trước khi tạo, không tự gộp khách. Danh mục đã phát sinh giao dịch chỉ được ngừng sử dụng, không xóa làm mất lịch sử.

### Nhập tồn đầu kỳ

Trước giao dịch vận hành đầu tiên, lập chứng từ OPENING theo điểm, sản phẩm, lô và trạng thái SELLABLE hoặc HOLD. Có thể tạo mã lô nội bộ cho hàng đang có. Nếu xác định được cùng một lô gốc đang ở nhiều điểm thì dùng chung mã lô với nhiều dòng số dư; nếu không đủ căn cứ thì giữ các lô đầu kỳ riêng, không tự gộp nguồn hàng.

Ghi ngày nhận gốc và nhà cung cấp khi biết; thông tin không biết được để trống và đánh dấu chưa xác định. fifo_at dùng ngày nhận gốc nếu có; nếu không, quản lý xác nhận một mốc ước tính không muộn hơn thời điểm nhập số dư đầu kỳ, mặc định chính mốc đầu kỳ. Lưu fifo_date_estimated và lý do; không trình bày mốc ước tính như ngày nhận thật. Mã lô và thứ tự FIFO không đổi khi điều chuyển.

Giá đầu kỳ có thể để trống, tiếp tục hiển thị Chờ giá và giá trị tồn hoặc giá vốn chưa đầy đủ. Cho phép đặt ngày hẹn có giá riêng. Chốt đầu kỳ ghi sự kiện tăng kho đúng một lần và phải có đối chiếu số cân; gửi lại không nhân đôi số dư. Sau khi bắt đầu bán hoặc chuyển, sửa sai đầu kỳ bằng chứng từ điều chỉnh liên kết, không nhập lại toàn bộ tồn hoặc sửa trực tiếp số dư.

## 5 Lập phiếu nhập và xác nhận thực nhận

Đề xuất một phiếu nhập dự kiến thuộc một nhà cung cấp và một điểm nhận, gồm nhiều sản phẩm. Nếu cùng nhà cung cấp giao nhiều điểm, lập các phiếu theo điểm; CRM hỗ trợ sao chép và xem tổng nhu cầu.

Mỗi dòng gồm sản phẩm, số kg dự kiến, ngày nhận dự kiến, giá nhập có thể để trống, giá bán đề xuất theo kg và ghi chú. Giá nhập trống là chưa biết, khác với giá bằng 0. Cho phép sao chép phiếu hôm trước.

Trạng thái phiếu dự kiến: Nháp, Đã gửi, Nhận một phần, Nhận đủ, Đóng thiếu hoặc Hủy. Lập và gửi phiếu không tăng tồn; phiếu đã phát sinh thực nhận không được hủy mất dấu giao dịch.

Quy trình nhận:

1. Nhân viên mở phiếu được giao đến điểm bán, xem dự kiến, đã nhận lũy kế và còn chờ.

2. Chọn Nhận đủ hoặc nhập số cân thực tế cho từng sản phẩm; có thể ghi chú, đính kèm ảnh.

3. Máy chủ kiểm tra quyền, ca đang mở và khả năng phiếu đã được xác nhận trước đó.

4. Ghi phiếu thực nhận, tạo lô và tăng tồn bằng số lượng thực tế đã xác nhận trong cùng giao dịch.

5. Cập nhật tiến độ phiếu dự kiến và cảnh báo chênh lệch.

Ví dụ dự kiến 100 kg, nhận 96 kg: tồn tăng 96 kg; 4 kg còn lại được tiếp tục chờ giao hoặc quản lý đóng thiếu. Không ghi 4 kg đó thành hao hụt của điểm bán. Nếu giao bổ sung lần sau, tạo một phiếu thực nhận và một lô mới.

Đối với hàng từ nhà cung cấp, người có quyền kiểm nhận có thể ghi số thực nhận thừa kèm lý do; quản lý nhận cảnh báo để đối soát. Không sửa ngược số dự kiến ban đầu để che chênh lệch. Lô được hình thành tại thời điểm xác nhận thực nhận, không theo ngày dự kiến.

## 6 Quản lý lô và giá nhập bổ sung sau 2 ngày

Mỗi lô lưu mã duy nhất, sản phẩm, loại nguồn, thông tin nguồn nhập, thời điểm nhận gốc nếu xác định được, thời điểm dùng cho FIFO, lượng nhập gốc, giá nhập, trạng thái giá và ngày dự kiến có giá. Lô SUPPLIER_RECEIPT liên kết dòng phiếu thực nhận; lô OPENING liên kết chứng từ tồn đầu kỳ, không bắt buộc có phiếu mua hay nhà cung cấp đã xác định. Ví dụ mã hiển thị SS-031226-001; khóa dữ liệu nội bộ độc lập với mã hiển thị.

Ngày dự kiến có giá mặc định bằng ngày nhận gốc cộng 2 ngày theo lịch, có thể cấu hình. Ngày này không thay đổi khi điều chuyển. Sau hạn chỉ nhắc quản lý, không khóa nhận hàng, bán hàng, điều chuyển hoặc chốt ca. Quy tắc cộng 2 ngày áp dụng cho nhập mới từ nhà cung cấp. Với lô tồn đầu kỳ chưa biết ngày nhận hoặc giá, quản lý đặt ngày hẹn bổ sung riêng; không tự dựng ngày nhập hoặc coi lô đã có giá.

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

## 7 Bán hàng và phân bổ FIFO

Nhân viên chọn điểm bán và ca đang làm, chọn khách sỉ hoặc Khách lẻ, chọn sản phẩm, nhập số kg và giá bán, xem các lô dự kiến rồi chốt đơn. Chốt đơn xác nhận xuất hàng bán; tình trạng ghi nhận đơn và tình trạng thu tiền được lưu riêng. Khi triển khai phần 2, chốt bán gồm bước nhập tiền thực nhận: khách lẻ phải thanh toán đủ đơn; khách sỉ có thể trả đủ, trả một phần hoặc chưa trả, phần thiếu ghi vào công nợ tại điểm bán. Đơn, xuất kho, khoản thu và phát sinh công nợ của lần mua phải nhất quán trong cùng giao dịch.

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

Nhận thừa: lưu số cân thực tế và phần chênh lệch theo phiếu, dòng lô, điểm nhận và vị trí giữ hàng. Chỉ ghi nhận lượng nhận không vượt lượng đang chuyển đã xác minh. Phần vượt là lượng quan sát chờ xác minh, được hiển thị riêng và chưa bán được; không tự cộng đồng thời vào số dư HOLD hoặc tổng hàng đã ghi sổ khi chưa xác định nguồn, để tránh đếm trùng. Nếu kiểm kê trong lúc chờ, biên bản phải chỉ rõ phần này và không tạo thêm điều chỉnh tăng độc lập cho cùng lượng.

Nếu điểm gửi thực sự gửi thêm và còn đủ tồn ghi sổ, quản lý xác nhận xuất bổ sung cùng lô rồi điểm nhận xác nhận nhận phần bổ sung. Nếu nguồn đã chốt ca và đã ghi chênh lệch kiểm kê cho chính lượng gửi thiếu chứng từ, phải xử lý bằng biên bản đối soát liên kết: bù hoặc phân loại lại phần điều chỉnh sai có căn cứ, xuất bổ sung và nhận bổ sung. Không chỉ yêu cầu xuất thêm từ một số dư nguồn đã về 0.

Ví dụ nguồn có 21 kg, thực gửi 21 nhưng ghi xuất 20; nguồn sau đó kiểm kê và điều chỉnh thiếu 1, đích ghi nhận 20 và khai thừa 1. Sau xác minh, biên bản liên kết ghi bù điều chỉnh sai +1 tại nguồn, xuất bổ sung −1 tại nguồn và +1 đang chuyển, rồi nhận −1 đang chuyển và +1 tại đích. Kết quả nguồn 0, đích 21, đang chuyển 0; điều chỉnh sai cũ được tham chiếu và phân loại lại rõ ràng. Toàn bộ các bước phụ thuộc ghi nguyên tử trong các ca hiện tại của điểm liên quan, có người đúng quyền xác nhận. Nếu một điểm đang kiểm kê hoặc chưa có ca mở, giữ trạng thái chờ xử lý; không sửa số dư xuyên ca đã khóa.

Mỗi phần chênh lệch có lượng đã xử lý và còn lại; chứng từ bù không vượt phần chưa được bù của chứng từ gốc. Chỉ hoàn tất phiếu khi hết hàng đang chuyển, hết lượng quan sát chờ xác minh và mọi chênh lệch đã đóng. Gửi lại đối soát không tạo thêm bút ghi.

Mã lô, nhà cung cấp, ngày nhập gốc và giá nhập được giữ nguyên. Sau điều chuyển một lô có nhiều số dư điểm bán. Giá bán đề xuất tại điểm nhận có thể được cấu hình theo quyền, không làm đổi giá vốn hoặc đơn đã bán.

Điều chuyển qua nửa đêm hoặc qua các kỳ ca là hợp lệ. Xuất thuộc ca tại điểm gửi; nhận thuộc ca tại điểm nhận; cả hai lưu business_period_id qua ca tương ứng. Xuất lúc 23:00 ngày 02/12 và nhận lúc 01:00 ngày 03/12 có thể cùng kỳ 02/12 → 03/12; nếu thực nhận ở kỳ tiếp theo thì giữ đúng hai kỳ khác nhau. Không yêu cầu hai điểm dùng cùng mã ca địa phương. Hàng đang chuyển không nằm trong tồn bán được hoặc số dư đã nhận tại đích.

## 9 Sổ kho và kiểm soát số lượng

Mọi biến động số lượng phải có loại sự kiện, điểm hoặc vị trí kho, mã lô, số lượng tăng giảm, chứng từ nguồn, người thực hiện, thời gian, ca và kỳ ca liên quan; OPENING trước vận hành có nguồn khởi tạo riêng. Các loại chính: nhập nhà cung cấp, bán gốc, đảo bán, khách trả hàng, điều chuyển đi, điều chuyển đến, trả điều chuyển, hao hụt tại điểm, hao hụt vận chuyển, điều chỉnh kiểm kê, bù sửa sai liên kết, chuyển SELLABLE ↔ HOLD và nhập số dư đầu kỳ.

Theo từng điểm bán và lô, phân biệt: tồn đã ghi sổ tại điểm; tồn bán được SELLABLE; tồn tạm giữ HOLD; và lượng thực đếm. Tồn đã ghi sổ tại điểm = SELLABLE + HOLD. Hàng quan sát chờ xác minh nguồn được liệt kê riêng, chưa thuộc số dư đã ghi sổ.

Tồn đã ghi sổ cuối = Tồn đã ghi sổ đầu + Nhận nhà cung cấp + Nhận điều chuyển + Toàn bộ hàng khách trả đã được kiểm nhận + Hoàn do đảo giao dịch hợp lệ − Xuất bán gốc − Xuất điều chuyển − Hao hụt thực tế ± Điều chỉnh kiểm kê và sửa sai đã duyệt.

Hàng khách trả đủ điều kiện bán làm tăng SELLABLE; hàng trả hỏng đã nhận để kiểm tra làm tăng HOLD. Ví dụ không còn hàng, nhận lại 2 kg hỏng để tạm giữ: tồn đã ghi sổ tại điểm là 2 kg, SELLABLE là 0, HOLD là 2. Nếu sau đó hủy 2 kg, hao hụt phải giảm HOLD đúng một lần.

Báo cáo đối soát kho dùng phát sinh gốc và sự kiện đảo riêng từ sổ kho. Không vừa loại xuất bán đã đảo khỏi lượng xuất gốc, vừa cộng hoàn do đảo lần nữa. Dashboard bán hàng có thể loại đơn đảo khỏi số bán và số đơn, nhưng không dùng cách lọc đó thay thế phép đối chiếu sổ kho.

Chuyển trạng thái SELLABLE ↔ HOLD là một chứng từ chuyển trạng thái hàng, gồm điểm, lô, trạng thái nguồn và đích, số kg, lý do và người xác nhận. Ghi giảm trạng thái nguồn và tăng trạng thái đích trong cùng giao dịch: tổng tồn tại điểm không đổi. Kiểm tra lượng đủ ở trạng thái nguồn, quyền tạm giữ hoặc giải tỏa, ca đang mở và mã yêu cầu chống trùng. Không sửa cột condition trực tiếp hoặc tự giải tỏa hàng chờ xác minh nguồn.

Chuyển trạng thái, trả hàng và hao hụt đều xuất hiện trong lịch sử lô. Chỉ SELLABLE được dùng cho FIFO bán hoặc xuất điều chuyển thông thường; HOLD phải được kiểm tra và giải tỏa trước, hoặc ghi hao hụt từ chính HOLD. Việc hủy hàng đã nhận trả không được hoàn rồi trừ lại nhiều lần khi gửi lặp.

Đang chuyển còn lại = Đã xuất chuyển − Đã nhận tại đích − Đã trả về nguồn và được xác nhận − Hao hụt vận chuyển đã ghi nhận.

Tổng hàng đã ghi sổ toàn hệ thống = SELLABLE và HOLD tại 4 điểm + Hàng đang chuyển đã ghi sổ. Tách riêng tồn bán được, tạm giữ, đang chuyển và lượng quan sát chờ xác minh; không đưa lượng chờ xác minh vào tổng ghi sổ lần hai. Chỉ gọi số cân kiểm kê là tồn thực đếm, vì có thể khác tồn ghi sổ.

Sổ kho là nguồn truy vết; bảng số dư phục vụ đọc nhanh phải được cập nhật trong cùng giao dịch với sổ kho. Có chức năng đối chiếu số dư với tổng phát sinh. Không cung cấp API sửa số dư tùy ý.

Vận hành thực tế cần nhãn hoặc khu vực tách lô. Kiểm kê chỉ theo tổng sản phẩm sẽ không đủ xác định phần thiếu thuộc lô nào. Nếu hàng bị trộn không còn nhận diện, lập biên bản và phân bổ chênh lệch có người duyệt; không âm thầm giả định FIFO vật lý luôn đúng.

## 10 Hao hụt kiểm kê và chốt ca

Mỗi điểm bán chỉ có một ca đang mở hoặc đang kiểm kê tại một thời điểm; nhiều nhân viên có thể giao dịch trong ca. Ca chiều tối đến sáng hôm sau thuộc một kỳ ca toàn chợ, ví dụ 02/12/2026 → 03/12/2026. business_periods lưu ngày bắt đầu, ngày kết thúc kế tiếp và mã kỳ; shifts của từng điểm tham chiếu cùng business_period_id, lưu người chịu trách nhiệm và giờ mở đóng thực tế.

Quản lý tạo hoặc chọn kỳ ca hiện hành chung; nhân viên chọn điểm và mở ca thuộc kỳ đó, không tự gõ một ngày kinh doanh riêng. Mọi nhận, bán, xuất nhận điều chuyển, trả hàng và điều chỉnh lấy kỳ ca từ ca đang mở trên máy chủ. Không lấy ngày lịch của thời điểm giao dịch để gán kỳ, không tự đổi kỳ lúc 00:00 hoặc khi đóng ca muộn. Kỳ của ca không được đổi sau khi có phát sinh; báo cáo hiển thị cặp ngày và giờ thực tế để nhận biết ca kéo dài.

Lọc một ca nghĩa là chọn cặp ngày, ví dụ ca 02/12 → 03/12, gồm cả giao dịch tối 02/12 và sáng 03/12 ở cả 4 điểm. Lọc nhiều ca chọn các cặp ngày liên tiếp. Tồn tại một thời điểm vẫn là truy vấn riêng theo as_of, không suy ra từ việc cộng các lần chốt ca khác giờ.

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

MVP chặn mở ca mới khi ca cũ chưa hoàn tất chốt kho và quỹ; cần phân quyền cho người trực có thể xử lý cuối ca. Khi bật phần 2, mốc kiểm kê đồng thời khóa giao dịch mới làm thay đổi tiền và nợ; bước đóng ca phải có kiểm đếm quỹ theo mục 24.11. Hoàn tất chốt không đồng nghĩa đã nhận hết bàn giao: bàn giao có trạng thái riêng, ca mới chỉ dùng phần tiền đã thực nhận hoặc nguồn cấp quỹ hợp lệ. Nếu hủy phiên kiểm kê để bán tiếp, số liệu nháp không được ghi kho và phiên kiểm kê sau phải lấy mốc mới.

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

Bảng nhập xuất tồn theo sản phẩm có tồn đầu, nhập nhà cung cấp, chuyển vào, xuất bán gốc, khách trả đã kiểm nhận, hoàn do đảo bán, chuyển ra, hao hụt, điều chỉnh và tồn cuối. Tách số dư SELLABLE và HOLD, mở xuống từng lô và chứng từ. Báo cáo kho không được lấy số bán đã loại đơn đảo từ dashboard rồi cộng hoàn đảo thêm một lần.

Tồn hiện tại lấy số dư mới nhất và hiển thị thời điểm cập nhật. Tồn lịch sử dùng sổ kho tới mốc as_of, không dùng số dư hôm nay cho quá khứ. Bảng nhập xuất tồn theo thời gian có cùng mốc đầu và cuối cho mọi phát sinh; bảng đối soát ca dùng giờ mở và chốt của chính ca đó. Các KPI bán, số đơn và doanh thu lọc theo business_period_id, không cắt đôi ca lúc nửa đêm. Ca hoặc điểm chưa chốt được ghi rõ Chưa chốt. Báo cáo nhiều kỳ hiển thị các nhãn cặp ngày được chọn.

Các báo cáo chi tiết: bán theo kỳ ca và điểm; bán theo sản phẩm và nhân viên; lịch sử mua khách sỉ; tồn theo lô và tuổi lô; nhận thiếu hoặc thừa; điều chuyển chờ nhận và lệch; hao hụt; biên bản ca; giá nhập chờ bổ sung. Có xuất dữ liệu CSV với cùng bộ lọc và kiểm soát quyền.

Các thống kê số lượng và số đơn hoạt động đầy đủ dù chưa có giá nhập. Lãi gộp chỉ hiển thị trong quyền xem giá vốn và phải kèm mức độ đầy đủ của giá nhập.

Khi triển khai phần 2, dashboard bổ sung tiền thu khi bán, tiền thu hồi công nợ, tổng tiền thực thu, tiền hoàn đã chi, khoản chờ hoàn, giảm nợ hàng trả, nợ phát sinh mới và nợ cuối kỳ; quỹ có bảng tiền đầu, thực đếm, chênh lệch và bàn giao. Biên bản đã chốt và chế độ xem phiếu thu sau đối soát được phân biệt rõ; sửa số liệu không đồng nghĩa có dòng tiền mới. Thu công nợ không làm tăng doanh thu hoặc số đơn. Công thức, phạm vi theo điểm và bộ lọc kỳ ca được định nghĩa tại mục 24.6.

Với tồn lịch sử toàn hệ thống, phải dùng cùng một mốc thời gian cho cả 4 điểm và vị trí đang chuyển; không cộng các biên bản ca chốt ở những giờ khác nhau rồi gọi đó là tồn tại một thời điểm. API phân biệt thống kê theo kỳ ca với truy vấn tồn tại mốc thời gian. Bảng đối soát ca dùng đúng khoảng mở và chốt của ca; bảng nhập xuất tồn theo thời gian dùng cùng mốc đầu cuối cho mọi phát sinh.

## 12 Màn hình CRM

| Màn hình | Chức năng chính |
|---|---|
| Dashboard | Số bán, tồn, số đơn, biểu đồ theo kỳ ca, cảnh báo và mở chi tiết |
| Sản phẩm | Danh sách, tìm kiếm, tạo sửa và ngừng sử dụng |
| Nhà cung cấp | Hồ sơ, lịch sử nhập, phiếu còn thiếu và lô chờ giá |
| Khách sỉ | Hồ sơ, lịch sử đơn, tổng lượng mua và doanh thu đơn |
| Điểm bán và nhân viên | Phân công, vai trò, ca hiện tại |
| Phiếu nhập dự kiến | Tạo, sao chép, gửi, xem tiến độ nhận |
| Phiếu thực nhận | Lịch sử nhận, lô tạo ra, chênh lệch và ảnh |
| Lô và tồn kho | SELLABLE, HOLD, đang chuyển, chờ xác minh; chuyển trạng thái và sổ phát sinh |
| Tồn đầu kỳ | Tạo lô đầu kỳ, nguồn chưa xác định, FIFO ước tính, số cân và ghi sổ |
| Lô chờ giá | Nhập giá sau 2 ngày, nhập nhiều dòng, lịch sử sửa giá |
| Đơn bán | Dòng sản phẩm theo lô, người bán, ca, sửa sai theo quyền |
| Điều chuyển | Xuất nhận, chênh lệch, đối soát liên kết kiểm kê và bù sai số |
| Hao hụt và điều chỉnh | Chứng từ, lý do, người duyệt |
| Kỳ ca và kiểm kê | Nhãn cặp ngày chung 4 điểm, ca từng điểm, kiểm kê và chốt |
| Báo cáo và nhật ký | Bộ lọc, xuất dữ liệu, truy vết thao tác |

CRM phải phân biệt rõ lượng dự kiến và thực nhận; tồn tại điểm và đang chuyển; giá trống và giá 0; ca mở và ca đã chốt. Không để một chỉ số tổng che các nhóm có trạng thái khác nhau.

## 13 Màn hình Flutter và thao tác khi mất mạng

Luồng chính: đăng nhập, chọn điểm được phân công, vào ca đang mở rồi thao tác nhận hàng, bán, điều chuyển hoặc kiểm kê. Giao diện hiển thị cố định tên điểm và ca để giảm thao tác nhầm.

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
| Thông báo trong ứng dụng | Phiếu mới, hàng đến, chênh lệch và kết quả chốt |

Màn hình bán mặc định chỉ dùng hàng tại điểm hiện tại. Tra cứu toàn chợ có thể thấy điểm khác còn hàng nhưng không được tự bán bằng tồn đó. Muốn mang hàng về bán phải hoàn tất xuất nhận điều chuyển.

Đề xuất mặc định một giá bán cho lượng sản phẩm đang nhập; cho phép bàn phím số kg tịnh đã trừ bì, hỗ trợ kg lẻ, hỗ trợ dấu phẩy hoặc dấu chấm theo quy ước hiển thị và kiểm tra giá trị rõ ràng. Trước chốt hiển thị tổng kg, tổng tiền và lô thực xuất.

Mất mạng: cho xem dữ liệu đã lưu kèm thời điểm, nhập và lưu nháp đơn; không ghi nhận thành công nhận hàng, bán, điều chuyển, hao hụt hoặc chốt ca. Khi kết nối lại, lấy dữ liệu mới và yêu cầu người dùng chốt; không tự biến mọi nháp thành đơn.

Nếu đã gửi lệnh nhưng bị mất phản hồi, ứng dụng tra cứu kết quả bằng mã yêu cầu cũ trước khi gửi lại. Nút bị vô hiệu trong lúc xử lý chỉ hỗ trợ trải nghiệm; chống trùng thực sự nằm ở backend. Nháp trên thiết bị gắn với người dùng và điểm bán, không lẫn khi đổi tài khoản.

## 14 Kiến trúc và tổ chức mã nguồn

Phương án đề xuất là một backend theo module, CRM web và Flutter dùng chung lớp nghiệp vụ. Không tách microservice trong MVP.

| Thành phần | Lựa chọn đề xuất |
|---|---|
| CRM | Laravel và Livewire |
| API | Laravel REST API có phiên bản v1 |
| Ứng dụng nhân viên | Flutter, tách giao diện, trạng thái và truy cập dữ liệu |
| Cơ sở dữ liệu | PostgreSQL |
| Xác thực | Phiên đăng nhập web; token thiết bị cho Flutter qua Sanctum |
| Lưu nháp và dữ liệu đọc gần nhất | SQLite trên thiết bị |
| Tệp ảnh | Kho tệp riêng, kiểm soát quyền truy cập |
| Việc nền | Nhắc lô chờ giá, cập nhật báo cáo giá vốn, xuất báo cáo |
| Cập nhật màn hình | Tải lại khi thao tác và làm mới định kỳ; có thời điểm dữ liệu |

Backend chia module Identity, Catalog, Purchasing, Inventory, Sales, Transfers, Shifts, Reporting và Audit; phần 2 bổ sung Payments, Cash và Receivables. Payments quản lý phiếu thu, sửa sai và nghĩa vụ hoàn; Cash quản lý sự kiện tiền mặt, phiên quỹ, kiểm đếm và bàn giao; Receivables là nơi duy nhất ghi sổ công nợ và cập nhật số dư khách tại điểm. Các module phối hợp bằng cùng giao dịch cơ sở dữ liệu khi chốt bán hàng, thu nợ hoặc duyệt trả hàng. Lớp Inventory là nơi duy nhất được ghi sổ kho và số dư. CRM gọi cùng dịch vụ nghiệp vụ với API Flutter, không viết hai phiên bản thuật toán FIFO.

Đề xuất một kho mã nguồn với thư mục backend, mobile và docs. Backend chứa cả CRM và API; mobile chứa ứng dụng Flutter. docs chứa đặc tả nghiệp vụ, sơ đồ dữ liệu, OpenAPI, quy tắc báo cáo và hướng dẫn triển khai. Đây là cấu trúc dự kiến, chưa có các thư mục triển khai được tạo trong workspace.

Flutter tổ chức theo tính năng; mỗi tính năng tách màn hình, trạng thái và repository gọi API hoặc đọc nháp cục bộ. Giữ token trong kho bảo mật của thiết bị. Flutter có thể phục vụ Android và iOS; chọn thiết bị chạy thử, quy trình ký và phát hành ở giai đoạn nền tảng.

## 15 Mô hình dữ liệu đề xuất

Các bảng đều có khóa nội bộ ổn định, thời điểm tạo và cập nhật. Chứng từ có mã hiển thị duy nhất, trạng thái và người thực hiện. Các trường dưới đây là các trường nghiệp vụ chính của phần 1 để phát triển ERD và migration. Bảng phiếu thu, tài khoản khách theo điểm và sổ công nợ của phần 2 được bổ sung tại mục 24.8.

| Bảng hoặc nhóm bảng | Trường và quan hệ chính |
|---|---|
| sites | code, name, location_note, active |
| users, roles, permissions, user_sites | Người dùng, quyền và phạm vi điểm bán |
| products | code, name, unit, category, image, active |
| suppliers | code, name, phone, address, contact |
| customers | code, name, phone, address, type |
| purchase_plans | supplier_id, site_id, expected_date, status, created_by |
| purchase_plan_lines | plan_id, product_id, planned_qty, proposed_sale_price, optional_expected_cost |
| goods_receipts | plan_id, site_id, received_at, shift_id, received_by, status |
| goods_receipt_lines | receipt_id, plan_line_id, product_id, accepted_qty, discrepancy_note |
| lots | lot_code, product_id, origin_type SUPPLIER_RECEIPT hoặc OPENING, supplier_id có thể trống cho OPENING, origin_receipt_line_id có thể trống, opening_source_ref, origin_received_at có thể trống, fifo_at, fifo_date_estimated, original_qty, cost_due_date, cost_status, current_cost_version_id |
| lot_cost_versions | lot_id, unit_cost, version, recorded_by, recorded_at, reason |
| lot_sale_price_suggestions | lot_id, site_id, suggested_price, effective_at, changed_by |
| stock_locations | Loại SITE hoặc TRANSIT; site_id hoặc transfer_id tương ứng |
| stock_balances | location_id, lot_id, condition, qty, version |
| stock_events | type, source_document_type, source_document_id, actor_id, posted_at, idempotency_key |
| stock_movements | event_id, line_no, location_id, lot_id, condition, qty_delta, shift_id, business_period_id; chỉ OPENING được không có ca |
| sales | site_id, shift_id, business_period_id, customer_id có thể trống, seller_id, status, posted_at, total_amount |
| sale_groups | sale_id, product_id, total_qty, unit_price, confirmed_amount, rounding_rule |
| sale_items | sale_id, sale_group_id, product_id, lot_id, qty, unit_price, exact_amount, line_amount, rounding_allocation |
| sale_corrections, sale_returns, sale_return_lines | Đơn và dòng gốc, loại sửa sai, lượng, allocated_return_amount, trạng thái SELLABLE hoặc HOLD, lý do, ca hiện tại, kết quả ghi sổ; lượng và tiền đã xử lý được kiểm tra theo dòng gốc |
| transfers | source_site_id, destination_site_id, status, created_by, dispatched_at |
| transfer_lines | transfer_id, lot_id, planned_qty, dispatched_qty |
| transfer_receipts, transfer_receipt_lines | Phiếu nhận từng đợt, dòng chuyển gốc, lượng nhận được ghi sổ, số cân khai báo, người nhận, ca nhận |
| transfer_discrepancies | transfer_line_id, receipt_line_id, declared_qty, unresolved_qty, observed_location, reason, status; lượng quan sát chưa xác minh tách ngoài số dư |
| transfer_resolutions, transfer_resolution_links | Chênh lệch gốc, lượng, loại xử lý, người xác nhận, liên kết xuất nhận bổ sung và điều chỉnh kiểm kê hoặc chứng từ bù; lưu lượng còn được bù |
| waste_documents, waste_lines | Điểm hoặc vị trí đang chuyển, lô, lượng, lý do, ca, ảnh, người ghi |
| business_periods | start_date, end_date kế tiếp, label cặp ngày, timezone; dùng chung 4 điểm |
| shifts | site_id, business_period_id, opened_at, closed_at, responsible_user_id, status |
| stock_counts, stock_count_lines | Ca, mốc số dư, lô, trạng thái hàng, lượng kỳ vọng, thực đếm, chênh lệch |
| inventory_adjustments, inventory_adjustment_lines | Biên bản nguồn, điểm, lô, trạng thái, lượng tăng giảm, lý do, người duyệt, correction_of_line_id nếu bù sửa sai |
| stock_condition_changes, stock_condition_change_lines | Điểm, ca, lô, trạng thái nguồn và đích, lượng, lý do, người xác nhận |
| opening_balances, opening_balance_lines | Điểm, mốc đầu kỳ, lô, nguồn đã biết hoặc chưa xác định, trạng thái, số kg tịnh, giá có thể trống, trạng thái chứng từ, người xác nhận |
| request_results | operation, request_key, payload_hash, actor_id, scope_reference, status, result_reference; duy nhất mã theo thao tác, giữ cùng thời gian lưu chứng từ |
| audit_logs, attachments | Chủ thể, hành động, giá trị trước sau, tham chiếu chứng từ và tệp |

Các cột số lượng sử dụng DECIMAL hoặc NUMERIC với 3 chữ số thập phân. Giá nhập có thể cần nhiều hơn số lẻ của giá bán để phân bổ chính xác; đề xuất 4 chữ số thập phân cho giá vốn đơn vị và quy tắc làm tròn riêng khi trình bày. Thành tiền bán lưu chính xác đến đồng VND. Thành tiền nhóm và phân bổ làm tròn xuống dòng lô phải dùng số thập phân hoặc phép tính số nguyên theo đơn vị nhỏ nhất, không tính bằng float. Lưu giá trị trước làm tròn và phần chênh lệch phân bổ để tổng tiền và các lần trả đối chiếu được.

Ràng buộc cần có:

- Duy nhất mã sản phẩm, mã điểm, mã lô và mã chứng từ trong hệ thống.

- Lô SUPPLIER_RECEIPT có duy nhất một dòng phiếu thực nhận gốc; lô OPENING có tham chiếu nguồn đầu kỳ và không bắt buộc có dòng nhập nhà cung cấp. Kiểm tra loại nguồn và tham chiếu tương ứng, chống tạo lại lô khi gửi lại.

- Duy nhất số dư theo location_id, lot_id và condition.

- Số dư không âm; số lượng chứng từ phải dương trước khi đổi sang chiều tăng hoặc giảm trong sổ. Đơn giá không âm; giá nhập chưa biết phải là null, không chuyển thành 0.

- Điểm gửi khác điểm nhận; sản phẩm của dòng phải khớp sản phẩm của lô.

- Nhận, trả hoặc xử lý điều chuyển không vượt lượng còn lại đã xác minh.

- Tổng lượng hoàn do trả và đảo không vượt lượng bán gốc theo từng dòng lô. Đơn đã có trả hoặc điều chỉnh số lượng đã ghi sổ không được đảo toàn bộ. Tổng tiền trả không vượt tiền đã phân bổ của dòng gốc; trả hết thì hoàn đúng phần tiền còn lại.

- Duy nhất một ca hoạt động hoặc đang kiểm kê tại một điểm. Ca và mọi giao dịch của ca tham chiếu kỳ ca chung có end_date bằng start_date cộng một ngày; không đổi kỳ sau khi có phát sinh.

- Duy nhất một kết quả cho một mã yêu cầu và loại thao tác.

- Tổng line_amount của các dòng lô thuộc một sale_group bằng confirmed_amount của nhóm; tổng nhóm bằng total_amount của đơn. Đổi cách chia lô không đổi tổng tiền nhóm.

- Chuyển SELLABLE ↔ HOLD có tổng qty_delta bằng 0 theo điểm và lô. Lượng quan sát chờ xác minh chưa được cộng vào stock_balances; khi ghi nhận chính thức phải giảm lượng chờ tương ứng.

- Chứng từ bù điều chỉnh liên kết dòng gốc, không bù vượt phần chưa bù. Hoàn tất điều chuyển yêu cầu đồng thời hết số dư TRANSIT và hết chênh lệch mở.

- OPENING chỉ được ghi trước khi điểm bắt đầu vận hành, dưới khóa khởi tạo điểm. Các giao dịch kho về sau bắt buộc có ca mở; sửa sai đầu kỳ sau vận hành đi qua điều chỉnh, không nhập lại OPENING.

- Không xóa tham chiếu danh mục hay chứng từ đã ghi sổ; dùng trạng thái ngừng hoạt động và chứng từ đảo.

Vị trí TRANSIT gắn với từng phiếu chuyển để truy vết hàng đang đi. Giao dịch xuất ghi một dòng giảm tại điểm gửi và một dòng tăng tại vị trí TRANSIT; nhận ghi giảm TRANSIT và tăng tại điểm nhận. Nhập nhà cung cấp và bán đi là luồng hàng ra vào hệ thống, không phải điều chuyển nội bộ. Khi bù sai số điều chuyển sau chốt ca, sự kiện đối soát chứa các tham chiếu điều chỉnh gốc và phát sinh mới; không sửa hoặc xóa lịch sử TRANSIT và ca cũ.

## 16 Hợp đồng API và xử lý lỗi

Đường dẫn dưới đây là hợp đồng dự kiến dưới tiền tố /api/v1. Thông tin quyền, trạng thái, số lượng và giá phải được kiểm tra lại trên máy chủ; không tin giá trị tồn hoặc quyền gửi từ ứng dụng. Khi triển khai phần 2, mở rộng cùng API chốt bán và bổ sung API thu tiền, công nợ tại mục 24.8; không triển khai hai luồng chốt bán độc lập.

| Nhóm | Endpoint chính |
|---|---|
| Đăng nhập | POST /auth/login, POST /auth/logout, GET /me |
| Điểm và quyền | GET /sites, GET /me/permissions |
| Kỳ ca chung | GET /business-periods; POST /business-periods; POST /business-periods/{id}/activate theo quyền quản lý |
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
| Xử lý lệch chuyển | GET /transfers/{id}/discrepancies; POST /transfers/{id}/resolutions kèm chứng từ gốc và các bên xác nhận; xử lý nguyên tử theo quyền |
| Hao hụt | POST /waste-documents; GET /waste-documents |
| Ca | POST /shifts/open với business_period_id được chọn chung; GET /shifts/current |
| Kiểm kê | POST /shifts/{id}/counts; PATCH /stock-counts/{id}; POST /stock-counts/{id}/submit; POST /shifts/{id}/close |
| Báo cáo | GET /reports/dashboard, /reports/sales, /reports/transfers theo kỳ ca; GET /reports/stock theo ca đối soát hoặc mốc as_of ghi rõ |
| Kết quả yêu cầu | GET /requests/{requestKey} trong phạm vi người dùng và quyền |

Lệnh ghi kho phải mang mã yêu cầu duy nhất, điểm bán hoặc chứng từ đích, phiên bản khi cần và dữ liệu nghiệp vụ. Máy chủ tự gắn người thực hiện, ca và business_period_id từ ca, không nhận ngày kỳ ca tùy ý trên từng đơn. Ngoại lệ OPENING chạy dưới khóa khởi tạo điểm trước vận hành, chưa gắn ca; mọi sửa sai về sau theo ca hiện tại.

Sau xác thực và kiểm tra quyền xem kết quả, dùng lại cùng mã và cùng nội dung thì trả kết quả cũ trước khi kiểm tra ca hoặc tồn hiện tại; cùng mã nhưng nội dung khác thì báo xung đột. Nếu chưa biết lệnh thành công hay chưa do mất mạng, ứng dụng truy vấn kết quả; không lập mã mới ngay.

Các mã trạng thái và lỗi nghiệp vụ cần thống nhất: INSUFFICIENT_STOCK, STOCK_CHANGED, SHIFT_NOT_OPEN, SHIFT_COUNTING, SHIFT_CLOSED, TRANSFER_ALREADY_RECEIVED, TRANSFER_QTY_EXCEEDED, PERMISSION_DENIED, REQUEST_KEY_CONFLICT, REQUEST_IN_PROGRESS, SALE_ALREADY_REVERSED, SALE_HAS_RETURNS và RETURN_QTY_EXCEEDED. Phần 2 bổ sung SETTLEMENT_PREVIEW_STALE, ACCOUNT_NOT_INITIALIZED, OPENING_ALREADY_POSTED, RETURN_RESOLUTION_CONFLICT, REFUND_AMOUNT_EXCEEDED, INSUFFICIENT_CASH và HANDOVER_ALREADY_CONSUMED. Giao diện dịch thành tiếng Việt, nêu rõ bước cần làm như tải lại tồn hoặc chọn ca.

Lỗi kiểm tra dữ liệu dùng HTTP 422; xung đột trạng thái dùng 409; chưa đăng nhập 401; thiếu quyền 403. Yêu cầu đang xử lý có thể trả HTTP 202 với REQUEST_IN_PROGRESS và mã để tra cứu. Danh sách có phân trang, tìm kiếm và sắp xếp ổn định. Báo cáo trả bộ lọc đã dùng, mốc thời gian dữ liệu và trạng thái đầy đủ của giá vốn. API báo cáo bán nhận business_period_id hoặc khoảng kỳ từ from_period đến to_period, trả cả start_date, end_date và nhãn cặp ngày. API tồn tại thời điểm dùng as_of có múi giờ; không diễn giải một ngày lịch đơn lẻ như toàn bộ ca qua đêm.

## 17 Giao dịch đồng thời và tính nhất quán

Thứ tự xử lý lệnh ghi phải ưu tiên kết quả đã ghi nhận: xác thực danh tính và quyền truy cập kết quả, kiểm tra định dạng cùng nội dung yêu cầu, rồi tra cứu mã yêu cầu. Nếu cùng mã và cùng nội dung đã thành công, trả đúng kết quả và chứng từ cũ ngay, kể cả ca đã đóng hoặc tồn đã thay đổi. Nếu cùng mã nhưng khác nội dung, báo REQUEST_KEY_CONFLICT. Không kiểm tra lại điều kiện ca hoặc tồn để từ chối một giao dịch đã thành công.

Chỉ đối với mã yêu cầu mới: chiếm mã bằng ràng buộc duy nhất, khóa ca hoặc điểm và tài nguyên tồn theo thứ tự thống nhất, kiểm tra trạng thái ca khi đang giữ khóa, đọc lại FIFO, kiểm tra lượng, ghi chứng từ và sổ kho, cập nhật số dư, lưu kết quả thành công rồi commit trong cùng giao dịch. Hai yêu cầu cùng mã đang chạy phải chờ hoặc trả REQUEST_IN_PROGRESS có thể tra cứu; không cho cùng thực thi. Nếu chưa ghi gì và giao dịch rollback, cho phép thử lại an toàn cùng mã; không lưu trạng thái thành công trước commit.

Ví dụ đơn đã ghi thành công nhưng điện thoại chưa nhận phản hồi, sau đó ca đóng: GET kết quả yêu cầu hoặc gửi lại cùng mã phải trả đơn cũ. Không trả SHIFT_CLOSED cho yêu cầu thành công đó và không tạo đơn ở ca mới. Lịch sử mã yêu cầu và liên kết chứng từ không hết hạn trong thời gian chứng từ còn được lưu.

Dùng khóa nhất quán theo điểm hoặc vị trí và sản phẩm, sau đó khóa các số dư liên quan. Tất cả nghiệp vụ thay đổi cùng loại tồn phải tuân theo cùng thứ tự khóa, gồm nhập, bán, điều chuyển, hao hụt và kiểm kê. Khi nhiều sản phẩm hoặc điểm cùng tham gia, sắp xếp khóa theo thứ tự cố định để giảm deadlock. Mọi lệnh số lượng và thao tác bắt đầu kiểm kê phải cùng khóa trạng thái ca hoặc điểm; kiểm tra ca trước khi lấy khóa tồn rồi bỏ khóa ca là không đủ. Hủy hoặc trả đơn còn khóa đơn và các dòng gốc; tất cả đường đi dùng cùng thứ tự khóa để giới hạn lượng đã hoàn được giữ đúng.

Không bỏ qua một lô đang bị khóa rồi bán lô mới hơn nếu điều đó phá quy tắc FIFO. Khi gặp deadlock hoặc xung đột tạm thời, retry có giới hạn với cùng mã yêu cầu; không nhân đôi chứng từ.

Xuất điều chuyển phải kiểm tra và trừ nguồn cùng lúc tăng đang chuyển. Nhận điều chuyển phải khóa lượng đang chuyển còn lại cùng lúc ghi tăng đích. Bán và chuyển cùng một lô tại nguồn phải cạnh tranh trên cùng cơ chế khóa.

Kiểm kê khóa quyền ghi số lượng tại điểm ở phía máy chủ, không chỉ khóa màn hình. Xác nhận đóng ca, điều chỉnh số dư và lưu biên bản khóa phải nguyên tử. Hệ thống không được hiển thị Chốt thành công nếu mới lưu một phần.

Thông báo và tính lại báo cáo nền chỉ phát sau khi giao dịch kho đã commit. Job có thể chạy lại an toàn và phải kiểm tra phiên bản giá để không ghi kết quả giá vốn cũ đè lên bản mới.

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

## 19 Lộ trình triển khai

Ước lượng sơ bộ cho phần 1 là 10 đến 14 tuần với một lập trình viên backend và CRM, một lập trình viên Flutter, người kiểm thử tham gia theo giai đoạn và một người vận hành cung cấp tình huống thực tế. Phạm vi này đã gồm điều chuyển và đối soát; thời gian thay đổi theo mức sửa giao diện, yêu cầu thiết bị và kết quả chạy thử.

| Giai đoạn | Thời lượng tham khảo | Đầu ra và điều kiện hoàn tất |
|---|---|---|
| 1 Đặc tả và giao diện | 1 tuần | Quy tắc thống nhất, sơ đồ dữ liệu, wireframe nhận bán chuyển chốt, ma trận quyền |
| 2 Nền tảng và danh mục | 1 đến 2 tuần | Backend, CRM, Flutter, đăng nhập, 4 điểm, danh mục, dữ liệu thử, CI |
| 3 Nhập hàng và sổ kho | 1 đến 2 tuần | Phiếu dự kiến, nhận nhiều đợt, lô, số dư, lịch sử kho, lô đầu kỳ có nguồn chưa xác định |
| 4 Bán và FIFO | 2 tuần | Đơn theo lô, giá bán, khách sỉ, nháp offline, khóa tồn, chống trùng |
| 5 Điều chuyển | 1 đến 2 tuần | Xuất, đang chuyển, nhận nhiều lần, xử lý lệch liên kết kiểm kê, giữ mã lô |
| 6 Giá nhập và cuối ca | 1 đến 2 tuần | Chờ giá 2 ngày, phiên bản giá, HOLD, kỳ ca cặp ngày, hao hụt, kiểm kê, khóa ca |
| 7 Báo cáo và kiểm thử tích hợp | 1 đến 2 tuần | KPI, báo cáo lịch sử, kiểm tra quyền, đồng thời, phục hồi lỗi |
| 8 Chạy thử và triển khai | 1 tuần hoặc theo kết quả thực tế | Chạy có kiểm soát ở 2 điểm để thử điều chuyển, rồi mở cả 4 điểm |

Có thể xây màn hình Flutter song song với CRM sau khi hợp đồng API của module ổn định; không chờ hoàn thành toàn bộ backend mới tích hợp.

Bản nghiệm thu đầu tiên phải chạy được: một sản phẩm, hai lần nhận tạo hai lô, bán một đơn dùng cả hai lô, chuyển phần còn lại sang điểm khác, xác nhận thực nhận, bổ sung giá nhập và chốt ca. Sau đó mới mở rộng danh mục và báo cáo.

Trước chuyển sang vận hành: kiểm kê tồn ban đầu theo điểm và lô, nhập số dư bằng chứng từ riêng, tạo khách sỉ và nhà cung cấp, phân công tài khoản, tạo kỳ ca cặp ngày dùng chung 4 điểm, xác nhận kg tịnh, hướng dẫn nhân viên nhận diện lô và cách xử lý mất mạng. Không nhập số dư bằng sửa trực tiếp bảng tồn.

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
| AC10 | Sửa lại giá đã chốt | Có lịch sử trước sau và lý do; job cũ không đè giá mới |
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
| AC34 | Chốt ca khi lô chưa có giá | Chốt được, giá vốn thể hiện chưa đầy đủ |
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
| AC48 | Đối soát liên điểm khi một điểm đang kiểm kê hoặc chưa có ca | Chờ xử lý, không ghi một phần hoặc sửa ca đã khóa |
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

Kiểm thử đơn vị tập trung vào phân bổ FIFO, công thức tồn, tính tiền và trạng thái. Kiểm thử tích hợp tập trung vào giao dịch kho, quyền, idempotency và khóa đồng thời. Kiểm thử đầu cuối chạy trên CRM và Flutter với người dùng của ít nhất hai điểm. Người vận hành nghiệm thu bằng số cân và chứng từ thật trong đợt chạy thử có kiểm soát.

## 21 Các mặc định cần cấu hình trước chạy thật

| Nội dung | Mặc định đề xuất |
|---|---|
| Quy mô | 4 điểm bán cùng chợ, hàng giao trực tiếp |
| Đơn vị | Kg tịnh đã trừ bì, 3 chữ số thập phân; không tính trừ bì trong MVP |
| Thời gian chờ giá | Ngày nhận gốc cộng 2 ngày theo lịch, có thể đổi |
| Ca | Một ca hoạt động mỗi điểm, nhiều nhân viên cùng tham gia |
| Kỳ ca | Chiều tối đến sáng hôm sau, nhãn 02/12 → 03/12; business_period_id chung 4 điểm, giờ mở đóng thực tế riêng |
| FIFO | Theo fifo_at: ngày nhận gốc với lô NCC hoặc mốc đầu kỳ được xác nhận; giữ nguyên khi điều chuyển |
| Giữ tồn cho nháp | Không giữ; kiểm tra lại khi ghi sổ |
| Giá bán | Đề xuất theo lô và điểm; người có quyền xác nhận giá bán thực tế |
| Giá nhập | Chỉ quản lý hoặc người được cấp riêng được xem và sửa |
| Chênh lệch kiểm kê | Trưởng điểm hoặc quản lý có quyền xác nhận |
| Nhận thừa điều chuyển | Không ghi tăng tồn bán được phần vượt trước xác minh |
| Tồn toàn chợ trên Flutter | Chỉ đọc, không tự dùng để xuất bán tại điểm khác |
| Mất mạng | Đọc dữ liệu lưu và lưu nháp đơn, chốt phải có mạng |
| Tồn ban đầu | Chứng từ OPENING; nguồn và ngày gốc có thể chưa xác định, FIFO ước tính phải được đánh dấu |
| Trả nhà cung cấp | Chưa thuộc MVP |
| Công nợ khách hàng | Phần 2: một số dư cộng dồn theo khách và điểm; CRM tổng hợp 4 điểm |
| Tiền đưa khi mua | Ưu tiên đơn hiện tại, phần dư trả nợ tại điểm, dư nữa trả lại khách |
| Báo cáo tiền | Tách doanh thu, thu khi bán, thu nợ, hoàn thực chi và giảm nợ hàng trả theo kỳ ca |
| Phương thức thu và hoàn | Tiền mặt trong giai đoạn này |
| Hàng khách trả | Hoàn phần đã trả, giảm phần còn nợ theo xác nhận admin; hàng tốt nhập lại, hàng hỏng hao hụt |
| Quỹ theo ca | Tiền đầu, tiền thực đếm, chênh lệch và bàn giao; người nhận xác nhận thực nhận |
| Bảo quản hàng theo lô | Có nhãn hoặc vị trí tách lô tại sạp |

Cần khảo sát lúc triển khai về số nhân viên và thiết bị đồng thời, giờ mở đóng thực tế từng điểm, độ chính xác cân, cách giữ hàng tách lô, người có quyền chốt ca, thiết bị chạy thử và dữ liệu tồn đầu kỳ. Quy tắc kg tịnh, kỳ ca mang cặp ngày và chưa làm trả nhà cung cấp đã được chốt; không coi các mục đó là câu hỏi còn mở.

## 22 Bộ đầu ra bàn giao cho lập trình và vận hành

1. Đặc tả nghiệp vụ với trạng thái chứng từ, công thức tồn và định nghĩa từng báo cáo.

2. Wireframe và thiết kế CRM, Flutter cho nhận, bán, chuyển, giá nhập và chốt ca; phần 2 bổ sung thu nợ, xử lý hàng trả, chi hoàn, kiểm đếm và bàn giao tiền.

3. ERD, migration, ràng buộc dữ liệu và dữ liệu mẫu đủ 4 điểm.

4. Hợp đồng OpenAPI gồm quyền, request, response, mã lỗi và quy tắc gửi lại.

5. Mã nguồn backend, CRM, Flutter cùng cấu hình môi trường và hướng dẫn chạy.

6. Bộ kiểm thử tự động cho nghiệp vụ trọng yếu và biên bản nghiệm thu thực tế.

7. Hướng dẫn triển khai, sao lưu, khôi phục, cập nhật và xử lý lỗi vận hành.

8. Hướng dẫn ngắn cho quản lý và nhân viên, gồm cách cân nhận, phân lô, nhận thiếu và mất mạng.

Điều kiện hoàn tất MVP: các luồng chính chạy trên CRM và Flutter; sổ kho đối chiếu đúng theo từng lô và điểm; không còn lỗi gây âm kho hoặc nhân đôi giao dịch; các ca nghiệm thu trọng yếu đạt; chạy thử được điều chuyển giữa hai điểm; hoàn tất kiểm kê số dư đầu và đào tạo trước khi mở cả 4 điểm.

## 23 Tài liệu kỹ thuật tham khảo

Các liên kết phục vụ triển khai công nghệ; quy tắc nghiệp vụ trong kế hoạch xuất phát từ yêu cầu vận hành đã trao đổi.

- [Laravel Starter Kits](https://laravel.com/starter-kits): lựa chọn nền tảng CRM với Livewire.

- [Laravel Sanctum](https://laravel.com/framework/docs/sanctum): xác thực ứng dụng di động và API.

- [Flutter offline first](https://docs.flutter.dev/app-architecture/design-patterns/offline-first): tách đọc dữ liệu lưu cục bộ và ghi dữ liệu trực tuyến.

- [PostgreSQL Explicit Locking](https://www.postgresql.org/docs/current/explicit-locking.html): khóa dữ liệu khi nhiều giao dịch cùng thay đổi tồn.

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
- Một hồ sơ và mã khách dùng chung toàn hệ thống. CRM tổng hợp lượng mua, giá trị mua, số đơn và nợ của khách trên cả 4 điểm.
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

### 24.4 Thu nợ không kèm mua hàng và sổ công nợ

Flutter và CRM có thao tác Thu nợ riêng. Người dùng chọn khách và điểm được phép, xem số dư hiện tại, nhập tiền nhận, xem tiền trả lại nếu đưa dư rồi xác nhận. Không tạo đơn bán để ghi khoản thu này; tồn kho, số đơn và doanh thu không đổi.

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

### 24.6 Báo cáo theo ca và đối soát sau sửa sai

Bộ lọc là kỳ ca hoặc khoảng kỳ ca, điểm hoặc toàn hệ thống, khách và người bán hoặc người thu khi phù hợp. Người bán và người thực thu có thể khác nhau. Giữ nhãn ca như 02/12/2026 → 03/12/2026.

Báo cáo có hai chế độ rõ ràng. Biên bản đã chốt dùng ảnh chụp và mốc dữ liệu tại lúc chốt, không bị viết lại. Chế độ sau đối soát dùng các phiên bản sửa được duyệt đến thời điểm xem, hiển thị as_of và liên kết điều chỉnh. Đây là bản tính lại có lịch sử, không sửa biên bản cũ.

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

Với báo cáo công nợ theo kỳ ca, lấy đầu kỳ, phát sinh và cuối kỳ trên cùng sổ ghi nhận và mốc dữ liệu để công thức đối chiếu đúng. Với tổng nợ tại một thời điểm toàn hệ thống, dùng chung một mốc thời gian cho cả bốn điểm. Người dùng không cộng các số dư chốt ở những giờ khác nhau rồi gọi đó là số dư tại cùng thời điểm.

### 24.7 Công nợ từng khách và các màn hình bổ sung

Hồ sơ khách trên CRM có các chỉ số tổng số đơn, tổng kg đã mua, giá trị mua gộp, giá trị trả hoặc điều chỉnh bán riêng, giá trị mua ròng, tiền đã thu và số dư nợ. Nhãn phải nói rõ chỉ số mua hoặc thu đang theo kỳ nào, còn nợ là hiện tại hay tại mốc lịch sử. Không suy nợ bằng tổng mua trừ tiền thu khi thiếu dữ liệu trước ngày đưa hệ thống vào sử dụng.

Bảng theo điểm hiển thị cùng khách tại từng điểm: giá trị mua, lượng mua, nợ đầu kỳ, nợ phát sinh, thu hồi nợ, giảm nợ hàng trả, điều chỉnh và nợ cuối kỳ. Tiền còn chờ hoàn và hàng trả chờ admin xử lý hiển thị riêng, không lấy để bù ngầm vào nợ. Dòng toàn hệ thống tổng hợp các điểm; mở mỗi điểm xem sổ phát sinh và chứng từ nguồn. Không có chức năng nhập sửa trực tiếp tổng nợ toàn hệ thống.

Danh sách Khách còn nợ lọc theo điểm hoặc toàn hệ thống, tìm theo mã, tên, điện thoại; sắp xếp theo số dư nợ. Khách có nợ tại nhiều điểm được hiển thị một lần trong danh sách toàn hệ thống, kèm chi tiết từng điểm, không nhân số khách theo số tài khoản điểm.

| Giao diện | Chức năng bổ sung |
|---|---|
| CRM Dashboard | Doanh thu, thu lúc bán, thu nợ, thực thu, hoàn thực chi, nợ phát sinh, giảm nợ hàng trả và nợ cuối |
| CRM Hồ sơ khách | Tổng lượng mua, giá trị mua, số đơn, nợ toàn hệ thống và chi tiết từng điểm |
| CRM Khách còn nợ | Tìm kiếm, lọc, sắp xếp, mở sổ công nợ |
| CRM Phiếu thu | Thu kèm mua hoặc thu độc lập, cấu phần, người thu, điểm và kỳ ca |
| CRM Sổ công nợ | Tăng giảm, số dư trước sau, nguồn chứng từ, điều chỉnh và lịch sử |
| CRM Nợ đầu kỳ | Nhập và đối chiếu số dư sổ cũ theo khách và điểm |
| Flutter Bán và thu tiền | Nợ tại điểm, tiền đơn, tiền khách đưa, phân bổ, tiền thừa và nợ sau |
| Flutter Thu nợ | Chọn khách, xem số dư tại điểm, nhập tiền và xác nhận |
| Flutter Hồ sơ khách tại điểm | Lịch sử mua và nợ trong quyền; không tự mở số dư điểm khác |
| CRM Xử lý hàng trả | Xác minh phần đã thanh toán, duyệt giảm nợ và nghĩa vụ hoàn tiền; theo dõi còn chờ |
| Flutter Chi hoàn | Khoản đã duyệt tại điểm, số còn phải trả, xác nhận chi thực tế và chứng từ |
| Flutter và CRM Chốt ca | Tiền đầu, thu chi, dự kiến, thực đếm, chênh lệch, người giao nhận và trạng thái bàn giao |

Nhân viên không chỉnh số dư bằng cách ghi đè con số. Người có quyền điều chỉnh phải nhập chứng từ tăng giảm, lý do và nguồn đối chiếu; lịch sử giữ được cả giá trị cũ và ảnh hưởng của điều chỉnh.

### 24.8 Dữ liệu API và giao dịch nhất quán

Dùng cùng backend, dữ liệu khách và điểm của phần 1. Bảng số dư là dữ liệu đọc nhanh và phải đối chiếu được với sổ phát sinh; không có API đặt số dư tùy ý mà thiếu chứng từ. Không tạo bảng phân bổ các khoản thu nợ cộng dồn vào đơn cũ.

| Bảng hoặc dữ liệu | Trường và quy tắc chính |
|---|---|
| customer_site_accounts | customer_id, site_id, balance, version, initialization_status NOT_INITIALIZED hoặc READY, initialized_at, cutover_batch_id; duy nhất một cặp khách và điểm |
| receivable_entries | account_id, type, signed_amount, source_type, source_id, actor_id, shift_id, business_period_id, posted_at, sequence, reversal_of_id; phát sinh đã ghi sổ bất biến |
| payment_receipts | code, kind CHECKOUT hoặc DEBT_COLLECTION, method CASH, customer_id có thể trống cho khách lẻ, site_id, shift_id, business_period_id, sale_id nếu có, amount_tendered, change_amount, retained_amount, received_at, posted_by, posted_at, status, version |
| receipt_components | receipt_id, kind CURRENT_SALE hoặc DEBT_COLLECTION, amount; không gán thu nợ vào các đơn cũ |
| sale_settlement_snapshots | sale_id, receipt_id nếu có, customer_site_account_id với giao dịch khách sỉ kể cả thu đủ, paid_at_checkout, debt_added_at_checkout; bản chụp lịch sử bất biến |
| settlement_corrections | source_id, source_version, previous_correction_id, origin_period_id, posting_period_id, chênh có dấu theo cấu phần, khách trước và sau, lý do, evidence_ref, approver_id, posted_at; có phiên bản có hiệu lực, không sửa gốc |
| correction_refund_sources | correction_id, receipt_id, amount; phần tiền thực nhận được chuyển phân loại thành phải hoàn, giữ số lịch sử sau chi, khác số dư nghĩa vụ còn chờ |
| opening_receivables | account_id, cutover_batch_id, cutoff_at, opening_amount kể cả 0, source_note, status, posted_by; chỉ một lần khởi tạo tài khoản |
| receivable_adjustments | account_id, signed_amount, reason, source_reference, approver_id, shift_id, posting_period_id; không dùng thay phiếu thu hoặc phiếu hoàn |
| return_financial_resolutions | return_or_void_id, sale_id, customer_id nếu có, site_id, return_value, confirmed_paid_amount, confirmed_unpaid_amount, refund_amount, debt_cancel_amount, account_version, source_versions, evidence_note, approver_id, approved_at, posting_period_id, status; lưu xác nhận thủ công, không suy ra trạng thái nợ từng đơn |
| refund_obligations | source_type RETURN hoặc CORRECTION, source_id, sale_id nếu có, khách hoặc người nhận, site_id, approved_amount, paid_amount, remaining_amount, version, status; duy nhất theo quyết định nguồn, không phải số dư trả trước của khách |
| refund_payouts | obligation_id, payout_intent_id duy nhất, amount, method CASH, recipient_reference, cashier_id, cash_session_id, shift_id, business_period_id, paid_at, status; mỗi lần chi có nguồn |
| cash_sessions | site_id, shift_id duy nhất, responsible_user_id, opening_amount, opening_source_id, state OPEN hoặc COUNTING hoặc CLOSED, version; bàn giao có trạng thái riêng |
| cash_events | cash_session_id, event_type, signed_amount, source_type, source_id, event_at, actor_id; nhận ròng tiền thừa, chi hoàn, cấp hoặc nộp quỹ thực tế; nguồn duy nhất |
| cash_counts | cash_session_id, cutoff_sequence, expected_amount, counted_amount, difference, denominations nếu có, reason, approver_id, counted_at; bản chốt giữ nguyên |
| cash_handovers | source_session_id, destination_type, recipient_id, amount_sent, amount_accepted, disputed_amount, custody_holder_id, status, accepted_at, opening_consumed_by; cùng nguồn không nhận hoặc dùng mở ca hai lần |

cash_events giữ bản gốc bất biến. Tổng quỹ sau sửa được tính từ sự kiện nguồn và chênh lệch dữ liệu có hiệu lực tham chiếu chính nguồn đó, không cộng cả bản đầy đủ mới lẫn chênh lệch. Phiên bản có hiệu lực của phiếu thu và bảng cash_events phải đối chiếu được nhưng không ghi cùng một dòng tiền hai lần. Một sửa sai dữ liệu phiếu có thể thay số nguồn được tính trong quỹ đang mở, hoặc giải thích quỹ đã chốt; nó không tự sinh dòng CASH_IN/CASH_OUT ở ca sửa. Chi hoàn thật luôn là một sự kiện riêng. Đối với bàn giao cuối ca, nguồn là số tiền đã đếm; không tạo thêm chi giữa ca cũ sau khi chốt rồi trừ tiền hai lần.

Các loại receivable_entries tối thiểu: OPENING, SALE_CREDIT, DEBT_COLLECTION, RETURN_DEBT_CANCEL, ADJUSTMENT và REVERSAL. SALE_CREDIT tăng phần thiếu của đơn, DEBT_COLLECTION giảm khoản thực thu cho nợ đã có, RETURN_DEBT_CANCEL giảm phần chưa trả do trả hàng được admin duyệt. CURRENT_SALE không giảm nợ lần nữa vì sổ không ghi tăng toàn bộ đơn. Sửa nhầm khách dùng cặp phát sinh có nguồn chung, không sửa account_id của phát sinh cũ.

Tiền là số nguyên đồng VND hoặc NUMERIC tương đương, không dùng float. Khoản thu, phân bổ, nghĩa vụ hoàn và chi thực tế không âm; chênh lệch sửa sai, biến động sổ và sai lệch đếm có dấu. Số dư nợ không âm; tiền chi không vượt nghĩa vụ còn lại hoặc số quỹ khả dụng.

Ràng buộc tại lần thu gốc: amount_tendered = change_amount + retained_amount; retained_amount = CURRENT_SALE + DEBT_COLLECTION. Với phiếu sau sửa phân loại có tiền phải hoàn: retained_amount_effective = CURRENT_SALE_effective + DEBT_COLLECTION_effective + correction_refund_source_amount. Số đã chi hoàn không bị trừ thêm vào nguồn lịch sử này mà được theo dõi qua payout. Giá trị đơn tại lúc mua = paid_at_checkout + debt_added_at_checkout; giữ nguyên bản chụp và lưu sửa sai riêng.

Ràng buộc trả hàng: refund_amount + debt_cancel_amount = return_value cần xử lý; tổng xử lý không vượt giá trị đã nhận trả hợp lệ; tổng payout không vượt nghĩa vụ được duyệt. Kiểm tra cả phiên bản đơn, phiếu trả, quyết định trước và tài khoản để chặn sửa thu hoặc trả hàng song song làm quá giới hạn. Khi một chứng từ đã có hoàn tiền hoặc giảm nợ liên quan, sửa sai phải đối soát cả chuỗi đó; không đảo đơn giản rồi để chi hoàn thành khoản không có nguồn.

| API dự kiến dưới /api/v1 | Chức năng |
|---|---|
| POST /sales/preview | Nợ tại điểm, account_version, phiên bản dữ liệu kho, hai cấu phần thu, tiền thừa và nợ sau dự kiến |
| POST /sales | Mở rộng chốt bán để ghi đơn, kho, phiếu thu nếu có, quỹ và nợ trong cùng giao dịch |
| GET /customers/{id}/receivables | Số dư tại các điểm được phép; tổng toàn hệ thống theo quyền, kèm trạng thái đã khởi tạo |
| GET /customers/{id}/receivable-ledger | Phát sinh, nguồn và số dư theo site_id, kỳ ca hoặc mốc thời gian |
| GET /reports/customer-debts | Danh sách khách còn nợ, theo điểm hoặc tổng; không bù ngầm tiền chờ hoàn |
| POST /debt-collections/preview | Bản tính và phiên bản tài khoản để xác nhận thu nợ độc lập |
| POST /debt-collections | Ghi phiếu thu, quỹ và giảm số dư tại điểm, không tạo đơn bán |
| GET /payment-receipts | Phiếu gốc, phiên bản sau sửa, cấu phần, điểm, người thu, kỳ ca |
| POST /payment-receipts/{id}/corrections | Sửa sai có quyền admin, lý do, phiên bản và chứng từ liên kết |
| POST /payment-receipts/{id}/customer-corrections | Sửa chọn nhầm khách cho phiếu thu nợ độc lập cùng điểm, khóa hai tài khoản, không nhận tiền lần hai |
| POST /opening-receivables | Xác nhận nợ sổ cũ kể cả 0, ràng buộc khởi tạo duy nhất |
| POST /receivable-adjustments | Điều chỉnh tăng giảm có phê duyệt và căn cứ |
| POST /sales/{id}/returns hoặc /void | Mở rộng nghiệp vụ phần 1 để tạo hồ sơ tài chính chờ duyệt cùng chứng từ kho, không tự chi tiền |
| POST /return-resolutions/{id}/preview | Admin nhập xác nhận phần đã trả và còn nợ, xem kiểm tra giới hạn, số dư và phiên bản |
| POST /return-resolutions/{id}/approve | Giảm nợ và lập nghĩa vụ hoàn nguyên tử theo bản được admin xác nhận |
| POST /refund-obligations/{id}/payouts | Chi thực tế, giữ mã lần chi ổn định qua gửi lại, kiểm tra số còn phải hoàn và quỹ |
| POST /shifts/open | Mở rộng mở ca với xác nhận tiền đầu và nguồn, không mở thêm ca hoặc quỹ song song |
| POST /cash-sessions/{id}/fund-movements | Cấp hoặc nộp quỹ thực tế, người giao nhận, nguồn và đích |
| POST /shifts/{id}/counts và /shifts/{id}/close | Dùng chung thao tác khóa và chốt ca kho; bổ sung kiểm đếm tiền, lý do lệch và duyệt |
| POST /cash-handovers và /cash-handovers/{id}/accept | Lập và nhận bàn giao thực tế, không sửa giao dịch ca đã chốt |
| GET /reports/collections | Thu đơn, thu nợ, phiên bản đối soát, hoàn đã chi và điều chỉnh theo kỳ |
| GET /reports/cash-shifts | Quỹ đầu cuối, thực đếm, chênh lệch và tình trạng bàn giao |
| GET /reports/customer-overview | Tổng mua, kg, số đơn, nợ và khoản chờ xử lý của khách, chi tiết từng điểm |

Các API mở, kiểm kê và khóa ca mở rộng đúng endpoint phần 1. Bổ sung PATCH /cash-counts/{id} và POST /cash-counts/{id}/submit để ghi số thực đếm và gửi duyệt; POST /shifts/{id}/close chỉ thành công khi cả kiểm kê kho và kiểm đếm quỹ đã hợp lệ.

Mọi thao tác ghi kiểm tra quyền và mã yêu cầu đã thành công trước điều kiện phiên bản hoặc ca. Gửi lại sau mất phản hồi hoặc sau đóng ca trả chứng từ đã tạo cho người có quyền, không ghi thêm. Với yêu cầu mới, khóa theo thứ tự thống nhất: ca và phiên quỹ, tài khoản theo khóa ổn định, chứng từ nguồn theo khóa ổn định, rồi tồn theo vị trí và lô. Luồng phần 1 cũng phải theo cùng quy ước khi bật phần 2.

Bán, thu nợ, duyệt giảm nợ và sửa phiếu cùng khóa tài khoản khách tại điểm; so sánh account_version và kết quả xem trước. Trả SETTLEMENT_PREVIEW_STALE trước mọi ghi sổ khi có thay đổi cần xác nhận lại. Tài khoản chưa READY trả ACCOUNT_NOT_INITIALIZED. Lỗi giới hạn trả, hoàn vượt số còn lại hoặc ca đang khóa không được tạo kết quả một phần.

Thu tiền phải ghi đồng thời phiếu, cấu phần, quỹ và phát sinh nợ; duyệt trả phải ghi đồng thời quyết định, giảm nợ và nghĩa vụ hoàn. Chi hoàn là giao dịch tiếp theo, khóa nghĩa vụ, payout_intent và quỹ; chỉ ghi khi người chi xác nhận đã giao tiền. Mỗi lần chi có một payout_intent_id được tạo trước bước xác nhận và dùng lại sau mất phản hồi để không sinh lần chi khác khi thử lại.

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
| Quản lý hệ thống | Xem toàn bộ khách, tổng mua và nợ 4 điểm; cấp quyền, nhập nợ đầu, duyệt sửa sai và quyết định tài chính hàng trả |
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

Triển khai sau khi dữ liệu khách chung, đơn bán, cơ chế khóa kho, mã yêu cầu chống trùng và kỳ ca của phần 1 ổn định. Ước lượng 10 đến 14 tuần ở mục 19 áp dụng phần 1; phần 2 cần ước lượng riêng theo phạm vi đã chốt gồm tiền mặt, xử lý hàng trả, kiểm đếm và bàn giao; không mặc định đã nằm trong thời lượng đó.

| Bước | Đầu ra cần đạt |
|---|---|
| 1 Chốt hợp đồng dữ liệu | Mã khách chung, tài khoản theo điểm, mốc nợ đầu, công thức và trạng thái |
| 2 Sổ nợ và thu độc lập | Nhập nợ đầu, lịch sử, phiếu thu, khóa số dư và chống trùng |
| 3 Thu khi bán | Ưu tiên đơn hiện tại, phần thiếu ghi nợ, phần dư trả nợ rồi trả lại khách |
| 4 Hàng trả và sửa sai | Admin xác minh phần đã trả; giảm nợ, nghĩa vụ hoàn, chi hoàn và sửa thu nhầm khách |
| 5 Quỹ tiền mặt | Tiền đầu, cấp hoặc nộp quỹ, đếm cuối, chênh lệch và xác nhận bàn giao |
| 6 CRM Flutter và báo cáo | Hồ sơ khách, bán thu, thu độc lập, trả hàng, hoàn tiền, ca; phân biệt tiền thu gốc, sau sửa và dòng tiền thực tế |
| 7 Kiểm thử và chạy thử | Đối chiếu sổ thật, thử trả thiếu hoặc dư, hoàn một phần, trả sau thu nợ, nhập đầu, giao dịch đồng thời, khóa ca và lỗi mạng |

Các tình huống dưới đây bổ sung cho AC01 đến AC60 của phần 1; đây là tiêu chí cần kiểm thử khi xây dựng phần mềm, chưa phải kết quả đã chạy.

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
| CN44 | Chi hoàn 100.000đ rồi 150.000đ, gửi lại yêu cầu hoặc thử chi vượt | Tổng chi 250.000đ, nghĩa vụ còn 0đ; gửi lại cùng lần chi trả kết quả cũ, chặn vượt |
| CN45 | Chi hoàn khi ca đang kiểm kê, đã đóng hoặc quỹ không đủ | Không ghi chi thành công; giữ khoản chờ, xử lý ở ca mở có đủ tiền |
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

Điều kiện nghiệm thu phần 2: tất cả số dư theo khách và điểm khớp sổ phát sinh; tổng khách toàn hệ thống khớp các điểm; tiền thực giữ lại khớp các cấu phần và nguồn phải hoàn sau sửa; doanh thu không tăng khi thu nợ; hoàn đã chi khớp quỹ và nghĩa vụ còn lại; kiểm đếm và bàn giao không nhân đôi tiền; giao dịch đồng thời hoặc gửi lại không sai số dư. Bộ CN01–CN56 phải được triển khai kiểm thử, cùng các AC phần 1 bị ảnh hưởng. Chạy thử khách ở ít nhất hai điểm, có trả hàng sau thu nợ, có chênh lệch quỹ và có bàn giao qua ca; đối chiếu số liệu theo cùng kỳ ca.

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
