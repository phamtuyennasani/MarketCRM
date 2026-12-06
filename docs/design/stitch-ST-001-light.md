# ST-001 — Dashboard toàn chợ — bản Sáng

Nguồn chuẩn: [Stitch đã được KH duyệt](https://stitch.google.com/projects/12100456644064816762).

Đọc trực tiếp frame `CRM Admin · Dashboard toàn chợ`, node `node_8221554280129981611`, tài liệu nguồn `screens/crm-dashboard/CrmDashboard.html`, ngày 07/12/2026. Đây là thông số trích từ DOM đang render trong Stitch, không phải thiết kế dựng lại hoặc suy từ một dashboard khác.

## Bố cục và thông số gốc

Frame 1280 × 1024. Sidebar rộng 256 px, padding 16 px; topbar cao 64 px, padding ngang 24 px. Main padding 24 px, khoảng cách giữa các vùng 16 px.

| Vùng | x | y | Rộng | Cao |
|---|---:|---:|---:|---:|
| Main | 256 | 64 | 1024 | 960 |
| Tiêu đề, mốc dữ liệu và hai nút | 280 | 88 | 976 | 70 |
| Bộ lọc cục bộ | 280 | 174 | 976 | 65,333 |
| Năm chỉ số | 280 | 255,333 | 976 | 91,333 |
| Hoạt động sạp và việc cần xử lý | 280 | 362,667 | 976 | 436,667 |
| Sản lượng và tồn theo mặt hàng | 280 | 815,333 | 976 | 154,667 |

Số lẻ phản ánh kết quả `getBoundingClientRect()` trong browser ở lần đối chiếu. Chiều cao nội dung phụ thuộc dữ liệu và độ dài nhãn; cần fixture tương đương khi nghiệm thu hình thức.

- Năm KPI, đúng thứ tự: doanh thu bán ròng, thực thu bán hàng, phát sinh nợ mới, thu nợ khách sỉ, cấn nợ do trả hàng. Mỗi ô padding 12 px, bo 16 px; khoảng cách 12 px.
- Overview lưới 12 cột, tỷ lệ 7/5, gap 16 px. Bảng 4 sạp/trang: sạp/người phụ trách, trạng thái, doanh thu, thực thu, tồn SELLABLE. Footer có khoảng hiển thị và Trước/Sau.
- Bốn đầu việc: thiếu giá vốn/quá hạn, kiểm kê kho và kiểm quỹ chờ duyệt, tồn HOLD, hoàn trả hàng chưa chi.
- Mặt hàng: 4 cột, ảnh 48 × 48 px bo 8 px, tên, lượng bán và tồn. Header có tổng toàn bộ phạm vi, không cộng riêng 4 thẻ xem trước.
- Bộ lọc nằm trên trang: sạp, kỳ, ngày chốt dữ liệu. Topbar chỉ có phạm vi quyền, đồng bộ và Xuất CSV.

## Typography và màu

| Vai trò | Font | Size / line-height | Weight |
|---|---|---|---:|
| H1 | Plus Jakarta Sans | 24 / 30 px, tracking −0,2 px | 700 |
| H2 | Plus Jakarta Sans | 20 / 26 px, tracking −0,1 px | 700 |
| Tên sản phẩm/sạp | Be Vietnam Pro | 15 / 20 px | 600 |
| Nội dung phụ | Be Vietnam Pro | 13 / 18 px | 400 |
| Nhãn control/KPI | Be Vietnam Pro | 12 / 16 px, tracking 0,2 px | 600 |
| Số KPI | Source Code Pro | 18 / 24 px | 600 |
| Số trong bảng | Source Code Pro | 14 / 20 px | 600 |
| Mốc dữ liệu | Source Code Pro | 12 / 16 px | 500 |

Icon: Material Symbols Outlined, weight 400; sidebar và nút 15 px, brand 18 px, mũi tên đầu việc 24 px.

| Token | Giá trị |
|---|---|
| Primary / primary container | `#254B36` / `#3D634C` |
| Secondary / container / chữ trên container | `#4B6456` / `#CDE9D7` / `#516A5C` |
| Tertiary | `#69361D` |
| Surface / nền card / surface low | `#F9FAF6` / `#FFFFFF` / `#F3F4F0` |
| Chữ / chữ phụ / viền | `#1A1C1A` / `#414843` / `#C1C8C1` |
| Success container / chữ | `#DCFCE7` / `#14532D` |
| Warning container / chữ | `#FEF3C7` / `#78350F` |
| Error / container | `#BA1A1A` / `#FFDAD6` |

Bo góc 8/12/16/20 px theo control và vùng; card Dashboard dùng 16 px. Cảnh báo đỏ/vàng dùng container opacity 40%.

## Ranh giới nghiệm thu

Bản Sáng được thực hiện trước theo yêu cầu mới nhất. Tài liệu trích mẫu này **không phải biên bản nghiệm thu hoàn thành**; chỉ tick theme khi đã đối chiếu Vue với dữ liệu/trạng thái tương đương và kiểm chức năng. Dòng cặp ST-001 vẫn chưa tick cho đến khi đủ cả Sáng và Tối theo [checklist](../../DANH_SACH_MAN_HINH_CRM_STITCH.md).

Số liệu mẫu trên Stitch không được đưa thành số liệu vận hành. Dùng snapshot Laravel theo quyền; tách số liệu tài chính/kho tại cutoff và trạng thái ca/duyệt hiện tại. Các màn đích chưa hoàn thiện được báo rõ khi chọn, tiếp tục thực hiện tuần tự theo checklist.
