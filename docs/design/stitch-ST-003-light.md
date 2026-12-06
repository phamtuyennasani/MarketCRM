# ST-003 — đặc tả frame Sáng đã duyệt

Nguồn chuẩn: [dự án Stitch](https://stitch.google.com/projects/12100456644064816762), frame **CRM Admin · Lô chờ giá & Tất cả lô**, node `node_11790908618843363945`, source `screens/crm-lo-cho-gia/CrmLoChoGia.html`. Đọc trực tiếp DOM render và computed styles ngày07/12/2026, ở1280×1024. Bản thiết kế đã duyệt là chuẩn; không dùng Warehouse WIP để thay mẫu.

## Các vùng đo

| Vùng | x / y | Rộng / cao |
|---|---|---|
| Main | 256 /64 | 1024 /960 |
| Tiêu đề | 280 /88 | 672 /30 |
| Mô tả hai dòng | 280 /122 | 672 /36 |
| Xem lại & Lưu giá lô | 1080,896 /114 | 175,104 /44 |
| Nhóm tab | 280 /174 | vừa nội dung /49,333 |
| Bộ lọc | 280 /239,333 | 976 /65,333 |
| Chọn sạp | 292,667 /252 | 108 /40 |
| Chọn NCC | 412,667 /252 | 156 /40 |
| Checkbox | 580,667 /264 | 16 /16 |
| Bảng sửa giá | 280 /320,667 | 976 /166,667 với hai dòng mẫu |
| Lịch sử giá | 280 /503,333 | 976 /135,333 với một dòng mẫu |
| Tiêu đề lịch sử | 296,667 /520 | 942,667 /26 |
| Bảng lịch sử | 297,333 /554,667 | 941,333 /66,667 |

Shell dùng sidebar256px, topbar64px, main padding24px/gap16px như [ST-001](stitch-ST-001-light.md). Link active “Lô chờ giá & Tất cả lô”. Nền low `#F3F4F0`, trắng `#FFFFFF`, chữ `#1A1C1A`, chữ phụ `#414843`, viền `#C1C8C1`, primary `#254B36`, error `#BA1A1A`. Viền đo tại DPR của browser là0,667px; giữ CSS1px và đối chiếu cùng môi trường.

## Tiêu đề và tab

H1 Plus Jakarta Sans24/30 w700: “Lô chờ giá & Tất cả lô nhập”. Mô tả Be Vietnam Pro13/18 w400: “Cập nhật giá vốn và giá bán dự kiến cho từng lô nhập (chưa có giá hiển thị tách riêng, không hiện 0). Sửa giá lô không làm đổi giá đơn bán đã chốt.” Nút primary cao44px, padding8px16px, icon `check_circle`, chữ12/16 w600; canh đáy heading.

Tab “Lô chờ giá” và “Tất cả lô nhập”: nhóm nền low, viền outline, bo16px, padding4px/gap4px. Mỗi tab cao40px/padding4px12px/bo12px/font12/16 w600/tracking0,2px/gap8px. Tab active nền trắng có viền; tab inactive không có viền. Badge24px/padding ngang4px/bo pill/Source Code Pro12/16 w500/tracking normal, lần lượt nền error-container và surface-container-high. Nhóm tab mẫu rộng280,073px. Số4/18 trong mẫu phải thay bằng số thật theo bộ lọc và quyền.

## Bộ lọc và bảng sửa giá

Khung lọc trắng/viền/bo16px/padding12px/gap12px. Hai select thấp40px nền low/bo12px, padding4px12px, chữ13/18; triển khai combobox tìm kiếm/phân trang theo quy định repo. Checkbox xanh16px/bo12px đã chọn mặc định, label “Bao gồm lô đã bán hết”, gap8px. Bên phải Source Code Pro14/20 w600 màu error: “4 lô chưa đủ giá · 2 quá hạn”, bằng dữ liệu thật.

Sáu cột giữ đúng thứ tự và tỷ lệ mẫu khoảng173/161/123/161/161/195px: **Mã lô & Sạp; Sản phẩm & NCC; Nhập / Tồn; Giá vốn lô (đ/kg); Giá bán dự kiến; Lý do cập nhật**. Khung bo16px; header low/padding8px12px/chữ12/16 w600. Body padding12px, dòng mẫu khoảng66,667px. Code Source Code Pro14/20 w600, dòng sạp/hạn giá Be Vietnam Pro13/18 gap4px. Sản phẩm15/20 w600, NCC13/18. Lượng mono14/20 w600/căn phải. Nội dung thật dài có thể thay đổi intrinsic width và số dòng; cho cuộn ngang cục bộ để giữ đủ nội dung.

Hai input giá rộng128px/cao40px/bo12px/padding8px/nền trắng/mono14/20 w600/căn phải. Giá vốn thiếu dùng viền error và placeholder “Chưa có giá”, giá vốn đang sửa viền primary. Giá bán thiếu dùng viền outline. Input lý do rộng160px/cao40px/nền low/viền outline/bo12px/padding8px/body13/18, placeholder “Lý do chốt giá...”. Placeholder có màu computed `#6B7280`. Giá0 hợp lệ khác null; giữ đủ độ chính xác4chữ số thập phân khi sửa. Nút xác nhận bo12px, không viền; icon15/15px, chữ12/16 w600. Đây là giá trị computed thực tế của token `rounded`/`rounded-md` tùy biến trên Stitch.

## Lịch sử và nghiệp vụ

Khung lịch sử trắng/viền/bo16px/padding16px/gap8px; H2 Plus Jakarta Sans20/26 w700 “Lịch sử cập nhật giá vốn & giá gợi ý”. Bảng con viền/bo12px với bốn cột **Thời điểm & Người sửa; Mã lô; Thay đổi; Lý do**, padding8px12px. Nội dung13/18; code/thay đổi Source Code Pro12/16 w500; thay đổi màu primary.

Giá vốn là giá chung của lô, có phiên bản lô; giá gợi ý bán là phiên bản riêng theo lô/sạp. Backend đã có hai command độc lập. Cùng một lần xem lại không được quảng bá là giao dịch nguyên tử: phải giữ request key/payload khi kết quả chưa rõ, hiển thị thành công từng phần và không gửi lại field đã thành công bằng key mới. Không thay giá đơn đã chốt, số lượng hay snapshot kỳ khóa. Giữ nguồn giá ban đầu từ tồn đầu/phiếu nhập và giá0 trong lịch sử. Lô nhiều sạp lịch sử không được đếm trùng; yêu cầu chọn sạp khi giá gợi ý không có một ngữ cảnh duy nhất. Che lượng/NCC theo quyền, không thay giá trị bị che bằng0.

Chưa có dialog được render trong DOM frame chính tại lúc trích mẫu. Chỉ chốt phần Sáng sau QA thực tế; giữ cặp ST-003 chưa tick đến khi đủ Sáng/Tối và toàn bộ phạm vi trong [checklist](../../DANH_SACH_MAN_HINH_CRM_STITCH.md).
