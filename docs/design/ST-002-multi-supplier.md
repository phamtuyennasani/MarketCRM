# ST-002 — nhiều sản phẩm, nhiều nhà cung cấp

KH cập nhật 07/12/2026 sau khi xem giao diện: một phiếu nhập chứa nhiều sản phẩm từ nhiều nhà cung cấp. Nhà cung cấp thuộc từng dòng hàng, không đại diện cả phiếu. Đây là điều chỉnh KH yêu cầu sau frame Stitch; giữ HTML nguồn để truy vết, không sửa thiết kế nguồn trên Stitch.

## Bảng chính đúng bảy cột

| Cột | Hiển thị |
|---|---|
| Mã phiếu & Lần giao | Mã phiếu và tham chiếu kế hoạch/lần giao |
| Sạp nhận | Sạp của phiếu |
| Dự kiến / Thực nhận | Tổng kg các dòng; chưa nhận không biến thành số 0 |
| Trạng thái | Mới tạo / Đã nhận hàng |
| Chốt cước bán | Đã chốt / Chưa chốt |
| Chốt cước vốn | Đã chốt / Chưa chốt |
| Thao tác | Xem chi tiết; chỉ phiếu chưa nhận có Xóa phiếu |

KH đã trả lời rõ hai cột cước chỉ hiển thị **Đã chốt / Chưa chốt**, không phải số tiền hoặc nút chốt. Giữ đúng từ “cước” theo yêu cầu, không suy thành chốt giá bán/giá vốn. Hai trạng thái độc lập với nhau và với tình trạng nhập hàng; fixture khai báo rõ từng trạng thái, không suy từ confirmed/short.

KH cập nhật tiếp: bỏ nút Dòng hàng và bảng bung trong danh sách. Xem chi tiết mở route `/purchase-plans/details/:code`, có sáu cột **Tên sản phẩm — Số lượng nhập — Nhà cung cấp — Giá vốn — Giá bán — Ghi chú**. Hai giá khởi đầu trống, chỉ phiếu đã nhận được cập nhật giá; không tự lấy từ trạng thái chốt cước hoặc giả số0. Phiếu chưa nhận được thêm/sửa/xóa sản phẩm; xem [quy tắc chi tiết](ST-010-purchase-details-ui.md). Tìm kiếm vẫn tra được mã phiếu, lần giao, sản phẩm/SKU và NCC dù không hiện NCC trên bảng chính. Bảng chính/empty giữ đúng bảy cột.

Trạng thái hiển thị và bộ lọc chỉ còn Mới tạo/Đã nhận hàng. Fixture chưa nhận (nháp/chờ với received null/0) hiển thị Mới tạo; đã có lượng thực nhận dương, gồm nhận thiếu, hiển thị Đã nhận hàng. Các số dự kiến/thực nhận và KPI thiếu vẫn giữ riêng, không dùng hai nhãn này để làm mất thông tin lượng thiếu. Trạng thái chốt cước bán/vốn không đổi theo hai nhãn nhận hàng.

Số lượng minh họa lưu gram nguyên, hiển thị kg ba số lẻ. Dư thiếu tính trên từng dòng rồi cộng, không để nhận thừa sản phẩm này bù thiếu sản phẩm khác. KPI dùng toàn kết quả lọc, không riêng trang. Tất cả dữ liệu là fixture; form tạo phiếu mới và các màn đích tiếp tục theo thứ tự triển khai, chưa được chứng nhận đã hỗ trợ ghi nhiều NCC. Giai đoạn nối backend phải rà contract đầu phiếu/dòng, lô/FIFO và tham chiếu giao hàng theo NCC; hạng mục này không sửa API/schema hoặc ghi dữ liệu.

## KPI gọn theo phản hồi KH

Sau bản làm nổi bật, KH yêu cầu giảm hai lần: cuối cùng số24px/700, icon26px, min-height116px, gap6px, padding12/14/10px. Giữ Inter, bốn cột và màu trạng thái; không giữ kích thước lớn của ảnh trước đó.
