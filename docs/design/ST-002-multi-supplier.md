# ST-002 — nhiều sản phẩm, nhiều nhà cung cấp

KH cập nhật 07/12/2026 sau khi xem giao diện: một phiếu nhập chứa nhiều sản phẩm từ nhiều nhà cung cấp. Nhà cung cấp thuộc từng dòng hàng, không đại diện cả phiếu. Đây là điều chỉnh KH yêu cầu sau frame Stitch; giữ HTML nguồn để truy vết, không sửa thiết kế nguồn trên Stitch.

## Bảng chính đúng bảy cột

| Cột | Hiển thị |
|---|---|
| Mã phiếu & Lần giao | Mã phiếu và tham chiếu kế hoạch/lần giao |
| Sạp nhận | Sạp của phiếu |
| Dự kiến / Thực nhận | Tổng kg các dòng; chưa nhận không biến thành số 0 |
| Trạng thái | Nháp, chờ nhận, đã tăng tồn hoặc nhận thiếu |
| Chốt cước bán | Đã chốt / Chưa chốt |
| Chốt cước vốn | Đã chốt / Chưa chốt |
| Thao tác | Dòng hàng và lệnh sửa/phát hành/xem/đóng thiếu hiện có |

KH đã trả lời rõ hai cột cước chỉ hiển thị **Đã chốt / Chưa chốt**, không phải số tiền hoặc nút chốt. Giữ đúng từ “cước” theo yêu cầu, không suy thành chốt giá bán/giá vốn. Hai trạng thái độc lập với nhau và với tình trạng nhập hàng; fixture khai báo rõ từng trạng thái, không suy từ confirmed/short.

Không có cột sản phẩm hoặc nhà cung cấp trong bảng chính. Nút Dòng hàng thuộc cột Thao tác mở chi tiết tại dòng: sản phẩm/SKU, nhà cung cấp, kg dự kiến, kg thực nhận; có tổng số sản phẩm và số NCC. Tìm kiếm vẫn tra được mã phiếu, lần giao, sản phẩm/SKU và NCC dù không hiện NCC trên bảng chính. Header/empty/detail colspan đều theo bảy cột.

Số lượng minh họa lưu gram nguyên, hiển thị kg ba số lẻ. Dư thiếu tính trên từng dòng rồi cộng, không để nhận thừa sản phẩm này bù thiếu sản phẩm khác. KPI dùng toàn kết quả lọc, không riêng trang. Tất cả dữ liệu là fixture; form tạo phiếu mới và các màn đích tiếp tục theo thứ tự triển khai, chưa được chứng nhận đã hỗ trợ ghi nhiều NCC. Giai đoạn nối backend phải rà contract đầu phiếu/dòng, lô/FIFO và tham chiếu giao hàng theo NCC; hạng mục này không sửa API/schema hoặc ghi dữ liệu.

## KPI gọn theo phản hồi KH

Sau bản làm nổi bật, KH yêu cầu giảm hai lần: cuối cùng số24px/700, icon26px, min-height116px, gap6px, padding12/14/10px. Giữ Inter, bốn cột và màu trạng thái; không giữ kích thước lớn của ảnh trước đó.
