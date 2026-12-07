# Ngày ca làm việc

KH chốt ngày 07/12/2026: **ca từ chiều hôm nay đến sáng hôm sau thuộc ngày hôm nay**. Tên ca dùng ngày bắt đầu của kỳ ca chung.

| Thời gian làm việc thực tế | Ngày ca hiển thị |
|---|---|
| 16:00 ngày 07/12/2026 đến sáng 08/12/2026 | Ca ngày 07/12/2026 |
| Chiều 08/12/2026 đến sáng 09/12/2026 | Ca ngày 08/12/2026 |
| Giao dịch sáng 08/12 trong ca bắt đầu chiều 07/12 | Thuộc ca ngày 07/12/2026 |

Quy tắc này thay yêu cầu cũ bắt buộc dùng cặp ngày `07/12 → 08/12` làm nhãn chính. Thiết kế Stitch/bằng chứng cũ có cặp ngày được giữ làm lịch sử; giao diện triển khai áp dụng quyết định mới của KH.

## Hiển thị và bộ lọc

- Biểu đồ theo ca: trục ngang `28/11`, `29/11`, `30/11`, `01/12`…; tooltip ghi “Ca ngày …”. Mỗi điểm gồm đầy đủ hoạt động chiều/tối và sáng hôm sau của chính ca đó.
- Tiêu đề và bảng: “Ca ngày 07/12/2026”; ngày ca là `business_period.start_date`, dùng cùng kỳ chung ở các sạp tham gia.
- Dashboard dùng hai bộ lọc **Sạp** và **Khoảng ngày ca**. Bỏ dropdown chọn một ca vì trùng với khoảng ngày; chọn cùng một ngày ở hai đầu để xem một ca.
- Khoảng **Từ ngày – Đến ngày** của báo cáo theo ca lọc ngày ca, bao gồm hai đầu. Chọn 07/12–07/12 gồm cả sáng 08/12 thuộc ca 07/12, không cắt dữ liệu tại 00:00 ngày 08/12.
- Chi tiết ca vẫn hiển thị giờ mở/đóng thực tế, đầy đủ ngày và múi giờ `Asia/Ho_Chi_Minh`. Thời điểm giao dịch và mốc tồn `as_of` vẫn giữ ngày giờ lịch thực tế.
- Số lượng ca, ngày ca và kỳ vận hành vẫn là các thông tin riêng. Không đổi `business_period_id`, trạng thái hoặc số liệu chỉ để sửa nhãn.

## Ranh giới triển khai

`16:00` là giờ trong ví dụ KH, chưa phải quy tắc tự động cắt ngày chung cho mọi sạp. Không tự đặt giờ “sáng hôm sau”, không suy ngày ca từ `created_at` hoặc công thức “trước 16h thì trừ một ngày”. Ca lấy ngày bắt đầu từ kỳ đã được chọn trên máy chủ; giờ mở/đóng thực tế không tự đổi ngày ca khi qua nửa đêm hoặc chốt muộn.

Giai đoạn hiện tại chỉ code giao diện với dữ liệu minh họa. Backend/API/database chưa thay đổi hoặc nối thêm. Khi tích hợp phải đối chiếu ngày ca với kỳ/ca server, giữ timestamp gốc, ca khóa và số liệu lịch sử. Không migrate hoặc phân loại lại chứng từ cũ trong hạng mục giao diện.

## Kiểm tra khi tích hợp

- [x] Chốt quy tắc, nhãn và ý nghĩa bộ lọc theo ngày bắt đầu ca.
- [x] Cập nhật nhãn minh họa Dashboard, trục biểu đồ, tooltip, thông báo và bỏ bộ chọn ca trùng lặp.
- [ ] Kiểm API với giao dịch chiều 07/12 và sáng 08/12 cùng ca ngày 07/12; qua tháng/năm, chốt muộn và nhiều sạp.
- [ ] Kiểm báo cáo chọn một/nhiều ngày ca, giữ toàn bộ giao dịch của kỳ và mốc tồn riêng.

Hai checkbox cuối thuộc đợt nối backend sau này; không dùng số liệu minh họa frontend làm bằng chứng nghiệm thu API.
