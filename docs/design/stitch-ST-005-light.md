# ST-005 — đặc tả frame Sáng đã duyệt

Nguồn: [Stitch CRM](https://stitch.google.com/projects/12100456644064816762), frame `node_13399800429392200724`, `screens/crm-san-pham-ton-kho/CrmSanPhamTonKho.html`. Đọc trực tiếp DOM/computed style và xem frame ở 100% ngày 07/12/2026; kích thước gốc 1280×1024. Dữ liệu mẫu chỉ phục vụ đối chiếu, không được đưa thành dữ liệu vận hành.

## Khung và tiêu đề

Shell chuẩn sidebar 256 px/header 64 px, không dùng accordion 240 px của ST-004. Main tại 256,64, rộng 1024 px, cao 960 px, padding 24 px/gap 16 px. Màu nền/viền/xanh theo token Stitch dùng chung.

Heading tại 280,88, rộng 976 px, cao 70 px, căn cuối. H1 “Quản lý sản phẩm” Plus Jakarta Sans, đậm 700, 24/30 px, tracking−.2px; mô tả Be Vietnam Pro13/18, gap 4 px, vùng chữ tối đa 672 px:

> Danh mục sản phẩm, hình ảnh, trạng thái kinh doanh và tổng sản lượng đã nhập, đã bán, hao hụt. Giá vốn và giá bán dự kiến được gắn theo từng lô nhập.

Nút “Thêm sản phẩm” tại 1104.479,114, rộng 151.521 px/cao 44 px, padding 8×16 px, bo 12 px, icon `add` 15 px/gap 8 px. Main không chứa form hoặc modal. Link “Chi tiết & Form SP” trỏ frame riêng `crm-adm-san-pham/CrmAdmSanPham.html` — ST-020 trong checklist; thêm/sửa phải nối đúng frame khi đến lượt.

## Bốn KPI

Grid tại 280,174, rộng 976 px, cao 107.333 px, gap 16 px; mỗi card 232 px, padding 16 px, gap 8 px, trắng/viền/bo 16 px. Label Be Vietnam Pro, đậm 600, 12/16 px tracking.2px; số Source Code Pro, đậm 700, 18/24 px tracking−.2px; caption13/18.

| KPI | Mẫu | Caption |
| --- | --- | --- |
| Mặt hàng đang bán | 4 sản phẩm | Áp dụng trên toàn bộ sạp |
| Tổng đã nhập | 4.046,500 kg, xanh primary | Lũy kế nhận hàng từ NCC |
| Tổng đã bán | 2.185,500 kg, xanh secondary | Xuất bán FIFO tại các sạp |
| Tổng hao hụt | 18,500 kg, đỏ error | Tỷ lệ hao hụt: 0,46% |

KPI ở trên bộ lọc bảng là tổng toàn danh mục theo quyền, không đổi thành tổng trang 4 dòng hoặc tổng kết quả tìm kiếm. Khi không đủ quyền/bằng chứng, hiện chưa đủ dữ liệu thay số 0; ngữ nghĩa và phạm vi đọc cần hiển thị accessible.

## Danh sách và control

Panel tại 280,297.333, rộng 976 px, cao 430 px với 4 dòng mẫu; padding 16 px/gap 12 px, bo 16 px. Toolbar cao 40 px. Ô tìm kiếm rộng 320 px, nền `#F3F4F0`, bo 12 px, padding trái 44 px/phải 12 px, icon `search` 24 px tại trái 12 px; placeholder “Tìm tên sản phẩm hoặc mã hàng...” màu `#6B7280`, opacity 1. Lọc trạng thái rộng130.667px/cao 40 px, Be Vietnam Pro, đậm 600, 12/16 px/tracking.2px, màu `#1A1C1A`, padding 4×12 px, appearance none/chevron SVG. Ba lựa chọn cố định: Tất cả trạng thái, Đang bán, Tạm ngưng. Không có bộ lọc sạp/category trong frame này. Nút “Chi tiết & Form SP” nền low, icon `inventory_2` 15 px/gap 4 px, rộng 155.677 px/cao 40 px.

Bảng có hộp viền bo 12 px tại 296.667,366, rộng 942.667 px, cao 292 px. Sáu cột: Sản phẩm / Tổng đã nhập / Tổng đã bán / Tổng hao hụt / Trạng thái / Thao tác. Độ rộng tương ứng242.438/160.865/139.208/135.594/121.958/141.271px. Header nền low, chữ60012/16/tracking.2px, padding8×12px. Ba cột lượng và thao tác căn phải.

Mỗi dòng cao 64.667 px, padding 12 px; font nền cell 16/24 để giữ baseline pill. Ảnh 40×40 px, bo 12 px/object-fit cover, gap 12 px với tên Be Vietnam Pro, đậm 600, 15/20 px và mã Source Code Pro, đậm 500, 12/16 px muted. Số lượng Source Code Pro, đậm 600, 14/20 px, tabular/nowrap; nhập màu text, bán secondary, hao hụt error. Pill “Đang bán”60011/14/tracking.2px, padding4×8px, `#DCFCE7/#14532D`. Nút Chỉnh sửa cao 36 px, nền low, viền/bo 12 px, padding 4×12 px, chữ60012/16/tracking.2px.

Footer tại 296.667,670, rộng 942.667 px, cao 40.667 px, viền trên/padding trên 8 px. Nhãn 13/18: “Hiển thị 1–4 / 4 sản phẩm”; Trước/Sau cao 32 px, padding ngang 8 px, chữ60011/14, gap 4 px. Giữ cả hai nút khi bị disabled. Bảng cuộn ngang riêng trên mobile.

## Hợp đồng dữ liệu

Sản phẩm là danh mục chung, một dòng mỗi product, không nhân bản theo sạp. Quyền quản lý danh mục global hoặc quyền đọc danh mục tại sạp cho phép vào trang; các lượng cần quyền riêng. Giá vốn/giá bán thuộc lô, không thêm cột giá vào màn này.

Chọn đúng ngữ nghĩa native đã bán sau đảo/hủy, trước khách trả (`SOLD_AFTER_VOID_BEFORE_RETURNS`), tương ứng `LotCostQuery.sold_qty` và báo cáo bán; không lẫn với bán gốc hoặc bán ròng. Đã nhập chỉ nhận NCC, loại tồn đầu/trả khách/điều chỉnh. Hao hụt tại sạp gồm chứng từ hao hụt, hao hụt kiểm kê đã ghi sổ và hàng trả hủy, không cộng riêng lần nữa từ kiểm kê; dòng điều chuyển/hao hụt đang chuyển là chỉ tiêu khác. Không xóa hoặc sửa lịch sử cũ. Tỷ lệ hao hụt/nhập không cap 100%; mẫu số 0 thì chưa tính được tỷ lệ.

Tổng hợp, dòng bảng và CSV phải cùng snapshot; tra quyền lại sau đọc. CSV xuất toàn kết quả lọc, phân biệt KPI toàn danh mục, giữ số thập phân chính xác và có fingerprint chặn bản cũ. Chưa được tick cặp ST-005 đến khi đủ bản Tối và các workflow ST-020 theo [checklist](../../DANH_SACH_MAN_HINH_CRM_STITCH.md).
