# ST-006 Sáng — Khách sỉ & Công nợ

Nguồn KH duyệt: [Stitch](https://stitch.google.com/projects/12100456644064816762), node `node_9931807622039103933`, “CRM Admin · Khách sỉ & Công nợ”; đối chiếu DOM và browser ngày 07/12/2026 ở 1280×1024. Frame Tối `node_14989520545081171886` chưa triển khai/QA. Tài liệu này ghi mẫu nguồn và giới hạn backend; chưa chứng nhận cả cặp 100%.

## Chữ và cấu trúc nguồn

- H1: **Khách sỉ & Công nợ theo Sạp**.
- Mô tả: “Theo dõi hồ sơ công nợ tổng hợp và chi tiết phát sinh mua, thu khi mua, thu nợ, cấn trừ trả hàng, điều chỉnh theo từng sạp. (Thu nợ thực hiện tại POS sạp).”
- CTA: icon `person_add`, **Thêm khách sỉ**. Đích hồ sơ/form là **ST-019**, không thêm form CRUD khác vào ST-006.
- KPI: **Tổng dư nợ toàn chợ** / `48.650.000đ` / “Trên 18 khách sỉ đang nợ”; **Phát sinh mua thiếu** / `8.650.000đ` / “11 đơn mua thiếu trong kỳ”; **Thu nợ & Cấn trừ trả** / `6.550.000đ` / “Thu nợ 6,4tr + Cấn trả 150k”; **Cảnh báo sát hạn mức** / `2 khách sỉ` / “Dư nợ trên 85% hạn mức”. Giá trị/caption dữ liệu phải đến từ backend, không hardcode số mẫu.
- Trái: search placeholder **Tìm tên khách sỉ hoặc SĐT...**; lọc **Tất cả sạp**; TH **Khách sỉ & SĐT**, **Số dư hiện tại**, **Hạn mức**. Ba dòng/trang, dòng được chọn nền xanh nhạt; footer “Hiển thị 1–3 / 18 khách sỉ”, **Trước**, **Sau**.
- Mẫu khách: Bếp KCN Bình Dương / `0918 452 810 · Sạp 1, 2` / `14.200.000đ` / `15.000.000đ`; Chị Lan · Bà Chiểu / `0903 771 204 · Sạp 1, 3` / `8.450.000đ` / `12.000.000đ`; Nhà hàng Sen Hồng / `0982 119 550 · Sạp 2, 4` / `5.100.000đ` / `10.000.000đ`.
- Phải: H2 **Bếp KCN Bình Dương (Tổng hợp)**; meta `SĐT: 0918 452 810 · Hạn mức: 15.000.000đ`; badge **Sát hạn mức (94,6%)**. TH **Sạp**, **Nợ đầu**, **Mua / Đã thu**, **Thu nợ**, **Cấn trả / ĐC**, **Số dư**. Hai sạp mẫu + **Tổng cộng**.
- Footer phải: **Thu nợ khách sỉ thực hiện trực tiếp tại POS sạp.**; link **Hồ sơ & Sổ cái →**, href nguồn `../crm-adm-khach-hang/CrmAdmKhachHang.html` (ST-019).
- Header chuẩn có **Xuất CSV**. Không có control chọn kỳ, thu tiền, điều chỉnh nợ hoặc hoàn tiền trong mainframe.

## Số đo CSS pixel của nguồn

| Vùng | x | y | rộng | cao |
|---|---:|---:|---:|---:|
| Shell sidebar/header | 0 | 0 | 256 | 64 (header) |
| Main | 256 | 64 | 1024 | 960 |
| Tiêu đề + CTA | 280 | 88 | 976 | 70 |
| H1 | 280 | 88 | 672 | 30 |
| Mô tả | 280 | 122 | 672 | 36 |
| CTA | 1112,896 | 114 | 143,104 | 44 |
| Dải KPI | 280 | 174 | 976 | 107,333 |
| Mỗi KPI | 280/528/776/1024 | 174 | 232 | 107,333 |
| Lưới hai card | 280 | 297,333 | 976 | 370 |
| Card trái | 280 | 297,333 | 480 | 353,333 |
| Card phải | 776 | 297,333 | 480 | 370 |
| Search | 296,667 | 314 | 336,667 | 40 |
| Lọc sạp | 645,333 | 314 | 98 | 40 |
| Bảng trái | 297,333 | 366,667 | 445,333 | 214 |
| Header bảng trái | 297,333 | 366,667 | 445,333 | 32,333 |
| Dòng trái | 297,333 | 399/459,667/520,333 | 445,333 | 60,667/60,667/60,333 |
| Footer trái | 296,667 | 593,333 | 446,667 | 40,667 |
| H2 phải | 792,667 | 314 | 302,375 | 52 |
| Bảng phải | 793,333 | 435,333 | 534,458 | 176 |
| Footer phải | 792,667 | 624 | 446,667 | 26,667 |

Main padding24/gap16. Card padding16/gap12, border `#c1c8c1`, radius16. Search/control radius12, nền `#f3f4f0`, gap12. Cột trái `202,979 / 121,167 / 121,188`. Cột phải `59,021 / 95,208 / 88,688 / 95,208 / 87,927 / 108,406`.

Nguồn có bảng phải min-content534,458 px lớn hơn viewport bảng khoảng445 px, phần Số dư bị clip. Triển khai giữ cỡ chữ/bề rộng nội dung và dùng cuộn ngang riêng có bàn phím để đọc đủ; không thu nhỏ chữ hoặc cho trang tràn ngang. Đây là xử lý overflow cần ghi riêng trong QA, không khẳng định pixel toàn ảnh tuyệt đối.

Typography: H1 Plus Jakarta Sans700 24/30; H2 cùng font700 20/26. Body Be Vietnam Pro400 13/18; label600 12/16; tên khách/sạp600 15/20. KPI Source Code Pro700 18/24; tiền bảng trái600 14/20; phone500 12/16; bảng phải500 12/16, cột số dư600 14/20. TH phải Be Vietnam Pro600 11/14. Badge600 11/14 padding4×8/pill. Màu text `#1a1c1a`, phụ `#414843`, primary `#254b36`, tertiary `#69361d`, error `#ba1a1a`, error-container `#ffdad6`/text `#93000a`; dòng chọn `rgba(205,233,215,.3)`.

## Contract và giới hạn triển khai

Danh mục WHOLESALE dùng chung một dòng/khách. Metadata cần global `customers.manage` hoặc `customers.view` tại sạp được gán. Chỉ hiện tài chính khi tất cả sạp trong phạm vi có cả `customers.view` và `payments.view`; không biến tổng một phần thành tổng toàn phạm vi. Sạp lọc phải được gán; giữ site inactive để xem lịch sử. Không có quyền hoặc tài khoản chưa khởi tạo/thiếu chứng cứ trả `null`, không giả bằng0.

Số dư là prefix sổ nợ đã chứng minh tại cutoff, không lấy sales trừ receipts; trả hàng đã cấn nợ không trừ lần hai. Kỳ phát sinh chỉ chọn khi có duy nhất ACTIVE hợp lệ trong phạm vi; không/đa ACTIVE thì các dòng theo kỳ chưa sẵn sàng, không chọn tùy ý draft hoặc kỳ gần nhất. Cột mua/thu khi mua khác thu nợ; correction/adjustment và return offset giữ signed effect, không gộp tiền phải hoàn vào tiền đã thu/đã chi. Nếu lịch sử xen kỳ không tạo prefix rõ ràng, che phần phát sinh không đủ chứng cứ.

Backend hiện không có trường/policy hạn mức tín dụng. Hạn mức, tỷ lệ và số cảnh báo phải để `null`/“Chưa có hạn mức”; không thêm schema hoặc policy tín dụng trong hạng mục này. Hình thức có dữ liệu hạn mức trong Stitch vẫn là phần chưa được chứng nhận với dữ liệu vận hành thật.

GET data/export dùng một snapshot, kiểm lại quyền từ primary trước trả và sau serialize CSV. CSV toàn khách lọc, không chỉ trang hiện tại, không đính địa chỉ/ghi chú không cần cho mainframe; HMAC fingerprint chặn nguồn cũ. Guard giới hạn nguồn trả lỗi rõ, không xuất tổng cắt cụt. Search sạp qua API20 dòng/trang; hủy request cũ, focus/bàn phím/mobile/reduced motion và lỗi/retry phải QA.

Thêm khách/hồ sơ đầy đủ theo ST-019 còn chờ. Chưa có writer thu nợ/chi tiền/điều chỉnh công nợ trên màn này. Database ứng dụng nguồn không thay đổi.
