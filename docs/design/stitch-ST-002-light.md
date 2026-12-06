# ST-002 — đặc tả frame Sáng đã duyệt

Nguồn chuẩn: [dự án Stitch](https://stitch.google.com/projects/12100456644064816762), frame **CRM Admin · Kế hoạch & Danh sách phiếu nhập**, node `node_15445459965038870615`, source `screens/crm-phieu-nhap/CrmPhieuNhap.html`. Đọc trực tiếp DOM render, computed styles và ảnh frame ngày07/12/2026. Không sử dụng trang Warehouse WIP để thay mẫu.

## Bố cục đo ở1280×1024

| Vùng | x / y | Rộng / cao |
|---|---|---|
| Main | 256 /64 | 1024 /960 |
| Tiêu đề và hành động | 280 /88 | 976 /70 |
| Bốn KPI | 280 /174 | 976 /125,333 |
| Mỗi KPI | 280,528,776,1024 /174 | 232 /125,333 |
| Danh sách | 280 /315,333 | 976 /494 |
| Hàng bộ lọc | 296,667 /332 | 942,667 /40 |
| Ô tìm | 296,667 /332 | 288 /40 |
| Sạp nhận | 596,667 /332 | 168,667 /40 |
| Trạng thái | 777,333 /332 | 219,333 /40 |
| Khung bảng | 296,667 /384 | 942,667 /356 |
| Bảng nội dung | 297,333 /384,667 | 1038,563 /354,667 |
| Footer | 296,667 /752 | 942,667 /40,667 |

Shell giữ đúng sidebar256px, topbar64px, main padding24px/gap16px như [ST-001](stitch-ST-001-light.md). Link active là Kế hoạch & Phiếu nhập. Bảng gốc rộng hơn khung và cột thao tác nằm ngoài mép phải; triển khai vùng cuộn ngang cục bộ có bàn phím để truy cập đủ, giữ tỷ lệ và hình thức của frame ở vị trí cuộn đầu. Nội dung/tên thực tế có thể làm thay đổi intrinsic width hoặc số dòng; không cắt mất thông tin để ép giống số demo.

## Tiêu đề, KPI và thao tác

H1: “Kế hoạch & Danh sách phiếu nhập”. Mô tả hai dòng: “Phân biệt rõ kế hoạch nháp (chưa tăng tồn) với phiếu nhập đã xác nhận (mới tăng tồn FIFO). Admin có thể lập kế hoạch chờ sạp nhận hoặc nhập kho trực tiếp không cần mở ca.”

Hai nút ở dưới đáy heading: Nhập kho trực tiếp (Admin) nền trắng/viền, icon `add_business`, cao44px padding8px12px; Lập kế hoạch nhập nền primary, icon `add`, cao44px padding8px16px. Gap8px. Các đích ST-011/ST-009 là frame riêng; chưa được coi workflow hoàn tất khi chỉ có nút.

Bốn KPI theo thứ tự: Kế hoạch nháp; Chờ sạp nhận (kèm dự kiến kg); Đã xác nhận tăng tồn (kèm phân loại sạp nhận/Admin nhập trực tiếp); Nhận thiếu cần đóng (kèm phiếu và kg còn thiếu). Card nền trắng, border outline, bo16px, padding16px/gap8px. Nhãn Be Vietnam Pro12/16 w600 tracking0,2px; số Source Code Pro18/24 w700 tracking−0,2px; caption Be Vietnam Pro13/18 w400. Màu số lần lượt muted `#414843`, warning `#B45309`, primary `#254B36`, error `#BA1A1A`.

## Danh sách và control

Một bảng chung, không thêm tab. Thanh lọc: input search placeholder “Tìm mã phiếu, mã lần giao, NCC...”; chọn sạp; chọn trạng thái; bên phải “Hiển thị4/14phiếu” bằng dữ liệu thật. Search font13/18 w400, padding4px12px4px44px; icon24px tại left12px. Hai control còn lại font12/16 w600, nền low/viền/bo12px. Select sạp phải có tìm kiếm/phân trang theo quy định repo. Trạng thái là tập cố định: Tất cả trạng thái; Kế hoạch nháp (Chưa tăng tồn); Chờ sạp nhận; Đã xác nhận tăng tồn; Nhận thiếu.

Cột đúng thứ tự: Mã phiếu & Lần giao; Nhà cung cấp; Sạp nhận; Dự kiến / Thực nhận; Trạng thái tồn; Thao tác. Header nền low, padding8px12px, Be Vietnam Pro12/16 w600 tracking0,2px; quantity/action căn phải. Body padding12px, dòng mẫu cao80,667px. Code Source Code Pro14/20 w600; dòng phụ13/18; NCC15/20 w600 nowrap; sạp13/18; quantity Source Code Pro14/20 w600. Button thao tác cao36px, nền low/viền/bo12px, font12/16 w600. Footer border trên, padding-top8px, hai nút32px Trước/Sau.

Badge font11/14 w600 tracking0,2px, padding4px8px, bo pill. Nháp nền `#E8E8E5`/chữ muted; confirmed success `#DCFCE7`/`#14532D`; nhận thiếu error `#FFDAD6`/`#93000A`; chờ nhận warning `#FEF3C7`/`#78350F`. Frame mẫu có một nháp, một Admin nhập trực tiếp, một nhận thiếu và một chờ sạp nhận.

## Dữ liệu và nghiệm thu

Số demo chỉ là mẫu hình thức. Tất cả số vận hành do Laravel trả theo quyền, không cộng riêng trang4dòng. Nháp/SENT chưa ghi tồn; xác nhận phải dựa phiếu nhập POSTED; PARTIAL còn lượng thiếu khác với CLOSED_SHORT đã đóng. Office nhận theo kế hoạch vẫn khác Admin nhập trực tiếp; backend có kế hoạch tổng hợp cho direct receipt, không suy loại phiếu từ prefix mã hoặc chỉ từ channel OFFICE.

ST-002 được làm bản Sáng trước. Đối chiếu browser, keyboard/focus, loading/empty/error, staleCSV và reduced motion trước khi chốt phần trình bày/control; cặp ST-002 chỉ tick khi đủ Sáng/Tối và toàn bộ phạm vi theo [checklist](../../DANH_SACH_MAN_HINH_CRM_STITCH.md).
