# Phạm vi thời gian trên Dashboard

Rà soát theo KH ngày 07/12/2026. Giao diện đang được viết lại trước khi nối backend. Dữ liệu hiện tại là fixture để review; việc đổi nhãn/bộ lọc không chứng minh số liệu vận hành đã được tổng hợp.

## Kết quả rà soát

Các box vẫn cần thiết, nhưng nhãn “kỳ” của mẫu cũ không còn phù hợp với bộ lọc **Sạp + Từ ngày–Đến ngày ca**. Không áp một cách cộng dồn cho cả doanh thu, số dư và hàng đợi công việc.

| Nhóm | Ý nghĩa và phạm vi |
|---|---|
| Doanh thu ròng, thực thu, lãi gộp | Phát sinh trong khoảng ngày ca đã chọn; lãi gộp giữ trạng thái thiếu giá vốn khi chưa đủ căn cứ |
| Sản lượng bán, nợ mới, cấn nợ trả hàng, chi hoàn | Phát sinh trong cùng khoảng; không coi cấn nợ là tiền thực thu |
| Dư nợ phải thu, tồn kho, còn phải hoàn | Số dư tại mốc cuối khoảng, không cộng số dư từng ca |
| Biểu đồ xu hướng doanh thu | Khoảng Tuần/Tháng/Quý riêng, toàn hệ thống và từng sạp; độc lập với bộ lọc Dashboard |
| Doanh thu theo sạp | Cùng bộ lọc ngày ca với các box phát sinh |
| Biến động dư nợ | Ngày ca đang xem: dư nợ đầu ca + nợ mới − thu nợ − cấn trả = dư nợ cuối ca; xem tổng hợp hoặc bảng từng sạp |
| Tiến độ chốt ca | Đúng ngày ca đang xem và sạp đã chọn; khoảng nhiều ngày lấy ngày cuối và ghi rõ ngày, không cộng số ca nhiều ngày |
| Phiên quỹ | Phiên tại mốc cuối, không cộng số dư các phiên; chưa có kiểm quỹ ghi sổ vẫn hiển thị — |
| Sản lượng và tồn theo mặt hàng | Sản lượng trong khoảng, tồn tại mốc cuối; hai chỉ tiêu ghi rõ ý nghĩa khác nhau |
| Nhập NCC và hao hụt | Phát sinh trong khoảng |
| Việc cần xử lý hiện tại | Trạng thái vận hành mới nhất, có nhãn không phụ thuộc khoảng ngày báo cáo; không biến hàng đợi quá khứ thành lệnh xử lý hiện tại |

**Cấu phần thực thu:** có Tổng hợp/Theo sạp, dùng cùng khoảng ngày ca và Sạp. Bảng gồm thu lúc bán, thu nợ, tổng thực thu, chi hoàn và dòng tổng cộng. Tổng thực thu luôn bằng thu bán + thu nợ; chi hoàn là dòng chi riêng, không giảm số tổng thu hoặc bị xem là cấn nợ. Một trong hai box Thực thu/Dư nợ mở bảng thì mỗi box chiếm một hàng full width, tránh kéo giãn box cạnh bên. Thiếu ngày hoặc sạp trong phạm vi fixture phải báo chưa đủ dữ liệu, không lấy tổng một phần thay toàn khoảng.

## Bộ lọc Dashboard và phạm vi riêng của biểu đồ

Dashboard chỉ giữ **Sạp** và **Khoảng ngày ca** cho các box thống kê. Bỏ dropdown ca bị trùng và ba badge cạnh H1 theo yêu cầu KH.

**KH chốt tiếp:** biểu đồ xu hướng có ba khoảng cố định riêng, không phụ thuộc Sạp hoặc khoảng ngày bên trên. Tuần xem 7 ngày ca, Tháng một tháng gần nhất, Quý ba tháng gần nhất (tổng hợp theo tuần). Mốc cuối lấy từ nguồn biểu đồ; fixture hiện tại đến 04/12/2026. Bấm chế độ chỉ đổi biểu đồ, không sửa `dateRange` Dashboard; thay lịch/Sạp không đổi biểu đồ. Caption ghi rõ toàn hệ thống và khoảng biểu đồ. Quy tắc ca qua đêm theo [ngày bắt đầu ca](crm-business-day.md).

Biểu đồ có một line **Tổng hệ thống** và một line cho **từng sạp**. Tổng tại mỗi điểm bằng tổng các sạp cùng ngày/nhóm tuần; dùng cùng bucket thời gian, màu sạp nhất quán khi đổi chế độ. Đường tổng đậm hơn, có chú giải và tooltip tên sạp/ngày/giá trị. Không vẽ nhiều vùng tô chồng lên nhau che các line.

Bấm chú giải ẩn/hiện từng đường; giữ lựa chọn khi đổi Tuần/Tháng/Quý. Ẩn Tổng hệ thống chỉ ẩn đường, không tính lại tổng theo các sạp còn hiện. Trục tung co theo các đường đang hiện.

## Tiến độ chốt ca ngày đang xem

Tiêu đề ghi **Tiến độ chốt ca ngày dd/MM/yyyy**. Khi chọn một ngày, lấy đúng snapshot ca của ngày đó; chọn khoảng thì dùng ngày cuối và ghi “Ngày cuối khoảng đang xem”. Cùng bộ lọc Sạp cho số đã chốt, số phải vận hành, thanh trạng thái và danh sách tên. Sạp nghỉ ca ở nhóm riêng, ngoài mẫu số; toàn bộ nghỉ thì không hiển thị 0% gây hiểu nhầm. Thiếu dữ liệu đúng ngày/sạp thì báo chưa có dữ liệu, không lấy bản gần nhất thay thế. Fixture hiện có hai ngày 03/12 và 04/12/2026, chưa truy vấn trạng thái từ backend.

## Giai đoạn nối backend

**KH chốt tiếp — biến động dư nợ theo ngày và theo sạp:** box dùng đúng ngày ca đang xem, chọn khoảng nhiều ngày thì dùng ngày cuối và ghi rõ ngày. Các nhãn đổi thành “Dư nợ đầu ca” và “Dư nợ cuối ca”. Chế độ **Tổng hợp / Theo sạp** chuyển giữa sơ đồ đối soát và bảng từng sạp gồm năm cột đầu ca/nợ mới/thu nợ/cấn trả/cuối ca, có tổng cộng theo cùng phạm vi. Bộ lọc Sạp của Dashboard giới hạn cả hai chế độ; tổng từng cột phải bằng số ở chế độ Tổng hợp. Các số 0 thực có vẫn hiển thị, ngày/sạp thiếu dữ liệu báo chưa có dữ liệu, không lấy ngày gần nhất thay thế. Dòng bán gốc/trả hàng/doanh thu ròng thuộc cùng ngày/sạp, không dùng số của khoảng ngày chung.

Các số/card/table còn là nội dung minh họa từ thiết kế. Backend phải cung cấp cùng scope/filter cho toàn Dashboard, tổng theo khoảng và snapshot số dư thực tế cuối ca; chưa có dữ liệu tại mốc phải trả unavailable, không suy ra bằng phép nhân hoặc tự giả định giờ kết thúc ca. Timestamp kiểm kê/quỹ, người giữ tiền và hàng đợi hiện tại cần nguồn riêng rõ ràng.

Không suy mốc cuối thành `23:59:59` ngày bắt đầu hoặc tự đặt giờ sáng hôm sau. Laravel xác định mốc từ kỳ/ca và dữ liệu hợp lệ. Lịch sử, quyền và timestamp gốc không thay đổi trong lượt sửa UI này.
