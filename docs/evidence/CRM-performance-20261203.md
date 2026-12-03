# Tối ưu hiệu suất CRM ngày 03/12/2026

- Kiểm tra tài khoản, quyền và phân công điểm bằng một truy vấn MySQL mỗi lần gọi `Access::allows()`. Giao diện dùng chung quyền vừa đọc để dựng điều hướng và bộ lọc. Các thao tác nghiệp vụ vẫn kiểm tra quyền hiện hành tại thời điểm thực hiện.
- Báo cáo kho chỉ tải kỳ, khách hàng và người bán khi hiển thị các bộ lọc đó. Dashboard gom phép tính lượng hàng thừa đã xử lý theo mã chênh lệch, giữ nguyên phạm vi điểm và mốc báo cáo.

## Đo trước và sau

Chạy cùng luồng GET qua HTTP kernel Laravel, với PHP 8.4 và MySQL 9.6 trên máy thử. Dùng tài khoản quản lý có bốn điểm được phân công, bộ quyền chuẩn và dữ liệu thử tối thiểu. Mỗi trang có một lượt làm nóng và 11 lượt đo trả HTTP 200. Thời gian là trung vị xử lý phía máy chủ và đã bao gồm truy vấn SQL. Bản trước lấy từ snapshot nghiệm thu B19.

| Cấu hình | Trang | Số truy vấn trước → sau | Thời gian trước → sau (ms) |
|---|---|---:|---:|
| Kho | Danh mục sản phẩm | 26 → 15 | 21,04 → 18,27 |
| Kho | Dashboard | 474 → 76 | 139,16 → 51,64 |
| Kho | Báo cáo tồn kho | 413 → 63 | 117,39 → 48,69 |
| Kho | Thông báo | 36 → 24 | 21,60 → 21,89 |
| Đầy đủ | Danh mục sản phẩm | 246 → 18 | 75,93 → 19,22 |
| Đầy đủ | Dashboard | 914 → 82 | 230,21 → 63,80 |
| Đầy đủ | Báo cáo tồn kho | 633 → 66 | 144,39 → 85,56 |
| Đầy đủ | Thông báo | 256 → 27 | 79,93 → 63,23 |
| Đầy đủ | Báo cáo công nợ | 886 → 145 | 208,26 → 89,78 |

## Kiểm thử hồi quy

- 44 ca đăng nhập, phân quyền, offline grant và thông báo đạt trên cấu hình kho.
- 21 ca báo cáo kho đạt trên mỗi cấu hình. Các ca mới kiểm tra số truy vấn theo chênh lệch, số liệu trước và sau bù, bộ lọc ẩn, lịch sử điểm ngừng hoạt động và việc thu hồi quyền giữa hai lượt render.
- 124 ca báo cáo tài chính, sửa giao dịch và xử lý đồng thời đạt trên cấu hình đầy đủ. Có ca xác nhận thao tác bị từ chối khi quyền đã bị thu hồi trong lúc chờ khóa MySQL.
- 6 ca Chromium đạt, gồm đăng nhập, quản trị danh mục, thông báo, dashboard trên máy tính và máy tính bảng, báo cáo và CSV.
- PHPStan trên các lớp đã sửa và Pint trên các file PHP đã sửa đều đạt.

## Phản hồi khi chuyển màn

Menu đánh dấu mục đang mở ngay khi Livewire bắt đầu chuyển trang. Dashboard hiển thị giao diện và khung tải trước, rồi tự lấy số liệu báo cáo bằng yêu cầu Livewire tiếp theo.

Với cùng bộ dữ liệu thử, GET đầu tiên của dashboard giảm từ 51,64 xuống 14,77 ms trên cấu hình kho và từ 63,80 xuống 16,21 ms trên cấu hình đầy đủ. Số truy vấn ở GET đầu giảm từ 76 xuống 13 và từ 82 xuống 16 tương ứng. Các số này đo thời gian trả giao diện đầu tiên. Truy vấn số liệu diễn ra ở yêu cầu thứ hai.

Chromium với độ trễ mạng giả lập 1.200 ms xác nhận dấu hiệu trên mục Sản phẩm và Tổng quan xuất hiện khi URL cũ còn mở và phản hồi trang đích chưa về. Khung dashboard hiển thị trước phần báo cáo. Cả 7 ca Chromium và 26 ca hồi quy đăng nhập, phân quyền và lọc báo cáo kho đều đạt.
