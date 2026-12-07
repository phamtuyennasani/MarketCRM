# Phạm vi thời gian trên Dashboard

Rà soát theo KH ngày 07/12/2026. Giao diện đang được viết lại trước khi nối backend. Dữ liệu hiện tại là fixture để review; việc đổi nhãn/bộ lọc không chứng minh số liệu vận hành đã được tổng hợp.

## Kết quả rà soát

Các box vẫn cần thiết, nhưng nhãn “kỳ” của mẫu cũ không còn phù hợp với bộ lọc **Sạp + Từ ngày–Đến ngày ca**. Không áp một cách cộng dồn cho cả doanh thu, số dư và hàng đợi công việc.

| Nhóm | Ý nghĩa và phạm vi |
|---|---|
| Doanh thu ròng, thực thu, lãi gộp | Phát sinh trong khoảng ngày ca đã chọn; lãi gộp giữ trạng thái thiếu giá vốn khi chưa đủ căn cứ |
| Sản lượng bán, nợ mới, cấn nợ trả hàng, chi hoàn | Phát sinh trong cùng khoảng; không coi cấn nợ là tiền thực thu |
| Dư nợ phải thu, tồn kho, còn phải hoàn | Số dư tại mốc cuối khoảng, không cộng số dư từng ca |
| Biểu đồ và doanh thu theo sạp | Cùng bộ lọc ngày ca với các box phát sinh |
| Biến động dư nợ | Dư nợ đầu khoảng + nợ mới − thu nợ − cấn trả = dư nợ cuối khoảng |
| Tiến độ chốt ca | Ca cuối khoảng đang xem; không lấy tổng số ca nhiều ngày chia cho số sạp |
| Phiên quỹ | Phiên tại mốc cuối, không cộng số dư các phiên; chưa có kiểm quỹ ghi sổ vẫn hiển thị — |
| Sản lượng và tồn theo mặt hàng | Sản lượng trong khoảng, tồn tại mốc cuối; hai chỉ tiêu ghi rõ ý nghĩa khác nhau |
| Nhập NCC và hao hụt | Phát sinh trong khoảng |
| Việc cần xử lý hiện tại | Trạng thái vận hành mới nhất, có nhãn không phụ thuộc khoảng ngày báo cáo; không biến hàng đợi quá khứ thành lệnh xử lý hiện tại |

## Một nguồn bộ lọc

Dashboard chỉ giữ **Sạp** và **Khoảng ngày ca**. Bỏ dropdown ca bị trùng và ba badge cạnh H1 theo yêu cầu KH. Nút **Tuần/Tháng/Quý** là lối chọn nhanh cùng bộ lọc ngày của Dashboard, kết thúc tại ngày cuối đang chọn; không duy trì một khoảng ngày riêng cho biểu đồ. Khoảng tùy chọn có thể không khớp ba nút này.

Tuần chọn 7 ngày ca; Tháng chọn một tháng gần nhất; Quý chọn ba tháng gần nhất và biểu đồ tổng hợp theo tuần để nhãn dễ đọc. Thay khoảng bằng lịch cũng cập nhật caption và phạm vi dữ liệu biểu đồ. Quy tắc ca qua đêm theo [ngày bắt đầu ca](crm-business-day.md).

## Giai đoạn nối backend

Các số/card/table còn là nội dung minh họa từ thiết kế. Backend phải cung cấp cùng scope/filter cho toàn Dashboard, tổng theo khoảng và snapshot số dư thực tế cuối ca; chưa có dữ liệu tại mốc phải trả unavailable, không suy ra bằng phép nhân hoặc tự giả định giờ kết thúc ca. Timestamp kiểm kê/quỹ, người giữ tiền và hàng đợi hiện tại cần nguồn riêng rõ ràng.

Không suy mốc cuối thành `23:59:59` ngày bắt đầu hoặc tự đặt giờ sáng hôm sau. Laravel xác định mốc từ kỳ/ca và dữ liệu hợp lệ. Lịch sử, quyền và timestamp gốc không thay đổi trong lượt sửa UI này.
