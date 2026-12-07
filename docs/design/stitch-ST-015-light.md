# ST-015 Sáng · ADM01 Quản lý Sạp

Nguồn: [Stitch project12100456644064816762](https://stitch.google.com/projects/12100456644064816762), Sáng `node_10230593262711736773`, Tối `node_17261894792176389935`, frame1280×1024 desktop. HTML MCP gốc SHA256 `9a5d04fde4460b0cab8b866a7f344c5f017bf0566a3adbe93652039c81a097cc`; đã render/xem trực tiếp. Đây là frame riêng, không phải ST-003 Lô chờ giá hoặc trang CRUD chung UI-CRM01.

## Bố cục nguồn

Shell compact sidebar240/topbar56, nhóm Quản trị mở, các nhóm khác gập. Mainpadding24. H1 **Quản trị Sạp**, mô tả giải thích Sẵn sàng chỉ sau Ghi sổ tồn đầu, nút **+ Tạo sạp mới**40px bên phải. Banner giải thích lỗi/version cũ và badge **Không xóa cứng · Lưu trữ bằng Trạng thái**; nội dung mẫu có điều kiện “Nếu có người khác…” không khẳng định bản ghi hiện tại đang lỗi.

Grid12track/gap16, danh sách span7 và form span5 hiển thị đồng thời. Tại1280: mainheading `[264,80,992,70]`, banner `[264,166,992,53.333336]`, grid `[264,235.333344,992,495.333344]`; card trái572px, form404px. Khoảng đệm card16, border/bo góc/token/font giữ nguyên nguồn.

Bộ lọc search256×40 và trạng thái40; bảng4cột **Mã & Tên sạp / Vận hành / Tồn đầu (chỉ đọc) / Thao tác**. Mẫu có3dòng, trạng thái vận hành Hoạt động/Ngừng hoạt động; tồn đầu Sẵn sàng kèm thời điểm, Đang khởi tạo, Chưa sẵn sàng. Hàng đang chọn nền low60%. Khi dữ liệu thật nhiều hơn3dòng có phân trang server, không tải/cắt ngầm danh mục.

Form **Chi tiết & Sửa Sạp: …** có Mã sạp, Tên sạp, Ghi chú vị trí, Trạng thái vận hành; control40px. Khối trạng thái tồn đầu chỉ đọc, thời điểm sẵn sàng và liên kết phiếu nháp thật khi được phép xem. Footer Hủy/Lưu sạp40px. Các trạng thái vài lựa chọn cố định dùng select có CSS; không cần tải/tìm danh mục cho hai hoặc ba trạng thái.

Desktop dùng toàn bộ chiều rộng khả dụng sau sidebar, không max-width1280. Cột tên giãn, tên/mã dài xuống dòng; control trong form giãn trong cột, mã/trạng thái có giới hạn hợp lý ở desktop rộng. Nút giữ kích thước thao tác, thời điểm không vỡ chữ; bảng chỉ cuộn cục bộ khi cần. Không làm hoặc QA mobile CRM trong đợt này.

## Contract nghiệp vụ

Danh mục Sạp thuộc quyền **global identity.manage**, xem/quản lý mọi sạp kể cả inactive và không cần được phân công một sạp. Không thêm gate role-name/staff/READY/financial. Không dùng số người được phân công làm số nhân viên đang làm việc; frame hiện không có KPI/roster hoặc CSV nên không thêm các phần đó.

Writer giữ Office POST/PUT native `identity.site.save`: chỉ `code,name,location_note,is_active` và `version` khi sửa. Không gửi `opening_status,ready_at`, cấu hình tiền hay phân công. Tạo mặc định NOT_READY/version1; lưu giữ lịch sử, ngừng hoạt động thu hồi phiên/thiết bị/token của người được phân công theo domain, không tự chốt ca/xóa chứng từ.

POST CRM save-intent là bước chỉ đọc: Laravel chuẩn hóa đầy đủ body, trả native input hash để browser giữ ý định chính xác. Không sao chép thuật toán Unicode/JSON PHP sang JS. Lưu ý định trước lệnh ghi, xử lý ACK5 gốc, version stale và validation bằng một toast tiếng Việt/focus field. Mất kết nối khóa chỉnh sửa/chọn/lọc, reload không tự ghi. GET typed save-result đối chiếu owner/operation/globalNULL/claim/input hash/hai audit bất biến; thiếu404 chỉ mở nút retry rõ ràng cùng key/body sau kiểm prepare lại. Pending202 không POST. ACK gốc không thay bằng phiên bản/tên hiện tại đã sửa sau đó; kiểm quyền hiện tại trước mọi kết quả.

`opening_status/ready_at` là metadata chỉ đọc. DRAFT id/code cần **opening-balances.manage** tại sạp được phân công; identity.manage hoặc stock.view không tự mở quyền xem nháp. Nhiều nháp hợp lệ chọn theo thứ tự native, không đoán mã theo sạp. Màn tồn đầu QA20/ST-032 còn gate riêng; liên kết giữ hình thức và thông báo đích đang hoàn thiện cho đến khi có đúng màn, không mở Inventory WIP hay bật READY thủ công.

Bản Tối và nghiệm thu100% toàn frame/cặp có bằng chứng riêng; có source/route/build không tự đóng masterST-015.
