# Tài khoản, bộ trạng thái UI và hai frame Header

Ngày08/12/2026. Đọc mới metadata/HTML qua MCP Stitch cho5frame. [Manifest raw SHA256](stitch-source/system-20261208.manifest.json). Source không có screenshot asset; hai frame Header giữ cả Dashboard/asset nhúng trong HTML để bảo toàn nguồn.

| Mã | Nội dung | URL |
| --- | --- | --- |
| ST-023 | Tài khoản cá nhân · Đổi mật khẩu | `/account` |
| ST-047 | Đổi mật khẩu, cùng main với ST-023 | `/account/password` |
| ST-038 | Báo cáo tách bạch và15trạng thái UI | `/ui-states` |
| ST-090 | Header tìm chức năng đang mở trên Dashboard | `/ui/header/search` |
| ST-091 | Header thông báo đang mở và mẫu menu Tạo mới/Giao diện | `/ui/header/notifications` |

## Tài khoản

Hai main HTML tài khoản giống nhau, dùng AccountPassword. Form toàn chiều rộng có3input password, hướng dẫn12–255ký tự, lưu ý đăng nhập lại và nút Hủy/Cập nhật đúng bố cục nguồn. Kiểm required mật khẩu hiện tại, độ dài Unicode mật khẩu mới, xác nhận trùng khớp; không thêm quy tắc độ phức tạp không có trong nguồn.

Chỉ kiểm constraint ở client, không xác thực mật khẩu hiện tại, không ghi credential hoặc kết thúc phiên. Khi form hợp lệ: xóa cả3giá trị và báo rõ chưa đổi mật khẩu vì chưa nối backend. Đổi đường dẫn/unmount/Hủy cũng xóa giá trị. Không lưu trong URL, state dùng chung, storage hoặc log; không đưa nội dung nhập vào thông báo lỗi. Thử nghiệm chỉ dùng chuỗi giả trong Node, không dùng thông tin đăng nhập thật hoặc điền form bằng CUA.

## Header

HeaderPreview dùng Dashboard thật qua slot `before-summary`, không dựng một Dashboard mock khác. App/CrmShell truyền trạng thái preview tới CrmHeader: ST-090 mở search với từ khóa `tồn`; ST-091 mở popover thông báo và hiển thị mẫu hai menu bên trái. Chỉ có1header và1main. Rời route preview khôi phục header đóng; đóng bằng Escape/click ngoài hoặc tìm kiếm và điều hướng vẫn dùng logic chung.

HeaderQuickActions dùng chung cho menu thật và mẫu tách biệt: Phiếu nhập→ST-009, Sản phẩm→ST-092, Khách hàng→ST-019 tạo mới. Nhập trực tiếp vẫn ở sidebar. Tối/Theo thiết bị trong mẫu có nhãn nhưng khóa theo phạm vi KH làm bản Tối sau. Tài khoản header có link trực tiếp cả2route tài khoản. Search lọc danh mục thật trong fixture, giữ URL router và phím tắt; không trả3gợi ý không khớp chỉ để ép giống snapshot có từ `tồn`.

Dashboard giữ toàn bộ quyết định KH mới hơn frame Header: Inter, ngày ca, bỏ3badge, khoảng ngày, nhiều line có ẩn/hiện, tiến độ/nghĩa vụ theo ngày đang xem và các phân tích theo sạp. Không phục hồi nhãn kỳ/badge/biểu đồ cũ của HTML Header.

## Bộ trạng thái UI

Giữ6khối chỉ số và grid4cột/15trạng thái nguồn, trạng thái13chiếm2cột. Các ví dụ đang tải/trống/lỗi/403/404/hết phiên/429–503/nhập sai/đang gửi/thành công/stale/unknown/toast/kết nối lại được ghi rõ là mẫu UI. Không biến ví dụ thành lời xác nhận đã ghi sổ hoặc đã kết nối máy chủ thật.

Sáu khối đọc cùng engine báo cáo đã triển khai, thay số cố định86,1/84,65triệu của prototype bằng cohort hiện có. Phạm vi hiển thị rõ: bán/thu/nợ theo ngày ca hoặc khoảng; phát sinh kho từ mốc bắt đầu đến Mốc dữ liệu, tồn và phiên giá tại Mốc dữ liệu. Mốc dữ liệu và ngày ca/khoảng có control riêng. Không cộng số dư quỹ giữa nhiều ca; Số gốc thiếu snapshot và tổng nợ thiếu số đầu giữ Chưa xác định/Chưa có cơ sở. Phần hoàn chỉ hiển thị3chỉ số có nguồn rõ, không suy thêm tổng trả/cấn khi cohort thiếu.

CSV xuất đúng6khối đang xem cùng sạp/chế độ/mốc/phạm vi, không xuất15ví dụ. Có xem lại, UTF-8 BOM/CRLF/quote/formula escape và guard owner/quyền/snapshot/filter/source; thay đổi bản review hoặc phiên giá nguồn chặn tải. Không trỏ nút Xuất CSV vào một báo cáo khác không khớp6khối. Đây là CSV của bảng tổng hợp, không thay CSV chứng từ ST-062.

Các khác biệt source có chủ đích và gate QA vẫn mở tại [bằng chứng](../evidence/system-views-ui-20261208.md). Không backend/API hoặc thay database.
