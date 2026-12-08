# Báo cáo vận hành theo Stitch MCP

Ngày 08/12/2026. Sáu nguồn HTML đã đọc mới từ Stitch MCP và giữ nguyên bytes UTF-8 trong [manifest nguồn](stitch-source/operations-20261208.manifest.json). MCP không trả screenshot asset. Thiết kế giữ header, sáu tab, nhóm lọc chung, hai nhóm lọc độc lập, KPI và bảng riêng của từng màn. Inter cho chữ/số theo quyết định KH mới; nội dung full width desktop, các bảng rộng cuộn trong vùng bảng.

| Mã | Màn | URL |
| --- | --- | --- |
| ST-057 | Tổng quan | `/reports/operations` |
| ST-058 | Bán hàng | `/reports/operations/sales` |
| ST-059 | Tồn kho | `/reports/operations/inventory` |
| ST-048 | Giá vốn & Lãi gộp | `/reports/operations/details` |
| ST-060 | Hao hụt | `/reports/operations/losses` |
| ST-061 | Điều chuyển cũ — lịch sử | `/reports/operations/legacy-transfers` |

Component dùng chung `OperationalReport.vue` dựng các cấu trúc riêng, không mở trang chờ. Sáu route giữ sidebar ST-033 active. Từ trang Báo cáo vào Tồn kho, hoặc từ Tài chính bấm Sang Vận hành, rồi chuyển tab; tab giữ các bộ lọc có ý nghĩa cho màn đích. URL không có tiền tố `/crm`.

## Phạm vi và thời gian

- Sạp/sản phẩm/lô/NCC và Mốc dữ liệu áp dụng phạm vi chung. Ngày ca, người bán và khách chỉ lọc số bán. Tình trạng và Từ thời điểm chỉ lọc tồn/biến động kho. Màn chỉ có kho không gửi ngày ca/người bán/khách; Bán hàng không gửi tình trạng/mốc chuyển động kho/giá vốn.
- Mốc giá vốn chọn phiên giá biết tại thời điểm đó, không đổi lượng tồn hoặc lượng bán. Control này vô hiệu hóa ở màn không có giá vốn và khi thiếu quyền, không tạo một bộ lọc giả.
- Ngày ca dùng metadata bắt đầu/kết thúc đã ghi, không suy từ giờ hệ thống. Số liệu tại mốc chỉ dùng các sự kiện đã xảy ra trước hoặc bằng mốc. Khoảng ngày-giờ bán dùng `[Từ, Đến)`.
- Từ thời điểm kho chỉ phân chia tồn trước mốc và phát sinh trong khoảng; tồn cuối vẫn khớp sổ tại Mốc dữ liệu. Tồn đầu ghi sổ trong khoảng có cột riêng khi cần để không mất lượng gốc.
- Giá trống khác giá 0. Số kg dùng integer gram; giá vốn dùng đơn giá 4 số lẻ và BigInt. Tổng chưa đủ giá hiển thị Chưa xác định, phần biết giá ghi riêng; không đưa tổng một phần thành tổng đủ giá.

## Nội dung từng màn

Tổng quan có sáu KPI, biểu đồ tỷ trọng doanh thu từng sạp và bảng bán/lãi. 18 đơn duy nhất khác 21 lượt sản phẩm; lượng bán thuần245kg, doanh thu4.550.000đ, vốn bán2.940.000đ, lãi1.610.000đ. Tiến độ3/5 sạp lấy trạng thái ngày ca tại mốc, không lọc theo sản phẩm/người bán.

Bán hàng có sáu KPI, bảng12cột tách kg/tiền gốc, hủy, trả và điều chỉnh. Dùng chung projection doanh thu với Tài chính để không tính đôi hủy/trả.

Tồn kho có ba KPI: SELLABLE274kg, HOLD40kg, tổng314kg; bảng11cột và panel biến động lô. Mỗi nhóm nhập, bán, đảo bán, trả, hao hụt, kiểm kê, bù kiểm kê, Admin, chuyển tình trạng và điều chuyển cũ được đối soát bằng lượng có dấu. Hao hụt vận chuyển cũ không trừ tồn sạp lần nữa. Lô chi tiết dùng ID gồm cả sạp để tránh mở nhầm lô trùng mã.

Giá vốn có năm KPI và bảng9cột đúng nguồn, tách Đơn giá vốn với Phiên bản/Thời điểm ghi giá. Giá trị tồn biết3.288.000đ và hao hụt biết96.000đ chưa phải tổng đủ giá vì lô HOLD40kg chưa nhập vốn. Lô khoai tây đã bán có nguồn giá riêng; giá trống của lô tồn khác không làm mất vốn đã biết của lô bán.

Hao hụt tách10kg tại sạp và4kg vận chuyển cũ; chi phí phần biết120.000đ,4kg thiếu giá. Không suy hao hụt từ chênh lệch gửi/nhận. Chứng từ hao hụt vận chuyển cần timestamp riêng để lọc đúng khoảng.

Điều chuyển cũ chỉ đọc3chứng từ,180kg gửi/165kg nhận/5kg trả/10kg thiếu,0kg đang đi. Không có writer tạo/nhận/đảo. Lọc sạp xét cả đầu đi và đầu đến, nhưng yêu cầu quyền cả hai đầu trước khi hiển thị. Phiếu hoàn tất phải đối soát hết lượng; không tự gán phần lệch là hao hụt.

## Truy nguyên và xuất

Query `record` mở chứng từ thuộc snapshot; `detail` chọn panel biến động kho. Mã lạ không tự mở chứng từ/lô khác. Đổi trang hoặc mở chứng từ không tạo snapshot khác. Xuất CSV dùng snapshot đầy đủ đã lọc, không chỉ8dòng đang hiện; kiểm tra lại quyền và thay đổi dữ liệu/phiên giá trước khi tải.

Các báo cáo chỉ dựng fixture trong phiên. Dữ liệu bán/kho của prototype là các lát cắt minh họa độc lập, không tuyên bố toàn bộ245kg bán khớp các dòng xuất của3lô tồn mẫu. Trang ST-033 dùng snapshot tuần riêng đã ghi ở bằng chứng Tài chính. Khi nối backend phải thay các fixture bằng projection cùng sổ và kiểm đối soát xuyên báo cáo.

Nguồn HTML có CTA Nhập giá ở lô thiếu giá. Trong lượt này CTA mở nguồn trạng thái chỉ đọc; không chuyển sang màn chốt giá với một mã phiếu không có trong fixture. Các khác biệt chức năng/hình ảnh và QA còn chờ ghi tại [bằng chứng](../evidence/operations-ui-20261208.md).
